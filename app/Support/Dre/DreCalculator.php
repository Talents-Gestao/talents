<?php

declare(strict_types=1);

namespace App\Support\Dre;

use App\Enums\DreGroup;

/**
 * Fonte única do resultado do DRE gerencial (PRD 7.10.9): totais por grupo, os 5 subtotais, a receita por linha de
 * serviço, a análise vertical e as margens. Tela, gráficos, PDF e Excel leem daqui (via DreReportBuilder); nenhum
 * subtotal é digitado ou gravado. Tudo em centavos inteiros: nada de float no dinheiro.
 *
 * Ordem fixa: Receitas − Devoluções − Impostos = Receita líquida − Custos = Lucro bruto − Despesas administrativas
 * = Lucro 1 − Investimentos = Lucro 2 − Despesas da diretoria = Lucro líquido.
 *
 * Linhas de entrada: arrays com `group` (DreGroup ou valor), `amount_cents`, e, conforme o uso, `year`, `month`,
 * `account_id` e `service_line_id`.
 */
final class DreCalculator
{
    public const GROSS_REVENUE = 'gross_revenue';

    public const NET_REVENUE = 'net_revenue';

    public const GROSS_PROFIT = 'gross_profit';

    public const PROFIT_1 = 'profit_1';

    public const PROFIT_2 = 'profit_2';

    public const NET_PROFIT = 'net_profit';

    /** Chave da receita sem linha de serviço («Outras receitas») na abertura por linha. */
    public const OTHER_REVENUE = 'other';

    /** Subtotal calculado logo depois de cada grupo (os demais grupos não fecham subtotal). */
    private const SUBTOTAL_AFTER = [
        'taxes' => self::NET_REVENUE,
        'costs' => self::GROSS_PROFIT,
        'administrative_expenses' => self::PROFIT_1,
        'investments' => self::PROFIT_2,
        'director_expenses' => self::NET_PROFIT,
    ];

    /**
     * Soma por grupo (sempre os 7, zero quando vazio). Com período, só os meses dele entram.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array<string, int> valor do grupo => centavos (positivo)
     */
    public static function groupTotals(iterable $rows, ?DrePeriod $period = null): array
    {
        $totals = array_fill_keys(array_map(fn (DreGroup $g) => $g->value, DreGroup::cases()), 0);

        foreach (self::filter($rows, $period) as $row) {
            $totals[self::groupOf($row)->value] += (int) $row['amount_cents'];
        }

        return $totals;
    }

    /**
     * Os 5 subtotais (e a receita bruta), com sinal: negativo é prejuízo.
     *
     * @param  array<string, int>  $groupTotals
     * @return array<string, int>
     */
    public static function subtotals(array $groupTotals): array
    {
        $get = fn (DreGroup $g): int => (int) ($groupTotals[$g->value] ?? 0);

        $gross = $get(DreGroup::Revenue);
        $net = $gross - $get(DreGroup::Returns) - $get(DreGroup::Taxes);
        $grossProfit = $net - $get(DreGroup::Costs);
        $profit1 = $grossProfit - $get(DreGroup::AdministrativeExpenses);
        $profit2 = $profit1 - $get(DreGroup::Investments);
        $netProfit = $profit2 - $get(DreGroup::DirectorExpenses);

        return [
            self::GROSS_REVENUE => $gross,
            self::NET_REVENUE => $net,
            self::GROSS_PROFIT => $grossProfit,
            self::PROFIT_1 => $profit1,
            self::PROFIT_2 => $profit2,
            self::NET_PROFIT => $netProfit,
        ];
    }

