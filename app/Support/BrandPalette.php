<?php

declare(strict_types=1);

namespace App\Support;

use App\Tenancy\TenantBrand;

/**
 * Paleta da marca por inquilino. Toda cor de marca da interface (telas, painel NR-1, gráficos, PDFs) é um token
 * `--brand-{rrggbb}` declarado num único lugar, o bloco «brand-palette» de resources/css/tokens.css. O nome do token
 * é o tom da Talents que ele representa: na Talents vale exatamente esse tom; no inquilino com outra cor principal,
 * cada tom vira o equivalente na matiz dele (mesma posição de claro/escuro e saturação proporcional), gerado aqui e
 * injetado no <head> (BrandTheme::rootCss) antes do CSS do app, sem piscar o roxo.
 *
 * Uso: CSS `rgb(var(--brand-632a7e))` (ou `/ 0.5`), Tailwind `bg-brand-632a7e`, JS `brandColor('632a7e')`,
 * PDFs e e-mails `$tenantBrand['doc']['632a7e']`. Nunca o hex direto (BrandPaletteRulesTest).
 */
final class BrandPalette
{
    /** Tom principal da Talents (o --talents-600 de tokens.css): a âncora da conversão para outra marca. */
    public const ANCHOR = '632a7e';

    /** @var list<string>|null */
    private static ?array $keys = null;

    /**
     * Tons declarados no bloco brand-palette de tokens.css (rrggbb, minúsculas).
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        if (self::$keys !== null) {
            return self::$keys;
        }

        $css = (string) @file_get_contents(resource_path('css/tokens.css'));
        $block = preg_match('#/\* brand-palette:start \*/(.*?)/\* brand-palette:end \*/#s', $css, $m) ? $m[1] : '';
        preg_match_all('/--brand-([0-9a-f]{6})\s*:/', $block, $all);

        return self::$keys = array_values(array_unique($all[1]));
    }

    /** Tom da Talents → tom equivalente na marca $primaryHex (#rrggbb). Sem marca válida, o próprio tom. */
    public static function map(string $key, ?string $primaryHex): string
    {
        $key = strtolower(ltrim($key, '#'));
        $source = self::rgb($key);
        $target = $primaryHex !== null ? self::rgb(strtolower(ltrim(trim($primaryHex), '#'))) : null;
        if ($source === null) {
            throw new \InvalidArgumentException("Tom de marca inválido: {$key}");
        }
        if ($target === null || self::hexOf($target) === self::ANCHOR) {
            return '#'.$key;
        }

        [, $sAnchor, $lAnchor] = self::hsl(self::rgb(self::ANCHOR));
        [$hTarget, $sTarget, $lTarget] = self::hsl($target);
        [, $s, $l] = self::hsl($source);

        $sOut = $sAnchor > 0 ? min(1.0, $s * $sTarget / $sAnchor) : $s;
        $lOut = $l <= $lAnchor
            ? ($lAnchor > 0 ? $l / $lAnchor * $lTarget : 0.0)
            : $lTarget + (1 - $lTarget) * ($l - $lAnchor) / (1 - $lAnchor);

        return '#'.self::hexOf(self::fromHsl($hTarget, $sOut, $lOut));
    }

    /**
     * Variáveis --brand-* da marca $primaryHex (canais "R G B"), ou null na Talents/sem cor válida.
     *
     * @return array<string, string>|null
     */
    public static function vars(?string $primaryHex): ?array
    {
        $target = $primaryHex !== null ? self::rgb(strtolower(ltrim(trim($primaryHex), '#'))) : null;
        if ($target === null || self::hexOf($target) === self::ANCHOR) {
            return null;
        }

        $vars = [];
        foreach (self::keys() as $key) {
            $vars["--brand-{$key}"] = implode(' ', self::rgb(ltrim(self::map($key, $primaryHex), '#')));
        }

        return $vars;
    }

    /**
     * Todos os tons no inquilino corrente (rrggbb → #rrggbb), para PDFs e e-mails.
     *
     * @return array<string, string>
     */
    public static function current(): array
    {
        $primary = TenantBrand::themePrimary();
        $out = [];
        foreach (self::keys() as $key) {
            $out[$key] = self::map($key, $primary);
        }

        return $out;
    }

    /** Um tom no inquilino corrente (#rrggbb). */
    public static function hex(string $key): string
    {
        return self::map($key, TenantBrand::themePrimary());
    }

    /** @return list<int>|null */
    private static function rgb(string $hex): ?array
    {
        if (! preg_match('/^[0-9a-f]{6}$/', $hex)) {
            return null;
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** @param list<int> $rgb */
    private static function hexOf(array $rgb): string
    {
        return vsprintf('%02x%02x%02x', array_map(static fn (int|float $c) => max(0, min(255, (int) round($c))), $rgb));
    }

    /**
     * @param  list<int>  $rgb
     * @return array{0: float, 1: float, 2: float} matiz (0–360), saturação e luminosidade (0–1)
     */
    private static function hsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn (int $c) => $c / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s, $l];
    }

    /** @return list<float> */
    private static function fromHsl(float $h, float $s, float $l): array
    {
        if ($s <= 0) {
            return [$l * 255, $l * 255, $l * 255];
        }
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $hue = static function (float $t) use ($p, $q): float {
            $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);

            return match (true) {
                $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            };
        };
        $hn = $h / 360;

        return [$hue($hn + 1 / 3) * 255, $hue($hn) * 255, $hue($hn - 1 / 3) * 255];
    }
}
