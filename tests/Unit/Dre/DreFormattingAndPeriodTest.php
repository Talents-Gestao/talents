<?php

declare(strict_types=1);

namespace Tests\Unit\Dre;

use App\Support\Dre\DreAmountParser;
use App\Support\Dre\DreMoney;
use App\Support\Dre\DrePercent;
use App\Support\Dre\DrePeriod;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** DRE: leitura do valor em pt-BR, percentuais exatos (base zero = «—»), formatação em reais e períodos. */
class DreFormattingAndPeriodTest extends TestCase
{
    /** @return array<string, array{0: ?string, 1: int}> */
    public static function validAmounts(): array
    {
        return [
            'milhar com vírgula' => ['1.234,56', 123_456],
            'sem milhar' => ['1234,56', 123_456],
            'inteiro' => ['1234', 123_400],
            'ponto é milhar' => ['1.234', 123_400],
            'uma casa' => ['10,5', 1_050],
            'com símbolo e espaços' => [' R$ 1.234,56 ', 123_456],
            'milhões' => ['1.234.567,89', 123_456_789],
            'zero' => ['0', 0],
            'vazio' => ['', 0],
            'só espaços' => ['   ', 0],
            'nulo' => [null, 0],
            'máximo' => ['999.999.999,99', 99_999_999_999],
            'centavo' => ['0,01', 1],
        ];
    }

    #[DataProvider('validAmounts')]
    public function test_parses_pt_br_amounts(?string $input, int $cents): void
    {
        $this->assertSame($cents, DreAmountParser::parse($input));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function invalidAmounts(): array
    {
        return [
            'negativo' => ['-10,00', DreAmountParser::NEGATIVE_MESSAGE],
            'texto' => ['abc', DreAmountParser::INVALID_MESSAGE],
            'ponto decimal' => ['1234.56', DreAmountParser::INVALID_MESSAGE],
            'três casas' => ['10,123', DreAmountParser::INVALID_MESSAGE],
            'milhar malformado' => ['1.23,00', DreAmountParser::INVALID_MESSAGE],
            'duas vírgulas' => ['1,2,3', DreAmountParser::INVALID_MESSAGE],
            'acima do máximo' => ['1.000.000.000,00', DreAmountParser::TOO_LARGE_MESSAGE],
            'notação científica' => ['1e5', DreAmountParser::INVALID_MESSAGE],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_refuses_invalid_amounts(string $input, string $message): void
    {
        $this->assertNull(DreAmountParser::tryParse($input));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        DreAmountParser::parse($input);
    }

    public function test_percent_rounds_half_up_away_from_zero_and_never_divides_by_zero(): void
    {
        $this->assertSame(125, DrePercent::tenths(1, 8));    // 12,5%
        $this->assertSame(63, DrePercent::tenths(1, 16));    // 6,25% → 6,3%
        $this->assertSame(-63, DrePercent::tenths(-1, 16));  // -6,25% → -6,3%
        $this->assertSame(667, DrePercent::tenths(2, 3));    // 66,67% → 66,7%
        $this->assertSame(0, DrePercent::tenths(0, 5));
        $this->assertNull(DrePercent::tenths(10, 0));
        $this->assertSame(1000, DrePercent::tenths(23_999_999_999_748, 23_999_999_999_748));
    }

    public function test_variation_handles_zero_base_and_negative_variation(): void
    {
        $this->assertSame(500, DrePercent::variationTenths(150, 100));   // +50%
        $this->assertSame(-250, DrePercent::variationTenths(75, 100));   // -25%
        $this->assertNull(DrePercent::variationTenths(100, 0));          // base zero: «—»
        // Base negativa (prejuízo que diminuiu): melhora aparece positiva.
        $this->assertSame(500, DrePercent::variationTenths(-50, -100));
        $this->assertSame(-500, DrePercent::variationTenths(-150, -100));
    }

    public function test_percent_and_money_formatting(): void
    {
        $this->assertSame('12,3%', DrePercent::format(123));
        $this->assertSame('-4,0%', DrePercent::format(-40));
        $this->assertSame('0,5%', DrePercent::format(5));
        $this->assertSame('1.087,0%', DrePercent::format(10_870));
        $this->assertSame('—', DrePercent::format(null));

        $this->assertSame('R$ 1.234,56', DreMoney::format(123_456));
        $this->assertSame('R$ 0,00', DreMoney::format(0));
        $this->assertSame('R$ 0,05', DreMoney::format(5));
        $this->assertSame('-R$ 1.000.000,00', DreMoney::format(-100_000_000));
        $this->assertSame('999.999.999,99', DreMoney::plain(99_999_999_999));
    }

    public function test_periods_months_labels_and_comparison_bases(): void
    {
        $march = DrePeriod::month(2026, 3);
        $this->assertSame([3], $march->months());
        $this->assertSame('01/03/2026 a 31/03/2026', $march->rangeLabel());
        $this->assertSame('Março de 2026', $march->title());
        $this->assertSame('month', $march->horizontalBase()->mode);
        $this->assertSame([2026, 2], [$march->horizontalBase()->year, $march->horizontalBase()->month]);

        $january = DrePeriod::month(2026, 1)->previousMonth();
        $this->assertSame([2025, 12], [$january->year, $january->month]);

        $q1 = DrePeriod::quarter(2026, 1);
        $this->assertSame([1, 2, 3], $q1->months());
        $this->assertSame('01/01/2026 a 31/03/2026', $q1->rangeLabel());
        $this->assertSame('1º trimestre de 2026', $q1->title());
        $this->assertSame([2025, [1, 2, 3]], [$q1->horizontalBase()->year, $q1->horizontalBase()->months()]);
        $this->assertSame([4, 5, 6], (new DrePeriod(DrePeriod::QUARTER, 2026, 5))->months());

        $ytd = DrePeriod::yearToDate(2028, 2);
        $this->assertSame([1, 2], $ytd->months());
        $this->assertSame('01/01/2028 a 29/02/2028', $ytd->rangeLabel());
        $this->assertSame('Acumulado de janeiro a fevereiro de 2028', $ytd->title());
        $this->assertSame([2027, [1, 2]], [$ytd->horizontalBase()->year, $ytd->horizontalBase()->months()]);
        $this->assertSame('2028-01-a-2028-02', $ytd->fileSlug());
        $this->assertTrue($ytd->contains(2028, 2));
        $this->assertFalse($ytd->contains(2028, 3));
        $this->assertFalse($ytd->contains(2027, 1));
    }

    public function test_invalid_period_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DrePeriod('semester', 2026, 1);
    }
}
