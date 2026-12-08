<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\DailyQuote;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Frase do dia: as cartas ativas de `daily_quotes` (catálogo do inquilino), em rodízio pelo dia do ano.
 * O cache já é separado por inquilino (prefixo de cache do contexto).
 */
final class MetamorfoseDailyQuote
{
    private const CACHE_KEY = 'daily_quotes:active';

    /**
     * @return array{number: int, word: string, phrase: string, deck_title: string, card_label: string}|null
     */
    public function forDate(?CarbonInterface $date = null): ?array
    {
        $quotes = $this->activeQuotes();

        if ($quotes === []) {
            return null;
        }

        $date ??= Carbon::today();
        $position = ($date->dayOfYear - 1) % count($quotes);
        $quote = $quotes[$position];

        return [
            'number' => $quote['number'],
            'word' => $quote['word'],
            'phrase' => $quote['phrase'],
            'deck_title' => 'Baralho da Metamorfose 2026',
            // Posição entre as cartas ativas (o número da carta pode pular quando há inativas).
            'card_label' => sprintf('Carta %d de %d', $position + 1, count($quotes)),
        ];
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return list<array{number: int, word: string, phrase: string}>
     */
    private function activeQuotes(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => DailyQuote::query()
            ->active()
            ->orderBy('number')
            ->get(['number', 'word', 'phrase'])
            ->map(fn (DailyQuote $quote): array => [
                'number' => $quote->number,
                'word' => $quote->word,
                'phrase' => $quote->phrase,
            ])
            ->all());
    }
}
