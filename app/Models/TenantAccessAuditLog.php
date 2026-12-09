<?php

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use App\Tenancy\TenantAccessProvisioner;
use Illuminate\Database\Eloquent\Model;

/** Auditoria do provisionamento de Acessos entre inquilinos ({@see TenantAccessProvisioner}). */
class TenantAccessAuditLog extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    public const ACTION_PROVISIONED = 'provisioned';

    public const ACTION_UPDATED = 'updated';

    public const ACTION_DEACTIVATED = 'deactivated';

    public const ACTION_REACTIVATED = 'reactivated';

    public const ACTION_OWNER_CHANGED = 'owner_changed';

    public const ACTION_INVITATION_RESENT = 'invitation_resent';

    /** Catálogos do NR-1 copiados sozinhos para o inquilino (TenantCatalogCopier::ensureAutomatic; uma vez). */
    public const ACTION_CATALOGS_COPIED = 'catalogs_copied';

    /** Provisionamento, convite ou cópia de catálogos falhou (detalhe em `details`; a rotina tenta de novo). */
    public const ACTION_FAILED = 'failed';

    protected $fillable = [
        'target_tenant', 'action', 'company_id', 'source_user_id', 'target_user_id', 'actor_user_id', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
