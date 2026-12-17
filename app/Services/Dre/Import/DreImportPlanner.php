<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Services\Dre\DreMonthClosingService;
use App\Support\Dre\DreAmountParser;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePeriod;
use InvalidArgumentException;

/**
 * Pré-visualização da importação de planilha do DRE: casa cada linha com uma conta do plano (Grupo + Conta, e na
 * receita também a Linha de serviço), lê os valores com a mesma regra do lançamento manual e compara com o que está
 * gravado. Não grava nada: o que for gravado sai daqui (`values`) e passa pelo DreEntryWriter.
 *
 * Regras: célula vazia não altera; zero explícito grava zero; conta inexistente ou desativada é erro (nada é criado);
 * mês fechado é ignorado com aviso; subtotais e linhas de grupo são ignorados; linha com erro fica inteira de fora.
 */
final class DreImportPlanner
{
    /** Resultados calculados do DRE: a planilha pode trazê-los, mas nunca são lançados. */
    private const SUBTOTALS = ['receita bruta', 'receita liquida', 'lucro bruto', 'lucro 1', 'lucro 2', 'lucro liquido', 'total', 'resultado'];

    /** Quantas mudanças a tela lista (os contadores são sempre completos). */
    public const MAX_LISTED = 500;

    public function __construct(private readonly DreMonthClosingService $closings) {}

    /**
     * @param  list<array{line: int, group: string, account: string, service_line: string, months: array<int, mixed>}>  $rows
     * @return array{year: int, counts: array<string, int>, changes: list<array<string, mixed>>, issues: list<array<string, mixed>>, values: list<array{account: DreAccount, month: int, cents: int}>}
     */
    public function plan(array $rows, int $year): array
    {
        $accounts = DreAccount::query()->with('serviceLine:id,name')->get();
        $current = $this->currentValues($year, $accounts->all());
        $closed = [];
        foreach (range(1, 12) as $month) {
            $closed[$month] = $this->closings->isClosed($year, $month);
        }

        $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'ignored' => 0, 'errors' => 0, 'warnings' => 0];
        $changes = [];
        $issues = [];
        $values = [];
        $closedIgnored = [];
        $seen = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $groupKey = DreImportText::key($row['group']);
            $accountKey = DreImportText::key($row['account']);
            $hasValues = array_filter($row['months'], fn ($v) => ! DreImportText::isBlank($v)) !== [];

            // Subtotais e resultados (Receita líquida, Lucro bruto…) e linhas de título de grupo: ignorados.
            if ($this->isSubtotal($accountKey) || ($accountKey === '' && $this->isSubtotal($groupKey))) {
                $counts['ignored']++;

                continue;
            }
            if ($accountKey === '') {
                if ($this->group($groupKey) !== null && ! $hasValues) {
                    continue;
                }
                $this->issue($issues, $counts, 'error', $line, null, 'Linha '.$line.': informe a conta.');

                continue;
            }

            $group = $this->group($groupKey);
            if ($group === null) {
                $this->issue($issues, $counts, 'error', $line, null, $row['group'] === ''
                    ? 'Linha '.$line.': informe o grupo da conta «'.$row['account'].'».'
                    : 'Linha '.$line.': o grupo «'.$row['group'].'» não existe no DRE.');

                continue;
            }

            $account = $this->match($accounts->all(), $group, $accountKey, DreImportText::key($row['service_line']));
            if ($account === null) {
                $this->issue($issues, $counts, 'error', $line, null, 'Linha '.$line.': a conta «'.$row['account'].'» não existe no plano de contas ('.$group->label().').', 'Adicione a conta em Plano de contas e importe de novo.');

                continue;
            }
            if ($account === false) {
                $this->issue($issues, $counts, 'error', $line, null, 'Linha '.$line.': há mais de uma conta «'.$row['account'].'» em '.$group->label().'. Informe a linha de serviço.');

                continue;
            }
            if (! $hasValues) {
                continue;
            }
            if (isset($seen[$account->id])) {
                $this->issue($issues, $counts, 'error', $line, null, 'Linha '.$line.': a conta «'.$account->name.'» já apareceu na linha '.$seen[$account->id].'.');

                continue;
            }
            $seen[$account->id] = $line;
            if (! $account->is_active) {
                $this->issue($issues, $counts, 'error', $line, null, 'Linha '.$line.': a conta «'.$account->name.'» está desativada.', 'Reative a conta em Plano de contas e importe de novo.');

                continue;
            }

            $rowValues = [];
            $rowError = false;
            foreach ($row['months'] as $month => $raw) {
                if (DreImportText::isBlank($raw)) {
                    continue;
                }
                if ($closed[$month]) {
                    $closedIgnored[$month] = ($closedIgnored[$month] ?? 0) + 1;
                    $counts['ignored']++;

                    continue;
                }
                $cents = $this->cents($raw, $error);
                if ($cents === null) {
                    $rowError = true;
                    $this->issue($issues, $counts, 'error', $line, $month, 'Linha '.$line.', '.$this->monthShort($month).': '.$error);

                    continue;
                }
                $rowValues[$month] = $cents;
            }
            if ($rowError) {
                continue;
            }

