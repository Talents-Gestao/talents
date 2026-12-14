<?php

declare(strict_types=1);

namespace Tests\Unit\Dre;

use App\Enums\DreGroup;
use App\Support\Dre\DreCalculator;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePeriod;
use PHPUnit\Framework\TestCase;

/**
 * DRE gerencial (PRD 7.10.8): subtotais na ordem fixa com valores calculados à mão, bordas (receita zero, prejuízo,
 * investimento maior que o Lucro 1, pró-labore sem receita), períodos e receita por linha de serviço.
 */
class DreCalculatorTest extends TestCase
{
    private const NR1 = 1;

    private const CONTRATACAO = 2;

    private const DIRECIONAMENTO = 3;

    /**
     * Exemplo calculado à mão (março de 2026):
     *   Receitas 100.000,00 (NR-1 50.000 + Contratação 30.000 + Direcionamento 20.000)
     *   − Devoluções 2.000,00 − Impostos 6.000,00              = Receita líquida 92.000,00
     *   − Custos 40.000,00                                      = Lucro bruto     52.000,00
     *   − Despesas administrativas 15.000,00                    = Lucro 1         37.000,00
     *   − Investimentos 5.000,00                                = Lucro 2         32.000,00
     *   − Despesas da diretoria 12.000,00                       = Lucro líquido   20.000,00
     *
     * @return list<array<string, mixed>>
     */
    private function example(int $year = 2026, int $month = 3): array
    {
        return [
            $this->row(DreGroup::Revenue, 5_000_000, $year, $month, 1, self::NR1),
            $this->row(DreGroup::Revenue, 3_000_000, $year, $month, 2, self::CONTRATACAO),
            $this->row(DreGroup::Revenue, 2_000_000, $year, $month, 3, self::DIRECIONAMENTO),
            $this->row(DreGroup::Returns, 200_000, $year, $month, 4),
            $this->row(DreGroup::Taxes, 600_000, $year, $month, 5),
            $this->row(DreGroup::Costs, 4_000_000, $year, $month, 6),
            $this->row(DreGroup::AdministrativeExpenses, 1_500_000, $year, $month, 7),
            $this->row(DreGroup::Investments, 500_000, $year, $month, 8),
            $this->row(DreGroup::DirectorExpenses, 1_200_000, $year, $month, 9),
        ];
    }

    /** @return array<string, mixed> */
    private function row(DreGroup $group, int $cents, int $year = 2026, int $month = 3, int $account = 1, ?int $line = null): array
    {
        return ['group' => $group, 'amount_cents' => $cents, 'year' => $year, 'month' => $month, 'account_id' => $account, 'service_line_id' => $line];
    }

    public function test_each_subtotal_in_the_fixed_order_matches_the_hand_calculation(): void
    {
        $subtotals = DreCalculator::subtotals(DreCalculator::groupTotals($this->example()));

        $this->assertSame([
            'gross_revenue' => 10_000_000,
            'net_revenue' => 9_200_000,
            'gross_profit' => 5_200_000,
            'profit_1' => 3_700_000,
            'profit_2' => 3_200_000,
            'net_profit' => 2_000_000,
        ], $subtotals);
    }

    public function test_statement_rows_follow_the_dre_order_with_subtotals_and_vertical_analysis(): void
    {
        $rows = DreCalculator::statement(DreCalculator::groupTotals($this->example()));

        $this->assertSame([
            'revenue', 'returns', 'taxes', 'net_revenue', 'costs', 'gross_profit',
            'administrative_expenses', 'profit_1', 'investments', 'profit_2', 'director_expenses', 'net_profit',
        ], array_column($rows, 'key'));

        $byKey = array_column($rows, null, 'key');
        $this->assertSame('(+) Receitas', $byKey['revenue']['label']);
        $this->assertSame('(−) Impostos', $byKey['taxes']['label']);
        $this->assertSame('(=) Lucro 1 (resultado operacional)', $byKey['profit_1']['label']);
        $this->assertSame(-600_000, $byKey['taxes']['signed_cents']);
        $this->assertSame(600_000, $byKey['taxes']['amount_cents']);
        // AV% sobre a receita líquida (92.000): receita 108,7%; devoluções 2.000 ÷ 92.000 = 2,17% → 2,2%.
        $this->assertSame(1087, $byKey['revenue']['av_tenths']);
        $this->assertSame(22, $byKey['returns']['av_tenths']);
        $this->assertSame(1000, $byKey['net_revenue']['av_tenths']);
        // Lucro líquido 20.000 ÷ 92.000 = 21,739% → 21,7%.
        $this->assertSame(217, $byKey['net_profit']['av_tenths']);
    }

