<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Trilha de alterações financeiras: correções depois da baixa (ex.: data de pagamento),
 * pagamentos de comissão (com adiantamento) e devoluções.
 */
class FinanceAuditLog extends Model
{
    use BelongsToTenant;

    public const FIELD_PAID_AT = 'paid_at';

    /** Pagamento de comissão: old_value = liberável no momento, new_value = valor pago (centavos). */
    public const FIELD_COMMISSION_PAYMENT = 'commission_payment';

    /** Pagamento de comissão acima do liberável (adiantado antes do recebimento). */
    public const FIELD_COMMISSION_ADVANCE = 'commission_payment_advance';

    /** Devolução: cobrada, registrada (valor devolvido) ou assumida como perda. new_value em centavos. */
    public const FIELD_COMMISSION_REFUND_CHARGED = 'commission_refund_charged';

    public const FIELD_COMMISSION_REFUND_RETURNED = 'commission_refund_returned';

    public const FIELD_COMMISSION_REFUND_LOSS = 'commission_refund_loss';

    /** DRE: valor do lançamento (auditable = DreEntry; old/new em centavos). */
    public const FIELD_DRE_AMOUNT = 'dre_amount';

    /** DRE: mês fechado e reaberto (auditable = DreMonthClosing; new_value = «AAAA-MM»; reabertura com motivo). */
    public const FIELD_DRE_MONTH_CLOSED = 'dre_month_closed';

    /** DRE: importação de planilha, uma entrada por importação confirmada (auditable = usuário; new_value = quantos valores mudaram; motivo = resumo com o arquivo). */
    public const FIELD_DRE_IMPORT = 'dre_import';

    public const FIELD_DRE_MONTH_REOPENED = 'dre_month_reopened';

    /** DRE: contas e linhas de serviço (auditable = DreAccount/DreServiceLine; old/new = nome ou situação). */
    public const FIELD_DRE_ACCOUNT_CREATED = 'dre_account_created';

    public const FIELD_DRE_ACCOUNT_RENAMED = 'dre_account_renamed';

    public const FIELD_DRE_ACCOUNT_DEACTIVATED = 'dre_account_deactivated';

    public const FIELD_DRE_ACCOUNT_REACTIVATED = 'dre_account_reactivated';

    public const FIELD_DRE_ACCOUNT_DELETED = 'dre_account_deleted';

    public const FIELD_DRE_SERVICE_LINE_CREATED = 'dre_service_line_created';

    public const FIELD_DRE_SERVICE_LINE_RENAMED = 'dre_service_line_renamed';

    public const FIELD_DRE_SERVICE_LINE_DEACTIVATED = 'dre_service_line_deactivated';

    public const FIELD_DRE_SERVICE_LINE_REACTIVATED = 'dre_service_line_reactivated';

    protected $fillable = [
        'auditable_type',
        'auditable_id',
        'field',
        'old_value',
        'new_value',
        'user_id',
        'reason',
    ];

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
