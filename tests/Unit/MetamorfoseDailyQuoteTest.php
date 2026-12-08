<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\DailyQuote;
use App\Support\MetamorfoseDailyQuote;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetamorfoseDailyQuoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_quote_for_day_of_year(): void
    {
        $quote = app(MetamorfoseDailyQuote::class)->forDate(Carbon::create(2026, 1, 1));

        $this->assertNotNull($quote);
        $this->assertSame(1, $quote['number']);
        $this->assertSame('Propósito', $quote['word']);
        $this->assertSame('Quando o porquê é forte, o caminho se revela.', $quote['phrase']);
        $this->assertSame('Baralho da Metamorfose 2026', $quote['deck_title']);
        $this->assertSame('Carta 1 de 52', $quote['card_label']);
    }

    public function test_cycles_after_fifty_two_cards(): void
    {
        $first = app(MetamorfoseDailyQuote::class)->forDate(Carbon::create(2026, 1, 1));
        $again = app(MetamorfoseDailyQuote::class)->forDate(Carbon::create(2026, 2, 22));

        $this->assertSame($first['number'], $again['number']);
        $this->assertSame($first['word'], $again['word']);
    }

    public function test_edits_and_inactive_cards_change_the_rotation_right_away(): void
    {
        $service = app(MetamorfoseDailyQuote::class);
        $this->assertSame('Propósito', $service->forDate(Carbon::create(2026, 1, 1))['word']);

        DailyQuote::query()->where('number', 1)->update(['is_active' => false]);
        DailyQuote::query()->where('number', 2)->first()->update(['word' => 'Coragem']);

        $quote = $service->forDate(Carbon::create(2026, 1, 1));
        $this->assertSame(2, $quote['number']);
        $this->assertSame('Coragem', $quote['word']);
        $this->assertSame('Carta 1 de 51', $quote['card_label']);
    }

    public function test_card_label_counts_only_active_cards(): void
    {
        DailyQuote::query()->whereIn('number', [1, 2])->update(['is_active' => false]);
        MetamorfoseDailyQuote::forgetCache();

        // 50 ativas; no 50º dia do ano sai a última delas (carta nº 52), que é a 50ª do rodízio.
        $quote = app(MetamorfoseDailyQuote::class)->forDate(Carbon::create(2026, 2, 19));

        $this->assertSame(52, $quote['number']);
        $this->assertSame('Carta 50 de 50', $quote['card_label']);
    }

    public function test_without_active_cards_there_is_no_quote(): void
    {
        DailyQuote::query()->each(fn (DailyQuote $quote) => $quote->update(['is_active' => false]));

        $this->assertNull(app(MetamorfoseDailyQuote::class)->forDate(Carbon::create(2026, 1, 1)));
    }
}
