<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Models\AdminUserPermission;
use App\Models\DreAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/** Página única do DRE: item próprio no menu, 12 tópicos em ordem, gravação por tópico, mês fechado e URLs antigas. */
class DrePageTest extends TestCase
{
    use RefreshDatabase;

    private const TOPICS = [
        'revenue', 'returns', 'taxes', 'net_revenue', 'costs', 'gross_profit',
        'administrative_expenses', 'profit_1', 'investments', 'profit_2', 'director_expenses', 'net_profit',
    ];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
        DreThreeMonthExample::seed($this->owner);
    }

    public function test_sidebar_has_its_own_dre_item_outside_finance(): void
    {
        $layout = str_replace("\r\n", "\n", (string) file_get_contents(resource_path('js/Layouts/AdminLayout.vue')));

        preg_match('/const financeiroModules = \[(.*?)\];/s', $layout, $modules);
        $this->assertStringNotContainsString('financeiro_dre', $modules[1]);

        $finance = strpos($layout, 'label="Financeiro"');
        $financeEnd = strpos($layout, '</SidebarNavGroup>', $finance);
        $this->assertStringNotContainsString('dre', substr($layout, $finance, $financeEnd - $finance));

        $item = strpos($layout, "route('admin.dre.index')");
        $this->assertGreaterThan($financeEnd, $item, 'O item DRE vem logo depois do grupo Financeiro.');
        $this->assertLessThan(strpos($layout, 'label="Configuração"', $financeEnd), $item);
        $this->assertStringContainsString("v-if=\"canAdmin('financeiro_dre')\"", substr($layout, $item - 200, 200));
    }

    public function test_page_answers_only_with_the_permission_and_shares_it_with_the_menu(): void
    {
        $viewer = User::factory()->superAdmin()->mfaVerified()->create(['is_owner' => false]);
        $this->actingAsMfa($viewer)->get('/admin/dre')->assertForbidden();

        AdminUserPermission::query()->create([
            'user_workspace_id' => $viewer->workspaces()->firstOrFail()->id,
            'module' => 'financeiro_dre',
            'action' => 'view',
        ]);

        $this->actingAsMfa($viewer->fresh())->get('/admin/dre')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Index')
                ->where('auth.user.admin_permissions.financeiro_dre', ['view'])
                ->where('can', ['edit' => false, 'validate' => false]));
    }

    public function test_page_has_the_twelve_topics_in_order_with_texts(): void
    {
        $report = $this->page()['report'];

        $this->assertSame(self::TOPICS, array_column($report['statement'], 'key'));
        $rows = array_column($report['statement'], null, 'key');
        $this->assertSame('Gastos diretos para entregar o serviço.', $rows['costs']['description']);
        $this->assertSame('Lucro 1 = Lucro bruto − Despesas administrativas', $rows['profit_1']['formula']);
        $this->assertSame('Margem operacional', $rows['profit_1']['margin_label']);
        $this->assertSame('49,5%', $rows['profit_1']['margin']);
    }

    public function test_saving_one_cell_updates_the_topic_and_the_following_results_only(): void
    {
        $before = array_column($this->page()['report']['statement'], 'amount_cents', 'key');
        $rent = DreAccount::query()->where('name', 'Aluguel')->firstOrFail();

        // Março: aluguel passa de 3.500,00 para 4.500,00.
        $this->actingAsMfa($this->owner)->from('/admin/dre')
            ->put('/admin/dre/lancamentos', ['year' => 2026, 'entries' => [['account_id' => $rent->id, 'month' => 3, 'value' => '4.500,00']]])
            ->assertSessionHas('success');

        $after = array_column($this->page()['report']['statement'], 'amount_cents', 'key');
        $changed = [];
        foreach ($after as $key => $cents) {
            if ($cents !== $before[$key]) {
                $changed[$key] = $cents - $before[$key];
            }
        }

        $this->assertSame([
            'administrative_expenses' => 100_000,
            'profit_1' => -100_000,
            'profit_2' => -100_000,
            'net_profit' => -100_000,
        ], $changed);
    }

    public function test_closed_month_locks_every_topic(): void
    {
        $this->actingAsMfa($this->owner)->post('/admin/dre/meses/2026/3/fechar')->assertSessionHas('success');

        foreach (DreAccount::query()->get()->unique(fn (DreAccount $a) => $a->group->value) as $account) {
            $this->actingAsMfa($this->owner)->from('/admin/dre')
                ->put('/admin/dre/lancamentos', ['year' => 2026, 'entries' => [['account_id' => $account->id, 'month' => 3, 'value' => '1,00']]])
                ->assertSessionHas('error');
        }

        $this->assertTrue($this->page()['grid']['months'][2]['closed']);
        $this->assertSame('R$ 33.508,70', array_column($this->page()['report']['statement'], 'amount', 'key')['net_profit']);
    }

    public function test_old_urls_redirect_permanently_keeping_the_query(): void
    {
        $cases = [
            '/admin/financeiro/dre' => '/admin/dre',
            '/admin/financeiro/dre/lancamentos' => '/admin/dre',
            '/admin/financeiro/dre/contas' => '/admin/dre',
            '/admin/financeiro/dre/exportar/pdf' => '/admin/dre/exportar/pdf',
            '/admin/financeiro/dre/exportar/excel' => '/admin/dre/exportar/excel',
        ];

        foreach ($cases as $old => $new) {
            $response = $this->actingAsMfa($this->owner)->get($old.'?ano=2026')->assertStatus(301);
            $this->assertStringEndsWith($new.'?ano=2026', (string) $response->headers->get('Location'));
        }
    }

    public function test_excel_follows_the_topic_order_of_the_page(): void
    {
        $labels = array_column($this->page()['report']['statement'], 'label');
        $file = tempnam(sys_get_temp_dir(), 'dre');
        file_put_contents($file, $this->actingAsMfa($this->owner)->get('/admin/dre/exportar/excel?modo=month&ano=2026&mes=3')->assertOk()->getContent());
        $column = array_column(IOFactory::createReader('Xlsx')->load($file)->getActiveSheet()->toArray(), 0);
        unlink($file);

        $this->assertSame($labels, array_values(array_intersect($column, $labels)));
    }

    /** @return array<string, mixed> props da página em março de 2026 */
    private function page(): array
    {
        $props = [];
        $this->actingAsMfa($this->owner)->get('/admin/dre?modo=month&ano=2026&mes=3')->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

        return $props;
    }
}
