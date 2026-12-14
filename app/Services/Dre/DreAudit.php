<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Models\FinanceAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Trilha do DRE em finance_audit_logs (quem, valor anterior e novo, motivo, data e hora). */
final class DreAudit
{
    public static function record(Model $auditable, string $field, ?string $old, ?string $new, ?User $user, ?string $reason = null): void
    {
        FinanceAuditLog::query()->create([
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
            'user_id' => $user?->id,
            'reason' => $reason,
        ]);
    }
}
