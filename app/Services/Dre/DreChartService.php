<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreServiceLine;
use App\Models\FinanceAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Plano de contas e linhas de serviço do DRE (PRD 7.10.8). Grupos fixos; contas e linhas editáveis (adicionar,
 * renomear, desativar). Conta com lançamento nunca é apagada, só desativada. O plano padrão só nasce pela ação
 * explícita «Criar plano de contas padrão» (idempotente: o que já existe pelo nome não é duplicado).
 */
final class DreChartService
{
    public const DEFAULT_SERVICE_LINES = ['NR-1', 'Contratação', 'Direcionamento'];

    public const OTHER_REVENUE_ACCOUNT = 'Outras receitas';

    /** Contas padrão dos grupos que não são receita (as de receita saem das linhas de serviço). */
    public const DEFAULT_ACCOUNTS = [
        'returns' => ['Devoluções e cancelamentos'],
        'taxes' => ['Simples Nacional (DAS)'],
        'costs' => ['Equipe de entrega', 'Sistemas e softwares', 'Terceiros e consultores parceiros', 'Comissões de vendas'],
        'administrative_expenses' => ['Aluguel', 'Contabilidade', 'Marketing', 'Tarifas bancárias e juros', 'Outras despesas administrativas'],
        'investments' => ['Equipamentos', 'Cursos e capacitação', 'Outros'],
        'director_expenses' => ['Pró-labore'],
    ];

    public function hasChart(): bool
    {
        return DreAccount::query()->exists();
    }

    /**
     * Contas de cada grupo (inclusive desativadas) e linhas de serviço, para o gerenciamento na própria página.
     *
     * @return array{groups: list<array<string, mixed>>, service_lines: list<array<string, mixed>>}
     */
    public function catalog(): array
    {
        $accounts = DreAccount::query()->with('serviceLine:id,name')->withCount('entries')->ordered()->get()
            ->groupBy(fn (DreAccount $a) => $a->group->value);

        return [
            'groups' => array_map(fn (DreGroup $group) => [
                'key' => $group->value,
                'label' => $group->label(),
                'by_service_line' => $group->classifiedByServiceLine(),
                'accounts' => $accounts->get($group->value, collect())->map(fn (DreAccount $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'is_active' => $a->is_active,
                    'service_line' => $a->serviceLine?->name,
                    'has_entries' => $a->entries_count > 0,
                ])->values()->all(),
            ], DreGroup::cases()),
            'service_lines' => DreServiceLine::query()->ordered()->get(['id', 'name', 'is_active'])
                ->map(fn (DreServiceLine $l) => ['id' => $l->id, 'name' => $l->name, 'is_active' => $l->is_active])
                ->all(),
        ];
    }

    /** @return int quantas contas foram criadas */
    public function createDefaultChart(User $user): int
    {
        return DB::transaction(function () use ($user) {
            $created = 0;

            foreach (self::DEFAULT_SERVICE_LINES as $name) {
                $line = DreServiceLine::query()->where('name', $name)->first()
                    ?? $this->createServiceLine($name, $user, createRevenueAccount: false);
                $created += $this->ensureAccount(DreGroup::Revenue, $name, $line->id, $user) ? 1 : 0;
            }
            $created += $this->ensureAccount(DreGroup::Revenue, self::OTHER_REVENUE_ACCOUNT, null, $user) ? 1 : 0;

            foreach (self::DEFAULT_ACCOUNTS as $group => $names) {
                foreach ($names as $name) {
                    $created += $this->ensureAccount(DreGroup::from($group), $name, null, $user) ? 1 : 0;
                }
            }

            return $created;
        });
    }

