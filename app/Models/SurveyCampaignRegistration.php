<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyCampaignRegistration extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'survey_id',
        'company_id',
        'unit_name',
        'process_name',
        'legal_name_snapshot',
        'cnpj_snapshot',
        'eligible_count',
        'eligible_source',
        'exposure_groups',
        'aep_summary',
        'observation_summary',
        'existing_controls',
        'technical_responsible_name',
        'technical_responsible_role',
        'technical_responsible_registration',
        'approving_organization_name',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'eligible_count' => 'integer',
            'exposure_groups' => 'array',
        ];
    }

    /**
     * Total de elegíveis da campanha e a fonte informada, nunca estimados. Só o modelo atual tem essa fonte fora do
     * antigo cadastro técnico: o card «Elegíveis cadastrados» da campanha (`campanha-nr1/elegiveis`), que grava nesta
     * tabela. No modelo anterior não há outra fonte, então a Adesão mostra só as respostas (sem percentual).
     *
     * @return array{count: ?int, source: ?string}
     */
    public static function eligibleFor(Survey $survey): array
    {
        if (! $survey->usesReviewFlow()) {
            return ['count' => null, 'source' => null];
        }

        $row = self::query()->where('survey_id', $survey->id)->first(['eligible_count', 'eligible_source']);

        return [
            'count' => $row?->eligible_count !== null ? (int) $row->eligible_count : null,
            'source' => filled($row?->eligible_source) ? (string) $row->eligible_source : null,
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
