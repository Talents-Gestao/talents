<?php

declare(strict_types=1);

namespace App\Support\Dre;

/**
 * Formatação de centavos em reais (pt-BR) do DRE, num só lugar para tela, PDF e Excel. Só BRL; inteiros do
 * começo ao fim (sem float), por isso exato mesmo em valores muito grandes.
 */
final class DreMoney
{
    /** «R$ 1.234,56» ou, para prejuízo, «-R$ 1.234,56». */
    public static function format(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R$ '.self::plain(abs($cents));
    }

    /** «1.234,56» (sem símbolo; usado no campo de lançamento). */
    public static function plain(int $cents): string
    {
        $abs = abs($cents);
        $reais = intdiv($abs, 100);
        $centavos = str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);

        return ($cents < 0 ? '-' : '').self::groupThousands($reais).','.$centavos;
    }

    public static function groupThousands(int $value): string
    {
        $digits = (string) abs($value);
        $grouped = ltrim(strrev(implode('.', str_split(strrev($digits), 3))), '.');

        return ($value < 0 ? '-' : '').$grouped;
    }
}
