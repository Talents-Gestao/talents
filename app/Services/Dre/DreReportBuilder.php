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
 * Monta o relatório do DRE de um período: um conjunto só de dados, já formatado no servidor, que a tela, o PDF e o
 * Excel leem igual (os mesmos números nos três). Todo cálculo vem do {@see DreCalculator}.
 *
 * - statement: demonstrativo na ordem fixa, com contas abertas sob cada grupo, AV% (sobre a receita líquida) e AH%
 *   (modo mês: mês anterior; trimestre e acumulado: mesmo período do ano anterior).
 * - comparisons: mês × mês anterior, mês × mesmo mês do ano anterior, acumulado × acumulado do ano anterior.
 * - indicators: receita líquida, margens, peso dos impostos, crescimento e participação das linhas de serviço.
 * - revenue_by_line: receita do período por linha (com «Outras receitas»), valor e % da receita bruta.
 */
final class DreReportBuilder
{
    public const NOTE = 'DRE gerencial: inclui investimentos e pró-labore como linhas próprias.';

    /** Linhas que entram nos comparativos (grupos e subtotais, na ordem do DRE). */
    private const COMPARISON_KEYS = [
        'revenue', 'returns', 'taxes', 'net_revenue', 'costs', 'gross_profit',
        'administrative_expenses', 'profit_1', 'investments', 'profit_2', 'director_expenses', 'net_profit',
    ];

    /** Faixas de resultado: fórmula em texto e a margem que acompanha cada uma. */
    private const RESULTS = [
        'net_revenue' => ['Receita líquida = Receitas − Devoluções − Impostos', null, 'Base das margens'],
        'gross_profit' => ['Lucro bruto = Receita líquida − Custos', 'gross_margin', 'Margem bruta'],
        'profit_1' => ['Lucro 1 = Lucro bruto − Despesas administrativas', 'operating_margin', 'Margem operacional'],
        'profit_2' => ['Lucro 2 = Lucro 1 − Investimentos', 'margin_after_investments', 'Margem após investimentos'],
        'net_profit' => ['Lucro líquido = Lucro 2 − Despesas da diretoria', 'net_margin', 'Margem líquida'],
    ];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /** @var array<int, DreAccount> */
    private array $accounts = [];

    /** @return array<string, mixed> */
    public function build(DrePeriod $period): array
    {
        $this->load([$period->year - 1, $period->year]);

        $base = $period->horizontalBase();
        $current = DreCalculator::groupTotals($this->rows, $period);
        $baseTotals = DreCalculator::groupTotals($this->rows, $base);
        $hasBase = $this->hasData($base);

        return [
            'period' => [
                ...$period->toArray(),
                'title' => $period->title(),
                'range' => $period->rangeLabel(),
                'slug' => $period->fileSlug(),
                'base_title' => $base->title(),
                'base_range' => $base->rangeLabel(),
                'base_has_data' => $hasBase,
            ],
            'note' => self::NOTE,
            'has_data' => $this->hasData($period),
            'year_has_data' => $this->hasData(DrePeriod::yearToDate($period->year, 12)),
            'statement' => $this->statement($period, $current, $baseTotals, $hasBase),
            'comparisons' => $this->comparisons($period),
            'indicators' => $this->indicators($period, $current),
            'revenue_by_line' => $this->revenueByLine($period),
        ];
    }

