<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Dre\UpsertDreEntriesRequest;
use App\Models\DreAccount;
use App\Services\Dre\DreEntryWriter;
use App\Services\Dre\DreException;
use Illuminate\Http\RedirectResponse;

/** Gravação em lote dos lançamentos do DRE (a grade fica na página única). */
class DreEntryController extends Controller
{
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
