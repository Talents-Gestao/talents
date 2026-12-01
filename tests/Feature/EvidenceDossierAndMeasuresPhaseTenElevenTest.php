<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActionPlanItem;
use App\Models\Department;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialMeasure;
use App\Models\SurveyAnswer;
use App\Models\SurveyResponse;
use App\Models\SurveyResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

class EvidenceDossierAndMeasuresPhaseTenElevenTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * @return object{fx: object, admin: User, client: User}
     */
    private function seedCascadeCampaign(): object
    {
        $fx = $this->createSurveyFixture();

        foreach (['A' => 19, 'B' => 6, 'C' => 4] as $name => $size) {
            $department = Department::query()->create(['company_id' => $fx->company->id, 'name' => "Setor {$name}"]);
            for ($i = 0; $i < $size; $i++) {
                $response = SurveyResponse::query()->create([
                    'survey_id' => $fx->survey->id,
                    'session_token' => (string) Str::uuid(),
                    'department_id' => $department->id,
                    'completed_at' => now(),
                ]);
                SurveyAnswer::query()->create([
                    'survey_response_id' => $response->id,
                    'survey_template_question_id' => $fx->question->id,
                    'value' => 3,
                ]);
            }
            $this->storeResult($fx, null, $department->id, '2.500', $size);
            $this->storeResult($fx, $fx->section->id, $department->id, '2.500', $size);
        }

        $this->storeResult($fx, null, null, '2.414', 29);
        $this->storeResult($fx, $fx->section->id, null, '2.414', 29);

        return (object) [
            'fx' => $fx,
            'admin' => User::factory()->superAdmin()->create(['is_owner' => true]),
            'client' => User::factory()->companyAdmin($fx->company->id)->create(),
        ];
    }

    private function storeResult(object $fx, ?int $sectionId, ?int $departmentId, string $score, int $n): void
    {
        SurveyResult::query()->create([
            'survey_id' => $fx->survey->id,
            'survey_template_section_id' => $sectionId,
            'department_id' => $departmentId,
            'average_score' => $score,
            'risk_level' => 'yellow',
            'respondent_count' => $n,
            'meta' => ['section_title' => $sectionId ? $fx->section->title : null],
        ]);
    }

    /**
     * Dossiê de evidências removido do produto: sem rotas de liberar, de anexo nem de download do tipo, e nada cria o
     * documento. Dossiês já emitidos ficam no banco como histórico.
     */
    public function test_evidence_dossier_routes_are_gone_and_nothing_creates_the_document(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $company = $campaign->fx->company->id;
        $survey = $campaign->fx->survey->id;

        $this->assertFalse(Route::has('admin.companies.surveys.evidence-dossier.release'));
        $this->assertFalse(Route::has('admin.companies.surveys.evidence-dossier.attachments.download'));

        $this->actingAs($campaign->admin)
            ->post("/admin/companies/{$company}/surveys/{$survey}/dossie/liberar", [
                'attachments' => [['kind' => 'aep', 'file' => UploadedFile::fake()->create('aep.pdf', 30, 'application/pdf')]],
            ])
            ->assertNotFound();
        $this->actingAs($campaign->admin)->get("/admin/companies/{$company}/surveys/{$survey}/dossie/anexos/1")->assertNotFound();
        $this->actingAs($campaign->admin)->get("/admin/companies/{$company}/surveys/{$survey}/documentos/evidence_dossier/previa")->assertNotFound();
        $this->actingAs($campaign->admin)->get("/admin/companies/{$company}/surveys/{$survey}/documentos/evidence_dossier/download")->assertNotFound();
        $this->actingAs($campaign->client)->get("/client/surveys/{$survey}/documentos/evidence_dossier/download")->assertNotFound();

        $this->assertSame(0, PsychosocialDocument::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_manual_measure_starts_to_approve_and_implemented_records_the_user(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $planItems = ActionPlanItem::query()->count();

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.measures.store', [$campaign->fx->company->id, $campaign->fx->survey->id]), [
                'factor_label' => 'Demandas do trabalho',
                'measure_description' => 'Revisar a distribuição das tarefas do setor.',
                'evidence_basis' => PsychosocialMeasure::BASIS_QUESTIONNAIRE_INDICATION,
                'responsible_text' => 'Coordenação',
            ])
            ->assertSessionHas('success');

        $measure = PsychosocialMeasure::query()->sole();
        $this->assertSame(PsychosocialMeasure::STATUS_TO_APPROVE, $measure->status);
        $this->assertSame(PsychosocialMeasure::ORIGIN_MANUAL, $measure->origin);
        $this->assertNull($measure->implemented_by);
        $this->assertSame($planItems, ActionPlanItem::query()->count());

        $this->actingAs($campaign->admin)
            ->patch(route('admin.companies.surveys.measures.status', [$campaign->fx->company->id, $campaign->fx->survey->id, $measure->id]), [
                'status' => PsychosocialMeasure::STATUS_IMPLEMENTED,
            ])
            ->assertSessionHas('success');

        $measure->refresh();
        $this->assertSame(PsychosocialMeasure::STATUS_IMPLEMENTED, $measure->status);
        $this->assertSame($campaign->admin->id, $measure->implemented_by);
        $this->assertNotNull($measure->implemented_at);
        $this->assertSame($planItems, ActionPlanItem::query()->count());
    }
}
