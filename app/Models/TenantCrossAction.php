<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\RecordTenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Ação da equipe de um inquilino leitor (Talents) sobre dados de outro inquilino (PASSEG), gravada no inquilino dos
 * dados ({@see RecordTenantContext}). O autor fica em texto: o usuário não existe no inquilino dos dados.
 */
class TenantCrossAction extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_tenant_key',
        'actor_user_id',
        'actor_name',
        'actor_email',
        'method',
        'route_name',
        'path',
        'status',
    ];

    protected function casts(): array
    {
        return ['actor_user_id' => 'integer', 'status' => 'integer', 'created_at' => 'datetime'];
    }
}
