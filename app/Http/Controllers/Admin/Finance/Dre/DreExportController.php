<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Controller;
use App\Services\Dre\DreReportBuilder;
use App\Services\Dre\DreXlsxExporter;
use App\Tenancy\TenantBrand;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Exportações do DRE (PDF e Excel), geradas no servidor a partir do mesmo relatório da tela e baixadas na hora,
 * sem gravar em disco. Nome do arquivo só com letras, números e hífen: dre-gerencial-AAAA-MM-a-AAAA-MM.
 */
class DreExportController extends Controller
{
    public function pdf(Request $request, DreReportBuilder $builder): Response
    {
        $report = $builder->build(DreController::periodFrom($request));

        return Pdf::loadView('reports.dre', [
            'report' => $report,
            'generatedAt' => $this->generatedAt(),
            'logo' => TenantBrand::logoDataUri(),
        ])->setPaper('a4')->download($this->fileName($report, 'pdf'));
    }

    public function excel(Request $request, DreReportBuilder $builder, DreXlsxExporter $exporter): Response
    {
        $report = $builder->build(DreController::periodFrom($request));

        return response($exporter->render($report, TenantBrand::legalName(), $this->generatedAt()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$this->fileName($report, 'xlsx').'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @param array<string, mixed> $report */
    public static function fileName(array $report, string $extension): string
    {
        $slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $report['period']['slug'])) ?: 'periodo';

        return 'dre-gerencial-'.$slug.'.'.$extension;
    }

    private function generatedAt(): string
    {
        return now('America/Sao_Paulo')->format('d/m/Y H:i');
    }
}
