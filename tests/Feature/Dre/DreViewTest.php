<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\User;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/** Modos «Ver DRE» e «Lançar valores»: a tabela mostra os números do DreReportBuilder, ano inteiro e histórico. */
class DreViewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DreThreeMonthExample::seed($this->owner);
    }

    public function test_page_opens_in_view_mode_on_the_month_columns(): void
    {
        $this->assertStringContainsString("const mode = ref('view');", (string) file_get_contents(resource_path('js/Pages/Admin/Finance/Dre/Index.vue')));

        $this->assertSame('month', $this->props()['initialColumns']);
        $this->assertSame('ytd', $this->props('modo=ytd&ano=2026&mes=3')['initialColumns']);
    }

    public function test_each_column_set_shows_the_numbers_of_the_report_builder(): void
    {
        $tables = $this->props()['view']['tables'];
        $periods = [
            'month' => [DrePeriod::month(2026, 3), DrePeriod::month(2026, 2)],
            'ytd' => [DrePeriod::yearToDate(2026, 3), DrePeriod::yearToDate(2025, 3)],
            'last_year' => [DrePeriod::month(2026, 3), DrePeriod::month(2025, 3)],
        ];

        foreach ($periods as $key => [$current, $base]) {
            $report = app(DreReportBuilder::class)->build($current);
            $before = app(DreReportBuilder::class)->build($base);
            $rows = $tables[$key]['rows'];

            $this->assertSame(array_column($report['statement'], 'key'), array_column($rows, 'key'), $key);
            $this->assertSame(array_column($report['statement'], 'amount'), array_column($rows, 'amount'), $key);
            $this->assertSame(array_column($report['statement'], 'av'), array_column($rows, 'share'), $key);
            $this->assertSame(
                $before['has_data'] ? array_column($before['statement'], 'amount') : array_fill(0, 12, '—'),
                array_column($rows, 'base'),
                $key,
            );
        }

        $month = array_column($tables['month']['rows'], null, 'key');
        $this->assertSame('R$ 33.508,70', $month['net_profit']['amount']);
        $this->assertSame('-R$ 17.800,00', $month['net_profit']['base']);
        $this->assertTrue($month['net_profit']['base_negative']);
        $this->assertSame('Lucro líquido = Lucro 2 − Despesas da diretoria', $month['net_profit']['formula']);
    }

    public function test_topics_open_into_accounts_and_revenue_into_service_lines(): void
    {
        $rows = array_column($this->props()['view']['tables']['month']['rows'], null, 'key');

        $this->assertSame(
            ['NR-1' => 'R$ 55.000,50', 'Contratação' => 'R$ 30.000,00', 'Direcionamento' => 'R$ 22.000,00', 'Outras receitas' => 'R$ 1.200,25'],
            array_column($rows['revenue']['children'], 'amount', 'label'),
        );
        $this->assertSame('R$ 30.000,00', array_column($rows['revenue']['children'], 'base', 'label')['NR-1']);
        $this->assertSame('R$ 3.500,00', array_column($rows['administrative_expenses']['children'], 'amount', 'label')['Aluguel']);
        $this->assertSame([], $rows['net_revenue']['children']);
    }

    public function test_hero_follows_the_toggle_and_shows_dashes_without_data(): void
    {
        $heroes = $this->props()['view']['heroes'];

        $month = $heroes['month'];
        $this->assertSame(['R$ 33.508,70', '32,9%'], [$month['net_profit']['value'], $month['net_margin']['value']]);
        $this->assertSame(['+R$ 51.308,70', 'up', 'Fevereiro de 2026'], [$month['change']['diff'], $month['change']['direction'], $month['change']['base_title']]);
        $this->assertSame(['net_revenue', 'gross_margin', 'tax_weight'], array_column($month['kpis'], 'key'));
        $this->assertSame(['R$ 101.708,70', '57,8%', '6,0%'], array_column($month['kpis'], 'value'));
        $this->assertNotContains('net_margin', array_column($month['more'], 'key'));
        $this->assertContains('operating_margin', array_column($month['more'], 'key'));

        $this->assertSame('R$ 27.678,70', $heroes['ytd']['net_profit']['value']);
        $this->assertSame('R$ 33.508,70', $heroes['last_year']['net_profit']['value']);
        $this->assertSame('—', $heroes['last_year']['change']['pct']);

        $february = $this->props('ano=2026&mes=2')['view']['heroes']['month'];
        $this->assertTrue($february['net_profit']['negative']);
        $this->assertSame('down', $february['change']['direction']);

        $empty = $this->props('ano=2026&mes=8')['view']['heroes']['month'];
        $this->assertSame('—', $empty['net_profit']['value']);
        $this->assertNull($empty['change']['direction']);
        $this->assertSame(['—', '—', '—'], array_column($empty['kpis'], 'value'));
    }

    public function test_year_without_entries_is_first_use(): void
    {
        $props = $this->props('ano=2027&mes=1');

        $this->assertFalse($props['report']['year_has_data']);
        $this->assertTrue($props['grid']['has_chart']);
    }

    public function test_saving_in_launch_mode_changes_only_the_chosen_month_and_the_table(): void
    {
        $rent = DreAccount::query()->where('name', 'Aluguel')->firstOrFail();
        $others = fn () => DreEntry::query()->where('month', '!=', 3)->orderBy('id')->pluck('amount_cents')->all();
        $before = $others();

        $this->actingAsMfa($this->owner)->from('/admin/dre?ano=2026&mes=3')
            ->put('/admin/dre/lancamentos', ['year' => 2026, 'entries' => [['account_id' => $rent->id, 'month' => 3, 'value' => '4.500,00']]])
            ->assertSessionHas('success');

        $this->assertSame($before, $others());
        $rows = array_column($this->props()['view']['tables']['month']['rows'], 'amount', 'key');
        $this->assertSame('R$ 32.508,70', $rows['net_profit']);
    }

    public function test_whole_year_comes_only_on_demand_with_twelve_months(): void
    {
        $this->page()->assertInertia(fn (Assert $page) => $page
            ->missing('yearView')
            ->reloadOnly('yearView', fn (Assert $reload) => $reload
                ->where('yearView.year', 2026)
                ->count('yearView.months', 12)
                ->count('yearView.rows', 12)
                ->count('yearView.rows.0.values', 12)
                ->where('yearView.rows.11.values.1.amount', '-R$ 17.800,00')
                ->where('yearView.rows.11.values.1.negative', true)
                ->where('yearView.rows.11.values.2.amount', 'R$ 33.508,70')));
    }

    public function test_history_is_paginated_filtered_and_groups_the_default_chart(): void
    {
        $this->actingAsMfa($this->owner)->post('/admin/dre/contas', ['group' => 'costs', 'name' => 'Viagens'])->assertSessionHas('success');
        $this->actingAsMfa($this->owner)->post('/admin/dre/meses/2026/3/fechar')->assertSessionHas('success');

        $accounts = $this->history('accounts');
        $this->assertSame(
            ['Conta criada: Viagens', 'Plano de contas padrão criado — 19 contas e 3 linhas de serviço'],
            array_column($accounts['items'], 'description'),
        );

        $this->assertSame(['Mês 03/2026 fechado'], array_column($this->history('closing')['items'], 'description'));

        $values = $this->history('values');
        $this->assertSame(49, $values['total']);
        $this->assertSame(3, $values['last_page']);
        $this->assertCount(20, $values['items']);
        $this->assertCount(9, $this->history('values', 3)['items']);

        $this->assertSame(52, $this->history('qualquer')['total']);
    }

    public function test_history_is_offered_to_everyone_and_the_actions_only_with_permission(): void
    {
        $toolbar = (string) file_get_contents(resource_path('js/Components/Dre/DreToolbar.vue'));

        $this->assertStringContainsString('<button v-if="can.edit" type="button" :class="item" role="menuitem" @click="emit(\'accounts\')">', $toolbar);
        $this->assertStringContainsString('<button type="button" :class="item" role="menuitem" @click="emit(\'history\')">', $toolbar);
        $this->assertMatchesRegularExpression('/v-if="can\.validate"[^>]*>?\s*type="button"/', $toolbar);
    }

    private function page(string $query = 'ano=2026&mes=3')
    {
        return $this->actingAsMfa($this->owner)->get('/admin/dre?'.$query)->assertOk();
    }

    /** @return array<string, mixed> */
    private function props(string $query = 'ano=2026&mes=3'): array
    {
        $props = [];
        $this->page($query)->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    /** @return array<string, mixed> */
    private function history(string $type, int $page = 1): array
    {
        $history = [];
        $this->page("ano=2026&mes=3&historico_tipo={$type}&historico_pagina={$page}")->assertInertia(
            function (Assert $inertia) use (&$history) {
                $inertia->reloadOnly('history', function (Assert $reload) use (&$history) {
                    $history = $reload->toArray()['props']['history'];
                    $reload->etc();
                });
            },
        );

        return $history;
    }
}
