<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Tema por empresa no servidor: as mesmas variáveis CSS de resources/js/utils/brandTheme.js (escala --talents-*,
 * --talents-accent e --primary*; da cor secundária, --brand-secondary-*, --brand-secondary e --on-secondary), para o
 * <head> já sair com a cor da marca (sem o piscar roxo e cobrindo os modais teleportados para o <body>).
 * Cor inválida ou vazia → null (fica o roxo Talents; sem secundária, --brand-secondary* cai na escala principal).
 */
final class BrandTheme
{
    private const WHITE = [255, 255, 255];

    private const INK = [15, 23, 42];

    private const BLACK = [0, 0, 0];

    /** 900 da escala Talents padrão (tokens.css): texto escuro quando a empresa não tem principal. */
    private const TALENTS_900 = [42, 16, 66];

    /**
     * @return array<string, string>|null variável CSS → canais "R G B"
     */
    public static function vars(?string $hex): ?array
    {
        $base = self::parseHex($hex);
        if ($base === null) {
            return null;
        }

        $whiteText = self::contrast($base, self::WHITE) >= self::contrast($base, self::INK);
        $onPrimary = $whiteText ? self::WHITE : self::INK;
        $primary = self::nudgeUntil($base, $whiteText ? self::BLACK : self::WHITE, $onPrimary, 4.5);
        $primaryText = self::nudgeUntil($primary, self::BLACK, self::WHITE, 4.5);
        $ring = self::nudgeUntil($primary, self::BLACK, self::WHITE, 3.0);
        $hover = self::mix($primary, $whiteText ? self::BLACK : self::WHITE, 0.12);

        $scale = self::scale($primaryText);

        $vars = [];
        foreach ($scale as $step => $rgb) {
            $vars["--talents-{$step}"] = self::channels($rgb);
        }

        return $vars + [
            '--talents-accent' => self::channels($scale[300]),
            '--primary' => self::channels($primary),
            '--primary-hover' => self::channels($hover),
            '--primary-soft' => self::channels(self::mix($primary, self::WHITE, 0.92)),
            '--primary-text' => self::channels($primaryText),
            '--primary-border' => self::channels(self::mix($primary, self::WHITE, 0.6)),
            '--primary-ring' => self::channels($ring),
            '--on-primary' => self::channels($onPrimary),
        ];
    }

    /**
     * Cor secundária: escala --brand-secondary-50…900 (600 = secundária escurecida até ≥ 4,5:1 com branco),
     * --brand-secondary (a cor como cadastrada) e --on-secondary (branco se ≥ 4,5:1; senão o 900 da principal,
     * a tinta escura ou o preto, o primeiro com ≥ 4,5:1).
     *
     * @return array<string, string>|null variável CSS → canais "R G B"
     */
    public static function secondaryVars(?string $hex, ?string $primaryHex = null): ?array
    {
        $base = self::parseHex($hex);
        if ($base === null) {
            return null;
        }

        $scale = self::scale(self::nudgeUntil($base, self::BLACK, self::WHITE, 4.5));
        $primary = self::vars($primaryHex);
        $primaryDark = $primary !== null
            ? array_map('intval', explode(' ', $primary['--talents-900']))
            : self::TALENTS_900;

        $onSecondary = null;
        foreach ([self::WHITE, $primaryDark, self::INK, self::BLACK] as $candidate) {
            if (self::contrast($base, $candidate) >= 4.5) {
                $onSecondary = $candidate;
                break;
            }
        }
        $onSecondary ??= self::contrast($base, self::WHITE) >= self::contrast($base, self::BLACK) ? self::WHITE : self::BLACK;

        $vars = [];
        foreach ($scale as $step => $rgb) {
            $vars["--brand-secondary-{$step}"] = self::channels($rgb);
        }

        return $vars + [
            // Destaque do design system (--ui-highlight, sobre fundo escuro): a secundária, clareada se for escura.
            '--ui-highlight' => self::channels(self::contrast($base, self::BLACK) >= 7 ? $base : $scale[200]),
            '--brand-secondary' => self::channels($base),
            '--on-secondary' => self::channels($onSecondary),
        ];
    }

