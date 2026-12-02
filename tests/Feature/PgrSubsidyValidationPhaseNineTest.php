<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\SyncUserPermissions;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\UserRole;
use App\Exceptions\PsychosocialDocumentException;
use App\Models\Department;
use App\Models\PsychosocialAccessLog;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentValidation;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialMeasure;
use App\Models\SurveyAnswer;
use App\Models\SurveyResponse;
use App\Models\SurveyResult;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\Psychosocial\PgrSubsidySnapshotBuilder;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\PsychosocialMeasureService;
use App\Services\SurveyResultCalculator;
use App\Support\Nr1InstrumentMatrix;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesSurveyFixtures;
use Tests\TestCase;

class PgrSubsidyValidationPhaseNineTest extends TestCase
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

    private function releaseSubsidy(object $campaign): PsychosocialDocumentVersion
    {
        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.pgr-subsidy.release', [$campaign->fx->company->id, $campaign->fx->survey->id]))
            ->assertRedirect(route('nr1.parecer', ['empresa' => $campaign->fx->company->id, 'campanha' => $campaign->fx->survey->id]))
            ->assertSessionHasNoErrors();

        return PsychosocialDocumentVersion::query()->latest('id')->firstOrFail();
    }

    private function grant(User $user, PermissionModule $module, PermissionAction $action): void
    {
        UserPermission::query()->create([
            'user_workspace_id' => $user->workspaces()->firstOrFail()->id,
            'module' => $module->value,
            'action' => $action->value,
        ]);
    }

    public function test_permission_action_all_excludes_validate_and_sync_rejects_it_outside_relatorios(): void
    {
        $this->assertNotContains(PermissionAction::Validate, PermissionAction::all());
        $this->assertContains(PermissionAction::Validate, PermissionAction::forCompanyMatrix());

        $campaign = $this->seedCascadeCampaign();
        $user = User::factory()->create([
            'company_id' => $campaign->fx->company->id,
            'role' => UserRole::CompanyUser,
        ]);
        $workspace = $user->workspaces()->firstOrFail();
        $sync = app(SyncUserPermissions::class);

        try {
            $sync->execute($workspace, $campaign->fx->company, [[
                'module' => PermissionModule::Pesquisas->value,
                'action' => PermissionAction::Validate->value,
            ]]);
            $this->fail('Validate fora de Relatórios deveria ser recusado.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permissions', $exception->errors());
        }

        $this->assertSame(0, UserPermission::query()->count());

        $sync->execute($workspace, $campaign->fx->company, [[
            'module' => PermissionModule::Relatorios->value,
            'action' => PermissionAction::Validate->value,
        ]]);
        $this->assertSame(1, UserPermission::query()->count());
    }

    public function test_hse_with_pending_audit_does_not_release_subsidy_or_create_document(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $campaign->fx->survey->instrumentVersion->update([
            'instrument_code' => Nr1InstrumentMatrix::CODE_HSE_IT,
            'polarity_audit_status' => Nr1InstrumentMatrix::AUDIT_PENDING,
        ]);

        $this->actingAs($campaign->admin)
            ->post(route('admin.companies.surveys.pgr-subsidy.release', [$campaign->fx->company->id, $campaign->fx->survey->id]))
            ->assertRedirect(route('nr1.parecer', ['empresa' => $campaign->fx->company->id, 'campanha' => $campaign->fx->survey->id]))
            ->assertSessionHas('error');

        $this->assertSame(0, PsychosocialDocument::query()->count());
        $this->assertSame(0, PsychosocialDocumentVersion::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_campaign_without_pending_audit_releases_pgr_subsidy(): void
    {
        $campaign = $this->seedCascadeCampaign();
        app(PsychosocialMeasureService::class)->createEngineSuggestion($campaign->fx->survey, [
            'factor_label' => 'Exigências elevadas',
            'measure_description' => 'Revisar volume e ritmo de trabalho.',
        ]);

        $version = $this->releaseSubsidy($campaign);

        $document = PsychosocialDocument::query()->sole();
        $this->assertSame(PsychosocialDocument::TYPE_PGR_SUBSIDY, $document->type);
        $this->assertSame($version->id, $document->current_version_id);
        $this->assertSame(PsychosocialDocumentVersion::KIND_RELEASED, $version->kind);
        $this->assertSame(PsychosocialDocumentVersion::SEAL_PENDING_VALIDATION, $version->seal);
        $this->assertNull($version->parent_version_id);
        $this->assertNull($version->validation_block);
        $this->assertSame(PsychosocialDocumentVersion::PDF_READY, $version->pdf_status);
        Storage::disk('local')->assertExists($version->pdf_path);

        $this->assertSame(['Setor A'], array_column($version->snapshot['sectors'], 'department_name'));
        $this->assertNull($version->snapshot['eligible']['participation_label']);
        $this->assertSame('Aguardando total elegível', $version->snapshot['eligible']['hint']);
        $this->assertNull($version->snapshot['registration']['eligible_source']);
        $this->assertSame(['A aprovar'], array_column($version->snapshot['measures'], 'status_label'));
        $this->assertSame(array_fill_keys(array_keys(PgrSubsidySnapshotBuilder::INVENTORY_FIELDS), null), $version->snapshot['inventory']);

        $html = app(PsychosocialDocumentService::class)->renderHtml(PsychosocialDocument::TYPE_PGR_SUBSIDY, $version->snapshot);
        $this->assertArrayHasKey('pgr', $version->snapshot);
        $this->assertNotEmpty($version->snapshot['pgr']['priorities'] ?? []);
        $this->assertStringContainsString('Prioridades para o inventário', $html);
        // Documentos novos: sem «Pendências do cadastro técnico» nem campos vazios do antigo cadastro.
        $this->assertStringNotContainsString('Pendências do cadastro técnico', $html);
        $this->assertStringNotContainsString('Origem dos elegíveis', $html);
        $this->assertStringNotContainsString('Responsável técnico', $html);
        $this->assertArrayNotHasKey('technical_responsible_name', $version->snapshot['registration']);
        // Versão já emitida (snapshot com os campos do cadastro técnico) continua imprimindo como antes.
        $old = $version->snapshot;
        $old['registration'] = array_fill_keys(['unit_name', 'process_name', 'legal_name_snapshot', 'cnpj_snapshot', 'eligible_source', 'exposure_groups', 'aep_summary', 'observation_summary', 'existing_controls', 'technical_responsible_name', 'technical_responsible_role', 'technical_responsible_registration', 'approving_organization_name'], null);
        $oldHtml = app(PsychosocialDocumentService::class)->renderHtml(PsychosocialDocument::TYPE_PGR_SUBSIDY, $old);
        $this->assertStringContainsString('Pendências do cadastro técnico', $oldHtml);
        $this->assertStringContainsString('Origem dos elegíveis', $oldHtml);
        $this->assertStringContainsString('Avaliar inclusão deste fator no inventário', $html);
        $this->assertStringContainsString('A aprovar', $html);
        $this->assertStringContainsString('Faixa do questionário. Não é classificação de risco ocupacional do PGR.', $html);
        $this->assertStringNotContainsString('n gravado =', $html);
        $this->assertStringNotContainsString('Decisão do responsável técnico ainda não registrada.', $html);
        $this->assertStringNotContainsString('HSE validado', $html);
        $this->assertStringNotContainsString('COPSOQ validado', $html);
        $this->assertSame(1, PsychosocialMeasure::query()->count());
    }

    /**
     * Fluxo sem validação: liberar versão → publicar. As rotas de validar (empresa e Talents) não existem mais, e nada
     * cria versão-filha `validated`.
     */
    public function test_validation_routes_are_gone_and_nothing_creates_a_validated_version(): void
    {
        foreach ([
            'client.surveys.psychosocial-documents.validate',
            'admin.companies.surveys.psychosocial-documents.validate-informed',
            'admin.companies.surveys.executive-brief.validate',
            'admin.companies.surveys.technical-report.validate',
        ] as $name) {
            $this->assertFalse(Route::has($name), "A rota {$name} deveria ter sido removida.");
        }

        $campaign = $this->seedCascadeCampaign();
        $this->releaseSubsidy($campaign);
        $survey = $campaign->fx->survey;

        $this->actingAs($campaign->client)
            ->post("/client/surveys/{$survey->id}/documentos/pgr_subsidy/validar", ['declaration_accepted' => '1'])
            ->assertNotFound();
        $this->actingAs($campaign->admin)
            ->post("/admin/companies/{$campaign->fx->company->id}/surveys/{$survey->id}/documentos/pgr_subsidy/validacao-informada", [
                'name' => 'Maria SST',
                'role' => 'Técnica de segurança',
                'date' => now()->toDateString(),
                'proof' => UploadedFile::fake()->create('comprovante.pdf', 40, 'application/pdf'),
            ])
            ->assertNotFound();
        $this->actingAs($campaign->admin)
            ->post("/admin/companies/{$campaign->fx->company->id}/surveys/{$survey->id}/relatorio-tecnico/validar", ['declaration_accepted' => '1'])
            ->assertNotFound();

        $this->assertSame(0, PsychosocialDocumentVersion::query()->where('kind', PsychosocialDocumentVersion::KIND_VALIDATED)->count());
        $this->assertSame(0, PsychosocialDocumentValidation::query()->count());
    }

    public function test_new_pdf_has_no_validation_block_nor_validation_seal(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $version = $this->releaseSubsidy($campaign);

        $html = app(PsychosocialDocumentService::class)->renderHtml(PsychosocialDocument::TYPE_PGR_SUBSIDY, $version->snapshot);

        $this->assertStringNotContainsString('Aguardando validação', $html);
        $this->assertStringNotContainsString('Versão validada', $html);
        $this->assertStringNotContainsString('<h2>Validação</h2>', $html);
        $this->assertNull($version->validation_block);
    }

    public function test_recalculating_does_not_change_hashes_or_files(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $released = $this->releaseSubsidy($campaign);

        $before = $released->fresh()->only(['snapshot_sha256', 'content_sha256', 'pdf_sha256', 'pdf_path']);
        $bytes = Storage::disk('local')->get($released->pdf_path);

        app(SurveyResultCalculator::class)->recalculate($campaign->fx->survey->fresh());

        $this->assertSame($before, $released->fresh()->only(['snapshot_sha256', 'content_sha256', 'pdf_sha256', 'pdf_path']));
        $this->assertSame($bytes, Storage::disk('local')->get($released->pdf_path));
    }

    public function test_no_evidence_dossier_is_created_nor_releasable(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $this->releaseSubsidy($campaign);

        $this->assertNotContains(PsychosocialDocument::TYPE_EVIDENCE_DOSSIER, PsychosocialDocumentService::supportedTypes());
        $this->assertNotContains(PsychosocialDocument::TYPE_EVIDENCE_DOSSIER, PsychosocialDocument::TYPES);

        try {
            app(PsychosocialDocumentService::class)->release($campaign->fx->survey, PsychosocialDocument::TYPE_EVIDENCE_DOSSIER);
            $this->fail('O dossiê não deveria mais ser liberado.');
        } catch (PsychosocialDocumentException) {
        }

        $this->assertSame([PsychosocialDocument::TYPE_PGR_SUBSIDY], PsychosocialDocument::query()->pluck('type')->all());
    }

    /**
     * Histórico: uma versão `validated` gravada antes da remoção continua a versão atual e baixa normalmente, com o
     * arquivo congelado (sem chamar o DomPDF).
     */
    public function test_historical_validated_version_still_downloads_without_calling_dompdf(): void
    {
        $campaign = $this->seedCascadeCampaign();
        $released = $this->releaseSubsidy($campaign);
        $validated = $this->historicalValidated($released);

        Pdf::shouldReceive('loadView', 'loadHTML', 'loadFile', 'setPaper')->never();

        $response = $this->actingAs($campaign->client)
            ->get(route('client.surveys.psychosocial-documents.download', [
                $campaign->fx->survey->id,
                PsychosocialDocument::TYPE_PGR_SUBSIDY,
            ]))
            ->assertOk();
        $this->assertSame(Storage::disk('local')->get($validated->pdf_path), $response->streamedContent());

        $log = PsychosocialAccessLog::query()->where('resource', 'document_download')->sole();
        $this->assertSame($validated->id, $log->document_version_id);
    }

    /** Versão-filha validada como ficou gravada antes da remoção da etapa (o banco mantém o histórico). */
    private function historicalValidated(PsychosocialDocumentVersion $released): PsychosocialDocumentVersion
    {
        $block = ['path' => 'in_system', 'validated_by' => ['id' => 1, 'name' => 'Responsável'], 'validated_at' => now()->toIso8601String()];
        $path = 'psychosocial-documents/historico/validada.pdf';
        Storage::disk('local')->put($path, '%PDF-historico');

        $validated = PsychosocialDocumentVersion::query()->create([
            'document_id' => $released->document_id,
            'version_number' => $released->version_number + 1,
            'public_identifier' => 'SUB-HIST-'.Str::upper(Str::random(6)),
            'kind' => PsychosocialDocumentVersion::KIND_VALIDATED,
            'parent_version_id' => $released->id,
            'method_version_id' => $released->method_version_id,
            'instrument_version_id' => $released->instrument_version_id,
            'snapshot_schema' => $released->snapshot_schema,
            'snapshot' => $released->snapshot,
            'snapshot_sha256' => $released->snapshot_sha256,
            'validation_block' => $block,
            'content_sha256' => hash('sha256', 'historico'),
            'seal' => PsychosocialDocumentVersion::SEAL_VALIDATED,
            'pdf_status' => PsychosocialDocumentVersion::PDF_READY,
            'pdf_path' => $path,
            'pdf_sha256' => hash('sha256', '%PDF-historico'),
        ]);
        PsychosocialDocument::query()->whereKey($released->document_id)->firstOrFail()->update(['current_version_id' => $validated->id]);

        return $validated;
    }
}