    public function test_margins_and_tax_weight(): void
    {
        $margins = DreCalculator::margins(DreCalculator::groupTotals($this->example()));

        // 52/92 = 56,52%; 37/92 = 40,22%; 32/92 = 34,78%; 20/92 = 21,74%; impostos 6/100 da receita bruta = 6,0%.
        $this->assertSame([
            'gross_margin' => 565,
            'operating_margin' => 402,
            'margin_after_investments' => 348,
            'net_margin' => 217,
            'tax_weight' => 60,
        ], $margins);
    }

    public function test_zero_revenue_never_divides_by_zero(): void
    {
        $totals = DreCalculator::groupTotals([$this->row(DreGroup::Costs, 10_000)]);

        $this->assertSame(array_fill_keys(['gross_margin', 'operating_margin', 'margin_after_investments', 'net_margin', 'tax_weight'], null), DreCalculator::margins($totals));
        foreach (DreCalculator::statement($totals) as $row) {
            $this->assertNull($row['av_tenths']);
        }
    }

    public function test_loss_is_negative(): void
    {
        $totals = DreCalculator::groupTotals([
            $this->row(DreGroup::Revenue, 1_000_000),
            $this->row(DreGroup::Costs, 1_500_000),
        ]);

        $subtotals = DreCalculator::subtotals($totals);
        $this->assertSame(-500_000, $subtotals['gross_profit']);
        $this->assertSame(-500_000, $subtotals['net_profit']);
        $this->assertSame(-500, DreCalculator::margins($totals)['net_margin']);
        $this->assertSame('-R$ 5.000,00', DreMoney::format($subtotals['net_profit']));
    }

    public function test_investment_larger_than_profit_1_makes_profit_2_negative(): void
    {
        $subtotals = DreCalculator::subtotals(DreCalculator::groupTotals([
            $this->row(DreGroup::Revenue, 1_000_000),
            $this->row(DreGroup::AdministrativeExpenses, 300_000),
            $this->row(DreGroup::Investments, 900_000),
        ]));

        $this->assertSame(700_000, $subtotals['profit_1']);
        $this->assertSame(-200_000, $subtotals['profit_2']);
        $this->assertSame(-200_000, $subtotals['net_profit']);
    }

    public function test_director_expenses_without_revenue(): void
    {
        $subtotals = DreCalculator::subtotals(DreCalculator::groupTotals([
            $this->row(DreGroup::DirectorExpenses, 800_000),
        ]));

        $this->assertSame(0, $subtotals['net_revenue']);
        $this->assertSame(0, $subtotals['profit_2']);
        $this->assertSame(-800_000, $subtotals['net_profit']);
    }

    public function test_only_one_group_filled(): void
    {
        $totals = DreCalculator::groupTotals([$this->row(DreGroup::Taxes, 12_345)]);

        $this->assertSame(12_345, $totals['taxes']);
        $this->assertSame(0, $totals['revenue']);
        $this->assertSame(-12_345, DreCalculator::subtotals($totals)['net_revenue']);
        $this->assertSame(-12_345, DreCalculator::subtotals($totals)['net_profit']);
    }

    public function test_year_without_data_is_all_zero(): void
    {
        $totals = DreCalculator::groupTotals([]);

        $this->assertCount(7, $totals);
        $this->assertSame([0], array_values(array_unique($totals)));
        $this->assertSame([0], array_values(array_unique(DreCalculator::subtotals($totals))));
    }

