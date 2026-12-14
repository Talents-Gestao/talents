<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DreGroup;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conta do DRE dentro de um grupo fixo ({@see DreGroup}). Conta de receita aponta para a linha de serviço
 * (nula em «Outras receitas»). Com lançamento, só é desativada.
 */
class DreAccount extends Model
{
    use BelongsToTenant;

    /** Mesmo padrão do banco, já no modelo recém-criado. */
    protected $attributes = [
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected $fillable = [
        'group',
        'name',
        'service_line_id',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'group' => DreGroup::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function serviceLine(): BelongsTo
    {
        return $this->belongsTo(DreServiceLine::class, 'service_line_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(DreEntry::class, 'account_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
