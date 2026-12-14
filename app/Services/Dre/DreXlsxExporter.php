<?php

declare(strict_types=1);

namespace App\Services\Dre;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Excel (.xlsx) do DRE a partir do mesmo relatório da tela e do PDF ({@see DreReportBuilder}): cabeçalho com o
 * período e a data de geração, o demonstrativo com as contas, indicadores, receita por linha e a nota gerencial.
 * Os valores vão como número (reais, a partir dos centavos) com formato R$, e o texto formatado fica igual ao da
 * tela; o percentual vai como o texto exibido (mesma regra de arredondamento). Gerado em memória, sem disco.
 */
final class DreXlsxExporter
{
    private const MONEY_FORMAT = '"R$" #,##0.00;[Red]-"R$" #,##0.00';

    /** @param array<string, mixed> $report */
    public function render(array $report, string $companyName, string $generatedAt): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle('DRE gerencial · '.$report['period']['title'])->setCreator($companyName);
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('DRE');

        $sheet->setCellValue('A1', $companyName);
        $sheet->setCellValue('A2', 'DRE gerencial · '.$report['period']['title']);
        $sheet->setCellValue('A3', 'Período: '.$report['period']['range']);
        $sheet->setCellValue('A4', 'Gerado em '.$generatedAt);
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);
        $sheet->getStyle('A2')->getFont()->setSize(14);

        $baseHeader = $report['period']['mode'] === 'month' ? 'Mês anterior' : 'Ano anterior';
        $row = 6;
        $sheet->fromArray(['Linha', 'Valor', 'AV%', $baseHeader, 'AH%'], null, 'A'.$row);
        $this->header($sheet, 'A'.$row.':E'.$row);

        foreach ($report['statement'] as $line) {
            $row++;
            $sheet->setCellValue('A'.$row, $line['label']);
            $sheet->setCellValue('B'.$row, $line['amount_cents'] / 100);
            $sheet->setCellValue('C'.$row, $line['av']);
            $sheet->setCellValue('D'.$row, $line['base_amount']);
            $sheet->setCellValue('E'.$row, $line['ah']);
            $sheet->getStyle('A'.$row.':E'.$row)->getFont()->setBold(true);
            if ($line['kind'] === 'subtotal') {
                $sheet->getStyle('A'.$row.':E'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F5F9');
            }

            foreach ($line['children'] as $child) {
                $row++;
                $sheet->setCellValue('A'.$row, '    '.$child['label']);
                $sheet->setCellValue('B'.$row, $child['amount_cents'] / 100);
                $sheet->setCellValue('C'.$row, $child['av']);
            }
        }
        $sheet->getStyle('B7:B'.$row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);
        $row += 1;
        $sheet->setCellValue('A'.$row, 'AV% sobre a receita líquida · AH% sobre '.$report['period']['base_title'].' ('.$report['period']['base_range'].')');

        $row += 2;
        $sheet->setCellValue('A'.$row, 'Indicadores');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true);
        foreach ($report['indicators']['cards'] as $card) {
            $row++;
            $sheet->setCellValue('A'.$row, $card['label']);
            $sheet->setCellValue('B'.$row, $card['value']);
            $sheet->setCellValue('C'.$row, $card['hint']);
        }

        $row += 2;
        $sheet->fromArray(['Receita por linha de serviço', 'Receita', '% da receita bruta'], null, 'A'.$row);
        $this->header($sheet, 'A'.$row.':C'.$row);
        $first = $row + 1;
        foreach ($report['revenue_by_line']['rows'] as $line) {
            $row++;
            $sheet->setCellValue('A'.$row, $line['label']);
            $sheet->setCellValue('B'.$row, $line['amount_cents'] / 100);
            $sheet->setCellValue('C'.$row, $line['share']);
        }
        $row++;
        $sheet->setCellValue('A'.$row, 'Receita bruta');
        $sheet->setCellValue('B'.$row, $report['revenue_by_line']['total_cents'] / 100);
        $sheet->getStyle('A'.$row.':C'.$row)->getFont()->setBold(true);
        $sheet->getStyle('B'.$first.':B'.$row)->getNumberFormat()->setFormatCode(self::MONEY_FORMAT);

        $row += 2;
        $sheet->setCellValue('A'.$row, $report['note']);
        $sheet->getStyle('A'.$row)->getFont()->setItalic(true);

        $sheet->getColumnDimension('A')->setWidth(46);
        foreach (['B', 'C', 'D', 'E'] as $col) {
            $sheet->getColumnDimension($col)->setWidth(18);
        }
        $sheet->getStyle('B6:E'.$row)->getAlignment()->setHorizontal('right');
        $sheet->freezePane('A7');

        ob_start();
        (new Xlsx($book))->save('php://output');
        $book->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    private function header($sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
    }
}
