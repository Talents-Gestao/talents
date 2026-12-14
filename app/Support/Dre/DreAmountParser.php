<?php

declare(strict_types=1);

namespace App\Support\Dre;

use InvalidArgumentException;

/**
 * Lê o valor digitado no lançamento do DRE (pt-BR) e devolve centavos. Aceita «1.234,56», «1234,56», «1234», «1.234»
 * (mil) e «R$ 1.234,56»; vazio vale zero. Recusa negativo, texto, ponto decimal («1234.56») e mais de 2 casas.
 */
final class DreAmountParser
{
    /** R$ 999.999.999,99 por conta e mês. */
    public const MAX_CENTS = 99_999_999_999;

    public const INVALID_MESSAGE = 'Valor inválido. Use o formato 1.234,56.';

    public const NEGATIVE_MESSAGE = 'O valor não pode ser negativo.';

    public const TOO_LARGE_MESSAGE = 'O valor máximo por conta e mês é R$ 999.999.999,99.';

    public static function parse(string|int|null $input): int
    {
        if ($input === null) {
            return 0;
        }

        $value = trim(str_replace(["\u{00A0}", ' '], '', (string) $input));
        $value = preg_replace('/^R\$/u', '', $value) ?? $value;

        if ($value === '') {
            return 0;
        }

        if (str_starts_with($value, '-')) {
            throw new InvalidArgumentException(self::NEGATIVE_MESSAGE);
        }

        if (preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException(self::INVALID_MESSAGE);
        }

        $reais = ltrim(str_replace('.', '', $m[1]), '0');
        if (strlen($reais) > 9) {
            throw new InvalidArgumentException(self::TOO_LARGE_MESSAGE);
        }

        $centavos = str_pad($m[2] ?? '0', 2, '0');

        return self::guard((int) ($reais === '' ? '0' : $reais) * 100 + (int) $centavos);
    }

    /** Versão sem exceção: null quando inválido. */
    public static function tryParse(string|int|null $input): ?int
    {
        try {
            return self::parse($input);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function guard(int $cents): int
    {
        if ($cents < 0) {
            throw new InvalidArgumentException(self::NEGATIVE_MESSAGE);
        }
        if ($cents > self::MAX_CENTS) {
            throw new InvalidArgumentException(self::TOO_LARGE_MESSAGE);
        }

        return $cents;
    }
}
