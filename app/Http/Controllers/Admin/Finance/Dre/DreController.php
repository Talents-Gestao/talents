<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Services\Dre\DreChartData;
use App\Services\Dre\DreChartService;
use App\Services\Dre\DreEntryGrid;
use App\Services\Dre\DreHistory;
use App\Services\Dre\DreReportBuilder;
use App\Services\Dre\DreView;
use App\Support\Dre\DrePeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Página única do DRE, nos modos «Ver DRE» e «Lançar valores», sempre sobre um mês. */
class DreController extends Controller
{
    use DrePermissions;

    public function index(Request $request, DreReportBuilder $builder, DreView $view, DreChartData $charts, DreEntryGrid $grid, DreChartService $chart, DreHistory $history): Response
    {
        // A tela trabalha por mês; um endereço com trimestre ou acumulado abre no último mês do período.
        $requested = self::periodFrom($request);
        $period = DrePeriod::month($requested->year, $requested->lastMonth());
        $report = $builder->build($period);
        $ytdReport = $builder->build(DrePeriod::yearToDate($period->year, $period->month));
        $current = (int) now('America/Sao_Paulo')->year;

        return Inertia::render('Admin/Finance/Dre/Index', [
            'report' => $report,
            'view' => $view->build($report, $ytdReport, $period),
            'initialColumns' => $requested->mode === DrePeriod::YEAR_TO_DATE ? 'ytd' : 'month',
            'charts' => $charts->build($report, $ytdReport, $builder->monthly($period->year), $period),
            'grid' => $grid->build($period->year),
            'catalog' => $chart->catalog(),
            'years' => range($current + 1, max(2020, $current - 6)),
            'can' => $this->drePermissions($request),
            // Só vão quando a tela pede (recarga parcial): os 12 meses e a gaveta do histórico.
            'yearView' => Inertia::optional(fn () => $view->year($period->year)),
            'history' => Inertia::optional(fn () => $history->page((string) $request->query('historico_tipo', 'all'), (int) $request->query('historico_pagina', '1'))),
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
