<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SurveyCampaignRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

/**
 * O cadastro técnico da campanha saiu de todo o fluxo: sem tela, sem rotas e sem links. A tabela e os dados ficam no
 * banco (sem migration destrutiva); os documentos novos tiram razão social e CNPJ do cadastro da empresa.
 */
class Nr1TechnicalRegistrationRemovedTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;

    public function test_routes_screen_and_controller_no_longer_exist(): void
    {
        $this->assertFalse(Route::has('admin.companies.surveys.registration.edit'));
        $this->assertFalse(Route::has('admin.companies.surveys.registration.update'));
        $this->assertFileDoesNotExist(resource_path('js/Pages/Admin/CampaignRegistration/Edit.vue'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Admin/SurveyCampaignRegistrationAdminController.php'));
        $this->assertFileDoesNotExist(app_path('Http/Requests/Admin/UpdateSurveyCampaignRegistrationRequest.php'));

        $fx = $this->createSurveyFixture();
        $admin = User::factory()->superAdmin()->create(['is_owner' => true]);
        $this->actingAs($admin)->get("/admin/companies/{$fx->company->id}/surveys/{$fx->survey->id}/cadastro-tecnico")->assertNotFound();
    }

    public function test_no_link_or_text_sends_the_user_to_the_technical_registration(): void
    {
        $files = [
            'js/Components/Nr1Legacy/Nr1DocumentPreviewModal.vue',
            'js/Components/Nr1Legacy/LaudoBody.vue',
            'js/Components/Nr1Shell/PublicationChecklist.vue',
            'js/Components/Nr1Shell/LegacyCampaignView.vue',
            'js/Components/Nr1Shell/ParecerView.vue',
            'js/Pages/Admin/Surveys/Campaign.vue',
        ];
        foreach ($files as $file) {
            $source = (string) file_get_contents(resource_path($file));
            $this->assertStringNotContainsString('Cadastro técnico', $source, $file);
            $this->assertStringNotContainsString('cadastro técnico', $source, $file);
            $this->assertStringNotContainsString('registration.edit', $source, $file);
        }
    }

    public function test_table_and_rows_stay_in_the_database(): void
    {
        $fx = $this->createSurveyFixture();
        SurveyCampaignRegistration::query()->create([
            'survey_id' => $fx->survey->id,
            'company_id' => $fx->company->id,
            'technical_responsible_name' => 'Carla Souza',
        ]);

        $this->assertDatabaseHas('survey_campaign_registrations', ['survey_id' => $fx->survey->id, 'technical_responsible_name' => 'Carla Souza']);
    }
}
