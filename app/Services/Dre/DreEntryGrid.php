<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\DreMonthClosing;
use App\Models\DreServiceLine;
use App\Models\FinanceAuditLog;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePeriod;
use Illuminate\Support\Collection;

/**
 * Dados da grade de lançamentos do DRE de um ano: grupos na ordem do demonstrativo, contas (ativas e as desativadas
 * com valor no ano), valores por mês já formatados no servidor (formatação num só lugar), totais do grupo e do ano,
 * situação de cada mês (aberto/fechado) e o histórico recente da auditoria.
 */
final class DreEntryGrid
{
    public function __construct(private readonly DreMonthClosingService $closings) {}

    /** @return array<string, mixed> */
    public function build(int $year): array
    {
        $entries = DreEntry::query()
            ->whereNull('company_id')
            ->where('year', $year)
            ->get(['account_id', 'month', 'amount_cents']);

        /** @var array<int, array<int, int>> $byAccount conta => mês => centavos */
        $byAccount = [];
        foreach ($entries as $entry) {
            $byAccount[$entry->account_id][$entry->month] = ($byAccount[$entry->account_id][$entry->month] ?? 0) + $entry->amount_cents;
        }

        $accounts = DreAccount::query()->with('serviceLine:id,name,is_active')->ordered()->get()
            ->filter(fn (DreAccount $a) => $a->is_active || isset($byAccount[$a->id]))
            ->groupBy(fn (DreAccount $a) => $a->group->value);

        $groups = [];
        foreach (DreGroup::cases() as $group) {
            $groupMonths = array_fill(1, 12, 0);
            $rows = [];
            foreach ($accounts->get($group->value, new Collection) as $account) {
                $months = [];
                $total = 0;
                foreach (range(1, 12) as $month) {
                    $cents = $byAccount[$account->id][$month] ?? 0;
                    $total += $cents;
                    $groupMonths[$month] += $cents;
                    $months[$month] = ['cents' => $cents, 'input' => $cents === 0 ? '' : DreMoney::plain($cents)];
                }
                $rows[] = [
                    'id' => $account->id,
                    'name' => $account->name,
                    'is_active' => $account->is_active,
                    'service_line' => $account->serviceLine?->name,
                    'months' => $months,
                    'total' => DreMoney::format($total),
                ];
            }

            $groups[] = [
                'key' => $group->value,
                'label' => $group->label(),
                'sign' => $group->sign(),
                'accounts' => $rows,
                'months' => array_map(fn (int $c) => DreMoney::format($c), $groupMonths),
                'total' => DreMoney::format(array_sum($groupMonths)),
            ];
        }

        $closings = $this->closings->forYear($year);
        $months = [];
        foreach (range(1, 12) as $month) {
            /** @var DreMonthClosing|null $closing */
            $closing = $closings[$month] ?? null;
            $months[] = [
                'month' => $month,
                'label' => ucfirst(DrePeriod::monthName($month)),
                'short' => mb_substr(ucfirst(DrePeriod::monthName($month)), 0, 3),
                'closed' => (bool) $closing?->isClosed(),
                'closed_at' => $closing?->closed_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'closed_by' => $closing?->closedBy?->name,
            ];
        }

        return [
            'year' => $year,
            'groups' => $groups,
            'months' => $months,
            'has_chart' => DreAccount::query()->exists(),
            'service_lines' => DreServiceLine::query()->ordered()->get(['id', 'name', 'is_active'])->all(),
            'history' => $this->history(),
        ];
    }

    /** @return list<array<string, mixed>> últimas alterações do DRE (auditoria) */
    public function history(int $limit = 30): array
    {
        $logs = FinanceAuditLog::query()
            ->with(['user:id,name', 'auditable'])
            ->where('field', 'like', 'dre%')
            ->latest('id')
            ->limit($limit)
            ->get();

        $accountNames = DreAccount::query()
            ->whereIn('id', $logs->map(fn (FinanceAuditLog $l) => $l->auditable instanceof DreEntry ? $l->auditable->account_id : null)->filter()->unique())
            ->pluck('name', 'id');

        return $logs->map(fn (FinanceAuditLog $log) => [
            'id' => $log->id,
            'when' => $log->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            'user' => $log->user?->name ?? 'Sistema',
            'description' => $this->describe($log, $accountNames->all()),
            'reason' => $log->reason,
        ])->values()->all();
    }

    /** @param array<int, string> $accountNames */
    private function describe(FinanceAuditLog $log, array $accountNames): string
    {
        $auditable = $log->auditable;

        return match ($log->field) {
            FinanceAuditLog::FIELD_DRE_AMOUNT => sprintf(
                '%s · %s: %s → %s',
                $auditable instanceof DreEntry ? ($accountNames[$auditable->account_id] ?? 'Conta') : 'Conta',
                $auditable instanceof DreEntry ? sprintf('%02d/%04d', $auditable->month, $auditable->year) : '',
                DreMoney::format((int) $log->old_value),
                DreMoney::format((int) $log->new_value),
            ),
            FinanceAuditLog::FIELD_DRE_MONTH_CLOSED => 'Mês '.$this->monthLabel($log->new_value).' fechado',
            FinanceAuditLog::FIELD_DRE_MONTH_REOPENED => 'Mês '.$this->monthLabel($log->old_value).' reaberto',
            FinanceAuditLog::FIELD_DRE_ACCOUNT_CREATED => 'Conta criada: '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_RENAMED => 'Conta renomeada: '.$log->old_value.' → '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_DEACTIVATED => 'Conta desativada: '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_REACTIVATED => 'Conta reativada: '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_DELETED => 'Conta apagada (sem lançamentos): '.$log->old_value,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_CREATED => 'Linha de serviço criada: '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_RENAMED => 'Linha de serviço renomeada: '.$log->old_value.' → '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_DEACTIVATED => 'Linha de serviço desativada: '.$log->new_value,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_REACTIVATED => 'Linha de serviço reativada: '.$log->new_value,
            default => 'Alteração no DRE',
        };
    }

    private function monthLabel(?string $key): string
    {
        if ($key === null || preg_match('/^(\d{4})-(\d{2})$/', $key, $m) !== 1) {
            return '';
        }

        return $m[2].'/'.$m[1];
    }
}
