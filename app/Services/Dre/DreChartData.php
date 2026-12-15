<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Support\Dre\DreCalculator;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePercent;
use App\Support\Dre\DrePeriod;

/**
 * Dados dos quatro gráficos do DRE e das minitendências, montados só a partir do que o {@see DreReportBuilder}
 * devolve (os mesmos números da tabela, do PDF e do Excel): cascata, «cada R$ 100 de receita», evolução no ano e
 * receita por linha de serviço. Aqui só se arrumam as posições para desenhar; `text` é o valor exibido no tooltip e
 * na tabela de dados, `short` o rótulo curto da barra («R$ 12,3 mil»). Cascata, distribuição e linhas vêm para o mês
 * e para o acumulado do ano (seguem o alternador da tela).
 */
final class DreChartData
{
    /** Rótulos curtos da cascata, na ordem do demonstrativo. */
    private const STEP_LABELS = [
        'revenue' => 'Receitas',
        'returns' => 'Devoluções',
        'taxes' => 'Impostos',
        'net_revenue' => 'Receita líquida',
        'costs' => 'Custos',
        'gross_profit' => 'Lucro bruto',
        'administrative_expenses' => 'Despesas adm.',
        'profit_1' => 'Lucro 1',
        'investments' => 'Investimentos',
        'profit_2' => 'Lucro 2',
        'director_expenses' => 'Diretoria',
        'net_profit' => 'Lucro líquido',
    ];

    /** Fatias de «cada R$ 100 de receita» (base: receita bruta), na ordem da barra. */
    private const SLICES = [
        'deductions' => ['Impostos e devoluções', ['taxes', 'returns']],
        'costs' => ['Custos', ['costs']],
        'administrative_expenses' => ['Despesas adm.', ['administrative_expenses']],
        'investments' => ['Investimentos', ['investments']],
        'director_expenses' => ['Diretoria', ['director_expenses']],
    ];

    private const TREND_MONTHS = 6;

    /**
     * @param  array<string, mixed>  $month  relatório do mês escolhido
     * @param  array<string, mixed>  $ytd  relatório do acumulado do ano até esse mês
     * @param  list<array<string, mixed>>  $monthly  {@see DreReportBuilder::monthly()} do ano do mês
     * @return array<string, mixed>
     */
    public function build(array $month, array $ytd, array $monthly, DrePeriod $period): array
    {
        return [
            'waterfall' => ['month' => $this->waterfall($month), 'ytd' => $this->waterfall($ytd)],
            'distribution' => ['month' => $this->distribution($month), 'ytd' => $this->distribution($ytd)],
            'lines' => ['month' => $this->lines($month), 'ytd' => $this->lines($ytd)],
            'evolution' => $this->evolution($monthly, $period),
            'trends' => $this->trends($monthly, $period),
        ];
    }

    /** «R$ 12,3 mil», «R$ 1,2 mi», «R$ 850», «-R$ 17,8 mil». */
    public static function short(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $reais = abs($cents) / 100;

        return match (true) {
            $reais >= 999_950 => $sign.'R$ '.self::oneDecimal($reais / 1_000_000).' mi',
            $reais >= 999.5 => $sign.'R$ '.self::oneDecimal($reais / 1_000).' mil',
            default => $sign.'R$ '.number_format(round($reais), 0, ',', '.'),
        };
    }

