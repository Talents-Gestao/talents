<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Finance\Dre;

use App\Http\Controllers\Controller;
use App\Services\Dre\DreException;
use App\Services\Dre\DreMonthClosingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Fechar e reabrir mês do DRE (permissão «Validar»; reabrir exige motivo). */
class DreMonthClosingController extends Controller
{
    public function close(Request $request, int $year, int $month, DreMonthClosingService $closings): RedirectResponse
    {
        $this->guardPeriod($year, $month);
        $closings->close($year, $month, $request->user());

        return back()->with('success', sprintf('Mês %02d/%04d fechado. Os lançamentos dele ficam travados.', $month, $year));
    }

    public function reopen(Request $request, int $year, int $month, DreMonthClosingService $closings): RedirectResponse
    {
        $this->guardPeriod($year, $month);
        $data = $request->validate(
            ['reason' => ['required', 'string', 'min:'.DreMonthClosingService::MIN_REASON_LENGTH, 'max:500']],
            [
                'reason.required' => 'Informe o motivo da reabertura.',
                'reason.min' => 'Informe o motivo da reabertura (pelo menos 10 caracteres).',
                'reason.max' => 'O motivo pode ter no máximo 500 caracteres.',
            ],
        );

        try {
            $closings->reopen($year, $month, $request->user(), $data['reason']);
        } catch (DreException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', sprintf('Mês %02d/%04d reaberto.', $month, $year));
    }

    private function guardPeriod(int $year, int $month): void
    {
        abort_if($year < 2000 || $year > 2100 || $month < 1 || $month > 12, 404);
    }
}