    /**
     * Resumo de cada mês do ano e do ano anterior, para a evolução e as minitendências da tela (somente leitura, com
     * os mesmos cálculos do demonstrativo). Mês sem lançamento vem com `has_data` falso: a tela não o desenha como zero.
     *
     * @return list<array{year: int, month: int, has_data: bool, net_revenue_cents: int, net_profit_cents: int, gross_margin_tenths: ?int, tax_weight_tenths: ?int, net_revenue: string, net_profit: string, gross_margin: string, tax_weight: string}>
     */
    public function monthly(int $year): array
    {
        $this->load([$year - 1, $year]);

        $months = [];
        foreach ([$year - 1, $year] as $y) {
            foreach (range(1, 12) as $m) {
                $period = DrePeriod::month($y, $m);
                $totals = DreCalculator::groupTotals($this->rows, $period);
                $subtotals = DreCalculator::subtotals($totals);
                $margins = DreCalculator::margins($totals);

                $months[] = [
                    'year' => $y,
                    'month' => $m,
                    'has_data' => $this->hasData($period),
                    'net_revenue_cents' => $subtotals[DreCalculator::NET_REVENUE],
                    'net_profit_cents' => $subtotals[DreCalculator::NET_PROFIT],
                    'gross_margin_tenths' => $margins['gross_margin'],
                    'tax_weight_tenths' => $margins['tax_weight'],
                    'net_revenue' => DreMoney::format($subtotals[DreCalculator::NET_REVENUE]),
                    'net_profit' => DreMoney::format($subtotals[DreCalculator::NET_PROFIT]),
                    'gross_margin' => DrePercent::format($margins['gross_margin']),
                    'tax_weight' => DrePercent::format($margins['tax_weight']),
                ];
            }
        }

        return $months;
    }

    /** @param list<int> $years */
    private function load(array $years): void
    {
        $this->accounts = DreAccount::query()->with('serviceLine:id,name')->ordered()->get()->keyBy('id')->all();

        $this->rows = DreEntry::query()
            ->whereNull('company_id')
            ->whereIn('year', $years)
            ->where('amount_cents', '>', 0)
            ->get(['account_id', 'service_line_id', 'year', 'month', 'amount_cents'])
            ->filter(fn (DreEntry $e) => isset($this->accounts[$e->account_id]))
            ->map(fn (DreEntry $e) => [
                'group' => $this->accounts[$e->account_id]->group,
                'account_id' => $e->account_id,
                'service_line_id' => $e->service_line_id,
                'year' => $e->year,
                'month' => $e->month,
                'amount_cents' => $e->amount_cents,
            ])
            ->values()
            ->all();
    }

