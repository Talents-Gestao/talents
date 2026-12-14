<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreMonthClosing;
use App\Models\DreServiceLine;
use App\Models\FinanceAuditLog;
use App\Models\User;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreEntryWriter;
use App\Support\Dre\DreCalculator;
use App\Support\Dre\DrePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\DreThreeMonthExample;
use Tests\TestCase;

/**
 * Lançamentos do DRE (PRD 7.10.8): formatos pt-BR, vazio = zero, recusas, upsert idempotente, mês fechado e
 * reabertura com motivo, auditoria, conta desativada, conta com lançamento não apagada, plano padrão e linhas.
 */
class DreEntriesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->talentsOwner()->mfaVerified()->create();
    }

    private function account(DreGroup $group = DreGroup::Costs, string $name = 'Equipe de entrega', ?int $line = null): DreAccount
    {
        return DreAccount::query()->create(['group' => $group, 'name' => $name, 'service_line_id' => $line]);
    }

    /** @param list<array{0: int, 1: int, 2: ?string}> $entries conta, mês, valor */
    private function putEntries(array $entries, int $year = 2026)
    {
        return $this->actingAsMfa($this->owner)
            ->from('/admin/financeiro/dre/lancamentos')
            ->put('/admin/financeiro/dre/lancamentos', [
                'year' => $year,
                'entries' => array_map(fn (array $e) => ['account_id' => $e[0], 'month' => $e[1], 'value' => $e[2]], $entries),
            ]);
    }

    private function cents(DreAccount $account, int $month, int $year = 2026): ?int
    {
        return DreEntry::query()->where('account_id', $account->id)->where('year', $year)->where('month', $month)->value('amount_cents');
    }

    public function test_pt_br_formats_are_saved_in_cents_and_empty_is_zero(): void
    {
        $account = $this->account();

        $this->putEntries([
            [$account->id, 1, '1.234,56'],
            [$account->id, 2, '1234,56'],
            [$account->id, 3, '1.234'],
            [$account->id, 4, ''],
            [$account->id, 5, null],
        ])->assertRedirect('/admin/financeiro/dre/lancamentos')->assertSessionHas('success', 'Lançamentos salvos.');

        $this->assertSame(123_456, $this->cents($account, 1));
        $this->assertSame(123_456, $this->cents($account, 2));
        $this->assertSame(123_400, $this->cents($account, 3));
        $this->assertNull($this->cents($account, 4), 'Vazio num mês sem lançamento não cria registro.');
        $this->assertNull($this->cents($account, 5));

        // Vazio num mês com valor zera o lançamento (e fica na auditoria).
        $this->putEntries([[$account->id, 1, '']])->assertSessionHas('success');
        $this->assertSame(0, $this->cents($account, 1));
    }

    public function test_negative_and_invalid_text_are_refused_without_saving_anything(): void
    {
        $account = $this->account();

        $this->putEntries([
            [$account->id, 1, '100,00'],
            [$account->id, 2, '-10,00'],
            [$account->id, 3, 'abc'],
            [$account->id, 4, '10.5'],
        ])->assertSessionHasErrors([
            'entries.1.value' => 'O valor não pode ser negativo.',
            'entries.2.value' => 'Valor inválido. Use o formato 1.234,56.',
            'entries.3.value' => 'Valor inválido. Use o formato 1.234,56.',
        ]);

        $this->assertSame(0, DreEntry::query()->count(), 'Tudo ou nada: com erro, nada é gravado.');
    }

    public function test_save_is_idempotent_and_audited(): void
    {
        $account = $this->account();

        $this->putEntries([[$account->id, 3, '500,00']])->assertSessionHas('success', 'Lançamentos salvos.');
        $this->putEntries([[$account->id, 3, '500,00']])->assertSessionHas('success', 'Nenhum valor foi alterado.');
        $this->putEntries([[$account->id, 3, '500,00'], [$account->id, 3, '500,00']])->assertSessionHas('success');

        $this->assertSame(1, DreEntry::query()->count());
        $this->assertSame(1, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_AMOUNT)->count());

        $this->putEntries([[$account->id, 3, '750,25']]);
        $log = FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_AMOUNT)->latest('id')->firstOrFail();
        $this->assertSame('50000', $log->old_value);
        $this->assertSame('75025', $log->new_value);
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertNotNull($log->created_at);
        $this->assertSame(1, DreEntry::query()->count());
        $this->assertSame($this->owner->id, DreEntry::query()->value('updated_by'));
    }

    public function test_writer_upserts_an_existing_row_instead_of_duplicating(): void
    {
        $account = $this->account();
        $writer = app(DreEntryWriter::class);

        $writer->save($account, 2026, 6, 100, $this->owner);
        $writer->save($account, 2026, 6, 200, $this->owner);
        $writer->save($account, 2026, 6, 200, $this->owner);

        $this->assertSame(1, DreEntry::query()->count());
        $this->assertSame(200, $this->cents($account, 6));
    }

    public function test_closed_month_refuses_edits_until_reopened_with_a_reason(): void
    {
        $account = $this->account();
        $this->putEntries([[$account->id, 3, '100,00']]);

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/3/fechar')->assertSessionHas('success');
        $this->assertTrue(DreMonthClosing::query()->where('year', 2026)->where('month', 3)->firstOrFail()->isClosed());

        $this->putEntries([[$account->id, 3, '999,00']])
            ->assertSessionHas('error', 'O mês 03/2026 está fechado. Reabra o mês para alterar os lançamentos.');
        $this->assertSame(10_000, $this->cents($account, 3));

        // Outro mês continua aberto.
        $this->putEntries([[$account->id, 4, '1,00']])->assertSessionHas('success');

        // Reabrir exige motivo de pelo menos 10 caracteres.
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/3/reabrir', ['reason' => 'curto'])
            ->assertSessionHasErrors('reason');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/3/reabrir', ['reason' => 'Nota fiscal lançada em duplicidade'])
            ->assertSessionHas('success');

        $this->putEntries([[$account->id, 3, '999,00']])->assertSessionHas('success');
        $this->assertSame(99_900, $this->cents($account, 3));

        $closed = FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_MONTH_CLOSED)->firstOrFail();
        $reopened = FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_MONTH_REOPENED)->firstOrFail();
        $this->assertSame('2026-03', $closed->new_value);
        $this->assertSame('Nota fiscal lançada em duplicidade', $reopened->reason);
        $this->assertSame($this->owner->id, $reopened->user_id);

        $closing = DreMonthClosing::query()->where('month', 3)->firstOrFail();
        $this->assertFalse($closing->isClosed());
        $this->assertSame('Nota fiscal lançada em duplicidade', $closing->reopen_reason);
    }

    public function test_closing_twice_is_harmless_and_reopening_an_open_month_is_refused(): void
    {
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/5/fechar');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/5/fechar');
        $this->assertSame(1, DreMonthClosing::query()->count());
        $this->assertSame(1, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_MONTH_CLOSED)->count());

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/6/reabrir', ['reason' => 'Motivo qualquer aqui'])
            ->assertSessionHas('error', 'Este mês já está aberto.');

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/13/fechar')->assertNotFound();
    }

    public function test_deactivated_account_refuses_new_values_and_keeps_its_history(): void
    {
        $account = $this->account();
        $this->putEntries([[$account->id, 1, '300,00']]);

        $this->actingAsMfa($this->owner)->patch("/admin/financeiro/dre/contas/{$account->id}/situacao", ['active' => false])
            ->assertSessionHas('success');

        $this->putEntries([[$account->id, 2, '10,00']])->assertSessionHas('error');
        $this->assertNull($this->cents($account, 2));

        // A conta desativada continua na grade do ano em que tem valor, e some do ano sem valor.
        $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/lancamentos?ano=2026')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Entries')
                ->where('grid.groups.3.accounts.0.name', 'Equipe de entrega')
                ->where('grid.groups.3.accounts.0.is_active', false)
                ->where('grid.groups.3.accounts.0.months.1.input', '300,00')
                ->where('grid.groups.3.accounts.0.total', 'R$ 300,00'));
        $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/lancamentos?ano=2025')
            ->assertInertia(fn (Assert $page) => $page->where('grid.groups.3.accounts', []));
    }

    public function test_account_with_entries_is_not_deleted_and_without_entries_is(): void
    {
        $used = $this->account(DreGroup::Costs, 'Usada');
        $unused = $this->account(DreGroup::Costs, 'Sem uso');
        $this->putEntries([[$used->id, 1, '1,00']]);

        $this->actingAsMfa($this->owner)->delete("/admin/financeiro/dre/contas/{$used->id}")
            ->assertSessionHas('error', 'Esta conta tem lançamentos e não pode ser apagada. Desative a conta para tirá-la da grade.');
        $this->assertNotNull($used->fresh());

        $this->actingAsMfa($this->owner)->delete("/admin/financeiro/dre/contas/{$unused->id}")->assertSessionHas('success');
        $this->assertNull($unused->fresh());
        $this->assertSame(1, FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_ACCOUNT_DELETED)->count());
    }

    public function test_default_chart_is_created_only_by_the_explicit_action_and_is_idempotent(): void
    {
        $this->assertSame(0, DreAccount::query()->count());

        $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/lancamentos')
            ->assertInertia(fn (Assert $page) => $page->where('grid.has_chart', false));
        $this->assertSame(0, DreAccount::query()->count(), 'Abrir a tela não cria contas.');

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/plano-padrao')
            ->assertSessionHas('success', 'Plano de contas padrão criado (19 contas).');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/plano-padrao')
            ->assertSessionHas('success', 'O plano de contas padrão já estava completo.');

        $names = fn (DreGroup $g) => DreAccount::query()->where('group', $g->value)->ordered()->pluck('name')->all();
        $this->assertSame(['NR-1', 'Contratação', 'Direcionamento', 'Outras receitas'], $names(DreGroup::Revenue));
        $this->assertSame(['Devoluções e cancelamentos'], $names(DreGroup::Returns));
        $this->assertSame(['Simples Nacional (DAS)'], $names(DreGroup::Taxes));
        $this->assertSame(['Equipe de entrega', 'Sistemas e softwares', 'Terceiros e consultores parceiros', 'Comissões de vendas'], $names(DreGroup::Costs));
        $this->assertSame(['Aluguel', 'Contabilidade', 'Marketing', 'Tarifas bancárias e juros', 'Outras despesas administrativas'], $names(DreGroup::AdministrativeExpenses));
        $this->assertSame(['Equipamentos', 'Cursos e capacitação', 'Outros'], $names(DreGroup::Investments));
        $this->assertSame(['Pró-labore'], $names(DreGroup::DirectorExpenses));

        $this->assertSame(['NR-1', 'Contratação', 'Direcionamento'], DreServiceLine::query()->ordered()->pluck('name')->all());
        $nr1 = DreAccount::query()->where('name', 'NR-1')->firstOrFail();
        $this->assertSame('NR-1', $nr1->serviceLine->name);
        $this->assertNull(DreAccount::query()->where('name', 'Outras receitas')->value('service_line_id'));
        $this->assertSame(DreChartService::OTHER_REVENUE_ACCOUNT, 'Outras receitas');
    }

    public function test_revenue_entry_carries_the_service_line_and_other_groups_do_not(): void
    {
        app(DreChartService::class)->createDefaultChart($this->owner);
        $nr1 = DreAccount::query()->where('name', 'NR-1')->firstOrFail();
        $taxes = DreAccount::query()->where('name', 'Simples Nacional (DAS)')->firstOrFail();

        $this->putEntries([[$nr1->id, 1, '1.000,00'], [$taxes->id, 1, '60,00']]);

        $this->assertSame($nr1->service_line_id, DreEntry::query()->where('account_id', $nr1->id)->value('service_line_id'));
        $this->assertNull(DreEntry::query()->where('account_id', $taxes->id)->value('service_line_id'));
    }

    public function test_deactivated_service_line_keeps_history_and_new_line_gets_a_revenue_account(): void
    {
        app(DreChartService::class)->createDefaultChart($this->owner);
        $line = DreServiceLine::query()->where('name', 'Direcionamento')->firstOrFail();
        $account = DreAccount::query()->where('service_line_id', $line->id)->firstOrFail();
        $this->putEntries([[$account->id, 2, '2.500,00']]);

        $this->actingAsMfa($this->owner)->patch("/admin/financeiro/dre/linhas/{$line->id}/situacao", ['active' => false])->assertSessionHas('success');

        $this->assertFalse($line->fresh()->is_active);
        $this->assertFalse($account->fresh()->is_active);
        $this->assertSame(250_000, $this->cents($account, 2), 'O histórico continua.');

        // Conta de linha desativada não é reativada sozinha.
        $this->actingAsMfa($this->owner)->patch("/admin/financeiro/dre/contas/{$account->id}/situacao", ['active' => true])
            ->assertSessionHas('error', 'Reative a linha de serviço «Direcionamento» antes da conta.');

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/linhas', ['name' => 'Palestras'])->assertSessionHas('success');
        $this->assertSame('Palestras', DreAccount::query()->where('group', 'revenue')->where('name', 'Palestras')->firstOrFail()->serviceLine->name);

        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/linhas', ['name' => 'Palestras'])->assertSessionHasErrors('name');
    }

    public function test_accounts_are_created_renamed_and_names_are_unique_per_group(): void
    {
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/contas', ['group' => 'costs', 'name' => 'Viagens'])->assertSessionHas('success');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/contas', ['group' => 'costs', 'name' => 'Viagens'])->assertSessionHasErrors('name');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/contas', ['group' => 'administrative_expenses', 'name' => 'Viagens'])->assertSessionHas('success');
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/contas', ['group' => 'lucro', 'name' => 'X'])->assertSessionHasErrors('group');

        $account = DreAccount::query()->where('group', 'costs')->where('name', 'Viagens')->firstOrFail();
        $this->actingAsMfa($this->owner)->put("/admin/financeiro/dre/contas/{$account->id}", ['name' => 'Viagens a clientes'])->assertSessionHas('success');
        $this->assertSame('Viagens a clientes', $account->fresh()->name);

        $renamed = FinanceAuditLog::query()->where('field', FinanceAuditLog::FIELD_DRE_ACCOUNT_RENAMED)->firstOrFail();
        $this->assertSame(['Viagens', 'Viagens a clientes'], [$renamed->old_value, $renamed->new_value]);
    }

    public function test_three_month_example_matches_the_hand_calculation(): void
    {
        DreThreeMonthExample::seed($this->owner);

        $rows = DreEntry::query()->with('account')->get()->map(fn (DreEntry $e) => [
            'group' => $e->account->group, 'amount_cents' => $e->amount_cents, 'year' => $e->year, 'month' => $e->month,
            'account_id' => $e->account_id, 'service_line_id' => $e->service_line_id,
        ])->all();

        $periods = [DrePeriod::month(2026, 1), DrePeriod::month(2026, 2), DrePeriod::month(2026, 3), DrePeriod::quarter(2026, 1)];
        foreach (DreThreeMonthExample::EXPECTED as $key => $expected) {
            $actual = array_map(fn (DrePeriod $p) => DreCalculator::subtotals(DreCalculator::groupTotals($rows, $p))[$key], $periods);
            $this->assertSame($expected, $actual, $key);
        }
    }

    public function test_entries_screen_shows_history_and_month_status(): void
    {
        $account = $this->account();
        $this->putEntries([[$account->id, 3, '1.500,00']]);
        $this->actingAsMfa($this->owner)->post('/admin/financeiro/dre/meses/2026/3/fechar');

        $this->actingAsMfa($this->owner)->get('/admin/financeiro/dre/lancamentos?ano=2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Finance/Dre/Entries')
                ->where('grid.year', 2026)
                ->where('grid.months.2.closed', true)
                ->where('grid.months.3.closed', false)
                ->where('grid.groups.3.months.3', 'R$ 1.500,00')
                ->where('grid.history.0.description', 'Mês 03/2026 fechado')
                ->where('grid.history.1.description', 'Equipe de entrega · 03/2026: R$ 0,00 → R$ 1.500,00')
                ->where('can', ['edit' => true, 'validate' => true]));
    }
}
