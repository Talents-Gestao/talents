<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FinancePayableStatus;
use App\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancePayable extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'title',
        'supplier_name',
        'amount_cents',
        'due_date',
        'status',
        'payment_method_id',
        'bank_account_id',
        'paid_at',
        'paid_amount_cents',
        'notes',
        'created_by',
        'is_recurring',
        'recurring_months',
        'recurring_index',
        'recurring_group_id',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'paid_amount_cents' => 'integer',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'status' => FinancePayableStatus::class,
            'is_recurring' => 'boolean',
            'recurring_months' => 'integer',
            'recurring_index' => 'integer',
        ];
    }

    public function recurringLabel(): ?string
    {
        if (! $this->is_recurring) {
            return null;
        }

        $months = (int) ($this->recurring_months ?? 0);
        $index = (int) ($this->recurring_index ?? 0);

        if ($months > 0 && $index > 0) {
            return 'Recorrente · Mês '.$index.'/'.$months;
        }

        return 'Recorrente';
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(FinancePaymentMethod::class, 'payment_method_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(FinanceBankAccount::class, 'bank_account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Origem comissão: lançamento gerado por um pagamento de comissão. Fica travado em
     * Contas a pagar; correção só excluindo o último pagamento em Financeiro → Comissões.
     */
    public function commissionPayment(): BelongsTo
    {
        return $this->belongsTo(CommercialCommissionPayment::class, 'commission_payment_id');
    }

    public function isCommissionOrigin(): bool
    {
        return $this->commission_payment_id !== null;
    }

    public function isPaid(): bool
    {
        return $this->status === FinancePayableStatus::Paid;
    }

    /**
     * @param  CarbonInterface  $paidAt  Ver App\Support\Finance\FinancePaymentDate::toPaidAt().
     */
    public function markPaid(
        CarbonInterface $paidAt,
        ?int $paidAmountCents = null,
        ?int $paymentMethodId = null,
        ?int $bankAccountId = null,
    ): void {
        $this->update([
            'status' => FinancePayableStatus::Paid,
            'paid_at' => $paidAt,
            'paid_amount_cents' => $paidAmountCents ?? $this->amount_cents,
            'payment_method_id' => $paymentMethodId ?? $this->payment_method_id,
            'bank_account_id' => $bankAccountId ?? $this->bank_account_id,
        ]);
    }
}
