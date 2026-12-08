<?php

declare(strict_types=1);

namespace App\Services\Nr1;

use App\Actions\Notices\PublishNr1Notice;
use App\Enums\AdminPermissionModule;
use App\Enums\PermissionAction;
use App\Exceptions\Nr1CampaignException;
use App\Models\ActionPlan;
use App\Models\Nr1Opportunity;
use App\Models\Nr1OpportunityEvent;
use App\Models\Nr1Training;
use App\Models\PsychosocialMeasure;
use App\Models\Survey;
use App\Models\SurveyAudienceLink;
use App\Models\User;
use App\Support\SurveyPublicationGate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Oportunidades comerciais do NR-1. Aqui: a origem «treinamento» (Caderno §6, T07). A oportunidade só nasce de um pedido
 * explícito da empresa (nunca por visualização) e nunca duplica um pedido aberto da mesma modalidade e público.
 */
class Nr1OpportunityService
{
    public const MIN_LOST_REASON_LENGTH = 5;

    /**
     * Transições da fila (Caderno §14). Ganho só depois de «Proposta enviada»; Perdido (recusa) de qualquer estado aberto,
     * sempre com o motivo (T22). Ganho e Perdido encerram.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        Nr1Opportunity::STATUS_NEW => [Nr1Opportunity::STATUS_TO_QUALIFY, Nr1Opportunity::STATUS_IN_CONTACT, Nr1Opportunity::STATUS_LOST],
        Nr1Opportunity::STATUS_TO_QUALIFY => [Nr1Opportunity::STATUS_IN_CONTACT, Nr1Opportunity::STATUS_LOST],
        Nr1Opportunity::STATUS_IN_CONTACT => [Nr1Opportunity::STATUS_TO_QUALIFY, Nr1Opportunity::STATUS_PROPOSAL_SENT, Nr1Opportunity::STATUS_LOST],
        Nr1Opportunity::STATUS_PROPOSAL_SENT => [Nr1Opportunity::STATUS_IN_CONTACT, Nr1Opportunity::STATUS_WON, Nr1Opportunity::STATUS_LOST],
        Nr1Opportunity::STATUS_WON => [],
        Nr1Opportunity::STATUS_LOST => [],
    ];

    /**
     * «Solicitar proposta» de um treinamento não contratado.
     */
    public function requestTraining(Survey $survey, User $requester, string $modality, string $audience): Nr1Opportunity
    {
        if (! $survey->usesReviewFlow()) {
            throw new Nr1CampaignException('A contratação de treinamentos vale para campanhas NR-1 V11.');
        }

        if (! in_array($modality, Nr1Training::MODALITIES, true) || ! in_array($audience, SurveyAudienceLink::AUDIENCES, true)) {
            throw new Nr1CampaignException('Modalidade ou público inválido.');
        }

        if ((int) $requester->company_id !== (int) $survey->company_id || $requester->isSuperAdmin() || $requester->isOwner()) {
            throw new Nr1CampaignException('Só a empresa da campanha solicita proposta.');
        }

        $contracted = Nr1Training::query()
            ->where('survey_id', $survey->id)->where('modality', $modality)->where('audience', $audience)
            ->whereNotNull('contracted_at')->exists();
        if ($contracted) {
            throw new Nr1CampaignException('Este treinamento já está contratado.');
        }

        $key = Nr1Opportunity::openKey($survey->id, Nr1Opportunity::ORIGIN_TRAINING, $modality, $audience);

        try {
            $created = DB::transaction(function () use ($survey, $requester, $modality, $audience, $key): Nr1Opportunity {
                if (Nr1Opportunity::query()->where('open_key', $key)->lockForUpdate()->exists()) {
                    throw new Nr1CampaignException('Já existe um pedido de proposta em aberto para este treinamento e público.');
                }

                $opportunity = Nr1Opportunity::query()->create([
                    'company_id' => $survey->company_id,
                    'survey_id' => $survey->id,
                    'origin' => Nr1Opportunity::ORIGIN_TRAINING,
                    'modality' => $modality,
                    'audience' => $audience,
                    'requested_by' => $requester->id,
                    'status' => Nr1Opportunity::STATUS_NEW,
                    'last_activity_at' => now(),
                    'open_key' => $key,
                ]);

                $this->event($opportunity, $requester, 'created', null, $opportunity->status, 'Proposta solicitada pela empresa.');

                return $opportunity;
            });

            // Avisos: nova oportunidade (Comercial) e nova solicitação de proposta (Talents).
            app(PublishNr1Notice::class)->opportunityCreated($created);
            app(PublishNr1Notice::class)->proposalRequested($created);

            return $created;
        } catch (QueryException) {
            // Duas requisições simultâneas: o índice único de open_key segura a segunda.
            throw new Nr1CampaignException('Já existe um pedido de proposta em aberto para este treinamento e público.');
        }
    }

