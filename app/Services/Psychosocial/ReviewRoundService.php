<?php

declare(strict_types=1);

namespace App\Services\Psychosocial;

use App\Actions\Notices\PublishNr1Notice;
use App\Exceptions\PsychosocialDocumentException;
use App\Models\PsychosocialDocument;
use App\Models\PsychosocialDocumentVersion;
use App\Models\PsychosocialPgrIntegration;
use App\Models\PsychosocialReviewAcknowledgement;
use App\Models\PsychosocialReviewEvent;
use App\Models\PsychosocialReviewRound;
use App\Models\Survey;
use App\Models\User;
use App\Services\Nr1\Nr1SolutionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fluxo de documentos da campanha V11 (Caderno §12 e §13): dois documentos finais (relatório executivo e relatório
 * técnico + plano de ação) revisados e publicados JUNTOS, numa rodada.
 *
 * Em edição → Publicado. Talents: iniciar nova revisão, gerar os documentos e publicar (com o step-up de MFA na rota).
 * A revisão externa (PASSEG) foi removida em 04/12/2026: rodadas paradas em «Em revisão», «Alteração solicitada» ou
 * «Aprovado» podem ser publicadas ou voltar para edição. As tabelas e colunas daquele fluxo ficam no banco, sem uso.
 * Publicar define o "Publicado" que o SurveyPublicationGate já usa. A rodada publicada é imutável (T20).
 */
class ReviewRoundService
{
    public const MIN_CHANGE_REQUEST_LENGTH = 8;

    public function __construct(
        private readonly PsychosocialDocumentService $documents,
        private readonly DocumentPublicationChecklist $checklist,
    ) {}

    public function currentRound(Survey $survey): ?PsychosocialReviewRound
    {
        return PsychosocialReviewRound::query()->where('survey_id', $survey->id)->orderByDesc('round_number')->first();
    }

    public function publishedRound(Survey $survey): ?PsychosocialReviewRound
    {
        return PsychosocialReviewRound::query()
            ->where('survey_id', $survey->id)
            ->where('status', PsychosocialReviewRound::STATUS_PUBLISHED)
            ->orderByDesc('round_number')
            ->first();
    }

    /**
     * Versão que a EMPRESA enxerga: sempre a da última rodada publicada, nunca um rascunho em andamento.
     */
    public function publishedVersion(Survey $survey, string $type): ?PsychosocialDocumentVersion
    {
        $round = $this->publishedRound($survey);

        return match ($type) {
            PsychosocialDocument::TYPE_EXECUTIVE_BRIEF => $round?->executiveVersion,
            PsychosocialDocument::TYPE_TECHNICAL_REPORT => $round?->technicalVersion,
            default => null,
        };
    }

    /** "Iniciar nova revisão": abre uma rodada em edição. Só existe uma rodada aberta por vez. */
    public function start(Survey $survey, User $actor): PsychosocialReviewRound
    {
        $this->assertTalents($actor);
        $this->assertReviewFlow($survey);

        return DB::transaction(function () use ($survey, $actor): PsychosocialReviewRound {
            $latest = PsychosocialReviewRound::query()->where('survey_id', $survey->id)->orderByDesc('round_number')->lockForUpdate()->first();

            if ($latest !== null && ! $latest->isPublished()) {
                throw new PsychosocialDocumentException('Já existe uma revisão em andamento nesta campanha.');
            }

            $round = PsychosocialReviewRound::query()->create([
                'survey_id' => $survey->id,
                'company_id' => $survey->company_id,
                'round_number' => ($latest?->round_number ?? 0) + 1,
                'status' => PsychosocialReviewRound::STATUS_DRAFT,
                'created_by' => $actor->id,
            ]);

            $this->event($round, $actor, 'created', null, $round->status, $latest === null ? 'Primeira revisão da campanha.' : 'Nova versão aberta a partir da rodada '.$latest->round_number.' (publicada).');

            return $round;
        });
    }

    /**
     * Gera (ou gera de novo) os DOIS documentos a partir dos dados atuais, congelando snapshot e PDF com hash.
     * Cada geração é uma versão nova; as anteriores ficam preservadas.
     */
    public function regenerate(PsychosocialReviewRound $round, User $actor): PsychosocialReviewRound
    {
        $this->assertTalents($actor);
        $this->assertEditable($round);

        $survey = $round->survey;
        $this->assertReviewFlow($survey);

        // Rodada parada no fluxo de revisão externa encerrado: gerar novas versões a traz de volta para edição.
        if ($round->isLegacyReviewState()) {
            $round = $this->reopen($round, $actor);
        }

        $executive = $this->documents->release($survey, PsychosocialDocument::TYPE_EXECUTIVE_BRIEF);
        $technical = $this->documents->release($survey, PsychosocialDocument::TYPE_TECHNICAL_REPORT);

        $round->fill([
            'executive_version_id' => $executive->id,
            'technical_version_id' => $technical->id,
        ])->save();

        $this->event(
            $round,
            $actor,
            'regenerated',
            $round->status,
            $round->status,
            "Relatório executivo v{$executive->version_number} e relatório técnico v{$technical->version_number}.",
        );

        return $round->fresh();
    }

