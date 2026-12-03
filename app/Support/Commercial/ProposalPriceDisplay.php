<?php

namespace App\Support\Commercial;

use App\Models\CommercialProposal;
use App\Models\CommercialSale;
use App\Models\CommercialSaleInstallment;

/**
 * Como o preço da proposta é apresentado ao cliente (PDF e resumo da tela).
 *
 * Só leitura: não grava, não recalcula total, comissão nem venda.
 * - Recorrente: destaca o valor mensal; o total do período fica discreto.
 *   Sem valor mensal gravado, exibe total ÷ meses (sem gravar).
 * - Parcelada: destaca «Nx de R$ X»; o total fica discreto. A proposta não guarda número
 *   de parcelas: elas vêm da venda vinculada (pagamento único, não misto), quando a soma bate com o total.
 * - Demais: destaca o total.
 */
final class ProposalPriceDisplay
{
    public const MODE_RECURRING = 'recurring';

    public const MODE_INSTALLMENTS = 'installments';

    public const MODE_SINGLE = 'single';

    private function __construct(
        public readonly string $mode,
        public readonly int $totalCents,
        public readonly int $months = 0,
        public readonly int $monthlyCents = 0,
        public readonly bool $monthlyDerived = false,
        public readonly int $installmentsCount = 1,
        public readonly int $installmentCents = 0,
        public readonly int $firstInstallmentCents = 0,
    ) {}

    public static function forProposal(CommercialProposal $proposal): self
    {
        $total = (int) $proposal->total_final_cents;
        $months = (int) $proposal->recurring_months;

        if ($proposal->is_recurring && $months > 0) {
            $monthly = (int) $proposal->recurring_monthly_cents;

            if ($monthly > 0) {
                return new self(self::MODE_RECURRING, $months * $monthly, $months, $monthly);
            }

            if ($total > 0) {
                return new self(self::MODE_RECURRING, $total, $months, (int) round($total / $months), true);
            }
        }

        $installments = self::saleInstallments($proposal, $total);
        if ($installments !== null) {
            $count = count($installments);

            return new self(
                self::MODE_INSTALLMENTS,
                $total,
                installmentsCount: $count,
                installmentCents: $installments[$count - 1],
                firstInstallmentCents: $installments[0],
            );
        }

        return new self(self::MODE_SINGLE, $total);
    }

    public function isRecurring(): bool
    {
        return $this->mode === self::MODE_RECURRING;
    }

    public function isInstallments(): bool
    {
        return $this->mode === self::MODE_INSTALLMENTS;
    }

    /** Primeira parcela maior que as demais (resto da divisão vai para a 1ª). */
    public function hasUnevenFirstInstallment(): bool
    {
        return $this->isInstallments() && $this->firstInstallmentCents !== $this->installmentCents;
    }

    public function monthsLabel(): string
    {
        return $this->months.' '.($this->months === 1 ? 'mês' : 'meses');
    }

    public static function brl(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }

    /**
     * Valor de uma linha de serviço como aparece ao cliente: em recorrente, o mensal do item.
     */
    public function lineCents(int $lineCents): int
    {
        if (! $this->isRecurring() || $this->months < 1) {
            return $lineCents;
        }

        return (int) round($lineCents / $this->months);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'total_cents' => $this->totalCents,
            'months' => $this->months,
            'monthly_cents' => $this->monthlyCents,
            'monthly_derived' => $this->monthlyDerived,
            'installments_count' => $this->installmentsCount,
            'installment_cents' => $this->installmentCents,
            'first_installment_cents' => $this->firstInstallmentCents,
        ];
    }

    /**
     * Valores das parcelas ativas da venda vinculada, em ordem; null quando não há parcelamento a destacar.
     *
     * @return list<int>|null
     */
    private static function saleInstallments(CommercialProposal $proposal, int $total): ?array
    {
        if (! $proposal->exists || $total < 1) {
            return null;
        }

        $sale = $proposal->relationLoaded('sale') ? $proposal->sale : $proposal->sale()->first();
        if (! $sale instanceof CommercialSale
            || $sale->is_recurring
            || $sale->status === CommercialSale::STATUS_CANCELADA
            || $sale->payment_method === 'misto') {
            return null;
        }

        $amounts = $sale->installments()
            ->where('status', '!=', CommercialSaleInstallment::STATUS_CANCELADO)
            ->orderBy('number')
            ->pluck('amount_cents')
            ->map(fn ($cents) => (int) $cents)
            ->values()
            ->all();

        if (count($amounts) < 2 || array_sum($amounts) !== $total) {
            return null;
        }

        return $amounts;
    }
}
