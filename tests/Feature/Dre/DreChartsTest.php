<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\User;
use App\Services\Dre\DreChartData;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/** Os quatro gráficos do DRE e as minitendências sobre o exemplo de 3 meses: os mesmos números do DreReportBuilder. */
class DreChartsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DreThreeMonthExample::seed($this->owner);
    }

    public function test_waterfall_follows_the_statement_and_each_deduction_lands_on_the_next_result(): void
    {
        foreach (['month' => DrePeriod::month(2026, 3), 'ytd' => DrePeriod::yearToDate(2026, 3)] as $key => $period) {
            $report = app(DreReportBuilder::class)->build($period);
            $steps = $this->charts()['waterfall'][$key]['steps'];
            $statement = array_column($report['statement'], null, 'key');

            $this->assertSame(array_keys($statement), array_column($steps, 'key'), $key);
            foreach ($steps as $i => $step) {
                if ($step['kind'] === 'deduction') {
                    $this->assertEqualsWithDelta($statement[$step['key']]['amount_cents'] / 100, $step['to'] - $step['from'], 0.001);
                    $this->assertSame(DreMoney::format(-$statement[$step['key']]['amount_cents']), $step['text']);
                } else {
                    $this->assertSame(0, $step['from']);
                    $this->assertEqualsWithDelta($statement[$step['key']]['amount_cents'] / 100, $step['to'], 0.001);
                    $this->assertSame($statement[$step['key']]['amount'], $step['text']);
                }
                // A última dedução antes de um resultado termina exatamente nele.
                if ($step['kind'] === 'subtotal' || $step['kind'] === 'result') {
                    $this->assertEqualsWithDelta($step['to'], $steps[$i - 1]['from'], 0.001, $key.' '.$step['key']);
                }
            }
        }

        $march = $this->charts()['waterfall']['month'];
        $this->assertSame(['total', 'deduction', 'deduction', 'subtotal'], array_column(array_slice($march['steps'], 0, 4), 'kind'));
        $this->assertSame('result', $march['steps'][11]['kind']);
        $this->assertSame('R$ 33,5 mil', $march['steps'][11]['short']);
        $this->assertSame('R$ 108,2 mil de receita viraram R$ 33,5 mil de lucro', $march['headline']);
        $this->assertSame('R$ 27.678,70', $this->charts()['waterfall']['ytd']['steps'][11]['text']);
    }

    public function test_waterfall_with_a_loss_ends_below_zero(): void
    {
        $february = $this->charts(DrePeriod::month(2026, 2))['waterfall']['month'];
        $last = $february['steps'][11];

        $this->assertSame('result', $last['kind']);
        $this->assertTrue($last['negative']);
        $this->assertEquals(-17800, $last['to']);
        $this->assertSame('-R$ 17.800,00', $last['text']);
        $this->assertEquals(-2800, $february['steps'][9]['to']);
        $this->assertTrue($february['steps'][9]['negative']);
        $this->assertSame('R$ 60 mil de receita terminaram em prejuízo de R$ 17,8 mil', $february['headline']);
    }

    public function test_every_100_reais_of_revenue_adds_up_to_100(): void
    {
        $march = $this->charts()['distribution']['month'];
        $this->assertSame(['deductions', 'costs', 'administrative_expenses', 'investments', 'director_expenses', 'net_profit'], array_column($march['segments'], 'key'));
        $this->assertSame([6, 39, 8, 2, 14, 31], array_column($march['segments'], 'per100'));
        $this->assertSame(100, array_sum(array_column($march['segments'], 'per100')));
        $this->assertSame('R$ 39', $march['segments'][1]['per100_text']);
        $this->assertSame('R$ 42.900,00', $march['segments'][1]['text']);
        $this->assertFalse($march['loss']);

        $ytd = $this->charts()['distribution']['ytd'];
        $this->assertSame(100, array_sum(array_column($ytd['segments'], 'per100')));
        $this->assertSame('R$ 27.678,70', array_column($ytd['segments'], 'text', 'key')['net_profit']);

        // Fevereiro: prejuízo de 17.800 sobre 60.000 de receita; os gastos (77.800) passam de R$ 100.
        $february = $this->charts(DrePeriod::month(2026, 2))['distribution']['month'];
        $this->assertTrue($february['loss']);
        $this->assertSame('Prejuízo: os gastos superaram a receita em R$ 17.800,00', $february['loss_text']);
        $this->assertNotContains('net_profit', array_column($february['segments'], 'key'));
        $this->assertSame(130, $february['scale']);
        $this->assertSame(130, array_sum(array_column($february['segments'], 'per100')));
        $this->assertEquals(77.1, $february['revenue_mark']);
    }

    public function test_evolution_has_twelve_months_and_no_false_zeros(): void
    {
        $evolution = $this->charts()['evolution'];

        $this->assertCount(12, $evolution['months']);
        $this->assertSame(2, $evolution['selected']);
        $this->assertEquals([74170, 53400, 101708.7], array_column(array_slice($evolution['months'], 0, 3), 'net_revenue'));
        $this->assertEquals([11970, -17800, 33508.7], array_column(array_slice($evolution['months'], 0, 3), 'net_profit'));

        foreach (array_slice($evolution['months'], 3) as $month) {
            $this->assertFalse($month['has_data']);
            $this->assertNull($month['net_revenue']);
            $this->assertNull($month['net_profit']);
            $this->assertSame('Sem dados', $month['net_profit_text']);
        }

        $builder = app(DreReportBuilder::class);
        foreach ([1, 2, 3] as $m) {
            $statement = array_column($builder->build(DrePeriod::month(2026, $m))['statement'], 'amount', 'key');
            $this->assertSame($statement['net_profit'], $evolution['months'][$m - 1]['net_profit_text']);
            $this->assertSame($statement['net_revenue'], $evolution['months'][$m - 1]['net_revenue_text']);
        }
    }

    public function test_revenue_by_line_is_sorted_and_adds_up_to_the_revenue(): void
    {
        foreach (['month' => DrePeriod::month(2026, 3), 'ytd' => DrePeriod::yearToDate(2026, 3)] as $key => $period) {
            $report = app(DreReportBuilder::class)->build($period);
            $lines = $this->charts()['lines'][$key];
            $revenue = array_column($report['statement'], 'amount_cents', 'key')['revenue'];

            $this->assertSame((int) round(array_sum(array_column($lines['rows'], 'value')) * 100), $revenue, $key);
            $this->assertSame($report['revenue_by_line']['total'], $lines['total']);
        }

        $march = $this->charts()['lines']['month'];
        $this->assertSame(['NR-1', 'Contratação', 'Direcionamento', 'Outras receitas'], array_column($march['rows'], 'label'));
        $this->assertSame(['R$ 55.000,50', '50,8%'], [$march['rows'][0]['text'], $march['rows'][0]['share']]);
    }

    public function test_trends_cover_the_six_months_up_to_the_chosen_one(): void
    {
        $trends = $this->charts()['trends'];

        $this->assertSame(['Out/25', 'Nov/25', 'Dez/25', 'Jan/26', 'Fev/26', 'Mar/26'], array_column($trends['net_revenue'], 'label'));
        $this->assertSame([null, null, null], array_column(array_slice($trends['net_revenue'], 0, 3), 'value'));
        $this->assertEquals(101708.7, $trends['net_revenue'][5]['value']);
        $this->assertSame(['57,8%', '6,0%'], [$trends['gross_margin'][5]['text'], $trends['tax_weight'][5]['text']]);
    }

    public function test_period_without_entries_has_empty_charts(): void
    {
        $april = $this->charts(DrePeriod::month(2026, 4));

        $this->assertFalse($april['waterfall']['month']['has_data']);
        $this->assertFalse($april['distribution']['month']['has_data']);
        $this->assertFalse($april['lines']['month']['has_data']);
        $this->assertTrue($april['evolution']['has_data']);
        $this->assertTrue($april['distribution']['ytd']['has_data']);
    }

    public function test_short_amounts(): void
    {
        $this->assertSame('R$ 12,3 mil', DreChartData::short(1_234_567));
        $this->assertSame('R$ 60 mil', DreChartData::short(6_000_000));
        $this->assertSame('-R$ 17,8 mil', DreChartData::short(-1_780_000));
        $this->assertSame('R$ 850', DreChartData::short(85_000));
        $this->assertSame('R$ 1,2 mi', DreChartData::short(123_456_789));
        $this->assertSame('R$ 0', DreChartData::short(0));
    }

    public function test_screen_receives_the_chart_data(): void
    {
        $this->actingAsMfa($this->owner)->get('/admin/dre?modo=month&ano=2026&mes=3')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Index')
                ->where('charts.waterfall.month.steps.11.text', 'R$ 33.508,70')
                ->where('charts.waterfall.ytd.steps.11.text', 'R$ 27.678,70')
                ->count('charts.evolution.months', 12)
                ->where('charts.distribution.month.segments.5.per100', 31));
    }

    /** @return array<string, mixed> */
    private function charts(?DrePeriod $month = null): array
    {
        $month ??= DrePeriod::month(2026, 3);
        $builder = app(DreReportBuilder::class);

        return app(DreChartData::class)->build(
            $builder->build($month),
            $builder->build(DrePeriod::yearToDate($month->year, $month->month)),
            $builder->monthly($month->year),
            $month,
        );
    }
}
