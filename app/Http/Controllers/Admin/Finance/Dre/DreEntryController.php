<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Admin\Finance\Dre\Concerns\DrePermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Dre\UpsertDreEntriesRequest;
use App\Models\DreAccount;
use App\Services\Dre\DreEntryGrid;
use App\Services\Dre\DreEntryWriter;
use App\Services\Dre\DreException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Grade de lançamentos do DRE (12 meses + total do ano por conta) e gravação em lote. */
class DreEntryController extends Controller
{
    use DrePermissions;

    public function index(Request $request, DreEntryGrid $grid): Response
    {
        $year = $this->dreYear($request);
        $current = (int) now('America/Sao_Paulo')->year;

        return Inertia::render('Admin/Finance/Dre/Entries', [
            'grid' => $grid->build($year),
            'years' => range($current + 1, max(2020, $current - 6)),
            'can' => $this->drePermissions($request),
        ]);
    }

    public function update(UpsertDreEntriesRequest $request, DreEntryWriter $writer): RedirectResponse
    {
        $year = (int) $request->validated('year');
        $accounts = DreAccount::query()
            ->whereIn('id', array_unique(array_column($request->values(), 'account_id')))
            ->get()
            ->keyBy('id');

        $values = array_map(fn (array $v) => [
            'account' => $accounts[$v['account_id']],
            'month' => $v['month'],
            'cents' => $v['cents'],
        ], $request->values());

        try {
            $changed = $writer->saveMany($year, $values, $request->user());
        } catch (DreException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $changed === 0 ? 'Nenhum valor foi alterado.' : 'Lançamentos salvos.');
    }
}
