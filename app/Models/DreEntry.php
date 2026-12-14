<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Dre\DreEntryWriter;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valor de uma conta do DRE num mês (competência), em centavos e sempre positivo. Gravado só por
 * {@see DreEntryWriter} (upsert idempotente, mês fechado recusa, auditoria).
 */
class DreEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'company_id',
        'account_id',
        'service_line_id',
        'year',
        'month',
        'amount_cents',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'amount_cents' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(DreAccount::class, 'account_id');
    }

    public function serviceLine(): BelongsTo
    {
        return $this->belongsTo(DreServiceLine::class, 'service_line_id');
    }
}
