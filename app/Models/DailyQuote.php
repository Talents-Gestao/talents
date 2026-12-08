<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\MetamorfoseDailyQuote;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DailyQuote extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'number',
        'word',
        'phrase',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => MetamorfoseDailyQuote::forgetCache());
        static::deleted(fn () => MetamorfoseDailyQuote::forgetCache());
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
