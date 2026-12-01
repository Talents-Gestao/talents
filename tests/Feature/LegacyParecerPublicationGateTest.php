<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ActionPlan;
use App\Models\Department;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentVersion;
use App\Models\SurveyAnswer;
use App\Models\SurveyResponse;
use App\Models\SurveyResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

class LegacyParecerPublicationGateTest extends TestCase
{
    use CreatesSurveyFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * @return object{fx: object, admin: User}
     */
    private function seedLegacyCampaign(): object
    {
        $fx = $this->createSurveyFixture();

        $department = Department::query()->create(['company_id' => $fx->company->id, 'name' => 'Setor A']);
        for ($i = 0; $i < 12; $i++) {
            $response = SurveyResponse::query()->create([
                'survey_id' => $fx->survey->id,
                'session_token' => (string) Str::uuid(),
                'department_id' => $department->id,
                'age_range' => 'faixa-etaria-25-34',
                'tenure_range' => 'tempo-casa-1-3',
                'completed_at' => now(),
            ]);
            SurveyAnswer::query()->create([
                'survey_response_id' => $response->id,
                'survey_template_question_id' => $fx->question->id,
                'value' => 3,
            ]);
        }

        SurveyResult::query()->create([
            'survey_id' => $fx->survey->id,
            'survey_template_section_id' => null,
            'department_id' => null,
            'average_score' => '2.500',
            'risk_level' => 'yellow',
            'respondent_count' => 12,
            'meta' => null,
        ]);
        SurveyResult::query()->create([
            'survey_id' => $fx->survey->id,
            'survey_template_section_id' => $fx->section->id,
            'department_id' => null,
            'average_score' => '2.500',
            'risk_level' => 'yellow',
            'respondent_count' => 12,
            'meta' => ['section_title' => $fx->section->title],
        ]);

        return (object) [
            'fx' => $fx,
            'admin' => User::factory()->superAdmin()->create(['is_owner' => true]),
        ];
    }

    /** Fluxo: liberar versão → publicar (sem etapa de validação). */
    private function releaseTechnicalReport(object $campaign): PsychosocialDocumentVersion
    {
        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.technical-report.release', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return PsychosocialDocument::query()->where('type', PsychosocialDocument::TYPE_TECHNICAL_REPORT)->sole()->currentVersion;
    }

    /** Versão-filha validada gravada antes da remoção da etapa (histórico que fica no banco). */
    private function historicalValidated(PsychosocialDocumentVersion $released): PsychosocialDocumentVersion
    {
        $validated = PsychosocialDocumentVersion::query()->create([
            'document_id' => $released->document_id,
            'version_number' => $released->version_number + 1,
            'public_identifier' => 'RT-HIST-'.$released->id,
            'kind' => PsychosocialDocumentVersion::KIND_VALIDATED,
            'parent_version_id' => $released->id,
            'method_version_id' => $released->method_version_id,
            'instrument_version_id' => $released->instrument_version_id,
            'snapshot_schema' => $released->snapshot_schema,
            'snapshot' => $released->snapshot,
            'snapshot_sha256' => $released->snapshot_sha256,
            'validation_block' => ['path' => 'in_system', 'validated_by' => ['id' => 1, 'name' => 'Talents']],
            'content_sha256' => hash('sha256', 'historico'),
            'seal' => PsychosocialDocumentVersion::SEAL_VALIDATED,
            'pdf_status' => PsychosocialDocumentVersion::PDF_READY,
            'pdf_path' => $released->pdf_path,
            'pdf_sha256' => $released->pdf_sha256,
        ]);
        PsychosocialDocument::query()->whereKey($released->document_id)->firstOrFail()->update(['current_version_id' => $validated->id]);

        return $validated;
    }

    public function test_publishing_parecer_without_technical_report_is_rejected(): void
    {
        $campaign = $this->seedLegacyCampaign();

        $this->actingAs($campaign->admin)
            ->put(route('admin.companies.surveys.action-plan.update', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]), [
                'technical_opinion' => '<p>Parecer sem inventário publicado.</p>',
            ])
            ->assertSessionHasErrors('technical_opinion');

