<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\DreAccount;
use App\Models\User;
use App\Services\Dre\DreEntryWriter;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/**
 * Visão do DRE sobre o exemplo de 3 meses calculado à mão (Tests\Support\DreThreeMonthExample): demonstrativo por
 * mês, trimestre e acumulado, AV% e AH%, comparativos (sem período anterior, base zero, variação negativa, ano
 * anterior parcial), indicadores e receita por linha de serviço.
 */
class DreReportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DreThreeMonthExample::seed($this->owner);
    }

    /** @return array<string, array<string, mixed>> */
    private function statement(DrePeriod $period): array
    {
        return array_column(app(DreReportBuilder::class)->build($period)['statement'], null, 'key');
    }

    public function test_statement_subtotals_match_the_hand_calculation_for_each_month_and_the_quarter(): void
    {
        $periods = [DrePeriod::month(2026, 1), DrePeriod::month(2026, 2), DrePeriod::month(2026, 3), DrePeriod::quarter(2026, 1)];

        foreach (DreThreeMonthExample::EXPECTED as $key => $expected) {
            if ($key === 'gross_revenue') {
                $key = 'revenue';
            }
            $actual = array_map(fn (DrePeriod $p) => $this->statement($p)[$key]['amount_cents'], $periods);
            $this->assertSame($expected, $actual, $key);
        }

        // Acumulado até março = trimestre.
        $this->assertSame($this->statement(DrePeriod::quarter(2026, 1))['net_profit']['amount'], $this->statement(DrePeriod::yearToDate(2026, 3))['net_profit']['amount']);
    }

    public function test_statement_formats_av_ah_loss_and_accounts(): void
    {
        $march = $this->statement(DrePeriod::month(2026, 3));
        $this->assertSame('R$ 33.508,70', $march['net_profit']['amount']);
        // 33.508,70 ÷ 101.708,70 = 32,95% → 32,9%.
        $this->assertSame('32,9%', $march['net_profit']['av']);
        $this->assertSame('100,0%', $march['net_revenue']['av']);
        // AH: março × fevereiro: (33.508,70 − (−17.800,00)) ÷ 17.800,00 = 288,25% → 288,3%.
        $this->assertSame('-R$ 17.800,00', $march['net_profit']['base_amount']);
        $this->assertSame('288,3%', $march['net_profit']['ah']);
        // Devoluções: 0 em março × 3.000 em fevereiro = −100%.
        $this->assertSame('-100,0%', $march['returns']['ah']);
        $this->assertSame('R$ 3.000,00', $march['returns']['base_amount']);

        $february = $this->statement(DrePeriod::month(2026, 2));
        $this->assertSame('-R$ 2.800,00', $february['profit_2']['amount']);
        $this->assertTrue($february['profit_2']['negative']);
        $this->assertTrue($february['net_profit']['negative']);
        $this->assertFalse($february['profit_1']['negative']);

        $revenueAccounts = array_column($march['revenue']['children'], 'amount', 'label');
        $this->assertSame('R$ 55.000,50', $revenueAccounts['NR-1']);
        $this->assertSame('R$ 1.200,25', $revenueAccounts['Outras receitas']);

        // Trimestre: AH sobre o 1º trimestre de 2025, que não tem lançamentos → «—».
        $quarter = $this->statement(DrePeriod::quarter(2026, 1));
        $this->assertSame('R$ 27.678,70', $quarter['net_profit']['amount']);
        $this->assertSame('—', $quarter['net_profit']['ah']);
        $this->assertSame('—', $quarter['net_profit']['base_amount']);
    }

    public function test_comparisons_without_previous_period_zero_base_and_negative_variation(): void
    {
        $report = app(DreReportBuilder::class)->build(DrePeriod::month(2026, 3));
        $comparisons = array_column($report['comparisons'], null, 'key');

        $previous = array_column($comparisons['month_vs_previous']['rows'], null, 'key');
        $this->assertTrue($comparisons['month_vs_previous']['base_has_data']);
        // Investimentos: 1.800 × 12.000 → −10.200 (−85,0%).
        $this->assertSame('-R$ 10.200,00', $previous['investments']['diff']);
        $this->assertSame('-85,0%', $previous['investments']['pct']);
        // Lucro líquido: 33.508,70 × −17.800,00 → +51.308,70.
        $this->assertSame('+R$ 51.308,70', $previous['net_profit']['diff']);
        $this->assertSame('R$ 108.200,75', $previous['revenue']['current']);
        $this->assertSame('+80,3%', $previous['revenue']['pct']);

        // Sem período anterior (março de 2025 não tem lançamentos).
        $this->assertFalse($comparisons['month_vs_last_year']['base_has_data']);
        foreach ($comparisons['month_vs_last_year']['rows'] as $row) {
            $this->assertSame(['—', '—', '—'], [$row['base'], $row['diff'], $row['pct']]);
        }

        // Base zero: abril (só receita) × março, em que as devoluções foram zero.
        $nr1 = DreAccount::query()->where('name', 'NR-1')->firstOrFail();
        app(DreEntryWriter::class)->save($nr1, 2026, 4, 1_000_000, $this->owner);
        $april = array_column(app(DreReportBuilder::class)->build(DrePeriod::month(2026, 4))['comparisons'][0]['rows'], null, 'key');
        $this->assertSame('R$ 0,00', $april['returns']['base']);
        $this->assertSame('—', $april['returns']['pct']);
        $this->assertSame('-R$ 98.200,75', $april['revenue']['diff']);
    }

    public function test_previous_year_partial_is_flagged(): void
    {
        $nr1 = DreAccount::query()->where('name', 'NR-1')->firstOrFail();
        app(DreEntryWriter::class)->save($nr1, 2025, 2, 5_000_000, $this->owner);

        $ytd = array_column(app(DreReportBuilder::class)->build(DrePeriod::yearToDate(2026, 3))['comparisons'], null, 'key')['ytd_vs_last_year'];

        $this->assertTrue($ytd['base_has_data']);
        $this->assertTrue($ytd['base_partial']);
        $this->assertSame(1, $ytd['base_months_with_data']);
        $this->assertSame('01/01/2025 a 31/03/2025', $ytd['base_range']);
        $rows = array_column($ytd['rows'], null, 'key');
        // 248.700,75 × 50.000,00 → +397,4%.
        $this->assertSame('+397,4%', $rows['revenue']['pct']);
    }

    public function test_indicators_and_revenue_by_service_line(): void
    {
        $report = app(DreReportBuilder::class)->build(DrePeriod::month(2026, 3));
        $cards = array_column($report['indicators']['cards'], 'value', 'key');

        $this->assertSame('R$ 101.708,70', $cards['net_revenue']);
        $this->assertSame('57,8%', $cards['gross_margin']);              // 58.808,70 ÷ 101.708,70
        $this->assertSame('49,5%', $cards['operating_margin']);          // 50.308,70 ÷ 101.708,70
        $this->assertSame('47,7%', $cards['margin_after_investments']);  // 48.508,70 ÷ 101.708,70
        $this->assertSame('32,9%', $cards['net_margin']);                // 33.508,70 ÷ 101.708,70
        $this->assertSame('6,0%', $cards['tax_weight']);                 // 6.492,05 ÷ 108.200,75
        $this->assertSame('+80,3%', $cards['revenue_growth_month']);     // 108.200,75 × 60.000,00
        $this->assertSame('—', $cards['revenue_growth_ytd']);            // sem 2025

        $lines = array_column($report['revenue_by_line']['rows'], null, 'label');
        $this->assertSame('R$ 108.200,75', $report['revenue_by_line']['total']);
        $this->assertSame(['50,8%', '27,7%', '20,3%', '1,1%'], [$lines['NR-1']['share'], $lines['Contratação']['share'], $lines['Direcionamento']['share'], $lines['Outras receitas']['share']]);
        $this->assertSame(10_820_075, array_sum(array_column($report['revenue_by_line']['rows'], 'amount_cents')));
    }

    public function test_period_without_revenue_shows_dashes_in_margins(): void
    {
        $report = app(DreReportBuilder::class)->build(DrePeriod::month(2026, 6));
        $cards = array_column($report['indicators']['cards'], 'value', 'key');

        $this->assertFalse($report['has_data']);
        $this->assertSame('R$ 0,00', $cards['net_revenue']);
        foreach (['gross_margin', 'operating_margin', 'margin_after_investments', 'net_margin', 'tax_weight'] as $key) {
            $this->assertSame('—', $cards[$key], $key);
        }
        $this->assertSame('—', $this->statement(DrePeriod::month(2026, 6))['net_profit']['av']);
    }

    public function test_screen_renders_the_report_with_period_header_and_note(): void
    {
        // A tela trabalha por mês: um endereço de trimestre abre no último mês dele.
        $this->actingAsMfa($this->owner)->get('/admin/dre?modo=quarter&ano=2026&mes=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Index')
                ->where('report.period.mode', 'month')
                ->where('report.period.title', 'Março de 2026')
                ->where('report.period.range', '01/03/2026 a 31/03/2026')
                ->where('report.note', 'DRE gerencial: inclui investimentos e pró-labore como linhas próprias.')
                ->where('report.statement.11.key', 'net_profit')
                ->where('report.statement.11.amount', 'R$ 33.508,70')
                ->where('grid.has_chart', true));

        // Parâmetros inválidos caem no padrão, sem erro.
        $this->actingAsMfa($this->owner)->get('/admin/dre?modo=semestre&ano=abc&mes=99')->assertOk();
    }
}
