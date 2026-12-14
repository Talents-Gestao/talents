<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreServiceLine;
use App\Support\Dre\DreCalculator;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePercent;
use App\Support\Dre\DrePeriod;

/**
 * Séries dos gráficos do DRE: janeiro até o último mês do período escolhido, no mesmo ano; a composição de custos e
 * despesas é a do período. Os cálculos vêm do {@see DreCalculator}; `values` (número) serve só para desenhar e
 * `formatted` é o texto exibido no tooltip e na tabela, igual ao do demonstrativo.
 */
final class DreChartData
{
    /** Acima disto, as linhas de serviço restantes viram «Demais linhas» (a paleta não repete cor). */
    private const MAX_LINE_SERIES = 5;

    private const COMPOSITION_GROUPS = [
        DreGroup::Costs,
        DreGroup::AdministrativeExpenses,
        DreGroup::Investments,
        DreGroup::DirectorExpenses,
    ];

    private const MARGINS = [
        'gross_margin' => 'Margem bruta',
        'operating_margin' => 'Margem operacional',
        'margin_after_investments' => 'Margem após investimentos',
        'net_margin' => 'Margem líquida',
    ];

    /** @return array<string, mixed> */
    public function build(DrePeriod $period): array
    {
        $rows = $this->rows($period->year);
        $months = range(1, $period->lastMonth());
        $periods = array_map(fn (int $m) => DrePeriod::month($period->year, $m), $months);
        $totals = array_map(fn (DrePeriod $p) => DreCalculator::groupTotals($rows, $p), $periods);
        $subtotals = array_map(fn (array $t) => DreCalculator::subtotals($t), $totals);

        return [
            'year' => $period->year,
            'months' => array_map(fn (int $m) => mb_substr(ucfirst(DrePeriod::monthName($m)), 0, 3), $months),
            'has_data' => collect($rows)->contains(fn (array $r) => in_array($r['month'], $months, true)),
            'result' => ['series' => [
                $this->moneySeries('Receita líquida', array_column($subtotals, DreCalculator::NET_REVENUE)),
                $this->moneySeries('Lucro líquido', array_column($subtotals, DreCalculator::NET_PROFIT)),
            ]],
            'revenue_by_line' => ['series' => $this->lineSeries($rows, $periods)],
            'composition' => $this->composition($rows, $period),
            'margins' => ['series' => $this->marginSeries($totals)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(int $year): array
    {
        $groups = DreAccount::query()->get(['id', 'group'])->mapWithKeys(fn (DreAccount $a) => [$a->id => $a->group])->all();

        return DreEntry::query()
            ->whereNull('company_id')
            ->where('year', $year)
            ->where('amount_cents', '>', 0)
            ->get(['account_id', 'service_line_id', 'year', 'month', 'amount_cents'])
            ->filter(fn (DreEntry $e) => isset($groups[$e->account_id]))
            ->map(fn (DreEntry $e) => [
                'group' => $groups[$e->account_id],
                'account_id' => $e->account_id,
                'service_line_id' => $e->service_line_id,
                'year' => $e->year,
                'month' => $e->month,
                'amount_cents' => $e->amount_cents,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $cents
     * @return array{name: string, values: list<float>, formatted: list<string>}
     */
    private function moneySeries(string $name, array $cents): array
    {
        return [
            'name' => $name,
            'values' => array_map(fn (int $c) => $c / 100, $cents),
            'formatted' => array_map(fn (int $c) => DreMoney::format($c), $cents),
        ];
    }

    /**
     * Ordem fixa pelo cadastro das linhas (a cor acompanha a linha); «Outras receitas» por último.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<DrePeriod>  $periods
     * @return list<array<string, mixed>>
     */
    private function lineSeries(array $rows, array $periods): array
    {
        $byMonth = array_map(fn (DrePeriod $p) => DreCalculator::revenueByServiceLine($rows, $p), $periods);
        $valuesOf = fn (int|string $key): array => array_map(fn (array $m) => $m[$key] ?? 0, $byMonth);

        $series = [];
        foreach (DreServiceLine::query()->ordered()->get() as $line) {
            $values = $valuesOf($line->id);
            if (array_sum($values) === 0 && ! $line->is_active) {
                continue;
            }
            $series[] = ['name' => $line->name, 'cents' => $values];
        }

        if (count($series) > self::MAX_LINE_SERIES) {
            $rest = array_splice($series, self::MAX_LINE_SERIES - 1);
            $series[] = [
                'name' => 'Demais linhas',
                'cents' => array_map(fn (int $i) => array_sum(array_map(fn (array $s) => $s['cents'][$i], $rest)), array_keys($periods)),
            ];
        }

        $other = $valuesOf(DreCalculator::OTHER_REVENUE);
        if (array_sum($other) > 0) {
            $series[] = ['name' => 'Outras receitas', 'cents' => $other];
        }

        return array_map(fn (array $s) => $this->moneySeries($s['name'], $s['cents']), $series);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function composition(array $rows, DrePeriod $period): array
    {
        $totals = DreCalculator::groupTotals($rows, $period);
        $cents = array_map(fn (DreGroup $g) => $totals[$g->value], self::COMPOSITION_GROUPS);
        $total = array_sum($cents);

        return [
            'period' => $period->title(),
            'has_data' => $total > 0,
            'total' => DreMoney::format($total),
            'labels' => array_map(fn (DreGroup $g) => $g->label(), self::COMPOSITION_GROUPS),
            'values' => array_map(fn (int $c) => $c / 100, $cents),
            'formatted' => array_map(fn (int $c) => DreMoney::format($c), $cents),
            'shares' => array_map(fn (int $c) => DrePercent::format(DrePercent::tenths($c, $total)), $cents),
        ];
    }

    /**
     * Mês sem receita líquida fica sem ponto (null) no gráfico e «—» na tabela.
     *
     * @param  list<array<string, int>>  $totals
     * @return list<array<string, mixed>>
     */
    private function marginSeries(array $totals): array
    {
        $margins = array_map(fn (array $t) => DreCalculator::margins($t), $totals);

        $series = [];
        foreach (self::MARGINS as $key => $name) {
            $tenths = array_column($margins, $key);
            $series[] = [
                'name' => $name,
                'values' => array_map(fn (?int $v) => $v === null ? null : $v / 10, $tenths),
                'formatted' => array_map(fn (?int $v) => DrePercent::format($v), $tenths),
            ];
        }

        return $series;
    }
}