    /**
     * Pendências (campos vazios ou fictícios, PDF não gerado) dos dois documentos da rodada.
     *
     * @return list<array{field: string, label: string, problem: string, where: string}>
     */
    public function pending(PsychosocialReviewRound $round): array
    {
        if ($round->executive_version_id === null || $round->technical_version_id === null) {
            return [[
                'field' => 'documents',
                'label' => 'Documentos',
                'problem' => 'ainda não foram gerados',
                'where' => 'Documentos',
            ]];
        }

        return $this->checklist->pendingForVersions([$round->executiveVersion, $round->technicalVersion]);
    }

    /**
     * «Voltar para edição»: rodada parada no fluxo de revisão externa encerrado (Em revisão, Alteração solicitada ou
     * Aprovado) volta a «Em edição», com os documentos que já tem. Fica registrado no histórico.
     */
    public function reopen(PsychosocialReviewRound $round, User $actor): PsychosocialReviewRound
    {
        $this->assertTalents($actor);

        if (! $round->isLegacyReviewState()) {
            throw new PsychosocialDocumentException('Só uma rodada parada na antiga revisão externa volta para edição.');
        }

        return DB::transaction(function () use ($round, $actor): PsychosocialReviewRound {
            $round = PsychosocialReviewRound::query()->lockForUpdate()->findOrFail($round->id);
            $from = $round->status;
            $round->fill(['status' => PsychosocialReviewRound::STATUS_DRAFT])->save();
            $this->event($round, $actor, 'returned_to_draft', $from, $round->status, 'A revisão externa foi encerrada no sistema.');

            return $round;
        });
    }

    /**
     * Publica os dois documentos juntos e define o "Publicado" que o gate usa. Registra data, responsável e o
     * protocolo de encaminhamento. As pendências (T19) são conferidas de novo sobre os snapshots congelados.
     */
    public function publish(PsychosocialReviewRound $round, User $actor): PsychosocialReviewRound
    {
        $this->assertTalents($actor);
        $this->assertTransition($round, PsychosocialReviewRound::STATUS_PUBLISHED);

        // Publica de «Em edição» ou de um estado da revisão externa encerrada. Só a rodada já aprovada naquele fluxo conta
        // como publicada com revisão; requires_passeg_review não é mais lido.
        $direct = $round->status !== PsychosocialReviewRound::STATUS_APPROVED;

        $pending = $this->pending($round);
        if ($pending !== []) {
            throw new PsychosocialDocumentException('Não é possível publicar. Pendências: '.$this->describe($pending).'.');
        }

        $published = DB::transaction(function () use ($round, $actor, $direct): PsychosocialReviewRound {
            $round = PsychosocialReviewRound::query()->lockForUpdate()->findOrFail($round->id);
            $survey = $round->survey;

            $from = $round->status;
            $protocol = $this->protocol($round);

            $round->fill([
                'status' => PsychosocialReviewRound::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $actor->id,
                'protocol' => $protocol,
                'published_without_review' => $direct,
            ])->save();

            if ($survey->published_at === null) {
                $survey->forceFill(['published_at' => now(), 'published_by' => $actor->id])->save();
            }

            $this->event(
                $round,
                $actor,
                'published',
                $from,
                $round->status,
                "Protocolo de encaminhamento {$protocol}.",
            );

            return $round;
        });

        // Publicado: as soluções sugeridas viram oportunidades «A qualificar» para o Comercial (nunca interesse declarado).
        // Uma falha aqui não desfaz a publicação.
        try {
            app(Nr1SolutionService::class)->suggest($published->survey->fresh());
        } catch (\Throwable $exception) {
            report($exception);
        }

        // Aviso «relatório publicado» à empresa (sino e, com SMTP configurado, e-mail). Nunca desfaz a publicação.
        app(PublishNr1Notice::class)->reportPublished($published);

        return $published;
    }

    /** Ciência da empresa (Caderno §13): uma por publicação, os dois documentos juntos. */
    public function acknowledge(PsychosocialReviewRound $round, User $actor): PsychosocialReviewAcknowledgement
    {
        $this->assertCompanyActor($round, $actor);

        if (! $round->isPublished()) {
            throw new PsychosocialDocumentException('A ciência só é registrada depois que os documentos forem publicados.');
        }

        return DB::transaction(function () use ($round, $actor): PsychosocialReviewAcknowledgement {
            if (PsychosocialReviewAcknowledgement::query()->where('round_id', $round->id)->lockForUpdate()->exists()) {
                throw new PsychosocialDocumentException('A ciência desta publicação já foi registrada.');
            }

            $ack = PsychosocialReviewAcknowledgement::query()->create([
                'round_id' => $round->id,
                'user_id' => $actor->id,
                'protocol' => (string) $round->protocol,
                'acknowledged_at' => now(),
            ]);

            $this->event($round, $actor, 'acknowledged', $round->status, $round->status, "Protocolo {$round->protocol}.");

            return $ack;
        });
    }