    /**
     * Cascata: receitas, cada dedução flutuando a partir do nível anterior e cada resultado como barra cheia a partir
     * do zero. O nível depois de cada dedução é o resultado seguinte do builder (o teste confere que fecha).
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function waterfall(array $report): array
    {
        $level = 0;
        $steps = [];
        foreach ($report['statement'] as $row) {
            $cents = (int) $row['amount_cents'];
            if ($row['key'] === 'revenue') {
                [$from, $to, $kind] = [0, $cents, 'total'];
                $level = $cents;
            } elseif ($row['kind'] === 'group') {
                [$from, $to, $kind] = [$level - $cents, $level, 'deduction'];
                $level -= $cents;
            } else {
                [$from, $to, $kind] = [0, $cents, $row['key'] === 'net_profit' ? 'result' : 'subtotal'];
                $level = $cents;
            }

            $shown = $kind === 'deduction' ? -$cents : $cents;
            $steps[] = [
                'key' => $row['key'],
                'label' => self::STEP_LABELS[$row['key']],
                'kind' => $kind,
                'from' => $from / 100,
                'to' => $to / 100,
                'text' => DreMoney::format($shown),
                'short' => self::short($shown),
                'negative' => $kind !== 'deduction' && $cents < 0,
            ];
        }

        $statement = array_column($report['statement'], 'amount_cents', 'key');
        $revenue = (int) $statement['revenue'];
        $profit = (int) $statement['net_profit'];

        return [
            'period' => $report['period']['title'],
            'has_data' => $report['has_data'],
            'headline' => $profit >= 0
                ? self::short($revenue).' de receita viraram '.self::short($profit).' de lucro'
                : self::short($revenue).' de receita terminaram em prejuízo de '.self::short(-$profit),
            'steps' => $steps,
        ];
    }

    /**
     * Cada R$ 100 de receita bruta: quanto foi para cada grupo e quanto sobrou. Os valores por R$ 100 são inteiros e
     * somam exatamente 100 quando há lucro (maior resto); com prejuízo, o lucro sai da barra e os gastos passam de 100.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function distribution(array $report): array
    {
        $statement = array_column($report['statement'], 'amount_cents', 'key');
        $gross = (int) $statement['revenue'];
        $profit = (int) $statement['net_profit'];

        $parts = [];
        foreach (self::SLICES as $key => [$label, $keys]) {
            $parts[$key] = [$label, array_sum(array_map(fn (string $k) => (int) $statement[$k], $keys))];
        }
        if ($profit >= 0) {
            $parts['net_profit'] = ['Lucro líquido', $profit];
        }

        if ($gross <= 0) {
            return ['period' => $report['period']['title'], 'has_data' => false, 'loss' => false, 'loss_text' => null, 'scale' => 100, 'revenue_mark' => 100.0, 'segments' => []];
        }

        $total = array_sum(array_column($parts, 1));
        $target = (int) round($total * 100 / $gross);
        $per100 = self::apportion(array_map(fn (array $p) => $p[1] * 100 / $gross, $parts), $target);

        $segments = [];
        foreach ($parts as $key => [$label, $cents]) {
            $segments[] = [
                'key' => $key,
                'label' => $label,
                'value' => $cents / 100,
                'text' => DreMoney::format($cents),
                'per100' => $per100[$key],
                'per100_text' => 'R$ '.$per100[$key],
                'share' => DrePercent::format(DrePercent::tenths($cents, $gross)),
            ];
        }

        return [
            'period' => $report['period']['title'],
            'has_data' => true,
            'gross' => DreMoney::format($gross),
            'loss' => $profit < 0,
            'loss_text' => $profit < 0 ? 'Prejuízo: os gastos superaram a receita em '.DreMoney::format(-$profit) : null,
            'scale' => $target,
            // Onde a receita acaba na barra (em % da barra): com prejuízo, o que passa daí é o que faltou.
            'revenue_mark' => round($gross * 100 / $total, 1),
            'segments' => $segments,
        ];
    }

    /**
     * Receita por linha de serviço, da maior para a menor («Outras receitas» por último), com o % da receita bruta.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>
     */
    private function lines(array $report): array
    {
        $rows = $report['revenue_by_line']['rows'];
        usort($rows, fn (array $a, array $b) => [$a['key'] === DreCalculator::OTHER_REVENUE, -$a['amount_cents']]
            <=> [$b['key'] === DreCalculator::OTHER_REVENUE, -$b['amount_cents']]);

        return [
            'period' => $report['period']['title'],
            'has_data' => $report['revenue_by_line']['total_cents'] > 0,
            'total' => $report['revenue_by_line']['total'],
            'rows' => array_map(fn (array $r) => [
                'key' => (string) $r['key'],
                'label' => $r['label'],
                'value' => $r['amount_cents'] / 100,
                'text' => $r['amount'],
                'short' => self::short($r['amount_cents']),
                'share' => $r['share'],
            ], $rows),
        ];
    }