    private function hasData(DrePeriod $period): bool
    {
        foreach ($this->rows as $row) {
            if ($period->contains($row['year'], $row['month'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, int>  $current
     * @param  array<string, int>  $base
     * @return list<array<string, mixed>>
     */
    private function statement(DrePeriod $period, array $current, array $base, bool $hasBase): array
    {
        // AH% pelo valor da linha: grupos positivos (subir a despesa é +), subtotais com sinal.
        $baseByKey = array_column(DreCalculator::statement($base), 'amount_cents', 'key');
        $accountTotals = DreCalculator::accountTotals($this->rows, $period);
        $net = DreCalculator::subtotals($current)[DreCalculator::NET_REVENUE];

        $margins = DreCalculator::margins($current);

        return array_map(function (array $row) use ($baseByKey, $hasBase, $accountTotals, $net, $margins) {
            $baseCents = $baseByKey[$row['key']];
            $children = [];
            if ($row['kind'] === 'group') {
                foreach ($this->accounts as $account) {
                    if ($account->group->value !== $row['group']) {
                        continue;
                    }
                    $cents = $accountTotals[$account->id] ?? 0;
                    if ($cents === 0 && ! $account->is_active) {
                        continue;
                    }
                    $children[] = [
                        'id' => $account->id,
                        'label' => $account->name,
                        'amount_cents' => $cents,
                        'amount' => DreMoney::format($cents),
                        'av' => DrePercent::format(DrePercent::tenths($cents, $net)),
                    ];
                }
            }

            $ah = $hasBase ? DrePercent::variationTenths($row['amount_cents'], $baseCents) : null;

            return [
                'key' => $row['key'],
                'kind' => $row['kind'],
                'label' => $row['label'],
                'amount_cents' => $row['amount_cents'],
                'signed_cents' => $row['signed_cents'],
                'amount' => DreMoney::format($row['amount_cents']),
                'negative' => $row['kind'] === 'subtotal' && $row['amount_cents'] < 0,
                'av' => DrePercent::format($row['av_tenths']),
                'base_amount' => $hasBase ? DreMoney::format($baseCents) : '—',
                'ah' => DrePercent::format($ah),
                'ah_tenths' => $ah,
                'children' => $children,
                ...$this->topic($row, $margins),
            ];
        }, DreCalculator::statement($current));
    }

    /**
     * Texto do tópico: descrição do grupo ou fórmula e margem do resultado.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, int|null>  $margins
     * @return array<string, string|null>
     */
    private function topic(array $row, array $margins): array
    {
        if ($row['kind'] === 'group') {
            return ['description' => DreGroup::from($row['group'])->description()];
        }

        [$formula, $marginKey, $marginLabel] = self::RESULTS[$row['key']];

        return [
            'formula' => $formula,
            'margin_label' => $marginLabel,
            'margin' => DrePercent::format($marginKey === null ? $row['av_tenths'] : $margins[$marginKey]),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function comparisons(DrePeriod $period): array
    {
        $month = DrePeriod::month($period->year, $period->lastMonth());
        $ytd = DrePeriod::yearToDate($period->year, $period->lastMonth());

        return [
            $this->comparison('month_vs_previous', 'Mês × mês anterior', $month, $month->previousMonth()),
            $this->comparison('month_vs_last_year', 'Mês × mesmo mês do ano anterior', $month, $month->samePeriodPreviousYear()),
            $this->comparison('ytd_vs_last_year', 'Acumulado × acumulado do ano anterior', $ytd, $ytd->samePeriodPreviousYear()),
        ];
    }

    /** @return array<string, mixed> */
    private function comparison(string $key, string $title, DrePeriod $current, DrePeriod $base): array
    {
        // Todas as bases (mês anterior, mesmo mês e acumulado do ano anterior) caem no ano ou no ano anterior, já carregados.
        $currentStatement = array_column(DreCalculator::statement(DreCalculator::groupTotals($this->rows, $current)), null, 'key');
        $baseStatement = array_column(DreCalculator::statement(DreCalculator::groupTotals($this->rows, $base)), null, 'key');
        $hasBase = $this->hasData($base);
        $baseMonths = $this->monthsWithData($base);

        $rows = [];
        foreach (self::COMPARISON_KEYS as $rowKey) {
            $cur = $currentStatement[$rowKey];
            $prev = $baseStatement[$rowKey];
            // Grupos comparados pelo valor (positivo); subtotais com sinal.
            $curValue = $cur['amount_cents'];
            $prevValue = $prev['amount_cents'];
            $diff = $curValue - $prevValue;
            $pct = $hasBase ? DrePercent::variationTenths($curValue, $prevValue) : null;

            $rows[] = [
                'key' => $rowKey,
                'kind' => $cur['kind'],
                'label' => $cur['label'],
                'current' => DreMoney::format($curValue),
                'current_negative' => $cur['kind'] === 'subtotal' && $curValue < 0,
                'base' => $hasBase ? DreMoney::format($prevValue) : '—',
                'diff' => $hasBase ? ($diff > 0 ? '+' : '').DreMoney::format($diff) : '—',
                'diff_cents' => $hasBase ? $diff : null,
                'pct' => $pct === null ? '—' : ($pct > 0 ? '+' : '').DrePercent::format($pct),
                'pct_tenths' => $pct,
            ];
        }

        return [
            'key' => $key,
            'title' => $title,
            'current_title' => $current->title(),
            'current_range' => $current->rangeLabel(),
            'base_title' => $base->title(),
            'base_range' => $base->rangeLabel(),
            'base_has_data' => $hasBase,
            // Ano anterior parcial: a base tem valores só em parte dos meses comparados.
            'base_partial' => $hasBase && count($baseMonths) < count($base->months()),
            'base_months_with_data' => count($baseMonths),
            'rows' => $rows,
        ];
    }

    /** @return list<int> */
    private function monthsWithData(DrePeriod $period): array
    {
        $months = [];
        foreach ($this->rows as $row) {
            if ($period->contains($row['year'], $row['month'])) {
                $months[$row['month']] = true;
            }
        }

        return array_keys($months);
    }

    /**
     * @param  array<string, int>  $current
     * @return array<string, mixed>
     */
    private function indicators(DrePeriod $period, array $current): array
    {
        $subtotals = DreCalculator::subtotals($current);
        $margins = DreCalculator::margins($current);

        $month = DrePeriod::month($period->year, $period->lastMonth());
        $ytd = DrePeriod::yearToDate($period->year, $period->lastMonth());
        $growth = function (DrePeriod $cur, DrePeriod $base): ?int {
            if (! $this->hasData($base)) {
                return null;
            }

            return DrePercent::variationTenths(
                DreCalculator::groupTotals($this->rows, $cur)[DreGroup::Revenue->value],
                DreCalculator::groupTotals($this->rows, $base)[DreGroup::Revenue->value],
            );
        };

        $cards = [
            ['key' => 'net_revenue', 'label' => 'Receita líquida', 'value' => DreMoney::format($subtotals[DreCalculator::NET_REVENUE]), 'negative' => $subtotals[DreCalculator::NET_REVENUE] < 0, 'hint' => 'Receitas − devoluções − impostos'],
            ['key' => 'gross_margin', 'label' => 'Margem bruta', 'value' => DrePercent::format($margins['gross_margin']), 'negative' => ($margins['gross_margin'] ?? 0) < 0, 'hint' => 'Lucro bruto ÷ receita líquida'],
            ['key' => 'operating_margin', 'label' => 'Margem operacional', 'value' => DrePercent::format($margins['operating_margin']), 'negative' => ($margins['operating_margin'] ?? 0) < 0, 'hint' => 'Lucro 1 ÷ receita líquida'],
            ['key' => 'margin_after_investments', 'label' => 'Margem após investimentos', 'value' => DrePercent::format($margins['margin_after_investments']), 'negative' => ($margins['margin_after_investments'] ?? 0) < 0, 'hint' => 'Lucro 2 ÷ receita líquida'],
            ['key' => 'net_margin', 'label' => 'Margem líquida', 'value' => DrePercent::format($margins['net_margin']), 'negative' => ($margins['net_margin'] ?? 0) < 0, 'hint' => 'Lucro líquido ÷ receita líquida'],
            ['key' => 'tax_weight', 'label' => 'Peso dos impostos', 'value' => DrePercent::format($margins['tax_weight']), 'negative' => false, 'hint' => 'Impostos ÷ receita bruta'],
        ];

        $monthGrowth = $growth($month, $month->previousMonth());
        $ytdGrowth = $growth($ytd, $ytd->samePeriodPreviousYear());
        $cards[] = ['key' => 'revenue_growth_month', 'label' => 'Crescimento da receita no mês', 'value' => $this->signedPercent($monthGrowth), 'negative' => ($monthGrowth ?? 0) < 0, 'hint' => $month->title().' × '.$month->previousMonth()->title()];
        $cards[] = ['key' => 'revenue_growth_ytd', 'label' => 'Crescimento da receita no acumulado', 'value' => $this->signedPercent($ytdGrowth), 'negative' => ($ytdGrowth ?? 0) < 0, 'hint' => $ytd->title().' × mesmo período de '.($ytd->year - 1)];

        return ['cards' => $cards];
    }

    private function signedPercent(?int $tenths): string
    {
        return $tenths === null ? '—' : ($tenths > 0 ? '+' : '').DrePercent::format($tenths);
    }

    /** @return array{total: string, rows: list<array<string, mixed>>} */
    private function revenueByLine(DrePeriod $period): array
    {
        $byLine = DreCalculator::revenueByServiceLine($this->rows, $period);
        $total = array_sum($byLine);

        $rows = [];
        foreach (DreServiceLine::query()->ordered()->get() as $line) {
            $cents = $byLine[$line->id] ?? 0;
            if ($cents === 0 && ! $line->is_active) {
                continue;
            }
            $rows[] = $this->lineRow((string) $line->id, $line->name, $cents, $total);
        }
        $other = $byLine[DreCalculator::OTHER_REVENUE] ?? 0;
        if ($other > 0 || $rows === []) {
            $rows[] = $this->lineRow(DreCalculator::OTHER_REVENUE, 'Outras receitas', $other, $total);
        }

        return ['total' => DreMoney::format($total), 'total_cents' => $total, 'rows' => $rows];
    }

    /** @return array<string, mixed> */
    private function lineRow(string $key, string $label, int $cents, int $total): array
    {
        $share = DrePercent::tenths($cents, $total);

        return [
            'key' => $key,
            'label' => $label,
            'amount_cents' => $cents,
            'amount' => DreMoney::format($cents),
            'share' => DrePercent::format($share),
            'share_tenths' => $share,
        ];
    }
}
