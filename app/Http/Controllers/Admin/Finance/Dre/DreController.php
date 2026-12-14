<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Services\Dre\DreChartData;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreEntryGrid;
use App\Services\Dre\DreReportBuilder;
use App\Support\Dre\DrePeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Página única do DRE: indicadores, gráficos e um tópico por seção, com os lançamentos do ano e o período pedido. */
class DreController extends Controller
{
    use DrePermissions;

    public function index(Request $request, DreReportBuilder $builder, DreChartData $charts, DreEntryGrid $grid, DreChartService $chart): Response
    {
        $period = self::periodFrom($request);
        $current = (int) now('America/Sao_Paulo')->year;

        return Inertia::render('Admin/Finance/Dre/Index', [
            'report' => $builder->build($period),
            'charts' => $charts->build($period),
            'grid' => $grid->build($period->year),
            'catalog' => $chart->catalog(),
            'years' => range($current + 1, max(2020, $current - 6)),
            'can' => $this->drePermissions($request),
        ]);
    }

    /** Período pedido (?modo=month|quarter|ytd&ano=&mes=); padrão: mês anterior ao atual (último mês fechado no calendário). */
    public static function periodFrom(Request $request): DrePeriod
    {
        $now = now('America/Sao_Paulo');
        $default = $now->copy()->startOfMonth()->subMonth();

        $mode = (string) $request->query('modo', DrePeriod::MONTH);
        $year = (int) $request->query('ano', (string) $default->year);
        $month = (int) $request->query('mes', (string) $default->month);

        if (! in_array($mode, DrePeriod::MODES, true)) {
            $mode = DrePeriod::MONTH;
        }
        if ($year < 2000 || $year > 2100) {
            $year = $default->year;
        }
        if ($month < 1 || $month > 12) {
            $month = $default->month;
        }

        return new DrePeriod($mode, $year, $month);
    }
}
