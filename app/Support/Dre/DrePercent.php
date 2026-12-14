<?php

declare(strict_types=1);

namespace App\Support\Dre;

/**
 * Percentuais do DRE em décimos de ponto percentual (123 = 12,3%), com aritmética exata (bcmath) e arredondamento
 * meio para cima, longe do zero, num só lugar. Base zero devolve null e aparece como «—»: nunca divide por zero.
 */
final class DrePercent
{
    /** Parte sobre a base (AV%, margens, participação). */
    public static function tenths(int $part, int $base): ?int
    {
        if ($base === 0) {
            return null;
        }

        // floor(2.000 × |p| ÷ |b|) e depois (q + 1) ÷ 2: arredonda 1.000 × p ÷ b meio para cima.
        $doubled = bcdiv(bcmul((string) abs($part), '2000'), (string) abs($base), 0);
        $tenths = (int) bcdiv(bcadd($doubled, '1'), '2', 0);

        $negative = ($part < 0) !== ($base < 0);

        return $negative && $tenths !== 0 ? -$tenths : $tenths;
    }

    /** Variação percentual (AH%) do atual sobre o anterior; base zero = null. */
    public static function variationTenths(int $current, int $previous): ?int
    {
        if ($previous === 0) {
            return null;
        }

        return self::tenths($current - $previous, abs($previous));
    }

    /** «12,3%», «-4,0%» ou «—». */
    public static function format(?int $tenths): string
    {
        if ($tenths === null) {
            return '—';
        }

        $abs = abs($tenths);

        return ($tenths < 0 ? '-' : '').DreMoney::groupThousands(intdiv($abs, 10)).','.($abs % 10).'%';
    }
}
