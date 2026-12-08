<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Questionário de boas-vindas do empresário (PRD 7.14): um por usuário no inquilino. */
class PerceptionOnboardingResponse extends Model
{
    use BelongsToTenant;

    public const AUDIENCE_OWNER = 'owner';

    protected $fillable = ['user_id', 'company_id', 'audience', 'answers', 'video_completed', 'completed_at'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'video_completed' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
