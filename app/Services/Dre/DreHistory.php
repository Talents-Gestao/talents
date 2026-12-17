<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\FinanceAuditLog;
use App\Support\Dre\DreMoney;
use Illuminate\Support\Collection;

/**
 * Histórico do DRE para a tela: lê a auditoria (sem alterar o que é gravado), filtra por tipo, pagina e junta numa
 * linha só os registros da criação do plano de contas padrão.
 */
final class DreHistory
{
    public const PER_PAGE = 20;

    private const TYPES = [
        'values' => [FinanceAuditLog::FIELD_DRE_AMOUNT, FinanceAuditLog::FIELD_DRE_IMPORT],
        'accounts' => [
            FinanceAuditLog::FIELD_DRE_ACCOUNT_CREATED,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_RENAMED,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_DEACTIVATED,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_REACTIVATED,
            FinanceAuditLog::FIELD_DRE_ACCOUNT_DELETED,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_CREATED,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_RENAMED,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_DEACTIVATED,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_REACTIVATED,
        ],
        'closing' => [FinanceAuditLog::FIELD_DRE_MONTH_CLOSED, FinanceAuditLog::FIELD_DRE_MONTH_REOPENED],
    ];

    /** Criações do plano padrão saem na mesma transação: registros seguidos do mesmo autor em poucos segundos. */
    private const CHART_WINDOW_SECONDS = 5;

    /** @return array{type: string, page: int, last_page: int, total: int, items: list<array<string, mixed>>} */
    public function page(string $type, int $page): array
    {
        $type = isset(self::TYPES[$type]) ? $type : 'all';

        $logs = FinanceAuditLog::query()
            ->where('field', 'like', 'dre%')
            ->when($type !== 'all', fn ($q) => $q->whereIn('field', self::TYPES[$type]))
            ->latest('id')
            ->toBase()
            ->get(['id', 'field', 'user_id', 'new_value', 'created_at']);

        $entries = $this->group($logs);
        $total = count($entries);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $slice = array_slice($entries, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return [
            'type' => $type,
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
            'items' => $this->present($slice),
        ];
    }

    /**
     * @param  Collection<int, object>  $logs  do mais novo para o mais antigo
     * @return list<array{id: int, summary: string|null}>
     */
    private function group(Collection $logs): array
    {
        $defaults = [
            ...DreChartService::DEFAULT_SERVICE_LINES,
            DreChartService::OTHER_REVENUE_ACCOUNT,
            ...array_merge(...array_values(DreChartService::DEFAULT_ACCOUNTS)),
        ];
        $creation = fn (object $log): bool => in_array($log->field, [
            FinanceAuditLog::FIELD_DRE_ACCOUNT_CREATED,
            FinanceAuditLog::FIELD_DRE_SERVICE_LINE_CREATED,
        ], true) && in_array($log->new_value, $defaults, true);

        $entries = [];
        $run = [];
        $flush = function () use (&$entries, &$run): void {
            if (count($run) >= 3) {
                $accounts = count(array_filter($run, fn (object $l) => $l->field === FinanceAuditLog::FIELD_DRE_ACCOUNT_CREATED));
                $lines = count($run) - $accounts;
                $entries[] = [
                    'id' => (int) $run[0]->id,
                    'summary' => 'Plano de contas padrão criado — '.$accounts.($accounts === 1 ? ' conta' : ' contas')
                        .($lines > 0 ? ' e '.$lines.($lines === 1 ? ' linha de serviço' : ' linhas de serviço') : ''),
                ];
            } else {
                foreach ($run as $log) {
                    $entries[] = ['id' => (int) $log->id, 'summary' => null];
                }
            }
            $run = [];
        };

        foreach ($logs as $log) {
            if (! $creation($log)) {
                $flush();
                $entries[] = ['id' => (int) $log->id, 'summary' => null];

                continue;
            }
            $last = end($run);
            if ($last !== false && ($last->user_id !== $log->user_id
                || abs(strtotime((string) $last->created_at) - strtotime((string) $log->created_at)) > self::CHART_WINDOW_SECONDS)) {
                $flush();
            }
            $run[] = $log;
        }
        $flush();

        return $entries;
    }

    /**
     * @param  list<array{id: int, summary: string|null}>  $entries
     * @return list<array<string, mixed>>
     */
    private function present(array $entries): array
    {
        $logs = FinanceAuditLog::query()
            ->with(['user:id,name', 'auditable'])
            ->whereIn('id', array_column($entries, 'id'))
            ->get()
            ->keyBy('id');

        $accountNames = DreAccount::query()
            ->whereIn('id', $logs->map(fn (FinanceAuditLog $l) => $l->auditable instanceof DreEntry ? $l->auditable->account_id : null)->filter()->unique())
            ->pluck('name', 'id')
            ->all();

        return array_map(function (array $entry) use ($logs, $accountNames) {
            /** @var FinanceAuditLog $log */
            $log = $logs[$entry['id']];

            return [
                'id' => $log->id,
                'when' => $log->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'user' => $log->user?->name ?? 'Sistema',
                'description' => $entry['summary'] ?? $this->describe($log, $accountNames),
                'reason' => $log->field === FinanceAuditLog::FIELD_DRE_IMPORT ? null : $log->reason,
            ];
        }, $entries);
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
            FinanceAuditLog::FIELD_DRE_IMPORT => (string) ($log->reason ?? 'Importação de planilha'),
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