    /**
     * Fecha como «Ganho» o pedido aberto de treinamento quando a Talents marca o treinamento como contratado.
     */
    public function markTrainingWon(Survey $survey, string $modality, string $audience, User $actor): void
    {
        $open = Nr1Opportunity::query()
            ->where('open_key', Nr1Opportunity::openKey($survey->id, Nr1Opportunity::ORIGIN_TRAINING, $modality, $audience))
            ->first();

        if ($open === null) {
            return;
        }

        $from = $open->status;
        $open->forceFill(['status' => Nr1Opportunity::STATUS_WON, 'open_key' => null, 'last_activity_at' => now()])->save();
        $this->event($open, $actor, 'status_changed', $from, Nr1Opportunity::STATUS_WON, 'Treinamento marcado como contratado.');
    }

    /** Pedido aberto (se houver) para o cartão da empresa mostrar «Proposta solicitada». */
    public function openTrainingRequest(Survey $survey, string $modality, string $audience): ?Nr1Opportunity
    {
        return Nr1Opportunity::query()
            ->where('open_key', Nr1Opportunity::openKey($survey->id, Nr1Opportunity::ORIGIN_TRAINING, $modality, $audience))
            ->first();
    }

    /**
     * O plano de ação já chegou à empresa? V11: publicação da campanha (SurveyPublicationGate). Modelo anterior: além do
     * gate, a publicação do parecer (o plano do legado só aparece para a empresa depois dela). É a mesma regra da tela.
     */
    public function actionPlanVisibleToCompany(Survey $survey): bool
    {
        if (! SurveyPublicationGate::allows($survey)) {
            return false;
        }

        return $survey->usesReviewFlow() || ActionPlan::query()
            ->where('survey_id', $survey->id)->where('company_id', $survey->company_id)
            ->whereNotNull('admin_published_at')
            ->exists();
    }

    /**
     * «Solicitar orçamento Talents» no Plano de ação (V11 e modelo anterior: é só um pedido comercial, não mexe em cálculo
     * nem em documentos). Registra empresa, campanha, solicitante, data/hora e a lista de medidas do plano naquele
     * momento; nunca duplica um pedido em aberto (Nova ou Em análise) da mesma campanha.
     */
    public function requestActionPlanQuote(Survey $survey, User $requester): Nr1Opportunity
    {
        if (! $this->actionPlanVisibleToCompany($survey)) {
            throw new Nr1CampaignException('O plano de ação ainda não foi publicado para a empresa.');
        }

        if ((int) $requester->company_id !== (int) $survey->company_id || $requester->isSuperAdmin() || $requester->isOwner()) {
            throw new Nr1CampaignException('Só a empresa da campanha solicita orçamento.');
        }

        $measures = PsychosocialMeasure::query()
            ->where('survey_id', $survey->id)->where('company_id', $survey->company_id)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['factor_label', 'measure_description']);
        if ($measures->isEmpty()) {
            throw new Nr1CampaignException('O plano ainda não tem medidas para orçar.');
        }

