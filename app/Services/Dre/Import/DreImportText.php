<?php

declare(strict_types=1);

namespace App\Services\Dre\Import;

use Illuminate\Support\Str;

/** Comparação de nomes da planilha: sem diferenciar maiúsculas, acentos, espaços extras e o sinal «(+) / (−) / (=)». */
final class DreImportText
{
    public static function key(mixed $value): string
    {
        $text = Str::ascii(trim((string) ($value ?? '')));
        $text = preg_replace('/^\([^)]{0,2}\)\s*/u', '', $text) ?? $text;
        $text = strtolower((string) preg_replace('/\s+/u', ' ', $text));

        return trim(rtrim($text, ':'));
    }

    public static function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim(str_replace("\u{00A0}", ' ', $value)) === '');
    }

    /** «Mar», «Março», «MARÇO/2026» → 3; outra coisa → null. */
    public static function month(mixed $value): ?int
    {
        $key = self::key($value);
        $index = array_search(substr($key, 0, 3), ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'], true);

        return $index === false ? null : $index + 1;
    }
}
