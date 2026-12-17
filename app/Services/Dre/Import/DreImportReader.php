<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lê a planilha de lançamentos do DRE (.xlsx ou .csv) sem interpretar nada: acha o cabeçalho «Grupo | Conta | Linha
 * de serviço | Jan … Dez», o ano (célula «Ano», se houver) e devolve as linhas com os valores crus de cada mês.
 *
 * Segurança: no .xlsx só os valores (readDataOnly) da primeira aba de dados (a aba «Instruções» é ignorada); fórmula
 * vale o resultado que o Excel gravou (nunca é recalculada aqui: o cálculo de fórmulas pode buscar endereços externos).
 * O .csv é lido como texto puro (célula com «=» é texto, não fórmula). Macros não são lidas nem executadas.
 */
final class DreImportReader
{
    public const MAX_ROWS = 1000;

    private const MAX_COLUMNS = 40;

    private const HEADER_SCAN_ROWS = 20;

    /** Marca de fórmula sem valor gravado (o leitor não recalcula). */
    public const UNCALCULATED = "\0sem-valor";

    /**
     * @return array{year: int|null, rows: list<array{line: int, group: string, account: string, service_line: string, months: array<int, mixed>}>}
     */
    public function read(string $path, string $extension): array
    {
        $grid = $extension === 'csv' ? $this->csvGrid($path) : $this->xlsxGrid($path);

        return $this->parse($grid);
    }

    /** @return array<int, array<int, mixed>> linha (1…) => coluna (1…) => valor */
    private function xlsxGrid(string $path): array
    {
        try {
            $reader = new Xlsx;
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $names = $reader->listWorksheetNames($path);
            $sheetName = null;
            foreach ($names as $name) {
                if (! str_starts_with(DreImportText::key($name), 'instruc')) {
                    $sheetName = $name;
                    break;
                }
            }
            if ($sheetName === null) {
                throw new DreImportException('A planilha não tem uma aba com os lançamentos.');
            }
            $reader->setLoadSheetsOnly([$sheetName]);
            $book = $reader->load($path);
        } catch (DreImportException $e) {
            throw $e;
        } catch (Throwable) {
            throw new DreImportException('Não foi possível ler a planilha. Confira se o arquivo é um .xlsx válido.');
        }

        try {
            $sheet = $book->getSheet(0);
            $this->guardSize($sheet->getHighestDataRow());

            $grid = [];
            $lastColumn = min(self::MAX_COLUMNS, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));
            foreach ($sheet->getRowIterator(1, $sheet->getHighestDataRow()) as $row) {
                $index = $row->getRowIndex();
                for ($column = 1; $column <= $lastColumn; $column++) {
                    $value = $this->cellValue($sheet, $column, $index);
                    if ($value !== null) {
                        $grid[$index][$column] = $value;
                    }
                }
            }

            return $grid;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function cellValue(Worksheet $sheet, int $column, int $row): mixed
    {
        if (! $sheet->cellExists([$column, $row])) {
            return null;
        }
        $cell = $sheet->getCell([$column, $row]);
        if ($cell->getDataType() === DataType::TYPE_FORMULA) {
            $cached = $cell->getOldCalculatedValue();

            return $cached === null || $cached === '' ? self::UNCALCULATED : $cached;
        }
        $value = $cell->getValue();
        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        return $value;
    }

    /** @return array<int, array<int, mixed>> */
    private function csvGrid(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $lines = preg_split('/\r\n|\n|\r/', $content) ?: [];
        $first = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $first = $line;
                break;
            }
        }
        $delimiter = collect([';', "\t", ','])->sortByDesc(fn (string $d) => substr_count($first, $d))->first();

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $grid = [];
        $index = 0;
        while (($fields = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $index++;
            $this->guardSize($index);
            foreach (array_slice($fields, 0, self::MAX_COLUMNS) as $i => $field) {
                if ($field !== null && $field !== '') {
                    $grid[$index][$i + 1] = $field;
                }
            }
        }
        fclose($handle);

        return $grid;
    }

    private function guardSize(int $rows): void
    {
        if ($rows > self::MAX_ROWS + self::HEADER_SCAN_ROWS) {
            throw new DreImportException('A planilha tem linhas demais. O limite é de '.number_format(self::MAX_ROWS, 0, ',', '.').' contas.');
        }
    }

    /**
     * @param  array<int, array<int, mixed>>  $grid
     * @return array{year: int|null, rows: list<array{line: int, group: string, account: string, service_line: string, months: array<int, mixed>}>}
     */
    private function parse(array $grid): array
    {
        ksort($grid);
        $headerRow = null;
        $columns = [];
        foreach ($grid as $index => $cells) {
            if ($index > self::HEADER_SCAN_ROWS) {
                break;
            }
            $found = ['group' => null, 'account' => null, 'service_line' => null, 'months' => []];
            foreach ($cells as $column => $value) {
                $key = DreImportText::key($value);
                if ($key === 'grupo') {
                    $found['group'] = $column;
                } elseif ($key === 'conta') {
                    $found['account'] = $column;
                } elseif (str_starts_with($key, 'linha')) {
                    $found['service_line'] = $column;
                } elseif (($month = DreImportText::month($value)) !== null && ! isset($found['months'][$month])) {
                    $found['months'][$month] = $column;
                }
            }
            if ($found['group'] !== null && $found['account'] !== null && $found['months'] !== []) {
                $headerRow = $index;
                $columns = $found;
                break;
            }
        }

        if ($headerRow === null) {
            throw new DreImportException('Não encontramos o cabeçalho «Grupo | Conta | Linha de serviço | Jan … Dez». Use o modelo do DRE (botão «Baixar modelo»).');
        }

        $year = null;
        foreach ($grid as $index => $cells) {
            if ($index >= $headerRow) {
                break;
            }
            foreach ($cells as $column => $value) {
                if (DreImportText::key($value) === 'ano' && isset($cells[$column + 1]) && preg_match('/^(20\d{2}|2100)$/', trim((string) $cells[$column + 1])) === 1) {
                    $year = (int) $cells[$column + 1];
                    break 2;
                }
                if ($year === null && is_string($value) && preg_match('/\b(20\d{2})\b/', $value, $m) === 1) {
                    $year = (int) $m[1];
                }
            }
        }

        $rows = [];
        foreach ($grid as $index => $cells) {
            if ($index <= $headerRow) {
                continue;
            }
            $months = [];
            foreach ($columns['months'] as $month => $column) {
                $months[$month] = $cells[$column] ?? null;
            }
            $row = [
                'line' => $index,
                'group' => trim((string) ($cells[$columns['group']] ?? '')),
                'account' => trim((string) ($cells[$columns['account']] ?? '')),
                'service_line' => $columns['service_line'] === null ? '' : trim((string) ($cells[$columns['service_line']] ?? '')),
                'months' => $months,
            ];
            $empty = $row['group'] === '' && $row['account'] === '' && $row['service_line'] === ''
                && array_filter($months, fn ($v) => ! DreImportText::isBlank($v)) === [];
            if (! $empty) {
                $rows[] = $row;
            }
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new DreImportException('A planilha tem linhas demais. O limite é de '.number_format(self::MAX_ROWS, 0, ',', '.').' contas.');
        }

        return ['year' => $year, 'rows' => $rows];
    }
}
