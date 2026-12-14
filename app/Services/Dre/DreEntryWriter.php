<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Models\FinanceAuditLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Única porta de gravação dos lançamentos do DRE: upsert por conta + ano + mês + escopo + linha (duplo clique não
 * duplica: trava o registro e, se dois pedidos criarem juntos, a chave única recusa o segundo e ele tenta de novo
 * como atualização). Mês fechado e conta desativada recusam; a auditoria guarda o valor anterior e o novo.
 */
final class DreEntryWriter
{
    public function __construct(private readonly DreMonthClosingService $closings) {}

    /**
     * Grava vários valores de um ano numa transação só (tudo ou nada).
     *
     * @param  list<array{account: DreAccount, month: int, cents: int}>  $values
     * @return int quantos valores mudaram
     */
    public function saveMany(int $year, array $values, User $user): int
    {
        foreach ($values as $value) {
            $this->guard($value['account'], $year, $value['month']);
        }

        return $this->withRetry(function () use ($year, $values, $user) {
            return DB::transaction(function () use ($year, $values, $user) {
                $changed = 0;
                foreach ($values as $value) {
                    $changed += $this->write($value['account'], $year, $value['month'], $value['cents'], $user) ? 1 : 0;
                }

                return $changed;
            });
        });
    }

    public function save(DreAccount $account, int $year, int $month, int $cents, User $user): bool
    {
        return $this->saveMany($year, [['account' => $account, 'month' => $month, 'cents' => $cents]], $user) > 0;
    }

    private function guard(DreAccount $account, int $year, int $month): void
    {
        if ($month < 1 || $month > 12) {
            throw new DreException('Mês inválido.');
        }
        if ($this->closings->isClosed($year, $month)) {
            throw new DreException('O mês '.sprintf('%02d/%04d', $month, $year).' está fechado. Reabra o mês para alterar os lançamentos.');
        }
    }

    private function write(DreAccount $account, int $year, int $month, int $cents, User $user): bool
    {
        // Revalida dentro da transação: o mês pode ter sido fechado entre a leitura da tela e a gravação.
        $this->guard($account, $year, $month);

        $serviceLineId = $account->group->classifiedByServiceLine() ? $account->service_line_id : null;

        $entry = DreEntry::query()
            ->whereNull('company_id')
            ->where('account_id', $account->id)
            ->where('year', $year)
            ->where('month', $month)
            ->when($serviceLineId === null, fn ($q) => $q->whereNull('service_line_id'), fn ($q) => $q->where('service_line_id', $serviceLineId))
            ->lockForUpdate()
            ->first();

        $old = $entry?->amount_cents ?? 0;
        if ($old === $cents) {
            return false;
        }

        if (! $account->is_active) {
            throw new DreException('A conta «'.$account->name.'» está desativada. Reative a conta para lançar valores.');
        }

        if ($entry === null) {
            $entry = DreEntry::query()->create([
                'account_id' => $account->id,
                'service_line_id' => $serviceLineId,
                'year' => $year,
                'month' => $month,
                'amount_cents' => $cents,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        } else {
            $entry->fill(['amount_cents' => $cents, 'updated_by' => $user->id])->save();
        }

        DreAudit::record($entry, FinanceAuditLog::FIELD_DRE_AMOUNT, (string) $old, (string) $cents, $user);

        return true;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withRetry(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            // Outro pedido criou o mesmo lançamento ao mesmo tempo: a segunda tentativa o encontra e atualiza.
            return $callback();
        }
    }
}