        $need = $measures
            ->map(fn (PsychosocialMeasure $measure) => '- '.trim((string) $measure->factor_label).': '.trim((string) $measure->measure_description))
            ->implode("\n");
        $key = Nr1Opportunity::openKey($survey->id, Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE, null, null);
        $duplicate = 'Já existe uma solicitação de orçamento em aberto para esta campanha. A Talents entrará em contato.';

        try {
            $created = DB::transaction(function () use ($survey, $requester, $need, $key, $duplicate): Nr1Opportunity {
                if (Nr1Opportunity::query()->where('open_key', $key)->lockForUpdate()->exists()) {
                    throw new Nr1CampaignException($duplicate);
                }

                $opportunity = Nr1Opportunity::query()->create([
                    'company_id' => $survey->company_id,
                    'survey_id' => $survey->id,
                    'origin' => Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE,
                    'service_key' => Nr1Opportunity::ACTION_PLAN_QUOTE_SERVICE,
                    'need' => $need,
                    'requested_by' => $requester->id,
                    'status' => Nr1Opportunity::STATUS_NEW,
                    'last_activity_at' => now(),
                    'open_key' => $key,
                ]);

                $this->event($opportunity, $requester, 'created', null, $opportunity->status, 'Orçamento do plano de ação solicitado pela empresa.');

                return $opportunity;
            });
        } catch (QueryException) {
            // Duas requisições simultâneas: o índice único de open_key segura a segunda.
            throw new Nr1CampaignException($duplicate);
        }

        // Avisos: nova oportunidade (Comercial) e nova solicitação de proposta (Talents).
        app(PublishNr1Notice::class)->opportunityCreated($created);
        app(PublishNr1Notice::class)->proposalRequested($created);

