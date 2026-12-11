<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Link público de uma campanha para um público (Time ou Líderes), com janela própria de abertura.
 */
class SurveyAudienceLink extends Model
{
    use BelongsToTenant;

    public const AUDIENCE_TEAM = 'time';

    public const AUDIENCE_LEADERS = 'lideres';

    /**
     * Público «Gestão»: o empresário que entra pelo link da empresa (PRD 7.14). Fica FORA de AUDIENCES de propósito:
     * não é um público do NR-1 (sem treinamento, convite nem link na tela da campanha) e não faz a campanha deixar de
     * aceitar o link geral. A resposta dele não tem setor, então entra no total e na participação, nunca num setor.
     */
    public const AUDIENCE_MANAGEMENT = 'gestao';

    public const AUDIENCES = [self::AUDIENCE_TEAM, self::AUDIENCE_LEADERS];

    public const LABELS = [
        self::AUDIENCE_TEAM => 'Time',
        self::AUDIENCE_LEADERS => 'Líderes',
        self::AUDIENCE_MANAGEMENT => 'Gestão',
    ];

    protected $fillable = ['survey_id', 'audience', 'token', 'enabled', 'opens_at', 'closes_at'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->audience] ?? $this->audience;
    }

    /**
     * @return 'inactive'|'not_started'|'ended'|null null = aberto
     */
    public function closureReason(?Carbon $at = null): ?string
    {
        $at ??= now();

        if (! $this->enabled) {
            return 'inactive';
        }

        if ($this->opens_at && $at->lt($this->opens_at)) {
            return 'not_started';
        }

        if ($this->closes_at && $at->gt($this->closes_at)) {
            return 'ended';
        }

        return null;
    }
}