            foreach ($rowValues as $month => $cents) {
                $old = $current[$account->id][$month] ?? null;
                $status = $old === null ? ($cents === 0 ? 'unchanged' : 'new') : ($old === $cents ? 'unchanged' : 'changed');
                $counts[$status]++;
                if ($status === 'unchanged') {
                    continue;
                }
                $values[] = ['account' => $account, 'month' => $month, 'cents' => $cents];
                if (count($changes) < self::MAX_LISTED) {
                    $changes[] = [
                        'line' => $line,
                        'group' => $group->label(),
                        'account' => $account->name,
                        'service_line' => $account->serviceLine?->name,
                        'month' => $month,
                        'month_label' => $this->monthShort($month),
                        'status' => $status,
                        'old' => $old === null ? null : DreMoney::format($old),
                        'new' => DreMoney::format($cents),
                    ];
                }
            }
        }

        ksort($closedIgnored);
        foreach ($closedIgnored as $month => $count) {
            $this->issue($issues, $counts, 'warning', null, $month, 'Mês de '.ucfirst(DrePeriod::monthName($month)).' fechado — '
                .($count === 1 ? '1 valor ignorado' : $count.' valores ignorados').'. Reabra o mês para importar esses valores.');
        }

        return ['year' => $year, 'counts' => $counts, 'changes' => $changes, 'issues' => $issues, 'values' => $values];
    }

    /** Centavos da célula (número do Excel ou texto pt-BR), ou null com o motivo em $error. */
    private function cents(mixed $raw, ?string &$error): ?int
    {
        $error = null;
        if ($raw === DreImportReader::UNCALCULATED) {
            $error = 'fórmula sem resultado gravado. Abra e salve a planilha no Excel antes de importar.';

            return null;
        }
        if (is_bool($raw)) {
            $error = 'valor inválido «'.($raw ? 'VERDADEIRO' : 'FALSO').'».';

            return null;
        }
        if (is_int($raw) || is_float($raw)) {
            if (! is_finite((float) $raw)) {
                $error = 'valor inválido.';

                return null;
            }
            if ($raw < 0) {
                $error = 'valor negativo não permitido.';

                return null;
            }
            $cents = round((float) $raw * 100);
            if (abs((float) $raw * 100 - $cents) > 1e-6) {
                $error = 'use no máximo 2 casas decimais ('.$this->plain($raw).').';

                return null;
            }
            if ($cents > DreAmountParser::MAX_CENTS) {
                $error = 'valor acima do máximo (R$ 999.999.999,99).';

                return null;
            }

            return (int) $cents;
        }

        $text = trim(str_replace("\u{00A0}", ' ', (string) $raw));
        try {
            return DreAmountParser::parse($text);
        } catch (InvalidArgumentException $e) {
            $error = match (true) {
                $e->getMessage() === DreAmountParser::NEGATIVE_MESSAGE => 'valor negativo não permitido.',
                $e->getMessage() === DreAmountParser::TOO_LARGE_MESSAGE => 'valor acima do máximo (R$ 999.999.999,99).',
                preg_match('/^(R\$\s*)?[\d.]+,\d{3,}$/u', $text) === 1 => 'use no máximo 2 casas decimais («'.mb_substr($text, 0, 30).'»).',
                default => 'valor inválido «'.mb_substr($text, 0, 30).'».',
            };

            return null;
        }
    }

    private function plain(int|float $value): string
    {
        return str_replace('.', ',', rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'));
    }

    private function isSubtotal(string $key): bool
    {
        foreach (self::SUBTOTALS as $label) {
            if ($key === $label || str_starts_with($key, $label.' (')) {
                return true;
            }
        }

        return false;
    }

    private function group(string $key): ?DreGroup
    {
        if ($key === '') {
            return null;
        }
        foreach (DreGroup::cases() as $group) {
            if ($key === DreImportText::key($group->label()) || $key === $group->value) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param  list<DreAccount>  $accounts
     * @return DreAccount|false|null null = não existe; false = ambígua
     */
    private function match(array $accounts, DreGroup $group, string $name, string $line): DreAccount|false|null
    {
        $candidates = array_values(array_filter($accounts, fn (DreAccount $a) => $a->group === $group && DreImportText::key($a->name) === $name));
        if ($group->classifiedByServiceLine() && ($line !== '' || count($candidates) > 1)) {
            $byLine = array_values(array_filter($candidates, fn (DreAccount $a) => DreImportText::key($a->serviceLine?->name) === $line));
            $candidates = $byLine !== [] || $line !== '' ? $byLine : $candidates;
        }
        if (count($candidates) > 1) {
            $active = array_values(array_filter($candidates, fn (DreAccount $a) => $a->is_active));
            if (count($active) === 1) {
                return $active[0];
            }
        }

        return match (count($candidates)) {
            0 => null,
            1 => $candidates[0],
            default => false,
        };
    }

    /**
     * Valores gravados no ano, pela mesma chave do DreEntryWriter (conta + mês, e a linha de serviço na receita).
     *
     * @param  list<DreAccount>  $accounts
     * @return array<int, array<int, int>> conta => mês => centavos
     */
    private function currentValues(int $year, array $accounts): array
    {
        $lines = [];
        foreach ($accounts as $account) {
            $lines[$account->id] = $account->group->classifiedByServiceLine() ? $account->service_line_id : null;
        }

        $current = [];
        foreach (DreEntry::query()->whereNull('company_id')->where('year', $year)->get(['account_id', 'service_line_id', 'month', 'amount_cents']) as $entry) {
            if (($lines[$entry->account_id] ?? null) === $entry->service_line_id) {
                $current[$entry->account_id][$entry->month] = (int) $entry->amount_cents;
            }
        }

        return $current;
    }

    private function monthShort(int $month): string
    {
        return mb_substr(ucfirst(DrePeriod::monthName($month)), 0, 3);
    }

    /** @param list<array<string, mixed>> $issues */
    private function issue(array &$issues, array &$counts, string $level, ?int $line, ?int $month, string $message, ?string $hint = null): void
    {
        $counts[$level === 'error' ? 'errors' : 'warnings']++;
        $issues[] = ['level' => $level, 'line' => $line, 'month' => $month, 'message' => $message, 'hint' => $hint];
    }
}
