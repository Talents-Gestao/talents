<?php

namespace App\Models;

use App\Enums\StrategicCalendarViewPeriod;
use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'name',
        'slug',
        'price_monthly_cents',
        'max_employees',
        'max_surveys_per_year',
        'strategic_calendar_view_period',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'strategic_calendar_view_period' => StrategicCalendarViewPeriod::class,
        ];
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class)->withTimestamps();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
