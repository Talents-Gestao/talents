<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Oportunidade comercial do NR-1 (Caderno §14). Origem treinamento (a empresa pediu proposta) ou solução (sugestão
 * automática ou conversa solicitada). Não guarda resposta de colaborador: só empresa, campanha, serviço e contexto.
 */
class Nr1Opportunity extends Model
{
    use BelongsToTenant;

    public const ORIGIN_TRAINING = 'training_request';

    public const ORIGIN_SOLUTION_SUGGESTION = 'solution_suggestion';

    public const ORIGIN_SOLUTION_REQUEST = 'solution_request';

    /** «Solicitar orçamento Talents» no Plano de ação: orçamento das medidas do plano da campanha. */
    public const ORIGIN_ACTION_PLAN_QUOTE = 'action_plan_quote';

    public const ORIGIN_LABELS = [
        self::ORIGIN_TRAINING => 'Treinamento',
        self::ORIGIN_SOLUTION_SUGGESTION => 'Solução sugerida',
        self::ORIGIN_SOLUTION_REQUEST => 'Solução solicitada',
        self::ORIGIN_ACTION_PLAN_QUOTE => 'Orçamento do plano de ação',
    ];

    /** Serviço gravado no pedido de orçamento (aparece como «serviço» na fila comercial). */
    public const ACTION_PLAN_QUOTE_SERVICE = 'Medidas do plano de ação';

    /**
     * Situação do pedido de orçamento no modal da Talents × estado gravado na fila comercial.
     * Nova = new; Em análise = in_contact; Respondida = proposal_sent (o fechamento Ganho/Perdido segue na fila).
     */
    public const QUOTE_STATUS_NEW = 'new';

    public const QUOTE_STATUS_IN_REVIEW = 'in_review';

    public const QUOTE_STATUS_ANSWERED = 'answered';

    public const QUOTE_STATUS_LABELS = [
        self::QUOTE_STATUS_NEW => 'Nova',
        self::QUOTE_STATUS_IN_REVIEW => 'Em análise',
        self::QUOTE_STATUS_ANSWERED => 'Respondida',
    ];

    public const QUOTE_STATUS_TO_STATUS = [
        self::QUOTE_STATUS_NEW => self::STATUS_NEW,
        self::QUOTE_STATUS_IN_REVIEW => self::STATUS_IN_CONTACT,
        self::QUOTE_STATUS_ANSWERED => self::STATUS_PROPOSAL_SENT,
    ];

    public const STATUS_NEW = 'new';

    public const STATUS_TO_QUALIFY = 'to_qualify';

    public const STATUS_IN_CONTACT = 'in_contact';

    public const STATUS_PROPOSAL_SENT = 'proposal_sent';

    public const STATUS_WON = 'won';

    public const STATUS_LOST = 'lost';

    public const STATUS_LABELS = [
        self::STATUS_NEW => 'Novo',
        self::STATUS_TO_QUALIFY => 'A qualificar',
        self::STATUS_IN_CONTACT => 'Em contato',
        self::STATUS_PROPOSAL_SENT => 'Proposta enviada',
        self::STATUS_WON => 'Ganho',
        self::STATUS_LOST => 'Perdido',
    ];

    public const CLOSED_STATUSES = [self::STATUS_WON, self::STATUS_LOST];

    protected $fillable = [
        'company_id',
        'survey_id',
        'origin',
        'modality',
        'audience',
        'service_key',
        'need',
        'requested_by',
        'status',
        'assigned_to',
        'last_activity_at',
        'next_action',
        'next_action_at',
        'lost_reason',
        'open_key',
    ];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'next_action_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::CLOSED_STATUSES, true);
    }

    /** Situação do pedido de orçamento (Nova / Em análise / Respondida) a partir do estado da fila. */
    public function quoteStatus(): string
    {
        return match ($this->status) {
            self::STATUS_NEW => self::QUOTE_STATUS_NEW,
            self::STATUS_TO_QUALIFY, self::STATUS_IN_CONTACT => self::QUOTE_STATUS_IN_REVIEW,
            default => self::QUOTE_STATUS_ANSWERED,
        };
    }

    /**
     * Pedido de orçamento «em aberto» para a empresa: Nova ou Em análise. Respondido (ou encerrado na fila) libera novo
     * pedido; os demais tipos seguem abertos até Ganho/Perdido.
     */
    public static function keepsOpenKey(string $origin, string $status): bool
    {
        if (in_array($status, self::CLOSED_STATUSES, true)) {
            return false;
        }

        return $origin !== self::ORIGIN_ACTION_PLAN_QUOTE || $status !== self::STATUS_PROPOSAL_SENT;
    }

    /**
     * Chave de unicidade das oportunidades ABERTAS (T07): campanha + origem + modalidade/serviço + público.
     */
    public static function openKey(int $surveyId, string $origin, ?string $modality, ?string $audience, ?string $serviceKey = null): string
    {
        return implode(':', [$surveyId, $origin, $modality ?? '-', $audience ?? '-', $serviceKey ?? '-']);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Nr1OpportunityEvent::class, 'opportunity_id')->orderBy('id');
    }
}
