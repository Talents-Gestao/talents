<?php

declare(strict_types=1);

namespace App\Services\Dre;

use App\Models\DreMonthClosing;
use App\Models\FinanceAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Fechamento de mês do DRE: mês fechado trava os lançamentos; reabrir exige a permissão de fechar e um motivo
 * (mínimo de 10 caracteres). As duas ações ficam na auditoria. Escopo por empresa (company_id) nulo nesta versão.
 */
final class DreMonthClosingService
{
    public const MIN_REASON_LENGTH = 10;

    public function isClosed(int $year, int $month): bool
    {
        return DreMonthClosing::query()
            ->whereNull('company_id')
            ->where('year', $year)
            ->where('month', $month)
            ->whereNotNull('closed_at')
            ->exists();
    }

    /** @return array<int, DreMonthClosing> mês => fechamento (aberto ou fechado) */
    public function forYear(int $year): array
    {
        return DreMonthClosing::query()
            ->with('closedBy:id,name')
            ->whereNull('company_id')
            ->where('year', $year)
            ->get()
            ->keyBy('month')
            ->all();
    }

    public function close(int $year, int $month, User $user): DreMonthClosing
    {
        return DB::transaction(function () use ($year, $month, $user) {
            $closing = $this->lockedClosing($year, $month);
            if ($closing->isClosed()) {
                return $closing;
            }

            $closing->fill(['closed_at' => now(), 'closed_by' => $user->id])->save();
            DreAudit::record($closing, FinanceAuditLog::FIELD_DRE_MONTH_CLOSED, null, self::key($year, $month), $user);

            return $closing;
        });
    }

    public function reopen(int $year, int $month, User $user, string $reason): DreMonthClosing
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw new DreException('Informe o motivo da reabertura (pelo menos 10 caracteres).');
        }

        return DB::transaction(function () use ($year, $month, $user, $reason) {
            $closing = $this->lockedClosing($year, $month);
            if (! $closing->isClosed()) {
                throw new DreException('Este mês já está aberto.');
            }

            $closing->fill([
                'closed_at' => null,
                'reopened_at' => now(),
                'reopened_by' => $user->id,
                'reopen_reason' => $reason,
            ])->save();
            DreAudit::record($closing, FinanceAuditLog::FIELD_DRE_MONTH_REOPENED, self::key($year, $month), null, $user, $reason);

            return $closing;
        });
    }

    private function lockedClosing(int $year, int $month): DreMonthClosing
    {
        $closing = DreMonthClosing::query()
            ->whereNull('company_id')
            ->where('year', $year)
            ->where('month', $month)
            ->lockForUpdate()
            ->first();

        return $closing ?? DreMonthClosing::query()->create(['year' => $year, 'month' => $month]);
    }

    public static function key(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }
}
