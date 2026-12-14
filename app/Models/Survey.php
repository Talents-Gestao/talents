<?php

namespace App\Models;

use App\Services\ServiceSuggestionsGenerator;
use App\Services\SurveyInstrumentVersionResolver;
use App\Support\Nr1GroupPrivacy;
use App\Support\Nr1InstrumentMatrix;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Survey extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'survey_template_id',
        'title',
        'public_token',
        'starts_at',
        'ends_at',
        'status',
        'min_responses_for_breakdown',
        'min_group_size',
        'show_others_composition',
        'requires_publication',
        'uses_invitations',
        'intro_video_required',
        'closing_video_required',
        'intro_video_id',
        'closing_video_id',
        'answers_reconstructed_at',
        'deleted_by',
        'archive_path',
        'method_version_id',
        'instrument_version_id',
    ];

    protected static function booted(): void
    {
        static::saving(function (Survey $survey): void {
            if ($survey->min_group_size !== null && (int) $survey->min_group_size < Nr1GroupPrivacy::FLOOR) {
                throw new \InvalidArgumentException('O mínimo de respondentes por grupo não pode ser menor que '.Nr1GroupPrivacy::FLOOR.'.');
            }
        });

        static::updated(function (Survey $survey): void {
            if ($survey->wasChanged('status') && $survey->status === 'closed') {
                ServiceSuggestionsGenerator::queueIfReady($survey);
            }
        });

        // O método da campanha é decidido na criação e nunca muda depois (nem na edição): cálculo, faixas, documentos e
        // fluxo de revisão dependem dele. Campanhas existentes ficam como estão.
        static::updating(function (Survey $survey): void {
            if ($survey->isDirty('method_version_id') && $survey->getOriginal('method_version_id') !== null) {
                throw new \LogicException('O método da campanha não muda depois de criada.');
            }
        });

        // Sem método explícito, o método segue o template: instrumento de 39 itens (V11) → talents39_v1; qualquer
        // outro → production_v1. Quem informa o método (seeders, testes) continua decidindo.
        static::creating(function (Survey $survey): void {
            $survey->method_version_id ??= SurveyMethodVersion::idForCode(self::methodCodeForTemplate($survey->survey_template_id));

            if ($survey->instrument_version_id === null && $survey->survey_template_id !== null) {
                $survey->instrument_version_id = app(SurveyInstrumentVersionResolver::class)
                    ->resolveForTemplate((int) $survey->survey_template_id)
                    ->id;
            }
        });
    }

    /**
     * Método de uma campanha nova pelo template: o instrumento de 39 itens (código talents39) usa o modelo atual; os
     * demais, o anterior. A identificação é pelo código do instrumento já congelado para o template; o nome só vale
     * para template ainda sem versão (mesma classificação do SurveyInstrumentVersionResolver).
     */
    public static function methodCodeForTemplate(?int $templateId): string
    {
        if ($templateId === null) {
            return SurveyMethodVersion::CODE_PRODUCTION_V1;
        }

        $code = SurveyInstrumentVersion::query()->where('survey_template_id', $templateId)->orderByDesc('id')->value('instrument_code')
            ?? Nr1InstrumentMatrix::instrumentCodeForTitle((string) SurveyTemplate::query()->whereKey($templateId)->value('title'));

        return $code === Nr1InstrumentMatrix::CODE_TALENTS39
            ? SurveyMethodVersion::CODE_TALENTS39_V1
            : SurveyMethodVersion::CODE_PRODUCTION_V1;
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'answers_reconstructed_at' => 'datetime',
            'commercial_released_at' => 'datetime',
            'show_others_composition' => 'boolean',
            'requires_publication' => 'boolean',
            'uses_invitations' => 'boolean',
            'intro_video_required' => 'boolean',
            'closing_video_required' => 'boolean',
            'published_at' => 'datetime',
            'action_measures_generated_at' => 'datetime',
            'service_suggestions_generated_at' => 'datetime',
        ];
    }

    public function introVideo(): BelongsTo
    {
        return $this->belongsTo(Nr1OrientationVideo::class, 'intro_video_id');
    }

    public function closingVideo(): BelongsTo
    {
        return $this->belongsTo(Nr1OrientationVideo::class, 'closing_video_id');
    }

    /**
     * Campanhas V11 (talents39) não coletam faixa etária nem tempo de casa; as antigas mantêm o dado.
     */
    public function collectsDemographics(): bool
    {
        // Consulta direta: não carrega relações no model, que vai inteiro para a página pública.
        $methodCode = SurveyMethodVersion::query()->whereKey($this->method_version_id)->value('code');
        $instrumentCode = SurveyInstrumentVersion::query()->whereKey($this->instrument_version_id)->value('instrument_code');

        return $methodCode !== SurveyMethodVersion::CODE_TALENTS39_V1
            && $instrumentCode !== Nr1InstrumentMatrix::CODE_TALENTS39;
    }

    public function hasReconstructedAnswers(): bool
    {
        return $this->answers_reconstructed_at !== null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SurveyTemplate::class, 'survey_template_id');
    }

    public function methodVersion(): BelongsTo
    {
        return $this->belongsTo(SurveyMethodVersion::class, 'method_version_id');
    }

    public function instrumentVersion(): BelongsTo
    {
        return $this->belongsTo(SurveyInstrumentVersion::class, 'instrument_version_id');
    }

    public function campaignRegistration(): HasOne
    {
        return $this->hasOne(SurveyCampaignRegistration::class);
    }

    public function responses(): HasMany
    {
        return $this->hasMany(SurveyResponse::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(SurveyResult::class);
    }

    /** Links por público do NR-1 (Time e Líderes). O link «Gestão» do empresário não conta aqui: ver managementLink(). */
    public function audienceLinks(): HasMany
    {
        return $this->hasMany(SurveyAudienceLink::class)->whereIn('audience', SurveyAudienceLink::AUDIENCES);
    }

    /** Link do empresário (público «Gestão»), criado sob demanda pela jornada da empresa. */
    public function managementLink(): HasMany
    {
        return $this->hasMany(SurveyAudienceLink::class)->where('audience', SurveyAudienceLink::AUDIENCE_MANAGEMENT);
    }

    public function groupResults(): HasMany
    {
        return $this->hasMany(SurveyGroupResult::class);
    }

    public function insights(): HasMany
    {
        return $this->hasMany(SurveyInsight::class);
    }

    public function actionPlans(): HasMany
    {
        return $this->hasMany(ActionPlan::class);
    }

    public function completedResponses(): HasMany
    {
        return $this->responses()->whereNotNull('completed_at');
    }

    public function aiAnalyses(): HasMany
    {
        return $this->hasMany(AiAnalysis::class);
    }

    public function nr1Reports(): HasMany
    {
        return $this->hasMany(SurveyNr1Report::class);
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * Regra única para exibição e envio da pesquisa pública (evita POST direto fora da janela).
     *
     * @return 'inactive'|'not_started'|'ended'|null null = aceita participação
     */
    public function publicParticipationClosureReason(?Carbon $at = null): ?string
    {
        $at ??= now();

        if ($this->status !== 'active') {
            return 'inactive';
        }

        if ($this->starts_at && $at->lt($this->starts_at)) {
            return 'not_started';
        }

        if ($this->ends_at && $at->gt($this->ends_at)) {
            return 'ended';
        }

        return null;
    }

    /**
     * Campanha V11 (método talents39_v1): usa o fluxo de revisão e os dois documentos finais
     * (relatório executivo; relatório técnico + plano). As antigas mantêm os documentos que já têm.
     */
    public function usesReviewFlow(): bool
    {
        // Consulta direta: não carrega relações no model, que vai inteiro para páginas públicas.
        return SurveyMethodVersion::query()->whereKey($this->method_version_id)->value('code') === SurveyMethodVersion::CODE_TALENTS39_V1;
    }

    public function acceptsPublicResponses(?Carbon $at = null): bool
    {
        return $this->publicParticipationClosureReason($at) === null;
    }
}