    public function test_single_month_versus_year_to_date_and_months_without_entries(): void
    {
        // Janeiro e março preenchidos; fevereiro sem lançamento.
        $rows = [...$this->example(2026, 1), ...$this->example(2026, 3)];

        $january = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::month(2026, 1)));
        $february = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::month(2026, 2)));
        $ytdMarch = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::yearToDate(2026, 3)));
        $ytdFebruary = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::yearToDate(2026, 2)));
        $q1 = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::quarter(2026, 1)));

        $this->assertSame(2_000_000, $january['net_profit']);
        $this->assertSame(0, $february['net_profit']);
        $this->assertSame(4_000_000, $ytdMarch['net_profit']);
        $this->assertSame(2_000_000, $ytdFebruary['net_profit']);
        $this->assertSame($ytdMarch, $q1);
    }

    public function test_year_total_equals_sum_of_months(): void
    {
        $rows = [];
        foreach (range(1, 12) as $month) {
            $rows[] = $this->row(DreGroup::Revenue, 100_000 + $month * 1_001, 2026, $month);
            $rows[] = $this->row(DreGroup::Costs, 50_003 * $month, 2026, $month);
        }

        $sumOfMonths = array_fill_keys(array_keys(DreCalculator::subtotals([])), 0);
        foreach (range(1, 12) as $month) {
            foreach (DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::month(2026, $month))) as $key => $value) {
                $sumOfMonths[$key] += $value;
            }
        }

        $this->assertSame($sumOfMonths, DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::yearToDate(2026, 12))));
        // Ano de outro exercício não entra.
        $this->assertSame(0, DreCalculator::groupTotals($rows, DrePeriod::yearToDate(2025, 12))['revenue']);
    }

    public function test_cents_are_exact(): void
    {
        $rows = [];
        foreach (range(1, 10) as $i) {
            $rows[] = $this->row(DreGroup::Revenue, 1, 2026, 3, $i); // 10 × R$ 0,01
        }
        $rows[] = $this->row(DreGroup::Taxes, 3);

        $subtotals = DreCalculator::subtotals(DreCalculator::groupTotals($rows));
        $this->assertSame(10, $subtotals['gross_revenue']);
        $this->assertSame(7, $subtotals['net_revenue']);
        $this->assertSame('R$ 0,07', DreMoney::format($subtotals['net_revenue']));
        // Impostos 3 ÷ 10 = 30,0% da receita bruta.
        $this->assertSame(300, DreCalculator::margins(DreCalculator::groupTotals($rows))['tax_weight']);
    }

    public function test_very_large_values_stay_exact(): void
    {
        $max = 99_999_999_999; // R$ 999.999.999,99 por conta e mês
        $rows = [];
        foreach (range(1, 12) as $month) {
            foreach (range(1, 20) as $account) {
                $rows[] = $this->row(DreGroup::Revenue, $max, 2026, $month, $account);
            }
            $rows[] = $this->row(DreGroup::Costs, 1, 2026, $month);
        }

        $subtotals = DreCalculator::subtotals(DreCalculator::groupTotals($rows, DrePeriod::yearToDate(2026, 12)));
        $this->assertSame(23_999_999_999_760, $subtotals['gross_revenue']);
        $this->assertSame(23_999_999_999_748, $subtotals['gross_profit']);
        $this->assertSame('R$ 239.999.999.997,48', DreMoney::format($subtotals['gross_profit']));
        $this->assertSame(1000, DreCalculator::margins(DreCalculator::groupTotals($rows))['gross_margin']);
    }

    public function test_revenue_in_only_one_service_line(): void
    {
        $byLine = DreCalculator::revenueByServiceLine([
            $this->row(DreGroup::Revenue, 750_000, 2026, 3, 1, self::NR1),
            $this->row(DreGroup::Costs, 100_000),
        ]);

        $this->assertSame([self::NR1 => 750_000], $byLine);
    }

    public function test_sum_of_service_lines_equals_total_revenue_including_other_revenue(): void
    {
        $rows = [
            ...$this->example(),
            $this->row(DreGroup::Revenue, 12_345, 2026, 3, 10), // «Outras receitas», sem linha
        ];

        $byLine = DreCalculator::revenueByServiceLine($rows);
        $total = DreCalculator::groupTotals($rows)['revenue'];

        $this->assertSame([self::NR1 => 5_000_000, self::CONTRATACAO => 3_000_000, self::DIRECIONAMENTO => 2_000_000, DreCalculator::OTHER_REVENUE => 12_345], $byLine);
        $this->assertSame($total, array_sum($byLine));
        // Devoluções e impostos não são classificados por linha.
        $this->assertSame(10_012_345, $total);
    }

    public function test_account_totals(): void
    {
        $rows = [...$this->example(2026, 1), ...$this->example(2026, 2)];

        $this->assertSame(10_000_000, DreCalculator::accountTotals($rows)[1]);
        $this->assertSame(5_000_000, DreCalculator::accountTotals($rows, DrePeriod::month(2026, 2))[1]);
    }
}
