<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\SyncAdminUserPermissions;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Models\Company;
use App\Models\Survey;
use App\Models\SurveyInstrumentVersion;
use App\Models\SurveyMethodVersion;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\Nr1\Nr1QuestionnairePdf;
use App\Support\Nr1InstrumentMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/**
 * «Baixar questionário»: PDF com as 39 afirmações do instrumento V11 (versão congelada), por campanha (Admin Talents e
 * Administrador da empresa da própria empresa) e pelo template (Admin Talents).
 */
class Nr1QuestionnaireDownloadTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    public function test_the_questionnaire_has_the_39_statements_in_order_grouped_by_dimension(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $service = app(Nr1QuestionnairePdf::class);
        $version = $service->versionForSurvey($campaign->survey);

        $this->assertNotNull($version);
        $this->assertSame(Nr1InstrumentMatrix::CODE_TALENTS39, $version->instrument_code);

        $matrix = collect($version->item_matrix)->sortBy('item_number')->values();
        $this->assertCount(39, $matrix);

        $data = $service->viewData($version);
        $this->assertSame(39, $data['total']);
        $this->assertCount(7, $data['dimensions']);
        $this->assertSame(range(1, 39), collect($data['dimensions'])->flatMap(fn ($d) => array_column($d['items'], 'number'))->all());

        $html = view('psychosocial.questionnaire', $data)->render();
        $this->assertStringContainsString(Nr1QuestionnairePdf::TITLE, $html);
        $this->assertStringContainsString('Versão do instrumento: '.$version->version_label, $html);
        foreach (['Nunca', 'Raramente', 'Às vezes', 'Frequentemente', 'Sempre'] as $label) {
            $this->assertStringContainsString(e($label), $html);
        }

        // Dimensão e afirmação na ordem do instrumento, cada afirmação com o seu número.
        $expected = [];
        $lastDimension = null;
        foreach ($matrix as $item) {
            if ($item['section_title'] !== $lastDimension) {
                $expected[] = e($item['section_title']);
                $lastDimension = $item['section_title'];
            }
            $expected[] = '<td class="num">'.$item['item_number'].'</td>';
            $expected[] = e($item['body']);
        }
        $this->assertSeeInOrderHtml($expected, $html);

        // Só o instrumento: nenhuma URL, campanha, empresa ou resposta.
        $this->assertStringNotContainsString('http', str_replace('data:image', '', $html));
        $this->assertStringNotContainsString($campaign->survey->title, $html);
        $this->assertStringNotContainsString($campaign->company->name, $html);
    }

    public function test_the_campaign_uses_its_frozen_instrument_version(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $frozen = SurveyInstrumentVersion::query()->findOrFail($campaign->survey->instrument_version_id);

        // Uma versão mais nova do mesmo template não muda o questionário da campanha que já tem a sua.
        $newer = $frozen->replicate();
        $newer->version_label = 'v11-2';
        $newer->save();

        $service = app(Nr1QuestionnairePdf::class);
        $this->assertSame($frozen->id, $service->versionForSurvey($campaign->survey->fresh())->id);
        $this->assertSame($newer->id, $service->versionForTemplate($campaign->template)->id);
    }

    public function test_talents_admin_downloads_by_campaign_and_by_template(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $admin = User::factory()->talentsOwner()->create();

        $response = $this->actingAs($admin)
            ->get(route('admin.companies.surveys.campaign.questionnaire', [$campaign->company->id, $campaign->survey->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('attachment; filename="questionario-nr1-39-itens-', (string) $response->headers->get('Content-Disposition'));

        $this->actingAs($admin)
            ->get(route('admin.survey-templates.questionnaire', $campaign->template->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Campanha de outra empresa na URL: 404.
        $other = $this->otherCompany();
        $this->actingAs($admin)
            ->get(route('admin.companies.surveys.campaign.questionnaire', [$other->id, $campaign->survey->id]))
            ->assertNotFound();
    }

    public function test_company_admin_downloads_only_from_their_own_company(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $admin = User::factory()->companyAdmin($campaign->company->id)->create();

        $this->actingAs($admin)
            ->get(route('client.surveys.questionnaire', $campaign->survey))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Campanha V11 de outra empresa: não baixa.
        $other = $this->otherCompany();
        $otherSurvey = $this->v11SurveyFor($other, $campaign->template->id);
        $this->actingAs($admin)
            ->get(route('client.surveys.questionnaire', $otherSurvey))
            ->assertNotFound();
    }

    public function test_profiles_without_access_get_403(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $companyAdmin = User::factory()->companyAdmin($campaign->company->id)->create();
        $companyUser = User::factory()->companyUser($campaign->company->id)->create();

        // Usuário da empresa (não é o Administrador): 403 no portal.
        $this->actingAs($companyUser)
            ->get(route('client.surveys.questionnaire', $campaign->survey))
            ->assertForbidden();

        // Perfis da empresa não entram nas rotas do admin.
        foreach ([$companyAdmin, $companyUser] as $user) {
            $this->actingAs($user)
                ->get(route('admin.companies.surveys.campaign.questionnaire', [$campaign->company->id, $campaign->survey->id]))
                ->assertForbidden();
            $this->actingAs($user)
                ->get(route('admin.survey-templates.questionnaire', $campaign->template->id))
                ->assertForbidden();
        }

        // Sem login: vai para o login.
        auth()->logout();
        $this->get(route('client.surveys.questionnaire', $campaign->survey))->assertRedirect(route('login'));
    }

    public function test_talents_user_downloads_only_with_companies_view(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $campaignUrl = route('admin.companies.surveys.campaign.questionnaire', [$campaign->company->id, $campaign->survey->id]);
        $templateUrl = route('admin.survey-templates.questionnaire', $campaign->template->id);

        // Usuário Talents sem Clientes · Empresas: 403 nas duas rotas, mesmo com outros módulos.
        $without = User::factory()->superAdmin()->create();
        app(SyncAdminUserPermissions::class)->execute($without->talentsWorkspace(), [
            ['module' => AdminPermissionModule::FinanceiroVendas->value, 'action' => PermissionAction::View->value],
            ['module' => AdminPermissionModule::SurveyTemplates->value, 'action' => PermissionAction::View->value],
        ]);
        $this->actingAs($without->fresh())->get($campaignUrl)->assertForbidden();
        $this->actingAs($without->fresh())->get($templateUrl)->assertForbidden();

        // Com Clientes · Empresas (ver): baixa as duas.
        $with = User::factory()->superAdmin()->create();
        app(SyncAdminUserPermissions::class)->execute($with->talentsWorkspace(), [
            ['module' => AdminPermissionModule::Companies->value, 'action' => PermissionAction::View->value],
        ]);
        $this->assertSame('application/pdf', $this->actingAs($with->fresh())->get($campaignUrl)->assertOk()->headers->get('Content-Type'));
        $this->assertSame('application/pdf', $this->actingAs($with->fresh())->get($templateUrl)->assertOk()->headers->get('Content-Type'));
    }

    public function test_campaign_of_the_previous_model_has_no_questionnaire(): void
    {
        $campaign = $this->v11Campaign(withResponses: false);
        $legacy = Survey::query()->create([
            'company_id' => $campaign->company->id,
            'survey_template_id' => $campaign->template->id,
            'title' => 'Campanha modelo anterior',
            'public_token' => (string) Str::uuid(),
            'status' => 'active',
            'method_version_id' => SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_PRODUCTION_V1),
        ]);

        $this->actingAs(User::factory()->talentsOwner()->create())
            ->get(route('admin.companies.surveys.campaign.questionnaire', [$campaign->company->id, $legacy->id]))
            ->assertNotFound();
        $this->actingAs(User::factory()->companyAdmin($campaign->company->id)->create())
            ->get(route('client.surveys.questionnaire', $legacy))
            ->assertNotFound();
    }

    public function test_the_buttons_get_the_download_url(): void
    {
        $this->withoutVite();
        $campaign = $this->v11Campaign(withResponses: false);
        $admin = User::factory()->talentsOwner()->create();
        $companyAdmin = User::factory()->companyAdmin($campaign->company->id)->create();
        $companyUser = User::factory()->companyUser($campaign->company->id)->create();
        UserPermission::query()->create([
            'user_workspace_id' => $companyUser->workspaces()->firstOrFail()->id,
            'module' => PermissionModule::Pesquisas->value,
            'action' => PermissionAction::View->value,
        ]);
        $campaignUrl = route('admin.companies.surveys.campaign.questionnaire', [$campaign->company->id, $campaign->survey->id]);

        $this->actingAs($admin)
            ->get(route('admin.companies.surveys.campaign.show', [$campaign->company->id, $campaign->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('questionnaireUrl', $campaignUrl));

        $this->actingAs($admin)
            ->get(route('admin.companies.show', $campaign->company->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('templates', fn ($templates) => collect($templates)
                ->firstWhere('id', $campaign->template->id)['questionnaire_url'] === route('admin.survey-templates.questionnaire', $campaign->template->id)));

        $this->actingAs($companyAdmin)
            ->get(route('client.surveys.show', $campaign->survey))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('questionnaireUrl', route('client.surveys.questionnaire', $campaign->survey)));

        $this->actingAs($companyUser)
            ->get(route('client.surveys.show', $campaign->survey))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('questionnaireUrl', null));
    }

    /**
     * @param  list<string>  $needles
     */
    private function assertSeeInOrderHtml(array $needles, string $html): void
    {
        $offset = 0;
        foreach ($needles as $needle) {
            $position = strpos($html, $needle, $offset);
            $this->assertNotFalse($position, "Fora de ordem ou ausente: {$needle}");
            $offset = $position + strlen($needle);
        }
    }

    private function otherCompany(): Company
    {
        $company = Company::query()->create([
            'name' => 'Outra Empresa',
            'cnpj' => '33.333.333/0001-33',
            'is_active' => true,
            'complaints_public_token' => (string) Str::uuid(),
        ]);
        $this->subscribeCompanyToNr1($company);

        return $company;
    }

    private function v11SurveyFor(Company $company, int $templateId): Survey
    {
        $company->surveyTemplates()->syncWithoutDetaching([$templateId]);

        return Survey::query()->create([
            'company_id' => $company->id,
            'survey_template_id' => $templateId,
            'title' => 'Campanha V11 da outra empresa',
            'public_token' => (string) Str::uuid(),
            'status' => 'active',
            'method_version_id' => SurveyMethodVersion::idForCode(SurveyMethodVersion::CODE_TALENTS39_V1),
        ]);
    }
}
