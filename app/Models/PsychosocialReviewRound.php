<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\PsychosocialDocumentException;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Rodada de revisão dos DOIS documentos finais de uma campanha (relatório executivo e relatório técnico + plano).
 * Estados: Em edição → Publicado. Os estados in_review, changes_requested e approved vêm do fluxo de revisão externa,
 * removido em 04/12/2026: nenhuma rodada entra mais neles, e as que ficaram paradas ali podem ser publicadas ou voltar
 * para edição. Publicada, a rodada não muda mais (T20): qualquer mudança é uma nova rodada, com novas versões.
 */
class PsychosocialReviewRound extends Model
{
    use BelongsToTenant;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Em edição',
        self::STATUS_IN_REVIEW => 'Revisão externa encerrada',
        self::STATUS_CHANGES_REQUESTED => 'Alteração solicitada',
        self::STATUS_APPROVED => 'Aprovado na revisão externa',
        self::STATUS_PUBLISHED => 'Publicado',
    ];

    public const LEGACY_REVIEW_STATES = [self::STATUS_IN_REVIEW, self::STATUS_CHANGES_REQUESTED, self::STATUS_APPROVED];

    /**
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_PUBLISHED],
        // Estados do fluxo de revisão externa encerrado: só saem para edição ou para a publicação.
        self::STATUS_IN_REVIEW => [self::STATUS_DRAFT, self::STATUS_PUBLISHED],
        self::STATUS_CHANGES_REQUESTED => [self::STATUS_DRAFT, self::STATUS_PUBLISHED],
        self::STATUS_APPROVED => [self::STATUS_DRAFT, self::STATUS_PUBLISHED],
        self::STATUS_PUBLISHED => [],
    ];

    protected $fillable = [
        'survey_id',
        'company_id',
        'round_number',
        'status',
        'executive_version_id',
        'technical_version_id',
        'created_by',
        'sent_at',
        'sent_by',
        'approved_at',
        'approved_by',
        'published_at',
        'published_by',
        'protocol',
        'published_without_review',
    ];

    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'published_without_review' => 'boolean',
            'sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PsychosocialReviewRound $round): void {
            if ($round->status !== self::STATUS_DRAFT) {
                throw new PsychosocialDocumentException('Toda rodada nasce «Em edição».');
            }
        });

        static::updating(function (PsychosocialReviewRound $round): void {
            $original = (string) $round->getOriginal('status');

            if ($original === self::STATUS_PUBLISHED) {
                throw new LogicException('Rodada publicada não pode ser alterada: abra uma nova revisão.');
            }

            if ($round->isDirty('status') && ! in_array($round->status, self::TRANSITIONS[$original] ?? [], true)) {
                throw new PsychosocialDocumentException(sprintf(
                    'Não é possível passar de «%s» para «%s».',
                    self::STATUS_LABELS[$original] ?? $original,
                    self::STATUS_LABELS[$round->status] ?? $round->status,
                ));
            }

            if ($round->isDirty(['survey_id', 'company_id', 'round_number'])) {
                throw new LogicException('Campanha, empresa e número da rodada não mudam.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Rodadas de revisão não são apagadas.');
        });
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Rodada parada num estado do fluxo de revisão externa encerrado (Em revisão, Alteração solicitada ou Aprovado). */
    public function isLegacyReviewState(): bool
    {
        return in_array($this->status, self::LEGACY_REVIEW_STATES, true);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function executiveVersion(): BelongsTo
    {
        return $this->belongsTo(PsychosocialDocumentVersion::class, 'executive_version_id');
    }

    public function technicalVersion(): BelongsTo
    {
        return $this->belongsTo(PsychosocialDocumentVersion::class, 'technical_version_id');
    }

    public function publishedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PsychosocialReviewEvent::class, 'round_id')->orderBy('id');
    }

    public function acknowledgement(): HasOne
    {
        return $this->hasOne(PsychosocialReviewAcknowledgement::class, 'round_id');
    }

    public function pgrIntegration(): HasOne
    {
        return $this->hasOne(PsychosocialPgrIntegration::class, 'round_id');
    }
}
