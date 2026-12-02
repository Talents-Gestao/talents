<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Survey;
use App\Models\SurveyMethodVersion;
use App\Models\SurveyTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * Método das campanhas novas (PRD 8.4): segue o template. O instrumento V11 (39 itens) cria campanha no modelo atual
 * (talents39_v1); qualquer outro, no modelo anterior (production_v1). O V11 vem no topo e pré-selecionado no formulário
 * quando está vinculado à empresa. Nenhuma campanha existente muda de método, nem na edição.
 */
class Nr1CampaignMethodDefaultTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;

    private const V11_TITLE = 'Talents NR-1 (39 itens)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function store(User $user, SurveyTemplate $template, string $title): Survey
    {
        $this->actingAs($user)->post(route('client.surveys.store'), [
            'survey_template_id' => $template->id,
            'title' => $title,
            'status' => 'active',
            'min_group_size' => 5,
        ])->assertRedirect();

        return Survey::query()->where('title', $title)->sole();
    }

    private function code(Survey $survey): string
    {
        return (string) SurveyMethodVersion::query()->whereKey($survey->fresh()->method_version_id)->value('code');
    }

    public function test_the_method_follows_the_template_and_the_v11_template_comes_first_and_preselected(): void
    {
        $f = $this->createSurveyFixture();
        $admin = User::factory()->companyAdmin($f->company->id)->create();

        // Sem o V11 vinculado à empresa: nada pré-selecionado e a campanha nasce no modelo anterior.
        $this->actingAs($admin)->get(route('client.surveys.create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('defaultTemplateId', null));
        $this->assertSame(SurveyMethodVersion::CODE_PRODUCTION_V1, $this->code($this->store($admin, $f->survey->template, 'Campanha COPSOQ')));

        $v11 = SurveyTemplate::query()->create(['title' => self::V11_TITLE, 'is_active' => true]);
        $f->company->surveyTemplates()->attach($v11->id);

        $this->actingAs($admin)->get(route('client.surveys.create'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('defaultTemplateId', $v11->id)
                ->where('templates.0.id', $v11->id)
                ->has('templates', 2));

        $this->assertSame(SurveyMethodVersion::CODE_TALENTS39_V1, $this->code($this->store($admin, $v11, 'Campanha V11')));
        $this->assertSame(SurveyMethodVersion::CODE_PRODUCTION_V1, $this->code($this->store($admin, $f->survey->template, 'Outra COPSOQ')));
        $this->assertTrue(Survey::query()->where('title', 'Campanha V11')->sole()->usesReviewFlow());
    }

    public function test_existing_campaigns_keep_their_method_even_when_edited(): void
    {
        $f = $this->createSurveyFixture();
        $v11 = SurveyTemplate::query()->create(['title' => self::V11_TITLE, 'is_active' => true]);
        $f->company->surveyTemplates()->attach($v11->id);
        // Campanha antiga já gravada no modelo anterior com o template V11 (método explícito): continua como está.
        $old = Survey::query()->create([
            'company_id' => $f->company->id,
            'survey_template_id' => $v11->id,
            'title' => 'Campanha antiga',
            'public_token' => (string) Str::uuid(),
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'status' => 'active',
            'method_version_id' => SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_PRODUCTION_V1),
        ]);
        $admin = User::factory()->companyAdmin($f->company->id)->create();

        $this->actingAs($admin)->put(route('client.surveys.update', $f->survey), [
            'title' => 'Campanha renomeada', 'status' => 'closed', 'min_group_size' => 6,
        ])->assertRedirect();
        $this->actingAs($admin)->put(route('client.surveys.update', $old), [
            'title' => 'Campanha antiga renomeada', 'status' => 'active', 'min_group_size' => 5,
        ])->assertRedirect();

        $this->assertSame(SurveyMethodVersion::CODE_PRODUCTION_V1, $this->code($f->survey));
        $this->assertSame(SurveyMethodVersion::CODE_PRODUCTION_V1, $this->code($old));
        $this->assertSame('Campanha antiga renomeada', $old->fresh()->title);

        // Nem por código: trocar o método de uma campanha gravada é recusado.
        $this->expectException(\LogicException::class);
        $old->fresh()->update(['method_version_id' => SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_TALENTS39_V1)]);
    }
}
