<?php

declare(strict_types=1);

namespace Tests\Feature\Dre;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreMonthClosing;
use App\Models\DreServiceLine;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesPassegTenant;
use Tests\TestCase;

/**
 * Chave única por expressão (COALESCE) do DRE: valores nulos de escopo e de linha não abrem brecha para duplicar.
 * Roda no SQLite da suíte; a mesma verificação no PostgreSQL local é feita pelo script da validação do commit.
 */
class DreUniqueIndexTest extends TestCase
{
    use RefreshDatabase;
    use UsesPassegTenant;

    private function account(DreGroup $group = DreGroup::Costs, ?int $line = null): DreAccount
    {
        return DreAccount::query()->create(['group' => $group, 'name' => 'Conta '.$group->value.($line ?? ''), 'service_line_id' => $line]);
    }

    public function test_same_account_month_and_null_scope_cannot_be_duplicated(): void
    {
        $account = $this->account();
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);

        $this->expectException(UniqueConstraintViolationException::class);
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 200]);
    }

    public function test_same_account_and_month_with_the_same_service_line_cannot_be_duplicated(): void
    {
        $line = DreServiceLine::query()->create(['name' => 'NR-1']);
        $account = $this->account(DreGroup::Revenue, $line->id);
        DreEntry::query()->create(['account_id' => $account->id, 'service_line_id' => $line->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);

        $this->expectException(UniqueConstraintViolationException::class);
        DreEntry::query()->create(['account_id' => $account->id, 'service_line_id' => $line->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);
    }

    public function test_other_month_other_line_and_other_tenant_are_distinct_rows(): void
    {
        $line = DreServiceLine::query()->create(['name' => 'NR-1']);
        $account = $this->account();
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2026, 'month' => 4, 'amount_cents' => 100]);
        DreEntry::query()->create(['account_id' => $account->id, 'year' => 2025, 'month' => 3, 'amount_cents' => 100]);
        // Linha preenchida (futuro: custos por linha) é outra chave que a linha nula.
        DreEntry::query()->create(['account_id' => $account->id, 'service_line_id' => $line->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);

        $this->inPasseg(function () {
            $other = DreAccount::query()->create(['group' => DreGroup::Costs, 'name' => 'Conta da PASSEG']);
            DreEntry::query()->create(['account_id' => $other->id, 'year' => 2026, 'month' => 3, 'amount_cents' => 100]);
            $this->assertSame(1, DreEntry::query()->count());
        });

        $this->assertSame(4, DreEntry::query()->count());
    }

    public function test_month_closing_is_unique_per_month_and_scope(): void
    {
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 3, 'closed_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);
        DreMonthClosing::query()->create(['year' => 2026, 'month' => 3, 'closed_at' => now()]);
    }
}