    /** "Integração ao PGR confirmada": campo separado da publicação, só com a evidência (documento de SST). */
    public function confirmPgrIntegration(PsychosocialReviewRound $round, User $actor, ?string $note, ?UploadedFile $evidence): PsychosocialPgrIntegration
    {
        $this->assertCompanyActor($round, $actor);

        if (! $round->isPublished()) {
            throw new PsychosocialDocumentException('A integração ao PGR só é confirmada depois da publicação.');
        }
        if ($evidence === null) {
            throw new PsychosocialDocumentException('A integração ao PGR só é confirmada com a evidência (documento de SST).');
        }
        if ($round->pgrIntegration()->exists()) {
            throw new PsychosocialDocumentException('A integração ao PGR desta publicação já foi confirmada.');
        }

        $bytes = (string) file_get_contents($evidence->getRealPath());
        $hash = hash('sha256', $bytes);
        $extension = strtolower($evidence->getClientOriginalExtension() ?: 'bin');
        $path = "psychosocial/pgr-integrations/{$round->id}/{$hash}.{$extension}";
        Storage::disk(PsychosocialDocumentService::DISK)->put($path, $bytes);

        return DB::transaction(function () use ($round, $actor, $note, $evidence, $path, $hash): PsychosocialPgrIntegration {
            $integration = PsychosocialPgrIntegration::query()->create([
                'round_id' => $round->id,
                'user_id' => $actor->id,
                'note' => filled($note) ? trim((string) $note) : null,
                'evidence_path' => $path,
                'evidence_name' => $evidence->getClientOriginalName(),
                'evidence_sha256' => $hash,
                'confirmed_at' => now(),
            ]);

            $this->event($round, $actor, 'pgr_integration_confirmed', $round->status, $round->status, $evidence->getClientOriginalName());

            return $integration;
        });
    }

    /**
     * @return list<array{id: int, action: string, label: string, from: ?string, to: ?string, body: ?string, author: string, at: string}>
     */
    public function history(PsychosocialReviewRound $round): array
    {
        return $round->events()->with('user:id,name')->get()
            ->map(fn (PsychosocialReviewEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'label' => PsychosocialReviewEvent::ACTION_LABELS[$event->action] ?? $event->action,
                'from' => $event->from_status !== null ? (PsychosocialReviewRound::STATUS_LABELS[$event->from_status] ?? $event->from_status) : null,
                'to' => $event->to_status !== null ? (PsychosocialReviewRound::STATUS_LABELS[$event->to_status] ?? $event->to_status) : null,
                'body' => $event->body,
                'author' => $event->user?->name ?? 'Sistema',
                'at' => $event->created_at?->format('d/m/Y H:i') ?? '',
            ])
            ->all();
    }

    /* ----- regras de quem pode agir e quando ----- */

    private function assertTalents(User $actor): void
    {
        if (! $actor->isSuperAdmin() && ! $actor->isOwner()) {
            throw new PsychosocialDocumentException('Só a Talents conduz a revisão dos documentos.');
        }
    }

    private function assertCompanyActor(PsychosocialReviewRound $round, User $actor): void
    {
        if ($actor->isSuperAdmin() || $actor->isOwner()) {
            throw new PsychosocialDocumentException('Este registro é da empresa.');
        }

        if ((int) $actor->contextCompanyId() !== (int) $round->company_id) {
            throw new PsychosocialDocumentException('Esta publicação não pertence à sua empresa.');
        }
    }

    private function assertReviewFlow(Survey $survey): void
    {
        if (! $survey->usesReviewFlow()) {
            throw new PsychosocialDocumentException('O fluxo de revisão vale para campanhas V11; as campanhas antigas mantêm os documentos que já têm.');
        }
    }

    private function assertEditable(PsychosocialReviewRound $round): void
    {
        if ($round->isPublished()) {
            throw new PsychosocialDocumentException('Os documentos só são gerados antes da publicação. Para mudar uma versão publicada, inicie uma nova revisão.');
        }
    }

    private function assertTransition(PsychosocialReviewRound $round, string $to): void
    {
        if (! in_array($to, PsychosocialReviewRound::TRANSITIONS[$round->status] ?? [], true)) {
            throw new PsychosocialDocumentException(sprintf(
                'Não é possível passar de «%s» para «%s».',
                PsychosocialReviewRound::STATUS_LABELS[$round->status] ?? $round->status,
                PsychosocialReviewRound::STATUS_LABELS[$to] ?? $to,
            ));
        }
    }

    /**
     * @param  list<array{field: string, label: string, problem: string, where: string}>  $pending
     */
    private function describe(array $pending): string
    {
        return implode('; ', array_map(fn (array $item) => "{$item['label']} ({$item['problem']}; {$item['where']})", $pending));
    }

    private function protocol(PsychosocialReviewRound $round): string
    {
        return sprintf('NR1-%d-R%02d-%s-%s', $round->survey_id, $round->round_number, now()->format('Ymd'), Str::upper(Str::random(6)));
    }

    private function event(PsychosocialReviewRound $round, ?User $actor, string $action, ?string $from, ?string $to, ?string $body): void
    {
        PsychosocialReviewEvent::query()->create([
            'round_id' => $round->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'body' => $body,
        ]);
    }
}