        $this->assertNull(
            ActionPlan::query()->where('survey_id', $campaign->fx->survey->id)->value('admin_published_at')
        );
    }

    public function test_publishing_parecer_with_technical_report_on_the_company_panel_succeeds(): void
    {
        $campaign = $this->seedLegacyCampaign();

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.technical-report.release', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]))
            ->assertRedirect();

        $version = PsychosocialDocument::query()->sole()->currentVersion;
        $this->assertSame(PsychosocialDocumentVersion::KIND_RELEASED, $version->kind);
        $this->assertSame(PsychosocialDocumentVersion::PDF_READY, $version->pdf_status);

        $this->actingAs($campaign->admin)
            ->put(route('admin.companies.surveys.action-plan.update', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]), [
                'technical_opinion' => '<p>Parecer com relatório publicado no painel.</p>',
            ])
            ->assertRedirect(route('nr1.parecer', [
                'empresa' => $campaign->fx->company->id,
                'campanha' => $campaign->fx->survey->id,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(
            ActionPlan::query()->where('survey_id', $campaign->fx->survey->id)->value('admin_published_at')
        );
        $this->assertNotNull($campaign->fx->survey->fresh()->published_at);
    }

    public function test_publishing_parecer_with_a_historical_validated_technical_report_still_succeeds(): void
    {
        $campaign = $this->seedLegacyCampaign();
        $this->historicalValidated($this->releaseTechnicalReport($campaign));

        $this->actingAs($campaign->admin)
            ->put(route('admin.companies.surveys.action-plan.update', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]), [
                'technical_opinion' => '<p>Parecer com versão validada antiga.</p>',
            ])
            ->assertRedirect(route('nr1.parecer', [
                'empresa' => $campaign->fx->company->id,
                'campanha' => $campaign->fx->survey->id,
            ]))
            ->assertSessionHasNoErrors();

        $plan = ActionPlan::query()->where('survey_id', $campaign->fx->survey->id)->firstOrFail();
        $this->assertNotNull($plan->admin_published_at);
        $this->assertNotNull($campaign->fx->survey->fresh()->published_at);
        $this->assertStringContainsString('Parecer com versão validada antiga.', (string) $plan->technical_opinion);
    }

    public function test_company_shell_sees_legacy_campaign_after_parecer_publication(): void
    {
        $campaign = $this->seedLegacyCampaign();
        $campaign->fx->survey->forceFill(['requires_publication' => true, 'published_at' => null])->save();
        $companyAdmin = User::factory()->companyAdmin($campaign->fx->company->id)->create();

        $this->actingAs($companyAdmin)->get(route('nr1.resultados'))->assertInertia(fn (Assert $p) => $p
            ->where('context.survey', null)
            ->where('context.awaitingPublication', true));

        $this->releaseTechnicalReport($campaign);
        $this->actingAs($campaign->admin)
            ->put(route('admin.companies.surveys.action-plan.update', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]), [
                'technical_opinion' => '<p>Parecer liberado para a empresa.</p>',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($companyAdmin)
            ->get(route('nr1.resultados', ['campanha' => $campaign->fx->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('context.survey.id', $campaign->fx->survey->id)
                ->where('context.awaitingPublication', false));
    }

    public function test_legacy_parecer_shell_exposes_technical_report_without_validation_nor_dossier(): void
    {
        $campaign = $this->seedLegacyCampaign();
        $this->releaseTechnicalReport($campaign);

        $legacy = (string) file_get_contents(resource_path('js/Components/Nr1Shell/LegacyDocumentsView.vue'));
        $this->assertStringNotContainsString('Liberar resumo executivo', $legacy);
        // Botão «Cadastro técnico» saiu do painel: o cadastro abre pela prévia do inventário (fluxo de publicação).
        $this->assertStringNotContainsString('Cadastro técnico</Nr1Button>', $legacy);
        $this->assertStringNotContainsString('registration.edit', $legacy);
        $this->assertStringNotContainsString('openTechnicalReportModal', $legacy);
        $this->assertStringNotContainsString('openPgrSubsidyModal', $legacy);
        $this->assertStringNotContainsString('openExportPdfModal', $legacy);
        $this->assertStringNotContainsString('openExecutiveBriefModal', $legacy);

        $modal = (string) file_get_contents(resource_path('js/Components/Nr1Legacy/Nr1DocumentPreviewModal.vue'));
        foreach (['validateUrl', 'canValidate', 'Validar', 'pendente de validação', 'Validado'] as $gone) {
            $this->assertStringNotContainsString($gone, $modal, "O modal do inventário ainda tem «{$gone}».");
        }

        $this->actingAs($campaign->admin)
            ->get(route('nr1.parecer', [
                'empresa' => $campaign->fx->company->id,
                'campanha' => $campaign->fx->survey->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.legacy.documents.laudo.executiveBrief', null)
                ->where('section.legacy.documents.laudo.technicalReport.ready', true)
                ->missing('section.legacy.documents.laudo.technicalReport.validated')
                ->missing('section.legacy.documents.laudo.technicalReport.validatable')
                ->missing('section.legacy.documents.laudo.technicalReport.seal')
                ->missing('section.legacy.documents.laudo.technicalReport.urls.validate')
                ->missing('section.legacy.documents.laudo.psychosocialDocuments')
                ->has('section.legacy.documents.laudo.pgrSubsidy.urls.release')
            );
    }

    public function test_updating_published_files_replaces_only_documents_already_on_the_company_panel(): void
    {
        $campaign = $this->seedLegacyCampaign();

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.documents.replace-published', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, PsychosocialDocumentVersion::query()->count());

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.technical-report.release', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]))
            ->assertRedirect();

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.documents.replace-published', [
                $campaign->fx->company->id,
                $campaign->fx->survey->id,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $versions = PsychosocialDocumentVersion::query()->orderBy('id')->get();
        $this->assertCount(2, $versions);
        $this->assertSame(PsychosocialDocument::TYPE_TECHNICAL_REPORT, $versions->first()->document->type);
        $this->assertSame(2, (int) $versions->last()->version_number);
        $this->assertSame(
            $versions->last()->id,
            PsychosocialDocument::query()->sole()->current_version_id
        );
    }
}
