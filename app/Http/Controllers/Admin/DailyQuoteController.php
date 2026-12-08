<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyQuote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Frases do dia do inquilino (catálogo próprio): o Owner edita as cartas que aparecem no Painel e no portal.
 */
class DailyQuoteController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/DailyQuotes/Index', [
            'quotes' => DailyQuote::query()
                ->orderBy('number')
                ->get()
                ->map(fn (DailyQuote $quote) => $this->present($quote)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/DailyQuotes/Form', [
            'mode' => 'create',
            'quote' => null,
            'nextNumber' => (int) DailyQuote::query()->max('number') + 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        DailyQuote::query()->create($this->validated($request));

        return redirect()
            ->route('admin.frases-do-dia.index')
            ->with('success', 'Frase cadastrada.');
    }

    public function edit(DailyQuote $dailyQuote): Response
    {
        return Inertia::render('Admin/DailyQuotes/Form', [
            'mode' => 'edit',
            'quote' => $this->present($dailyQuote),
            'nextNumber' => null,
        ]);
    }

    public function update(Request $request, DailyQuote $dailyQuote): RedirectResponse
    {
        $dailyQuote->update($this->validated($request, $dailyQuote->id));

        return redirect()
            ->route('admin.frases-do-dia.index')
            ->with('success', 'Frase atualizada.');
    }

    public function destroy(DailyQuote $dailyQuote): RedirectResponse
    {
        $dailyQuote->delete();

        return redirect()
            ->route('admin.frases-do-dia.index')
            ->with('success', 'Frase removida.');
    }

    /**
     * @return array{id: int, number: int, word: string, phrase: string, is_active: bool}
     */
    private function present(DailyQuote $quote): array
    {
        return [
            'id' => $quote->id,
            'number' => $quote->number,
            'word' => $quote->word,
            'phrase' => $quote->phrase,
            'is_active' => $quote->is_active,
        ];
    }

    /**
     * @return array{number: int, word: string, phrase: string, is_active: bool}
     */
    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:9999', Rule::unique('daily_quotes', 'number')->ignore($ignoreId)],
            'word' => ['required', 'string', 'max:60'],
            'phrase' => ['required', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'number.unique' => 'Já existe uma carta com este número.',
        ], [
            'number' => 'número da carta',
            'word' => 'palavra',
            'phrase' => 'frase',
        ]);

        return [
            'number' => (int) $data['number'],
            'word' => trim($data['word']),
            'phrase' => trim($data['phrase']),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