    /** Regra `:root{…}` pronta para o <style> do layout (principal e, se houver, secundária), ou null. */
    public static function rootCss(?string $hex, ?string $secondaryHex = null): ?string
    {
        // Escala e primária (--talents-*, --primary*), secundária e os tons de marca --brand-* (BrandPalette).
        $vars = (self::vars($hex) ?? []) + (self::secondaryVars($secondaryHex, $hex) ?? []) + (BrandPalette::vars($hex) ?? []);
        if ($vars === []) {
            return null;
        }

        $body = implode(';', array_map(static fn (string $k, string $v) => "{$k}:{$v}", array_keys($vars), $vars));

        // Também dentro do painel NR-1, que redefine a escala em .nr1-shell .nr1-theme.
        return "html:root,html .nr1-shell .nr1-theme{{$body}}";
    }

    /** Cor #rrggbb do 600 da escala (theme-color da aba), ou null. */
    public static function themeColor(?string $hex): ?string
    {
        $vars = self::vars($hex);
        if ($vars === null) {
            return null;
        }

        return '#'.implode('', array_map(static fn (string $c) => sprintf('%02x', (int) $c), explode(' ', $vars['--talents-600'])));
    }

    /**
     * Escala 50…900 com o 600 = $anchor (clareia até o 50, escurece até o 900).
     *
     * @param  list<int>  $anchor
     * @return array<int, list<int>>
     */
    private static function scale(array $anchor): array
    {
        return [
            50 => self::mix($anchor, self::WHITE, 0.95),
            100 => self::mix($anchor, self::WHITE, 0.88),
            200 => self::mix($anchor, self::WHITE, 0.74),
            300 => self::mix($anchor, self::WHITE, 0.55),
            400 => self::mix($anchor, self::WHITE, 0.38),
            500 => self::mix($anchor, self::WHITE, 0.18),
            600 => $anchor,
            700 => self::mix($anchor, self::BLACK, 0.18),
            800 => self::mix($anchor, self::BLACK, 0.34),
            900 => self::mix($anchor, self::BLACK, 0.5),
        ];
    }

    /** @return list<int>|null */
    private static function parseHex(?string $value): ?array
    {
        if (! is_string($value) || ! preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i', trim($value), $m)) {
            return null;
        }

        $hex = strlen($m[1]) === 3 ? implode('', array_map(static fn (string $c) => $c.$c, str_split($m[1]))) : $m[1];

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @param list<int> $rgb */
    private static function luminance(array $rgb): float
    {
        $lin = static function (int $v): float {
            $s = $v / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $lin($rgb[0]) + 0.7152 * $lin($rgb[1]) + 0.0722 * $lin($rgb[2]);
    }

    /** @param list<int> $a @param list<int> $b */
    private static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @param  list<int>  $from
     * @param  list<int>  $to
     * @return list<int>
     */
    private static function mix(array $from, array $to, float $t): array
    {
        return array_map(static fn (int $v, int $w) => (int) round($v + ($w - $v) * $t), $from, $to);
    }

    /**
     * @param  list<int>  $color
     * @param  list<int>  $target
     * @param  list<int>  $against
     * @return list<int>
     */
    private static function nudgeUntil(array $color, array $target, array $against, float $ratio): array
    {
        $current = $color;
        for ($step = 0; $step <= 25 && self::contrast($current, $against) < $ratio; $step++) {
            $current = self::mix($color, $target, ($step + 1) * 0.04);
        }

        return $current;
    }

    /** @param list<int> $rgb */
    private static function channels(array $rgb): string
    {
        return implode(' ', $rgb);
    }
}
