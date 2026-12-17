<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use App\Enums\DreGroup;
use App\Models\DreAccount;
use App\Models\DreEntry;
use App\Services\Dre\DreMonthClosingService;
use App\Support\Dre\DrePeriod;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Modelo .xlsx de lançamentos do DRE de um ano, no formato que a importação lê: aba «Lançamentos» com o ano, o
 * cabeçalho Grupo | Conta | Linha de serviço | Jan … Dez | Total (informativo, ignorado) e uma linha por conta ativa,
 * na ordem do DRE, com os valores gravados no ano (célula vazia = sem lançamento). Aba «Instruções» com as regras.
 * Gerado em memória, sem disco.
 */
final class DreTemplateExporter
{
    private const MONEY_FORMAT = '"R$" #,##0.00';

    public const HEADER_ROW = 4;

    public function __construct(private readonly DreMonthClosingService $closings) {}

    public function render(int $year, string $companyName): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle('DRE gerencial · modelo de lançamentos '.$year)->setCreator($companyName);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Lançamentos');

        $sheet->setCellValue('A1', 'DRE gerencial · lançamentos de '.$year);
        $sheet->setCellValue('A2', 'Ano');
        $sheet->setCellValue('B2', $year);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setBold(true);
        $sheet->getStyle('B2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->setCellValue('D2', 'Veja a aba «Instruções». Célula vazia não altera o valor; 0 grava zero.');
        $sheet->getStyle('D2')->getFont()->setItalic(true);

        $closed = $this->closings->forYear($year);
        $header = ['Grupo', 'Conta', 'Linha de serviço'];
        foreach (range(1, 12) as $month) {
            $short = mb_substr(ucfirst(DrePeriod::monthName($month)), 0, 3);
            $header[] = ($closed[$month] ?? null)?->isClosed() ? $short.' (fechado)' : $short;
        }
        $header[] = 'Total (informativo)';
        $sheet->fromArray($header, null, 'A'.self::HEADER_ROW);
        $lastColumn = Coordinate::stringFromColumnIndex(count($header));
        $headerStyle = $sheet->getStyle('A'.self::HEADER_ROW.':'.$lastColumn.self::HEADER_ROW);
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('CBD5E1');

        $values = [];
        foreach (DreEntry::query()->whereNull('company_id')->where('year', $year)->get(['account_id', 'service_line_id', 'month', 'amount_cents']) as $entry) {
            $values[$entry->account_id][$entry->month][] = $entry;
        }

        // Mesma ordem da grade de lançamentos: grupos na ordem do demonstrativo, contas pela ordem do plano.
        $accounts = DreAccount::query()->with('serviceLine:id,name')->where('is_active', true)->ordered()->get()
            ->groupBy(fn (DreAccount $a) => $a->group->value);

        $row = self::HEADER_ROW;
        foreach (DreGroup::cases() as $group) {
            foreach ($accounts->get($group->value, collect()) as $account) {
                $row++;
                $line = $group->classifiedByServiceLine() ? $account->service_line_id : null;
                $sheet->setCellValue('A'.$row, $group->label());
                $sheet->setCellValue('B'.$row, $account->name);
                $sheet->setCellValue('C'.$row, $account->serviceLine?->name ?? '');
                foreach (range(1, 12) as $month) {
                    $entry = collect($values[$account->id][$month] ?? [])->first(fn (DreEntry $e) => $e->service_line_id === $line);
                    if ($entry !== null) {
                        $sheet->setCellValue(Coordinate::stringFromColumnIndex(3 + $month).$row, $entry->amount_cents / 100);
                    }
                }
                $sheet->setCellValue('P'.$row, '=SUM(D'.$row.':O'.$row.')');
            }
        }

        if ($row > self::HEADER_ROW) {
            $first = self::HEADER_ROW + 1;
            $sheet->getStyle('A'.$first.':C'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
            $sheet->getStyle('A'.$first.':C'.$row)->getFont()->getColor()->setRGB('334155');
            $sheet->getStyle('D'.$first.':P'.$row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
            $sheet->getStyle('P'.$first.':P'.$row)->getFont()->setItalic(true)->getColor()->setRGB('475569');
        }

        $sheet->getColumnDimension('A')->setWidth(26);
        $sheet->getColumnDimension('B')->setWidth(36);
        $sheet->getColumnDimension('C')->setWidth(20);
        foreach (range(4, 16) as $column) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth(15);
        }
        $sheet->freezePane('D'.(self::HEADER_ROW + 1));

        $this->instructions($book, $year);
        $book->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($book))->save('php://output');
        $book->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    private function instructions(Spreadsheet $book, int $year): void
    {
        $sheet = $book->createSheet();
        $sheet->setTitle('Instruções');
        $lines = [
            'Como preencher o modelo de lançamentos do DRE ('.$year.')',
            '',
            '• Preencha os valores de cada conta nos meses (Jan a Dez), em reais. Ex.: 1234,56 ou R$ 1.234,56.',
            '• Valores sempre positivos e com no máximo 2 casas decimais. O grupo já diz se a conta soma ou subtrai.',
            '• Célula vazia não altera o valor gravado. Digite 0 para zerar um valor.',
            '• Fórmulas valem o resultado mostrado no Excel.',
            '• Não altere as colunas Grupo, Conta e Linha de serviço (em cinza): elas identificam a conta.',
            '• Conta que não existe no plano de contas não é criada: adicione em Plano de contas e importe de novo.',
            '• A coluna «Total (informativo)» e as linhas de resultado (Receita líquida, Lucro bruto, Lucro 1, Lucro 2, Lucro líquido) são ignoradas.',
            '• Meses fechados («(fechado)» no cabeçalho) são ignorados. Para importar, reabra o mês antes.',
            '• Envie como .xlsx (sem macros) ou .csv, com até 5 MB. Antes de gravar, o DRE mostra o que vai mudar.',
            '• Importar a mesma planilha de novo não duplica valores.',
        ];
        foreach ($lines as $i => $text) {
            $sheet->setCellValue('A'.($i + 1), $text);
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->getColumnDimension('A')->setWidth(120);
    }
}
