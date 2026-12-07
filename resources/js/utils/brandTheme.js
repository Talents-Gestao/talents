/**
 * Tema por empresa: converte a cor primária escolhida pela empresa nas variáveis CSS
 * `--primary*` (canais "R G B", ver resources/css/tokens.css), garantindo contraste WCAG AA.
 *
 * Regras:
 * - texto sobre a primária (`--on-primary`) e a própria primária ≥ 4,5:1;
 * - texto/link com a cor da marca sobre fundo branco (`--primary-text`) ≥ 4,5:1;
 * - anel de foco (`--primary-ring`) ≥ 3:1 sobre branco (componente de interface);
 * - cor inválida ou vazia → null (a interface mantém o roxo Talents padrão).
 */

export const DEFAULT_BRAND_HEX = '#632a7e';

const WHITE = [255, 255, 255];
const INK = [15, 23, 42];
const BLACK = [0, 0, 0];

const AA_TEXT = 4.5;
const AA_UI = 3;

/** @returns {number[]|null} [r, g, b] 0-255 ou null se inválido */
export function parseHex(value) {
    if (typeof value !== 'string') {
        return null;
    }

    const match = value.trim().match(/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i);

    if (!match) {
        return null;
    }

    let hex = match[1];

    if (hex.length === 3) {
        hex = hex
            .split('')
            .map((c) => c + c)
            .join('');
    }

    return [0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16));
}

