<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Support\Dre\DrePercent;
use App\Support\Dre\DrePeriod;

/**
 * Apresentação do DRE na tela: resumo, tabela única (mês, acumulado e mesmo mês do ano anterior) e o ano inteiro.
 * Não calcula o demonstrativo: cada número vem de um relatório do {@see DreReportBuilder}, o mesmo do PDF e do Excel.
 * A única conta feita aqui é o percentual e a variação das contas abertas, com o mesmo {@see DrePercent}.
 */
final class DreView
{
    public function __construct(private readonly DreReportBuilder $builder) {}

    /**
     * @param  array<string, mixed>  $report  relatório do mês escolhido
     * @param  array<string, mixed>  $ytdReport  relatório do acumulado do ano até esse mês
     * @return array<string, mixed>
     */
    public function build(array $report, array $ytdReport, DrePeriod $month): array
    {
        $ytd = DrePeriod::yearToDate($month->year, $month->month);
        $comparisons = array_column($report['comparisons'], null, 'key');

        return [
            // Faixa de destaque de cada posição do alternador (Mês, Acumulado do ano, Mesmo mês do ano anterior).
            'heroes' => [
                'month' => $this->hero($report, $comparisons['month_vs_previous']),
                'ytd' => $this->hero($ytdReport, $comparisons['ytd_vs_last_year']),
                'last_year' => $this->hero($report, $comparisons['month_vs_last_year']),
            ],
            'tables' => [
                'month' => $this->table($report, $this->builder->build($month->previousMonth()), $comparisons['month_vs_previous']),
                'ytd' => $this->table($ytdReport, $this->builder->build($ytd->samePeriodPreviousYear()), $comparisons['ytd_vs_last_year']),
                'last_year' => $this->table($report, $this->builder->build($month->samePeriodPreviousYear()), $comparisons['month_vs_last_year']),
            ],
        ];
    }

    /**
     * Os doze meses do ano, só leitura.
     *
     * @return array{year: int, months: list<string>, rows: list<array<string, mixed>>}
     */
    public function year(int $year): array
    {
        $reports = array_map(fn (int $m) => $this->builder->build(DrePeriod::month($year, $m)), range(1, 12));
        $rows = array_map(fn (array $row, int $i) => [
            'key' => $row['key'],
            'kind' => $row['kind'],
            'label' => $row['label'],
            'values' => array_map(fn (array $report) => [
                'amount' => $report['statement'][$i]['amount'],
                'negative' => $report['statement'][$i]['negative'],
            ], $reports),
        ], $reports[0]['statement'], array_keys($reports[0]['statement']));

        return [
            'year' => $year,
            'months' => array_map(fn (int $m) => mb_substr(ucfirst(DrePeriod::monthName($m)), 0, 3), range(1, 12)),
            'rows' => $rows,
        ];
    }

    /**
     * Lucro líquido em destaque (com margem e variação sobre a base do comparativo), três indicadores ao lado e os
     * demais recolhidos. Período sem lançamento: tudo «—», sem zeros nem variação de −100%.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $comparison
     * @return array<string, mixed>
     */
    private function hero(array $report, array $comparison): array
    {
        $indicators = array_column($report['indicators']['cards'], null, 'key');
        $profit = array_column($report['statement'], null, 'key')['net_profit'];
        $change = array_column($comparison['rows'], null, 'key')['net_profit'];
        $hasData = $report['has_data'];
        $dash = fn (array $card) => $hasData ? $card : [...$card, 'value' => '—', 'negative' => false];
        $diff = $hasData ? $change['diff_cents'] : null;

        return [
            'title' => $report['period']['title'],
            'has_data' => $hasData,
            'net_profit' => ['value' => $hasData ? $profit['amount'] : '—', 'negative' => $hasData && $profit['negative']],
            'net_margin' => $dash($indicators['net_margin']),
            'change' => [
                'base_title' => $comparison['base_title'],
                'diff' => $diff === null ? '—' : $change['diff'],
                'pct' => $diff === null ? '—' : $change['pct'],
                'direction' => $diff === null ? null : ($diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat')),
            ],
            'kpis' => array_map(fn (string $key) => $dash($indicators[$key]), ['net_revenue', 'gross_margin', 'tax_weight']),
            'more' => array_map($dash, array_values(array_filter(
                $report['indicators']['cards'],
                fn (array $card) => ! in_array($card['key'], ['net_revenue', 'net_margin', 'gross_margin', 'tax_weight'], true),
            ))),
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $comparison
     * @return array<string, mixed>
     */
    private function table(array $current, array $base, array $comparison): array
    {
        $compared = array_column($comparison['rows'], null, 'key');
        $baseRows = array_column($base['statement'], null, 'key');
        $hasBase = $comparison['base_has_data'];

        $rows = array_map(function (array $row) use ($compared, $baseRows, $current, $base, $hasBase) {
            $other = $baseRows[$row['key']];

            return [
                'key' => $row['key'],
                'kind' => $row['kind'],
                'label' => $row['label'],
                'amount' => $row['amount'],
                'negative' => $row['negative'],
                'share' => $row['av'],
                'base' => $compared[$row['key']]['base'],
                'base_negative' => $hasBase && $other['negative'],
                'change' => $compared[$row['key']]['pct'],
                'formula' => $row['formula'] ?? null,
                'children' => $row['kind'] === 'group' ? $this->children($row['key'], $current, $base, $hasBase) : [],
            ];
        }, $current['statement']);

        return [
            'current_title' => $comparison['current_title'],
            'base_title' => $comparison['base_title'],
            'base_has_data' => $hasBase,
            'base_partial' => $comparison['base_partial'],
            'rows' => $rows,
        ];
    }

    /**
     * Contas do tópico (em Receitas, as linhas de serviço) nos dois períodos, juntando o que só existe em um deles.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $base
     * @return list<array<string, mixed>>
     */
    private function children(string $group, array $current, array $base, bool $hasBase): array
    {
        $items = fn (array $report): array => $group === 'revenue'
            ? array_column($report['revenue_by_line']['rows'], null, 'key')
            : array_column(array_column($report['statement'], null, 'key')[$group]['children'], null, 'id');

        $now = $items($current);
        $before = $items($base);
        $net = array_column($current['statement'], 'amount_cents', 'key')['net_revenue'];

        $children = [];
        foreach ($now + $before as $key => $item) {
            $cents = $now[$key]['amount_cents'] ?? 0;
            $baseCents = $before[$key]['amount_cents'] ?? 0;
            $change = $hasBase ? DrePercent::variationTenths($cents, $baseCents) : null;

            $children[] = [
                'key' => (string) $key,
                'label' => $item['label'],
                'amount' => $now[$key]['amount'] ?? 'R$ 0,00',
                'share' => DrePercent::format(DrePercent::tenths($cents, $net)),
                'base' => $hasBase ? ($before[$key]['amount'] ?? 'R$ 0,00') : '—',
                'change' => ($change > 0 ? '+' : '').DrePercent::format($change),
            ];
        }

        return $children;
    }
}
