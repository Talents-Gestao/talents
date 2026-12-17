<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Services\Dre\Import\DreTemplateExporter;
use App\Tenancy\TenantBrand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Planilha de lançamentos do DRE (PRD 7.10.8): modelo do ano para baixar. Só com «Editar» no DRE (rota); PASSEG sem
 * DRE (404).
 */
class DreImportController extends Controller
{
    use DrePermissions;

    public function template(Request $request, DreTemplateExporter $exporter): Response
    {
        $year = $this->dreYear($request);

        return response($exporter->render($year, TenantBrand::legalName()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="dre-modelo-lancamentos-'.$year.'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