    /**
     * Linhas do demonstrativo na ordem fixa: grupo (valor positivo; `signed_cents` com o efeito no resultado) e
     * subtotal (com sinal). `av_tenths`: análise vertical sobre a receita líquida, em décimos de ponto percentual
     * (null quando a receita líquida é zero).
     *
     * @param  array<string, int>  $groupTotals
     * @return list<array{key: string, kind: string, label: string, group: ?string, amount_cents: int, signed_cents: int, av_tenths: ?int}>
     */
    public static function statement(array $groupTotals): array
    {
        $subtotals = self::subtotals($groupTotals);
        $net = $subtotals[self::NET_REVENUE];
        $rows = [];

        foreach (DreGroup::cases() as $group) {
            $amount = (int) ($groupTotals[$group->value] ?? 0);
            $rows[] = [
                'key' => $group->value,
                'kind' => 'group',
                'label' => ($group->sign() > 0 ? '(+) ' : '(−) ').$group->label(),
                'group' => $group->value,
                'amount_cents' => $amount,
                'signed_cents' => $amount * $group->sign(),
                'av_tenths' => DrePercent::tenths($amount, $net),
            ];

            $subtotalKey = self::SUBTOTAL_AFTER[$group->value] ?? null;
            if ($subtotalKey !== null) {
                $rows[] = [
                    'key' => $subtotalKey,
                    'kind' => 'subtotal',
                    'label' => '(=) '.self::subtotalLabel($subtotalKey),
                    'group' => null,
                    'amount_cents' => $subtotals[$subtotalKey],
                    'signed_cents' => $subtotals[$subtotalKey],
                    'av_tenths' => DrePercent::tenths($subtotals[$subtotalKey], $net),
                ];
            }
        }

        return $rows;
    }

    /**
     * Receita por linha de serviço (id da linha => centavos; sem linha em {@see OTHER_REVENUE}). Só receitas.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array<int|string, int>
     */
    public static function revenueByServiceLine(iterable $rows, ?DrePeriod $period = null): array
    {
        $byLine = [];
        foreach (self::filter($rows, $period) as $row) {
            if (self::groupOf($row) !== DreGroup::Revenue) {
                continue;
            }
            $key = $row['service_line_id'] ?? null;
            $key = $key === null ? self::OTHER_REVENUE : (int) $key;
            $byLine[$key] = ($byLine[$key] ?? 0) + (int) $row['amount_cents'];
        }

        return $byLine;
    }

    /**
     * Soma por conta (id da conta => centavos).
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @return array<int, int>
     */
    public static function accountTotals(iterable $rows, ?DrePeriod $period = null): array
    {
        $byAccount = [];
        foreach (self::filter($rows, $period) as $row) {
            $id = (int) $row['account_id'];
            $byAccount[$id] = ($byAccount[$id] ?? 0) + (int) $row['amount_cents'];
        }

        return $byAccount;
    }

    /**
     * Margens e pesos (décimos de ponto percentual; null quando a base é zero).
     *
     * @param  array<string, int>  $groupTotals
     * @return array<string, ?int>
     */
    public static function margins(array $groupTotals): array
    {
        $s = self::subtotals($groupTotals);
        $net = $s[self::NET_REVENUE];

        return [
            'gross_margin' => DrePercent::tenths($s[self::GROSS_PROFIT], $net),
            'operating_margin' => DrePercent::tenths($s[self::PROFIT_1], $net),
            'margin_after_investments' => DrePercent::tenths($s[self::PROFIT_2], $net),
            'net_margin' => DrePercent::tenths($s[self::NET_PROFIT], $net),
            'tax_weight' => DrePercent::tenths((int) ($groupTotals[DreGroup::Taxes->value] ?? 0), $s[self::GROSS_REVENUE]),
        ];
    }

    public static function subtotalLabel(string $key): string
    {
        return match ($key) {
            self::GROSS_REVENUE => 'Receita bruta',
            self::NET_REVENUE => 'Receita líquida',
            self::GROSS_PROFIT => 'Lucro bruto',
            self::PROFIT_1 => 'Lucro 1 (resultado operacional)',
            self::PROFIT_2 => 'Lucro 2',
            self::NET_PROFIT => 'Lucro líquido',
        };
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     * @return iterable<array<string, mixed>>
     */
    private static function filter(iterable $rows, ?DrePeriod $period): iterable
    {
        foreach ($rows as $row) {
            if ($period === null || $period->contains((int) $row['year'], (int) $row['month'])) {
                yield $row;
            }
        }
    }

    /** @param array<string, mixed> $row */
    private static function groupOf(array $row): DreGroup
    {
        $group = $row['group'];

        return $group instanceof DreGroup ? $group : DreGroup::from((string) $group);
    }
}
