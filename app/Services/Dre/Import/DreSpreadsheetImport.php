<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use App\Models\FinanceAuditLog;
use App\Models\User;
use App\Services\Dre\DreAudit;
use App\Services\Dre\DreEntryWriter;
use App\Services\Dre\DreException;
use Illuminate\Support\Facades\DB;

/**
 * Importação de lançamentos do DRE por planilha, em duas etapas: prévia (nada gravado) e confirmação. A confirmação
 * relê o arquivo guardado (não confia no que a tela mandou), refaz a prévia com o estado atual e grava só pelo
 * DreEntryWriter, numa transação (tudo ou nada), com o histórico por valor e uma entrada agrupada da importação.
 */
final class DreSpreadsheetImport
{
    public function __construct(
        private readonly DreImportStore $store,
        private readonly DreImportReader $reader,
        private readonly DreImportPlanner $planner,
        private readonly DreEntryWriter $writer,
    ) {}

    /** @return array<string, mixed> prévia para a tela (sem os modelos) */
    public function preview(string $token, User $user, ?int $year): array
    {
        $file = $this->store->get($token, $user);
        $sheet = $this->reader->read($file['path'], $file['extension']);
        $year ??= $sheet['year'] ?? (int) now('America/Sao_Paulo')->year;
        $plan = $this->planner->plan($sheet['rows'], $year);
        unset($plan['values']);

        return $plan + [
            'token' => $token,
            'file_name' => $file['name'],
            'sheet_year' => $sheet['year'],
            'listed_limit' => DreImportPlanner::MAX_LISTED,
        ];
    }

    /** @return array{year: int, changed: int, new: int, updated: int, unchanged: int, ignored: int, errors: int, file_name: string} */
    public function confirm(string $token, User $user, int $year): array
    {
        $file = $this->store->get($token, $user);
        $sheet = $this->reader->read($file['path'], $file['extension']);
        $plan = $this->planner->plan($sheet['rows'], $year);

        if ($plan['values'] === []) {
            throw new DreImportException('Não há valores novos ou alterados para gravar.');
        }

        try {
            $changed = DB::transaction(function () use ($plan, $year, $user, $file) {
                $changed = $this->writer->saveMany($year, $plan['values'], $user);
                DreAudit::record(
                    $user,
                    FinanceAuditLog::FIELD_DRE_IMPORT,
                    null,
                    (string) $changed,
                    $user,
                    mb_substr('Importação de planilha ('.$year.'): '.$changed.($changed === 1 ? ' valor alterado' : ' valores alterados').' — arquivo '.$file['name'], 0, 500),
                );

                return $changed;
            });
        } catch (DreException $e) {
            // Mês fechado ou conta desativada entre a prévia e a confirmação: nada foi gravado.
            throw new DreImportException($e->getMessage().' Nada foi gravado; gere a prévia de novo.');
        }

        $this->store->forget($token);

        return [
            'year' => $year,
            'changed' => $changed,
            'new' => $plan['counts']['new'],
            'updated' => $plan['counts']['changed'],
            'unchanged' => $plan['counts']['unchanged'],
            'ignored' => $plan['counts']['ignored'],
            'errors' => $plan['counts']['errors'],
            'file_name' => $file['name'],
        ];
    }
}
