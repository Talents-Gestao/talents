<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HiringProcessStage;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HiringProcess extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'company_id',
        'commercial_proposal_id',
        'title',
        'current_stage',
        'notes',
        'notes_at',
        'candidates_count',
        'candidates_count_at',
        'sort_order',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'current_stage' => HiringProcessStage::class,
            'notes_at' => 'datetime',
            'candidates_count' => 'integer',
            'candidates_count_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function commercialProposal(): BelongsTo
    {
        return $this->belongsTo(CommercialProposal::class, 'commercial_proposal_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(HiringProcessComment::class)->orderBy('created_at');
    }

    public function stageEntries(): HasMany
    {
        return $this->hasMany(HiringProcessStageEntry::class);
    }

    /** Vagas do processo (uso interno da Talents; nunca enviadas ao portal). */
    public function vacancies(): HasMany
    {
        return $this->hasMany(HiringVacancy::class);
    }
}