    /** Linha nova já ganha a conta de receita com o mesmo nome (receita é classificada pela conta). */
    public function createServiceLine(string $name, User $user, bool $createRevenueAccount = true): DreServiceLine
    {
        return DB::transaction(function () use ($name, $user, $createRevenueAccount) {
            $line = DreServiceLine::query()->create([
                'name' => $name,
                'sort_order' => (int) DreServiceLine::query()->max('sort_order') + 1,
            ]);
            DreAudit::record($line, FinanceAuditLog::FIELD_DRE_SERVICE_LINE_CREATED, null, $name, $user);

            if ($createRevenueAccount) {
                $this->ensureAccount(DreGroup::Revenue, $name, $line->id, $user);
            }

            return $line;
        });
    }

    public function renameServiceLine(DreServiceLine $line, string $name, User $user): void
    {
        if ($line->name === $name) {
            return;
        }
        $old = $line->name;
        $line->update(['name' => $name]);
        DreAudit::record($line, FinanceAuditLog::FIELD_DRE_SERVICE_LINE_RENAMED, $old, $name, $user);
    }

    /** Desativar a linha desativa as contas de receita dela; o histórico continua no DRE. */
    public function setServiceLineActive(DreServiceLine $line, bool $active, User $user): void
    {
        if ($line->is_active === $active) {
            return;
        }

        DB::transaction(function () use ($line, $active, $user) {
            $line->update(['is_active' => $active]);
            DreAudit::record($line, $active ? FinanceAuditLog::FIELD_DRE_SERVICE_LINE_REACTIVATED : FinanceAuditLog::FIELD_DRE_SERVICE_LINE_DEACTIVATED, null, $line->name, $user);

            foreach ($line->accounts()->get() as $account) {
                $this->setAccountActive($account, $active, $user);
            }
        });
    }

    public function createAccount(DreGroup $group, string $name, ?int $serviceLineId, User $user): DreAccount
    {
        if (! $group->classifiedByServiceLine()) {
            $serviceLineId = null;
        }

        return DB::transaction(function () use ($group, $name, $serviceLineId, $user) {
            $account = DreAccount::query()->create([
                'group' => $group,
                'name' => $name,
                'service_line_id' => $serviceLineId,
                'sort_order' => (int) DreAccount::query()->where('group', $group->value)->max('sort_order') + 1,
            ]);
            DreAudit::record($account, FinanceAuditLog::FIELD_DRE_ACCOUNT_CREATED, null, $name, $user);

            return $account;
        });
    }

    public function renameAccount(DreAccount $account, string $name, User $user): void
    {
        if ($account->name === $name) {
            return;
        }
        $old = $account->name;
        $account->update(['name' => $name]);
        DreAudit::record($account, FinanceAuditLog::FIELD_DRE_ACCOUNT_RENAMED, $old, $name, $user);
    }

    public function setAccountActive(DreAccount $account, bool $active, User $user): void
    {
        if ($account->is_active === $active) {
            return;
        }
        if ($active && $account->service_line_id !== null && ! $account->serviceLine?->is_active) {
            throw new DreException('Reative a linha de serviço «'.$account->serviceLine?->name.'» antes da conta.');
        }

        $account->update(['is_active' => $active]);
        DreAudit::record($account, $active ? FinanceAuditLog::FIELD_DRE_ACCOUNT_REACTIVATED : FinanceAuditLog::FIELD_DRE_ACCOUNT_DEACTIVATED, null, $account->name, $user);
    }

    /** Só conta sem nenhum lançamento é apagada; com lançamento, desative. */
    public function deleteAccount(DreAccount $account, User $user): void
    {
        DB::transaction(function () use ($account, $user) {
            if ($account->entries()->exists()) {
                throw new DreException('Esta conta tem lançamentos e não pode ser apagada. Desative a conta para tirá-la da grade.');
            }

            DreAudit::record($account, FinanceAuditLog::FIELD_DRE_ACCOUNT_DELETED, $account->name, null, $user);
            $account->delete();
        });
    }

    private function ensureAccount(DreGroup $group, string $name, ?int $serviceLineId, User $user): bool
    {
        if (DreAccount::query()->where('group', $group->value)->where('name', $name)->exists()) {
            return false;
        }

        $this->createAccount($group, $name, $serviceLineId, $user);

        return true;
    }
}
