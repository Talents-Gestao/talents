<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Exceptions\PsychosocialDocumentException;
use App\Models\Nr1Opportunity;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialMeasure;
use App\Models\PsychosocialReviewAcknowledgement;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\SurveyCampaignRegistration;
use App\Models\User;
use App\Models\UserPermission;
use App\Services\Psychosocial\DocumentPublicationChecklist;
use App\Services\Psychosocial\PsychosocialDocumentService;
use App\Services\Psychosocial\ReviewRoundService;
use App\Services\PsychosocialMeasureService;
use App\Support\CanonicalJson;
use App\Support\SurveyPublicationGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Support\CreatesSurveyFixtures;
use Tests\Support\CreatesV11Campaign;
use Tests\TestCase;

/**
 * Etapa 7: fluxo de documentos (Caderno §12 e §13). Dois documentos finais, revisados e publicados juntos:
 * Em edição → Publicado (a revisão externa da PASSEG foi removida em 04/12/2026).
 * Cobre T02, T18, T19, T20, ciência da empresa, integração ao PGR e autorização por perfil.
 */
class Nr1V11DocumentsFlowTest extends TestCase
{
    use CreatesSurveyFixtures;
    use CreatesV11Campaign;
    use RefreshDatabase;

    private ReviewRoundService $rounds;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PsychosocialDocumentService::DISK);
        $this->rounds = app(ReviewRoundService::class);
    }

    /**
     * Dados que os documentos exigem: razão social e CNPJ no cadastro da EMPRESA (o cadastro técnico saiu do fluxo) e o
     * total de elegíveis da campanha («Elegíveis cadastrados», modelo atual). As chaves *_snapshot dos overrides vão
     * para a empresa.
     */
    private function registration(Survey $survey, array $overrides = []): SurveyCampaignRegistration
    {
        $data = array_merge([
            'legal_name_snapshot' => 'Empresa V11 Ltda',
            'cnpj_snapshot' => '11.222.333/0001-81',
            'eligible_count' => 48,
            'eligible_source' => 'Cadastro de RH de outubro de 2026',
        ], $overrides);
        $this->companyIdentity($survey, $data['legal_name_snapshot'], $data['cnpj_snapshot']);

        return SurveyCampaignRegistration::query()->updateOrCreate(['survey_id' => $survey->id], [
            'company_id' => $survey->company_id,
            'eligible_count' => $data['eligible_count'],
            'eligible_source' => $data['eligible_source'],
        ]);
    }

    private function companyIdentity(Survey $survey, ?string $legalName, ?string $cnpj): void
    {
        DB::table('companies')->where('id', $survey->company_id)->update(['legal_name' => $legalName, 'cnpj' => $cnpj]);
        $survey->unsetRelation('company');
    }

    /**
     * Campanha V11 que exige publicação, com cadastro técnico completo e uma medida no plano. O revisor é uma conta antiga
     * de revisor externo (fluxo removido), que não alcança nada.
     *
     * @return object{company: mixed, survey: Survey, talents: User, reviewer: User, admin: User, measure: ?PsychosocialMeasure}
     */
    private function flow(bool $withRegistration = true, bool $withMeasure = true): object
    {
        $campaign = $this->v11Campaign();
        $campaign->survey->forceFill(['requires_publication' => true, 'published_at' => null])->save();
        $survey = $campaign->survey->fresh();

        $talents = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => true, 'name' => 'Talents Owner']);
        $reviewer = User::factory()->externalReviewer()->create(['name' => 'Revisor antigo']);
        $admin = User::factory()->companyAdmin($campaign->company->id)->create(['name' => 'Ana Admin']);

        if ($withRegistration) {
            $this->registration($survey);
        } else {
            $this->companyIdentity($survey, null, null);
        }

        $measure = $withMeasure
            ? app(PsychosocialMeasureService::class)->createManual($survey, [
                'factor_label' => 'Demandas e Sobrecarga',
                'evidence_basis' => PsychosocialMeasure::BASIS_QUESTIONNAIRE_INDICATION,
                'measure_description' => 'Revisar a distribuição das tarefas do setor.',
                'responsible_text' => 'Gestão de operações',
                'suggested_due_date' => now()->addDays(30)->toDateString(),
            ], $talents)
            : null;

        return (object) (compact('campaign', 'survey', 'talents', 'reviewer', 'admin', 'measure') + ['company' => $campaign->company]);
    }

    /** Rodada em edição com os dois documentos gerados. */
    private function draft(object $flow): PsychosocialReviewRound
    {
        $round = $this->rounds->start($flow->survey, $flow->talents);

        return $this->rounds->regenerate($round, $flow->talents);
    }

    private function published(object $flow): PsychosocialReviewRound
    {
        return $this->rounds->publish($this->draft($flow), $flow->talents);
    }

    public function test_full_cycle_start_generate_new_version_and_publish_without_external_review(): void
    {
        $flow = $this->flow();

        // Iniciar revisão e gerar os dois documentos (snapshot congelado + PDF com hash).
        $round = $this->rounds->start($flow->survey, $flow->talents);
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $round->status);
        $this->assertSame('Em edição', $round->statusLabel());

        $round = $this->rounds->regenerate($round, $flow->talents);
        $executive = $round->executiveVersion;
        $technical = $round->technicalVersion;
        $this->assertSame(PsychosocialDocument::TYPE_EXECUTIVE_BRIEF, $executive->document->type);
        $this->assertSame(PsychosocialDocument::TYPE_TECHNICAL_REPORT, $technical->document->type);
        foreach ([$executive, $technical] as $version) {
            $this->assertSame(PsychosocialDocumentVersion::PDF_READY, $version->pdf_status);
            $this->assertSame($version->snapshot_sha256, CanonicalJson::sha256($version->snapshot), 'Snapshot congelado com hash.');
            $bytes = Storage::disk(PsychosocialDocumentService::DISK)->get($version->pdf_path);
            $this->assertSame($version->pdf_sha256, hash('sha256', $bytes), 'PDF gravado confere com o hash.');
        }

        // Nova versão: as anteriores ficam preservadas.
        $round = $this->rounds->regenerate($round, $flow->talents);
        $this->assertSame(2, $round->technicalVersion->version_number);
        $this->assertSame(2, PsychosocialDocumentVersion::query()->where('document_id', $technical->document_id)->count());
        $this->assertSame($technical->content_sha256, $technical->fresh()->content_sha256, 'A versão 1 não muda.');

        // Publicar define o "Publicado" do gate, com data, responsável e protocolo.
        $this->assertNull($flow->survey->fresh()->published_at);
        $round = $this->rounds->publish($round, $flow->talents);
        $this->assertSame('Publicado', $round->statusLabel());
        $this->assertSame($flow->talents->id, (int) $round->published_by);
        $this->assertMatchesRegularExpression('/^NR1-\d+-R01-\d{8}-[A-Z0-9]{6}$/', (string) $round->protocol);
        $survey = $flow->survey->fresh();
        $this->assertNotNull($survey->published_at);
        $this->assertSame($flow->talents->id, (int) $survey->published_by);

        // Histórico com autor, data e justificativa, na ordem.
        $history = $this->rounds->history($round);
        $this->assertSame(
            ['created', 'regenerated', 'regenerated', 'published'],
            array_column($history, 'action'),
        );
        $published = collect($history)->firstWhere('action', 'published');
        $this->assertSame('Talents Owner', $published['author']);
        $this->assertNotSame('', $published['at']);
        $this->assertNull($round->sent_at);
        $this->assertNull($round->approved_at);
    }

    public function test_t02_company_sees_nothing_before_published_and_only_the_published_round_after(): void
    {
        $flow = $this->flow();
        $round = $this->draft($flow);
        $executiveV1 = $round->executiveVersion;

        // Antes de "Publicado": 404 em tudo que é da empresa, inclusive os downloads dos documentos.
        foreach ([
            route('client.surveys.documents.index', $flow->survey),
            route('client.surveys.psychosocial-documents.download', [$flow->survey, 'executive_brief']),
            route('client.surveys.psychosocial-documents.download', [$flow->survey, 'technical_report']),
            route('client.surveys.executive-brief.download', $flow->survey),
        ] as $url) {
            $this->actingAs($flow->admin)->get($url)->assertNotFound();
        }

        $round = $this->rounds->publish($round, $flow->talents);

        $this->actingAs($flow->admin)->get(route('client.surveys.documents.index', $flow->survey))
            ->assertRedirect(route('nr1.parecer', ['campanha' => $flow->survey->id]));
        $this->actingAs($flow->admin)->get(route('nr1.parecer', ['campanha' => $flow->survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.documents.mode', 'company')
                ->where('section.documents.round.status_label', 'Publicado')
                ->where('section.documents.round.protocol', $round->protocol)
                ->has('section.documents.round.versions', 2));
        $this->actingAs($flow->admin)->get(route('client.surveys.psychosocial-documents.download', [$flow->survey, 'technical_report']))->assertOk();
        $this->actingAs($flow->admin)->get(route('client.surveys.executive-brief.download', $flow->survey))->assertOk();

        // Nova revisão em andamento: a empresa continua com a publicada; o rascunho não vaza.
        $second = $this->rounds->start($flow->survey->fresh(), $flow->talents);
        $second = $this->rounds->regenerate($second, $flow->talents);
        $this->assertNotSame($round->executive_version_id, $second->executive_version_id);

        $response = $this->actingAs($flow->admin)->get(route('client.surveys.executive-brief.download', $flow->survey))->assertOk();
        $this->assertStringContainsString($executiveV1->public_identifier, (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString($second->executiveVersion->public_identifier, (string) $response->headers->get('Content-Disposition'));
    }

    public function test_t19_publication_is_blocked_by_empty_or_fictitious_fields_and_names_the_pending_items(): void
    {
        $flow = $this->flow(withRegistration: false);
        $round = $this->rounds->start($flow->survey, $flow->talents);
        $round = $this->rounds->regenerate($round, $flow->talents);

        $labels = array_column($this->rounds->pending($round), 'label');
        foreach (['CNPJ', 'Razão social', 'Total de elegíveis'] as $expected) {
            $this->assertContains($expected, $labels, "Pendência «{$expected}» não indicada.");
        }
        // O cadastro técnico saiu do fluxo: nenhum item dele bloqueia mais a publicação.
        foreach (['Estabelecimento', 'Fonte do número de elegíveis', 'Responsável técnico (nome)', 'Responsável técnico (função)', 'Responsável técnico (registro profissional)'] as $gone) {
            $this->assertNotContains($gone, $labels, "Pendência «{$gone}» do cadastro técnico não deveria aparecer.");
        }

        try {
            $this->rounds->publish($round, $flow->talents);
            $this->fail('Publicar com pendências deveria ser recusado.');
        } catch (PsychosocialDocumentException $exception) {
            $this->assertStringContainsString('CNPJ', $exception->getMessage());
            $this->assertStringContainsString('Cadastro da empresa', $exception->getMessage());
            $this->assertStringNotContainsString('Cadastro técnico', $exception->getMessage());
        }
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $round->fresh()->status, 'Nada é publicado com pendência.');

        // Fictício e inválido também bloqueiam: marcador de lugar, CNPJ com dígito errado, elegíveis menor que respostas.
        $this->registration($flow->survey, [
            'legal_name_snapshot' => 'A confirmar',
            'cnpj_snapshot' => '11.111.111/0001-11',
            'eligible_count' => 30,
        ]);
        $round = $this->rounds->regenerate($round, $flow->talents);
        $problems = collect($this->rounds->pending($round))->pluck('problem', 'label');
        $this->assertSame('inválido', $problems['CNPJ']);
        $this->assertSame('fictício ou marcador de lugar', $problems['Razão social']);
        $this->assertSame('menor que o número de respostas', $problems['Total de elegíveis']);

        // A checagem olha o SNAPSHOT congelado: corrigir o cadastro não basta, é preciso gerar nova versão.
        $this->registration($flow->survey);
        $this->assertNotEmpty($this->rounds->pending($round->fresh()), 'Cadastro corrigido, mas o documento congelado ainda tem o erro.');

        $round = $this->rounds->regenerate($round->fresh(), $flow->talents);
        $this->assertSame([], $this->rounds->pending($round));
        $this->assertSame(PsychosocialReviewRound::STATUS_PUBLISHED, $this->rounds->publish($round, $flow->talents)->status);
    }

    public function test_t19_publish_checks_the_frozen_snapshots_again(): void
    {
        $flow = $this->flow(withRegistration: false);
        $round = $this->rounds->start($flow->survey, $flow->talents);
        $round = $this->rounds->regenerate($round, $flow->talents);

        // Rodada parada em «Aprovado» na antiga revisão externa, com versões que têm campos vazios: a publicação ainda recusa.
        DB::table('psychosocial_review_rounds')->where('id', $round->id)->update(['status' => PsychosocialReviewRound::STATUS_APPROVED]);

        try {
            $this->rounds->publish($round->fresh(), $flow->talents);
            $this->fail('Publicar com campos vazios deveria ser recusado.');
        } catch (PsychosocialDocumentException $exception) {
            $this->assertStringContainsString('Não é possível publicar', $exception->getMessage());
            $this->assertStringContainsString('CNPJ', $exception->getMessage());
        }
        $this->assertSame(PsychosocialReviewRound::STATUS_APPROVED, $round->fresh()->status);
        $this->assertNull($flow->survey->fresh()->published_at);
    }

    public function test_snapshot_hash_survives_the_json_round_trip_even_with_whole_decimals(): void
    {
        $snapshot = ['bar_percent' => 39.0, 'favorable_pct' => 92.5, 'n' => 40, 'nested' => ['pct' => 75.0, 'list' => [100.0, 2.5]]];
        $roundTrip = json_decode(json_encode($snapshot), true);

        $this->assertSame(CanonicalJson::sha256($snapshot), CanonicalJson::sha256($roundTrip));
        $this->assertSame('{"bar_percent":39,"favorable_pct":92.5,"n":40,"nested":{"list":[100,2.5],"pct":75}}', CanonicalJson::encode($snapshot));
    }

    public function test_checklist_helpers_recognise_valid_cnpj_and_placeholders(): void
    {
        $this->assertTrue(DocumentPublicationChecklist::validCnpj('11.222.333/0001-81'));
        $this->assertFalse(DocumentPublicationChecklist::validCnpj('11.222.333/0001-82'));
        $this->assertFalse(DocumentPublicationChecklist::validCnpj('00.000.000/0000-00'));
        $this->assertFalse(DocumentPublicationChecklist::validCnpj('11111111111111'));
        foreach (['Não informado', 'a confirmar', 'Exemplo', 'XXX', '48 (valor fictício)', 'Lorem ipsum'] as $value) {
            $this->assertTrue(DocumentPublicationChecklist::looksFictitious($value), $value);
        }
        $this->assertFalse(DocumentPublicationChecklist::looksFictitious('Carla Souza'));
    }

    public function test_t20_published_round_never_changes_and_a_new_revision_is_a_new_round(): void
    {
        $flow = $this->flow();
        $round = $this->published($flow);
        $executive = $round->executiveVersion;
        $hashes = [$executive->content_sha256, $round->technicalVersion->content_sha256, $executive->pdf_sha256];

        // A rodada publicada é imutável, inclusive por quem tem o model na mão.
        foreach ([
            fn () => $round->fresh()->fill(['protocol' => 'OUTRO'])->save(),
            fn () => $round->fresh()->fill(['status' => PsychosocialReviewRound::STATUS_DRAFT])->save(),
            fn () => $round->fresh()->fill(['technical_version_id' => $executive->id])->save(),
            fn () => $round->fresh()->delete(),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('Rodada publicada foi alterada.');
            } catch (LogicException) {
            }
        }

        // Não regenera nem volta para edição a publicada.
        try {
            $this->rounds->regenerate($round->fresh(), $flow->talents);
            $this->fail('Regenerar rodada publicada.');
        } catch (PsychosocialDocumentException) {
        }
        try {
            $this->rounds->reopen($round->fresh(), $flow->talents);
            $this->fail('Voltar para edição a rodada publicada.');
        } catch (PsychosocialDocumentException) {
        }

        // Versões publicadas não mudam (a própria versão é só-inserção).
        try {
            $executive->fresh()->update(['content_sha256' => str_repeat('a', 64)]);
            $this->fail('Versão publicada foi alterada.');
        } catch (LogicException) {
        }

        // Iniciar nova revisão cria a rodada 2; só uma aberta por vez.
        $second = $this->rounds->start($flow->survey->fresh(), $flow->talents);
        $this->assertSame(2, $second->round_number);
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $second->status);
        try {
            $this->rounds->start($flow->survey->fresh(), $flow->talents);
            $this->fail('Duas revisões abertas ao mesmo tempo.');
        } catch (PsychosocialDocumentException) {
        }

        $second = $this->rounds->regenerate($second, $flow->talents);
        $this->assertSame(2, $second->executiveVersion->version_number);

        $first = $round->fresh();
        $this->assertSame('published', $first->status);
        $this->assertSame($hashes, [$first->executiveVersion->content_sha256, $first->technicalVersion->content_sha256, $first->executiveVersion->pdf_sha256]);
        $this->assertSame($first->id, $this->rounds->publishedRound($flow->survey)->id);
    }

    public function test_t18_technical_report_embeds_the_action_plan_and_company_data_without_annexes(): void
    {
        $flow = $this->flow();
        $measures = app(PsychosocialMeasureService::class);
        $flow->survey->forceFill(['published_at' => now()])->save();
        $measures->confirm($flow->measure, $flow->admin, null, 'Coordenação de RH', now()->addDays(20)->toDateString());
        $measures->start($flow->measure->fresh(), $flow->admin);
        $measures->addEvidence($flow->measure->fresh(), $flow->admin, 'Ata da reunião de redistribuição.');
        $flow->survey->forceFill(['published_at' => null])->save();

        $round = $this->rounds->regenerate($this->rounds->start($flow->survey->fresh(), $flow->talents), $flow->talents);
        $technical = $round->technicalVersion;
        $snapshot = $technical->snapshot;

        // Plano de ação completo, com sugerido × confirmado, status e evidência.
        $this->assertCount(1, $snapshot['plan']);
        $plan = $snapshot['plan'][0];
        $this->assertSame('Em andamento', $plan['status_label']);
        $this->assertSame('Gestão de operações', $plan['suggested_responsible']);
        $this->assertSame('Coordenação de RH', $plan['confirmed_responsible']);
        $this->assertNotNull($plan['confirmed_due_date']);
        $this->assertSame(1, $plan['evidence_count']);

        // Metadados do instrumento permanecem no snapshot; o PDF não imprime anexos.
        $this->assertSame(39, $snapshot['instrument']['item_count']);
        $this->assertCount(39, $snapshot['instrument']['items']);
        $this->assertCount(39, $snapshot['support_data']['items']);
        $this->assertArrayHasKey('name', $snapshot['company']);

        $html = app(PsychosocialDocumentService::class)->renderHtml(PsychosocialDocument::TYPE_TECHNICAL_REPORT, $snapshot);
        foreach (['Inventário de Riscos Psicossocial', '1. Dados da empresa', '2. Parecer técnico', '3. Participação e resultados', '6. Plano de ação e acompanhamento', 'Revisar a distribuição das tarefas do setor.', 'Confirmado:', 'Em andamento'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringNotContainsString('Anexo A', $html);
        $this->assertStringNotContainsString('Anexo B', $html);
        $this->assertStringNotContainsString('Controle documental', $html);
        $this->assertStringContainsString('não implementa nenhuma medida', $html);

        // O executivo é separado; não existe terceiro documento no fluxo.
        $this->assertArrayNotHasKey('instrument', $round->executiveVersion->snapshot);
        $this->assertSame(
            [PsychosocialDocument::TYPE_EXECUTIVE_BRIEF, PsychosocialDocument::TYPE_TECHNICAL_REPORT],
            PsychosocialDocument::query()->where('survey_id', $flow->survey->id)->orderBy('type')->pluck('type')->all(),
        );
        $this->assertSame('review_round', $round->executiveVersion->snapshot['document_flow']);
    }

    public function test_legacy_documents_are_hidden_in_v11_and_kept_in_old_campaigns(): void
    {
        $flow = $this->flow();
        $documents = app(PsychosocialDocumentService::class);
        $company = $flow->company;

        // Liberação direta não existe na V11 (e nada é apagado nem criado).
        foreach ([
            route('admin.companies.surveys.pgr-subsidy.release', [$company->id, $flow->survey->id]),
            route('admin.companies.surveys.executive-brief.release', [$company->id, $flow->survey->id]),
        ] as $url) {
            $this->actingAs($flow->talents)->post($url)->assertRedirect()->assertSessionHas('error');
        }
        $this->assertSame(0, PsychosocialDocument::query()->count());

        $published = $this->published($flow);
        $this->actingAs($flow->admin)
            ->get(route('client.surveys.psychosocial-documents.download', [$flow->survey, 'pgr_subsidy']))->assertNotFound();
        $this->actingAs($flow->admin)
            ->get("/client/surveys/{$flow->survey->id}/documentos/evidence_dossier/download")->assertNotFound();
        $this->actingAs($flow->admin)
            ->get(route('nr1.parecer', ['campanha' => $flow->survey->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.documents.mode', 'company')
                ->missing('section.legacy'));
        $this->assertNotNull($published->protocol);

        // Tipos que ainda geram versão: sem o dossiê de evidências (removido do produto).
        $this->assertSame(
            [PsychosocialDocument::TYPE_EXECUTIVE_BRIEF, PsychosocialDocument::TYPE_PGR_SUBSIDY, PsychosocialDocument::TYPE_TECHNICAL_REPORT],
            $documents::supportedTypes(),
        );
    }

    public function test_acknowledgement_is_one_per_publication_with_user_date_and_protocol(): void
    {
        $flow = $this->flow();
        $round = $this->draft($flow);
        $ackUrl = route('client.surveys.documents.acknowledge', $flow->survey);

        // Antes de publicar: nada para a empresa.
        $this->actingAs($flow->admin)->post($ackUrl)->assertNotFound();

        $round = $this->rounds->publish($round, $flow->talents);

        $viewer = User::factory()->companyUser($flow->company->id)->create();
        UserPermission::query()->create([
            'user_workspace_id' => $viewer->workspaces()->firstOrFail()->id,
            'module' => PermissionModule::Relatorios->value,
            'action' => PermissionAction::View->value,
        ]);
        $recorder = User::factory()->companyUser($flow->company->id)->create();
        foreach ([PermissionAction::View, PermissionAction::Validate] as $action) {
            UserPermission::query()->create([
                'user_workspace_id' => $recorder->workspaces()->firstOrFail()->id,
                'module' => PermissionModule::Relatorios->value,
                'action' => $action->value,
            ]);
        }

        // Quem só visualiza não registra; a Talents não registra pela empresa.
        $this->actingAs($viewer)->post($ackUrl)->assertForbidden();
        $this->assertSame(0, PsychosocialReviewAcknowledgement::query()->count());
        $status = $this->actingAs($flow->talents)->post($ackUrl)->getStatusCode();
        $this->assertContains($status, [302, 403, 404]);
        $this->assertSame(0, PsychosocialReviewAcknowledgement::query()->count());

        $this->actingAs($recorder)->post($ackUrl)->assertSessionHas('success');
        $ack = PsychosocialReviewAcknowledgement::query()->sole();
        $this->assertSame($recorder->id, (int) $ack->user_id);
        $this->assertSame($round->protocol, $ack->protocol);
        $this->assertNotNull($ack->acknowledged_at);

        // Uma por publicação: a segunda é recusada, e o registro não muda.
        $this->actingAs($flow->admin)->post($ackUrl)->assertSessionHas('error');
        $this->assertSame(1, PsychosocialReviewAcknowledgement::query()->count());
        try {
            $ack->update(['protocol' => 'X']);
            $this->fail('A ciência registrada não muda.');
        } catch (LogicException) {
        }

        // A «validação» da empresa não existe mais (rota removida).
        $this->actingAs($recorder)
            ->post("/client/surveys/{$flow->survey->id}/documentos/executive_brief/validar", ['declaration_accepted' => '1'])
            ->assertNotFound();
        $this->assertSame(0, PsychosocialDocumentVersion::query()->where('kind', PsychosocialDocumentVersion::KIND_VALIDATED)->count());

        // Nova publicação = nova ciência (a anterior fica no histórico).
        $second = $this->rounds->start($flow->survey->fresh(), $flow->talents);
        $second = $this->rounds->regenerate($second, $flow->talents);
        $second = $this->rounds->publish($second, $flow->talents);
        $this->actingAs($recorder)->post($ackUrl)->assertSessionHas('success');
        $this->assertSame(2, PsychosocialReviewAcknowledgement::query()->count());
        $this->assertSame($second->protocol, PsychosocialReviewAcknowledgement::query()->orderByDesc('id')->first()->protocol);
    }

    public function test_pgr_integration_is_a_separate_field_that_only_exists_with_evidence(): void
    {
        $flow = $this->flow();
        $round = $this->published($flow);
        $url = route('client.surveys.documents.pgr-integration', $flow->survey);

        $this->actingAs($flow->admin)->post($url, ['note' => 'Sem arquivo'])->assertSessionHasErrors('evidence');
        $this->assertNull($round->fresh()->pgrIntegration);

        $this->actingAs($flow->admin)->post($url, [
            'evidence' => UploadedFile::fake()->createWithContent('pgr-sst.pdf', 'inventario de riscos'),
            'note' => 'Inventário do prestador de SST.',
        ])->assertSessionHas('success');

        $integration = $round->fresh()->pgrIntegration;
        $this->assertNotNull($integration);
        $this->assertSame(hash('sha256', 'inventario de riscos'), $integration->evidence_sha256);
        Storage::disk(PsychosocialDocumentService::DISK)->assertExists($integration->evidence_path);

        // Campo separado: a rodada continua publicada, sem mudar.
        $this->assertSame('published', $round->fresh()->status);
        $this->actingAs($flow->admin)->post($url, ['evidence' => UploadedFile::fake()->createWithContent('outro.pdf', 'x')])->assertSessionHas('error');
    }

    public function test_profile_authorization_for_documents(): void
    {
        $flow = $this->flow();
        $company = $flow->company;
        $survey = $flow->survey;
        $round = $this->rounds->start($survey, $flow->talents);
        $adminUrls = [
            ['get', route('admin.companies.surveys.documents.index', [$company->id, $survey->id])],
            ['post', route('admin.companies.surveys.documents.start', [$company->id, $survey->id])],
            ['post', route('admin.companies.surveys.documents.regenerate', [$company->id, $survey->id, $round->id])],
            ['post', route('admin.companies.surveys.documents.reopen', [$company->id, $survey->id, $round->id])],
            ['post', route('admin.companies.surveys.documents.publish', [$company->id, $survey->id, $round->id])],
        ];

        // Empresa, conta antiga de revisor externo e Talents sem verificação não conduzem o fluxo.
        $plainAdmin = User::factory()->superAdmin()->create();
        foreach ([$flow->admin, $flow->reviewer, $plainAdmin] as $user) {
            foreach ($adminUrls as [$method, $url]) {
                $status = $this->actingAs($user)->{$method}($url)->getStatusCode();
                $this->assertContains($status, [302, 403, 404], "{$method} {$url} respondeu {$status}.");
                $this->assertNotSame(200, $status);
            }
        }
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $round->fresh()->status);

        // Talents (owner): a URL antiga da Central leva ao «Parecer», que mostra a rodada; a campanha de outra empresa
        // e a de método antigo são 404.
        $query = ['empresa' => $company->id, 'campanha' => $survey->id];
        $this->actingAs($flow->talents)->get($adminUrls[0][1])->assertRedirect(route('nr1.parecer', $query));
        $this->actingAs($flow->talents)->get(route('nr1.parecer', $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('section.documents.round.status_label', 'Em edição')
                ->where('section.documents.canStart', false));
        $other = $this->createSurveyFixture();
        $this->actingAs($flow->talents)->get(route('admin.companies.surveys.documents.index', [$other->company->id, $survey->id]))->assertNotFound();
        $this->actingAs($flow->talents)->get(route('admin.companies.surveys.documents.index', [$other->company->id, $other->survey->id]))->assertNotFound();

        // Termina o fluxo para testar o lado da empresa: leitura exige Relatórios; outra empresa não vê.
        $round = $this->rounds->regenerate($round->fresh(), $flow->talents);
        $round = $this->rounds->publish($round, $flow->talents);
        $none = User::factory()->companyUser($company->id)->create();
        $this->actingAs($none)->get(route('client.surveys.documents.index', $survey))->assertForbidden();
        $outsider = User::factory()->companyAdmin($other->company->id)->create();
        $this->actingAs($outsider)->get(route('client.surveys.documents.index', $survey))->assertNotFound();
        $this->actingAs($flow->admin)->get(route('client.surveys.documents.index', $survey))->assertRedirect(route('nr1.parecer', ['campanha' => $survey->id]));
        $this->assertTrue($round->isPublished());
    }

    private function direct(object $flow): PsychosocialReviewRound
    {
        $round = $this->rounds->start($flow->survey, $flow->talents);
        $round = $this->rounds->regenerate($round, $flow->talents);

        return $this->rounds->publish($round, $flow->talents);
    }

    public function test_direct_publication_records_date_responsible_protocol_and_opens_the_gate_without_external_review(): void
    {
        $flow = $this->flow();
        $this->assertFalse(SurveyPublicationGate::allows($flow->survey));

        $round = $this->direct($flow);

        $this->assertSame(PsychosocialReviewRound::STATUS_PUBLISHED, $round->status);
        $this->assertTrue($round->published_without_review);
        $this->assertNull($round->sent_at);
        $this->assertNull($round->approved_at);
        $this->assertNotNull($round->published_at);
        $this->assertSame($flow->talents->id, $round->published_by);
        $this->assertMatchesRegularExpression('/^NR1-\d+-R01-\d{8}-[A-Z0-9]{6}$/', (string) $round->protocol);

        $survey = $flow->survey->fresh();
        $this->assertNotNull($survey->published_at);
        $this->assertSame($flow->talents->id, $survey->published_by);
        $this->assertTrue(SurveyPublicationGate::allows($survey));

        $history = $this->rounds->history($round);
        $this->assertSame(['created', 'regenerated', 'published'], array_column($history, 'action'));
        $this->assertStringContainsString('Protocolo de encaminhamento', $history[2]['body']);
    }

    public function test_publishing_creates_the_automatic_solution_suggestions_as_to_qualify_only(): void
    {
        $flow = $this->flow();
        $this->assertSame(0, Nr1Opportunity::query()->count());

        $round = $this->direct($flow);

        $suggestions = Nr1Opportunity::query()->get();
        $this->assertGreaterThan(0, $suggestions->count());
        foreach ($suggestions as $row) {
            $this->assertSame(['solution_suggestion', 'to_qualify', null], [$row->origin, $row->status, $row->requested_by]);
        }
        $this->assertSame(PsychosocialReviewRound::STATUS_PUBLISHED, $round->fresh()->status);

        // A publicação continua imutável (T20) e uma nova revisão não duplica as sugestões abertas.
        $before = $suggestions->count();
        $second = $this->rounds->publish($this->rounds->regenerate($this->rounds->start($flow->survey->fresh(), $flow->talents), $flow->talents), $flow->talents);
        $this->assertSame(2, $second->round_number);
        $this->assertSame($before, Nr1Opportunity::query()->count());
    }

    public function test_direct_path_keeps_t02_the_company_sees_nothing_until_published(): void
    {
        $flow = $this->flow();
        $round = $this->rounds->regenerate($this->rounds->start($flow->survey, $flow->talents), $flow->talents);

        $this->actingAs($flow->admin)->get(route('client.surveys.documents.index', $flow->survey))->assertNotFound();
        $this->actingAs($flow->admin)->get(route('client.surveys.psychosocial-documents.download', [$flow->survey, 'technical_report']))->assertNotFound();

        $this->rounds->publish($round, $flow->talents);

        $this->actingAs($flow->admin)->get(route('client.surveys.documents.index', $flow->survey))->assertRedirect(route('nr1.parecer', ['campanha' => $flow->survey->id]));
        $this->actingAs($flow->admin)->get(route('client.surveys.psychosocial-documents.download', [$flow->survey, 'technical_report']))->assertOk();
    }

    public function test_direct_path_keeps_t19_pending_items_block_publication(): void
    {
        $flow = $this->flow(withRegistration: false);
        $round = $this->rounds->regenerate($this->rounds->start($flow->survey, $flow->talents), $flow->talents);

        try {
            $this->rounds->publish($round, $flow->talents);
            $this->fail('Publicar direto com campos vazios deveria ser recusado.');
        } catch (PsychosocialDocumentException $exception) {
            $this->assertStringContainsString('Não é possível publicar', $exception->getMessage());
            $this->assertStringContainsString('CNPJ', $exception->getMessage());
        }
        $this->assertSame(PsychosocialReviewRound::STATUS_DRAFT, $round->fresh()->status);
        $this->assertNull($flow->survey->fresh()->published_at);

        // Fictício também bloqueia, e só uma nova versão congelada libera.
        $this->registration($flow->survey, ['cnpj_snapshot' => '11.111.111/0001-11', 'legal_name_snapshot' => 'A confirmar']);
        $round = $this->rounds->regenerate($round->fresh(), $flow->talents);
        $problems = collect($this->rounds->pending($round))->pluck('problem', 'label');
        $this->assertSame('inválido', $problems['CNPJ']);
        $this->assertSame('fictício ou marcador de lugar', $problems['Razão social']);

        $this->registration($flow->survey);
        $this->assertNotEmpty($this->rounds->pending($round->fresh()));
        $round = $this->rounds->regenerate($round->fresh(), $flow->talents);
        $this->assertSame(PsychosocialReviewRound::STATUS_PUBLISHED, $this->rounds->publish($round, $flow->talents)->status);
    }

    public function test_direct_path_keeps_t20_published_round_is_immutable_and_a_new_revision_is_a_new_round(): void
    {
        $flow = $this->flow();
        $round = $this->direct($flow);

        foreach ([
            fn () => $round->fresh()->fill(['published_without_review' => false])->save(),
            fn () => $round->fresh()->fill(['protocol' => 'OUTRO'])->save(),
            fn () => $round->fresh()->delete(),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('Rodada publicada foi alterada.');
            } catch (LogicException) {
            }
        }

        try {
            $this->rounds->publish($round->fresh(), $flow->talents);
            $this->fail('Republicar a mesma rodada.');
        } catch (PsychosocialDocumentException) {
        }

        $second = $this->rounds->start($flow->survey->fresh(), $flow->talents);
        $this->assertSame(2, $second->round_number);
        $second = $this->rounds->publish($this->rounds->regenerate($second, $flow->talents), $flow->talents);
        $this->assertSame(2, $second->executiveVersion->version_number);
        $this->assertSame(1, $round->fresh()->executiveVersion->version_number);
        $this->assertSame($second->id, $this->rounds->publishedRound($flow->survey)->id);
    }

    public function test_admin_publishes_through_the_routes_end_to_end_with_the_mfa_step_up(): void
    {
        $flow = $this->flow();
        $company = $flow->company->id;
        $survey = $flow->survey->id;

        $this->actingAs($flow->talents)->post(route('admin.companies.surveys.documents.start', [$company, $survey]))->assertSessionHas('success');
        $round = PsychosocialReviewRound::query()->sole();
        $this->actingAs($flow->talents)->post(route('admin.companies.surveys.documents.regenerate', [$company, $survey, $round->id]))->assertSessionHas('success');

        // Publicar pede a verificação em duas etapas recente; sem ela, nada é publicado.
        $this->flushSession();
        $this->actingAs($flow->talents)->post(route('admin.companies.surveys.documents.publish', [$company, $survey, $round->id]))->assertRedirect(route('mfa.challenge'));
        $this->assertSame('draft', $round->fresh()->status);

        $this->actingAsMfa($flow->talents)->post(route('admin.companies.surveys.documents.publish', [$company, $survey, $round->id]))->assertSessionHas('success');
        $this->assertSame('published', $round->fresh()->status);
        $this->assertTrue(SurveyPublicationGate::allows($flow->survey->fresh()));

        // Download pela Talents da versão exata (com registro de acesso).
        $versionId = $round->fresh()->technical_version_id;
        $this->actingAs($flow->talents)->get(route('admin.companies.surveys.documents.download', [$company, $survey, $versionId]))->assertOk();
        $this->actingAs($flow->talents)->get(route('admin.companies.surveys.documents.download', [$flow->campaign->company->id + 999, $survey, $versionId]))->assertNotFound();
    }
}