export function relativeLuminance([r, g, b]) {
    const lin = (v) => {
        const s = v / 255;

        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}

export function contrastRatio(a, b) {
    const la = relativeLuminance(a);
    const lb = relativeLuminance(b);

    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

/** Mistura `from` em direção a `to` (t de 0 a 1). */
function mix(from, to, t) {
    return from.map((v, i) => Math.round(v + (to[i] - v) * t));
}

/** Aproxima `color` de `target` em passos de 4% até `ratio` contra `against`. */
function nudgeUntil(color, target, against, ratio) {
    let current = color;

    for (let step = 0; step <= 25 && contrastRatio(current, against) < ratio; step += 1) {
        current = mix(color, target, (step + 1) * 0.04);
    }

    return current;
}

const channels = (rgb) => rgb.join(' ');

/** 900 da escala Talents padrão (tokens.css), usado como texto escuro quando a empresa não tem principal. */
const TALENTS_900 = [42, 16, 66];

/** Escala 50…900 com o 600 = `anchor` (clareia até o 50, escurece até o 900). */
function scaleFrom(anchor) {
    return {
        50: mix(anchor, WHITE, 0.95),
        100: mix(anchor, WHITE, 0.88),
        200: mix(anchor, WHITE, 0.74),
        300: mix(anchor, WHITE, 0.55),
        400: mix(anchor, WHITE, 0.38),
        500: mix(anchor, WHITE, 0.18),
        600: anchor,
        700: mix(anchor, BLACK, 0.18),
        800: mix(anchor, BLACK, 0.34),
        900: mix(anchor, BLACK, 0.5),
    };
}

/**
 * @param {string|null|undefined} hex cor primária da empresa
 * @returns {{ vars: Record<string,string>, primary: number[], onPrimary: number[], adjusted: boolean }|null}
 */
export function buildBrandTheme(hex) {
    const base = parseHex(hex);

    if (!base) {
        return null;
    }

    const whiteText = contrastRatio(base, WHITE) >= contrastRatio(base, INK);
    const onPrimary = whiteText ? WHITE : INK;

    // Escurece (texto branco) ou clareia (texto escuro) a primária até o texto ficar legível.
    const primary = nudgeUntil(base, whiteText ? BLACK : WHITE, onPrimary, AA_TEXT);
    const adjusted = primary.some((v, i) => v !== base[i]);

    const primaryText = nudgeUntil(primary, BLACK, WHITE, AA_TEXT);
    const ring = nudgeUntil(primary, BLACK, WHITE, AA_UI);
    // Hover se afasta do texto, então o contraste com ele só aumenta.
    const hover = mix(primary, whiteText ? BLACK : WHITE, 0.12);

    // Escala completa da marca: as telas usam `talents-*` (≈1.400 usos), então o tema troca a escala inteira.
    // O 600 é a cor da marca escurecida até ≥ 4,5:1 com branco, porque o sistema põe texto branco sobre talents-600.
    const scale = scaleFrom(primaryText);
    const scaleVars = Object.fromEntries(
        Object.entries(scale).map(([step, rgb]) => [`--talents-${step}`, channels(rgb)]),
    );

    return {
        primary,
        onPrimary,
        adjusted,
        scale,
        vars: {
            ...scaleVars,
            '--talents-accent': channels(scale[300]),
            '--primary': channels(primary),
            '--primary-hover': channels(hover),
            '--primary-soft': channels(mix(primary, WHITE, 0.92)),
            '--primary-text': channels(primaryText),
            '--primary-border': channels(mix(primary, WHITE, 0.6)),
            '--primary-ring': channels(ring),
            '--on-primary': channels(onPrimary),
        },
    };
}

/**
 * Cor secundária da marca (destaques do portal: contadores, item ativo do menu, rótulos dos cartões escuros,
 * 2ª série dos gráficos, foco e hover de links). Sem secundária, `--brand-secondary*` cai na escala principal
 * (tokens.css) e nada muda.
 *
 * - escala `--brand-secondary-50…900` com o 600 = secundária escurecida até ≥ 4,5:1 com branco (texto sobre branco);
 * - `--brand-secondary` = a cor como cadastrada;
 * - `--on-secondary` = texto sobre ela: branco se ≥ 4,5:1; senão o 900 da principal (ou tinta escura, ou preto).
 *
 * @param {string|null|undefined} hex cor secundária
 * @param {string|null|undefined} primaryHex cor principal (para o texto escuro)
 */
export function buildBrandSecondary(hex, primaryHex = null) {
    const base = parseHex(hex);

    if (!base) {
        return null;
    }

    const scale = scaleFrom(nudgeUntil(base, BLACK, WHITE, AA_TEXT));
    const primaryDark = buildBrandTheme(primaryHex)?.scale[900] ?? TALENTS_900;
    const onSecondary =
        [WHITE, primaryDark, INK, BLACK].find((c) => contrastRatio(base, c) >= AA_TEXT) ??
        (contrastRatio(base, WHITE) >= contrastRatio(base, BLACK) ? WHITE : BLACK);

    return {
        base,
        onSecondary,
        scale,
        vars: {
            ...Object.fromEntries(
                Object.entries(scale).map(([step, rgb]) => [`--brand-secondary-${step}`, channels(rgb)]),
            ),
            '--brand-secondary': channels(base),
            '--on-secondary': channels(onSecondary),
        },
    };
}

/**
 * Objeto de estilo para `:style` (Vue) com a principal e, se houver, a secundária; `undefined` mantém o tema padrão.
 * @param {string|null|undefined} hex cor principal
 * @param {string|null|undefined} secondaryHex cor secundária
 */
export function brandThemeStyle(hex, secondaryHex = null) {
    const primary = buildBrandTheme(hex)?.vars;
    const secondary = buildBrandSecondary(secondaryHex, hex)?.vars;

    return primary || secondary ? { ...primary, ...secondary } : undefined;
}

const toHex = (rgb) => `#${rgb.map((v) => v.toString(16).padStart(2, '0')).join('')}`;

/**
 * Cor dos gráficos (ApexCharts aceita só hex): o 600 da escala da marca no portal da empresa, ou o roxo Talents.
 * @param {string|null|undefined} portalHex `page.props.portal?.primary_color`
 */
export function brandChartHex(portalHex) {
    const theme = buildBrandTheme(portalHex);

    return theme ? toHex(theme.scale[600]) : DEFAULT_BRAND_HEX;
}

/** Tom claro da marca para séries secundárias dos gráficos. */
export function brandChartSoftHex(portalHex) {
    const theme = buildBrandTheme(portalHex);

    return theme ? toHex(theme.scale[300]) : '#c4b5fd';
}

/**
 * Segunda série dos gráficos: a secundária da marca, se cadastrada; senão o tom claro da principal.
 * @param {string|null|undefined} portalHex `page.props.portal?.primary_color`
 * @param {string|null|undefined} secondaryHex `page.props.portal?.secondary_color`
 */
export function brandChartSecondaryHex(portalHex, secondaryHex) {
    const secondary = buildBrandSecondary(secondaryHex, portalHex);

    return secondary ? toHex(secondary.base) : brandChartSoftHex(portalHex);
}
