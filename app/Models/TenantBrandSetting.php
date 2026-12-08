<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantBrand;
use Illuminate\Database\Eloquent\Model;

/**
 * Marca do inquilino editada pelo Owner (uma linha por banco). Lida por {@see TenantBrand} só fora do inquilino padrão.
 */
class TenantBrandSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'name',
        'legal_name',
        'primary_color',
        'secondary_color',
        'logo_path',
        'website',
        'contact_email',
        'mail_from_name',
        'reply_to_email',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => TenantBrand::forgetCache());
        static::deleted(fn () => TenantBrand::forgetCache());
    }
}
