<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\User;
use App\Services\Dre\DreChartData;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/** Séries dos gráficos do DRE sobre o exemplo de 3 meses: os mesmos números do demonstrativo. */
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

    public function test_series_match_the_statement_numbers(): void
    {
        $charts = app(DreChartData::class)->build(DrePeriod::month(2026, 3));

        $this->assertSame(['Jan', 'Fev', 'Mar'], $charts['months']);
        $this->assertTrue($charts['has_data']);

        [$net, $profit] = $charts['result']['series'];
        $this->assertSame(['R$ 74.170,00', 'R$ 53.400,00', 'R$ 101.708,70'], $net['formatted']);
        $this->assertSame(['R$ 11.970,00', '-R$ 17.800,00', 'R$ 33.508,70'], $profit['formatted']);
        $this->assertEquals(-17800, $profit['values'][1]);

        $march = array_column(app(DreReportBuilder::class)->build(DrePeriod::month(2026, 3))['statement'], 'amount', 'key');
        $this->assertSame($march['net_profit'], $profit['formatted'][2]);
        $this->assertSame($march['net_revenue'], $net['formatted'][2]);

        $lines = array_column($charts['revenue_by_line']['series'], 'formatted', 'name');
        $this->assertSame(['NR-1', 'Contratação', 'Direcionamento', 'Outras receitas'], array_keys($lines));
        $this->assertSame('R$ 55.000,50', $lines['NR-1'][2]);
        $this->assertSame('R$ 0,00', $lines['Outras receitas'][1]);

        // Março: custos 42.900 + despesas 8.500 + investimentos 1.800 + diretoria 15.000 = 68.200.
        $this->assertSame('R$ 68.200,00', $charts['composition']['total']);
        $this->assertSame(['R$ 42.900,00', 'R$ 8.500,00', 'R$ 1.800,00', 'R$ 15.000,00'], $charts['composition']['formatted']);
        $this->assertSame(['62,9%', '12,5%', '2,6%', '22,0%'], $charts['composition']['shares']);

        $margins = array_column($charts['margins']['series'], 'formatted', 'name');
        $this->assertSame('32,9%', $margins['Margem líquida'][2]);
        $this->assertSame('-33,3%', $margins['Margem líquida'][1]);
    }

    public function test_month_without_revenue_has_no_margin_point_and_year_without_data_is_flagged(): void
    {
        $april = app(DreChartData::class)->build(DrePeriod::month(2026, 4));
        $this->assertNull($april['margins']['series'][0]['values'][3]);
        $this->assertSame('—', $april['margins']['series'][0]['formatted'][3]);
        $this->assertFalse($april['composition']['has_data']);

        $empty = app(DreChartData::class)->build(DrePeriod::yearToDate(2024, 12));
        $this->assertFalse($empty['has_data']);
    }

    public function test_many_service_lines_are_folded_so_colors_do_not_repeat(): void
    {
        $chart = app(DreChartService::class);
        foreach (['Palestras', 'Mentoria', 'Treinamentos'] as $name) {
            $chart->createServiceLine($name, $this->owner);
        }

        $names = array_column(app(DreChartData::class)->build(DrePeriod::month(2026, 3))['revenue_by_line']['series'], 'name');

        $this->assertSame(['NR-1', 'Contratação', 'Direcionamento', 'Palestras', 'Demais linhas', 'Outras receitas'], $names);
    }

    public function test_screen_receives_the_chart_data(): void
    {
        $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre?modo=month&ano=2026&mes=3')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Index')
                ->where('charts.months', ['Jan', 'Fev', 'Mar'])
                ->where('charts.composition.total', 'R$ 68.200,00'));
    }
}