        return $created;
    }

    /** Pedido de orçamento em aberto (Nova ou Em análise) da campanha, se houver. */
    public function openActionPlanQuote(Survey $survey): ?Nr1Opportunity
    {
        return Nr1Opportunity::query()
            ->where('open_key', Nr1Opportunity::openKey($survey->id, Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE, null, null))
            ->first();
    }

    /**
     * Situação do pedido de orçamento pelo modal «Orçamentos solicitados» da Talents: Nova, Em análise ou Respondida, em
     * qualquer ordem, enquanto a fila comercial não o encerrou (Ganho/Perdido). Voltar a Nova/Em análise reabre o pedido
     * só se a campanha não tiver outro em aberto.
     */
    public function changeQuoteStatus(Nr1Opportunity $opportunity, User $actor, string $quoteStatus): Nr1Opportunity
    {
        if (! $actor->isSuperAdmin()) {
            throw new Nr1CampaignException('Só a Talents muda a situação do orçamento.');
        }

        $to = Nr1Opportunity::QUOTE_STATUS_TO_STATUS[$quoteStatus] ?? null;
        if ($to === null) {
            throw new Nr1CampaignException('Situação inválida.');
        }

        try {
            return DB::transaction(function () use ($opportunity, $actor, $to): Nr1Opportunity {
                $row = Nr1Opportunity::query()->lockForUpdate()->findOrFail($opportunity->id);

                if ($row->origin !== Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE) {
                    throw new Nr1CampaignException('Esta oportunidade não é um pedido de orçamento do plano de ação.');
                }
                if (! $row->isOpen()) {
                    throw new Nr1CampaignException('Este pedido já foi encerrado na fila comercial.');
                }
                if ($row->status === $to) {
                    return $row;
                }

                $from = $row->status;
                $row->forceFill([
                    'status' => $to,
                    'open_key' => $this->openKeyAfter($row, $to),
                    'last_activity_at' => now(),
                ])->save();
                $this->event($row, $actor, 'status_changed', $from, $to, 'Orçamento: '.Nr1Opportunity::QUOTE_STATUS_LABELS[$row->quoteStatus()].'.');

                return $row;
            });
        } catch (QueryException) {
            throw new Nr1CampaignException('A campanha já tem outra solicitação de orçamento em aberto.');
        }
    }

    /** open_key depois de mudar para $to: nula quando o pedido deixa de estar em aberto; refeita quando volta a estar. */
    private function openKeyAfter(Nr1Opportunity $row, string $to): ?string
    {
        if (! Nr1Opportunity::keepsOpenKey($row->origin, $to)) {
            return null;
        }

        return $row->open_key ?? Nr1Opportunity::openKey((int) $row->survey_id, $row->origin, $row->modality, $row->audience, $row->origin === Nr1Opportunity::ORIGIN_ACTION_PLAN_QUOTE ? null : $row->service_key);
    }

    /** «Assumir oportunidade»: o usuário da Talents ou do Comercial passa a ser o responsável. Quem já tem dono não é tomado. */
    public function assume(Nr1Opportunity $opportunity, User $actor): Nr1Opportunity
    {
        $this->assertCommercialActor($actor);

        return DB::transaction(function () use ($opportunity, $actor): Nr1Opportunity {
            $row = Nr1Opportunity::query()->lockForUpdate()->findOrFail($opportunity->id);

            if (! $row->isOpen()) {
                throw new Nr1CampaignException('Esta oportunidade já foi encerrada.');
            }
            if ($row->assigned_to !== null && (int) $row->assigned_to !== (int) $actor->id) {
                throw new Nr1CampaignException('Esta oportunidade já tem responsável.');
            }

            $from = $row->status;
            $row->forceFill([
                'assigned_to' => $actor->id,
                'status' => $row->status === Nr1Opportunity::STATUS_NEW ? Nr1Opportunity::STATUS_TO_QUALIFY : $row->status,
                'last_activity_at' => now(),
            ])->save();
            $this->event($row, $actor, 'assumed', $from, $row->status, 'Oportunidade assumida por '.$actor->name.'.');

            return $row;
        });
    }

    /** Muda o estado da fila. Perdido (recusa) exige o motivo (T22); o histórico guarda autor, data e nota. */
    public function changeStatus(Nr1Opportunity $opportunity, User $actor, string $to, ?string $note = null): Nr1Opportunity
    {
        $this->assertCommercialActor($actor);

        $note = filled($note) ? trim((string) $note) : null;

        try {
            return $this->transition($opportunity, $actor, $to, $note);
        } catch (QueryException) {
            throw new Nr1CampaignException('A campanha já tem outra solicitação de orçamento em aberto.');
        }
    }

    private function transition(Nr1Opportunity $opportunity, User $actor, string $to, ?string $note): Nr1Opportunity
    {
        return DB::transaction(function () use ($opportunity, $actor, $to, $note): Nr1Opportunity {
            $row = Nr1Opportunity::query()->lockForUpdate()->findOrFail($opportunity->id);

            if (! in_array($to, self::TRANSITIONS[$row->status] ?? [], true)) {
                throw new Nr1CampaignException(sprintf(
                    'Não é possível passar de «%s» para «%s».',
                    Nr1Opportunity::STATUS_LABELS[$row->status] ?? $row->status,
                    Nr1Opportunity::STATUS_LABELS[$to] ?? $to,
                ));
            }

            if ($to === Nr1Opportunity::STATUS_LOST && ($note === null || mb_strlen($note) < self::MIN_LOST_REASON_LENGTH)) {
                throw new Nr1CampaignException('Registre o motivo da recusa (mínimo de '.self::MIN_LOST_REASON_LENGTH.' caracteres).');
            }

            $from = $row->status;
            $row->forceFill([
                'status' => $to,
                'open_key' => $this->openKeyAfter($row, $to),
                'lost_reason' => $to === Nr1Opportunity::STATUS_LOST ? $note : $row->lost_reason,
                'last_activity_at' => now(),
            ])->save();
            $this->event($row, $actor, $to === Nr1Opportunity::STATUS_LOST ? 'lost' : 'status_changed', $from, $to, $note);

            return $row;
        });
    }

    /** Próxima ação (texto e data opcional) da oportunidade aberta. */
    public function setNextAction(Nr1Opportunity $opportunity, User $actor, string $text, ?string $dueAt): Nr1Opportunity
    {
        $this->assertCommercialActor($actor);

        $text = trim($text);
        if ($text === '') {
            throw new Nr1CampaignException('Descreva a próxima ação.');
        }

        return DB::transaction(function () use ($opportunity, $actor, $text, $dueAt): Nr1Opportunity {
            $row = Nr1Opportunity::query()->lockForUpdate()->findOrFail($opportunity->id);

            if (! $row->isOpen()) {
                throw new Nr1CampaignException('Esta oportunidade já foi encerrada.');
            }

            $row->forceFill(['next_action' => $text, 'next_action_at' => filled($dueAt) ? $dueAt : null, 'last_activity_at' => now()])->save();
            $this->event($row, $actor, 'next_action', $row->status, $row->status, $text);

            return $row;
        });
    }

    /**
     * Oportunidade nascida de solução (sugestão automática ou conversa pedida), sem duplicar uma aberta do mesmo serviço.
     * Sugestão automática entra como «A qualificar», nunca como interesse declarado; conversa pedida entra como «Novo».
     */
    public function openSolution(Survey $survey, string $origin, string $serviceKey, ?string $need, ?User $requester, ?string $dimension = null, bool $notify = true): ?Nr1Opportunity
    {
        $key = Nr1Opportunity::openKey($survey->id, $origin, null, null, $serviceKey);

        if (Nr1Opportunity::query()->where('open_key', $key)->exists()) {
            return null;
        }

        try {
            $created = DB::transaction(function () use ($survey, $origin, $serviceKey, $need, $requester, $key): Nr1Opportunity {
                $opportunity = Nr1Opportunity::query()->create([
                    'company_id' => $survey->company_id,
                    'survey_id' => $survey->id,
                    'origin' => $origin,
                    'service_key' => $serviceKey,
                    'need' => $need,
                    'requested_by' => $requester?->id,
                    'status' => $origin === Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION ? Nr1Opportunity::STATUS_TO_QUALIFY : Nr1Opportunity::STATUS_NEW,
                    'last_activity_at' => now(),
                    'open_key' => $key,
                ]);

                $this->event(
                    $opportunity,
                    $requester,
                    'created',
                    null,
                    $opportunity->status,
                    $origin === Nr1Opportunity::ORIGIN_SOLUTION_SUGGESTION ? 'Sugestão automática da campanha publicada (não é interesse declarado).' : 'Conversa solicitada pela empresa.',
                );

                return $opportunity;
            });

            // Sugestão automática: o chamador agrupa o aviso (um por publicação, `notify: false`). Conversa pedida: «nova
            // oportunidade» (Comercial) e também «nova solicitação» (Talents).
            if ($notify) {
                app(PublishNr1Notice::class)->opportunityCreated($created);
            }
            if ($origin === Nr1Opportunity::ORIGIN_SOLUTION_REQUEST) {
                app(PublishNr1Notice::class)->proposalRequested($created);
            }

            return $created;
        } catch (QueryException) {
            return null;
        }
    }

    private function assertCommercialActor(User $actor): void
    {
        if (! $actor->canAccessAdmin(AdminPermissionModule::Nr1Oportunidades, PermissionAction::Edit)) {
            throw new Nr1CampaignException('Sem permissão para trabalhar a fila de oportunidades.');
        }
    }

    private function event(Nr1Opportunity $opportunity, ?User $actor, string $action, ?string $from, ?string $to, ?string $body): void
    {
        Nr1OpportunityEvent::query()->create([
            'opportunity_id' => $opportunity->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'body' => $body,
        ]);
    }
}
