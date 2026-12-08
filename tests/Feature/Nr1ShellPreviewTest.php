<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Models\AdminUserPermission;
use App\Models\PsychosocialAccessLog;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/** «Ver como o cliente» (PRD 8.8): só Talents, somente leitura, com o mesmo payload que a empresa recebe. */
class Nr1ShellPreviewTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function campaign(bool $published = true): object
    {
        $campaign = $this->v11Campaign(true);
        $campaign->survey->forceFill(['requires_publication' => true, 'published_at' => $published ? now() : null])->save();

        return $campaign;
    }

    private function previewUrl(object $campaign, string $section): string
    {
        return route('nr1.preview', ['section' => $section, 'empresa' => $campaign->company->id, 'campanha' => $campaign->survey->id]);
    }

    public function test_only_talents_can_open_the_client_preview(): void
    {
        $c = $this->campaign();

        $this->getJson($this->previewUrl($c, 'plano-de-acao'))->assertUnauthorized();

        $this->actingAs(User::factory()->companyAdmin($c->company->id)->create())
            ->getJson($this->previewUrl($c, 'plano-de-acao'))->assertForbidden();

        $commercial = User::factory()->superAdmin()->create(['is_owner' => false]);
        AdminUserPermission::query()->create([
            'user_workspace_id' => $commercial->workspaces()->firstOrFail()->id,
            'module' => AdminPermissionModule::Nr1Oportunidades,
            'action' => PermissionAction::View,
        ]);
        $this->actingAs($commercial)->getJson($this->previewUrl($c, 'plano-de-acao'))->assertForbidden();
    }

    public function test_the_preview_is_built_like_the_company_payload(): void
    {
        $c = $this->campaign();
        $talents = User::factory()->talentsOwner()->create();

        $talentsPlan = $this->actingAs($talents)->getJson($this->previewUrl($c, 'plano-de-acao'))
            ->assertOk()
            ->assertJsonPath('current', 'plano-de-acao')
            ->assertJsonPath('published', true)
            ->assertJsonPath('context.company.name', $c->company->name)
            ->assertJsonPath('section.key', 'plano-de-acao')
            // Visão da empresa: sem a fila de orçamentos nem o cadastro de medidas da Talents.
            ->assertJsonPath('section.plan.quotes', null)
            ->assertJsonPath('section.plan.fullUrl', null)
            ->json();
        // «Serviços que a empresa pode contratar» volta ao Plano de ação, montado como a empresa vê.
        $this->assertArrayHasKey('solutions', $talentsPlan['section']);
        // «Soluções Talents» (três serviços numerados) é só da Talents: a Visão geral do cliente não traz o bloco.
        $this->actingAs($talents)->getJson($this->previewUrl($c, 'visao-geral'))->assertOk()->assertJsonPath('section.solutions', null);

        $this->assertSame(['visao-geral', 'resultados', 'parecer', 'plano-de-acao'], array_column($talentsPlan['menu'], 'key'));

        // Mesmo conteúdo que o gestor da empresa recebe na tela.
        $client = User::factory()->companyAdmin($c->company->id)->create();
        $this->actingAs($client)->get(route('nr1.plano-de-acao', ['campanha' => $c->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.plan.measures', $talentsPlan['section']['plan']['measures'])
                ->where('section.plan.quote', $talentsPlan['section']['plan']['quote'])
                ->where('section.plan.quotes', null));

        $this->actingAs($talents)->getJson($this->previewUrl($c, 'parecer'))
            ->assertOk()
            ->assertJsonPath('section.documents.mode', 'company')
            ->assertJsonMissingPath('section.documents.opinion');
    }

    public function test_the_preview_is_read_only(): void
    {
        $c = $this->campaign();
        $talents = User::factory()->talentsOwner()->create();
        $this->actingAs($talents)->withSession(['nr1_shell.company_id' => 999]);

        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            // A tabela de sessões é do framework (login), não dado do NR-1.
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) && ! str_contains($query->sql, '"sessions"')) {
                $writes[] = $query->sql;
            }
        });

        foreach (['visao-geral', 'resultados', 'parecer', 'plano-de-acao'] as $section) {
            $this->getJson($this->previewUrl($c, $section))->assertOk();
        }

        $this->assertSame([], $writes);
        $this->assertSame(0, PsychosocialAccessLog::query()->count());
        // Não mexe na empresa em foco do painel da Talents.
        $this->assertSame(999, session('nr1_shell.company_id'));

        // Escrita pela prévia não existe: a rota só aceita GET.
        $this->postJson($this->previewUrl($c, 'plano-de-acao'))->assertStatus(405);
    }

    public function test_unpublished_campaigns_are_previewed_with_the_flag(): void
    {
        $c = $this->campaign(published: false);

        $this->actingAs(User::factory()->talentsOwner()->create())
            ->getJson($this->previewUrl($c, 'visao-geral'))
            ->assertOk()
            ->assertJsonPath('published', false)
            ->assertJsonPath('section.key', 'visao-geral');
    }

    public function test_company_and_campaign_must_match_and_sections_are_limited(): void
    {
        $c = $this->campaign();
        $talents = User::factory()->talentsOwner()->create();

        $this->actingAs($talents)
            ->getJson(route('nr1.preview', ['section' => 'parecer', 'empresa' => $c->company->id + 1, 'campanha' => $c->survey->id]))
            ->assertNotFound();
        $this->actingAs($talents)->getJson('/nr1/previa-cliente/oportunidades?empresa='.$c->company->id.'&campanha='.$c->survey->id)
            ->assertNotFound();
    }

    public function test_the_panel_sends_the_preview_links_only_to_talents(): void
    {
        $c = $this->campaign();

        $this->actingAs(User::factory()->talentsOwner()->create())
            ->get(route('nr1.plano-de-acao', ['empresa' => $c->company->id, 'campanha' => $c->survey->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('shell.preview.plano-de-acao', $this->previewUrlRelative($c, 'plano-de-acao'))
                ->has('shell.preview', 4));

        $this->actingAs(User::factory()->companyAdmin($c->company->id)->create())
            ->get(route('nr1.plano-de-acao', ['campanha' => $c->survey->id]))
            ->assertInertia(fn (Assert $page) => $page->where('shell.preview', null));
    }

    private function previewUrlRelative(object $campaign, string $section): string
    {
        return route('nr1.preview', ['section' => $section, 'empresa' => $campaign->company->id, 'campanha' => $campaign->survey->id], absolute: false);
    }
}