    /**
     * Os 12 meses do ano: receita líquida e lucro líquido; mês sem lançamento (inclusive os que ainda não chegaram)
     * fica nulo, sem barra nem ponto, para não parecer zero.
     *
     * @param  list<array<string, mixed>>  $monthly
     * @return array<string, mixed>
     */
    private function evolution(array $monthly, DrePeriod $period): array
    {
        $months = array_values(array_filter($monthly, fn (array $m) => $m['year'] === $period->year));

        return [
            'year' => $period->year,
            'selected' => $period->month - 1,
            'has_data' => collect($months)->contains('has_data', true),
            'months' => array_map(fn (array $m) => [
                'label' => self::monthLabel($m['month']),
                'name' => ucfirst(DrePeriod::monthName($m['month'])),
                'has_data' => $m['has_data'],
                'net_revenue' => $m['has_data'] ? $m['net_revenue_cents'] / 100 : null,
                'net_profit' => $m['has_data'] ? $m['net_profit_cents'] / 100 : null,
                'net_revenue_text' => $m['has_data'] ? $m['net_revenue'] : 'Sem dados',
                'net_profit_text' => $m['has_data'] ? $m['net_profit'] : 'Sem dados',
            ], $months),
        ];
    }

    /**
     * Minitendências dos cartões: os 6 meses até o escolhido (podem começar no ano anterior), mês sem dados nulo.
     *
     * @param  list<array<string, mixed>>  $monthly
     * @return array<string, list<array<string, mixed>>>
     */
    private function trends(array $monthly, DrePeriod $period): array
    {
        $end = (int) collect($monthly)->search(fn (array $m) => $m['year'] === $period->year && $m['month'] === $period->month);
        $window = array_slice($monthly, max(0, $end - self::TREND_MONTHS + 1), self::TREND_MONTHS);

        $series = fn (string $value, string $text, callable $number) => array_map(fn (array $m) => [
            'label' => self::monthLabel($m['month']).'/'.substr((string) $m['year'], -2),
            'value' => $m['has_data'] ? $number($m[$value]) : null,
            'text' => $m['has_data'] ? $m[$text] : 'Sem dados',
        ], $window);

        return [
            'net_revenue' => $series('net_revenue_cents', 'net_revenue', fn (int $c) => $c / 100),
            'gross_margin' => $series('gross_margin_tenths', 'gross_margin', fn (?int $t) => $t === null ? null : $t / 10),
            'tax_weight' => $series('tax_weight_tenths', 'tax_weight', fn (?int $t) => $t === null ? null : $t / 10),
        ];
    }

    /**
     * Inteiros que somam `target`, proporcionais às partes (maior resto; empate fica com a parte que vem antes).
     *
     * @param  array<string, float>  $exact
     * @return array<string, int>
     */
    private static function apportion(array $exact, int $target): array
    {
        $result = array_map(fn (float $v) => (int) floor($v), $exact);
        $remainders = [];
        foreach ($exact as $key => $value) {
            $remainders[$key] = $value - floor($value);
        }
        arsort($remainders, SORT_NUMERIC);

        $missing = $target - array_sum($result);
        foreach (array_keys($remainders) as $key) {
            if ($missing <= 0) {
                break;
            }
            $result[$key]++;
            $missing--;
        }

        return $result;
    }

    private static function oneDecimal(float $value): string
    {
        $text = number_format(round($value, 1), 1, ',', '.');

        return str_ends_with($text, ',0') ? substr($text, 0, -2) : $text;
    }

    private static function monthLabel(int $month): string
    {
        return mb_substr(ucfirst(DrePeriod::monthName($month)), 0, 3);
    }
}
