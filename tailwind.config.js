import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import fs from 'node:fs';

/** Cor via variável CSS em canais RGB, mantendo o suporte a `/opacidade`. */
const token = (name) => `rgb(var(--${name}) / <alpha-value>)`;

/**
 * Tons da marca (bloco brand-palette de resources/css/tokens.css, App\Support\BrandPalette): `bg-brand-632a7e`,
 * `text-brand-4a2070/80`. A lista sai do próprio arquivo de tokens, sem cópia aqui.
 */
const brandPalette = (() => {
    const css = fs.readFileSync(new URL('./resources/css/tokens.css', import.meta.url), 'utf8');
    const block = css.match(/brand-palette:start \*\/([\s\S]*?)\/\* brand-palette:end/)?.[1] ?? '';
    return Object.fromEntries([...block.matchAll(/--brand-([0-9a-f]{6})\s*:/g)].map(([, k]) => [k, token(`brand-${k}`)]));
})();

/**
 * Neutros, raios e sombras via variável CSS: sem `data-ui` no <html> valem os padrões do Tailwind (landing e login
 * ficam como estão); com ele, valem os do design system (resources/css/ui.css).
 */
const neutral = (name, scale) =>
    Object.fromEntries(Object.entries(scale).map(([step, rgb]) => [step, `rgb(var(--${name}-${step}, ${rgb}) / <alpha-value>)`]));
const SLATE = { 50: '248 250 252', 100: '241 245 249', 200: '226 232 240', 300: '203 213 225', 400: '148 163 184', 500: '100 116 139', 600: '71 85 105', 700: '51 65 85', 800: '30 41 59', 900: '15 23 42', 950: '2 6 23' };
/**
 * Cores semânticas: no escopo data-ui os tons 500/600 escurecem um passo (texto e fundo com texto branco em AA);
 * sem data-ui (landing e login) valem os do Tailwind.
 */
const semantic = (name, steps) =>
    Object.fromEntries(Object.entries(steps).map(([step, rgb]) => [step, `rgb(var(--${name}-${step}, ${rgb}) / <alpha-value>)`]));
const SEMANTIC = {
    emerald: { 500: '16 185 129', 600: '5 150 105' },
    green: { 500: '34 197 94', 600: '22 163 74' },
    sky: { 500: '14 165 233', 600: '2 132 199' },
    amber: { 500: '245 158 11', 600: '217 119 6' },
    yellow: { 600: '202 138 4' },
    orange: { 600: '234 88 12' },
    red: { 500: '239 68 68', 600: '220 38 38' },
    rose: { 500: '244 63 94', 600: '225 29 72' },
};
const GRAY = { 50: '249 250 251', 100: '243 244 246', 200: '229 231 235', 300: '209 213 219', 400: '156 163 175', 500: '107 114 128', 600: '75 85 99', 700: '55 65 81', 800: '31 41 55', 900: '17 24 39', 950: '3 7 18' };

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        './resources/js/Components/Ui/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Montserrat', ...defaultTheme.fontFamily.sans],
            },
            borderRadius: {
                shell: '1.75rem',
                lg: 'var(--r-lg, 0.5rem)',
                xl: 'var(--r-xl, 0.75rem)',
                '2xl': 'var(--r-2xl, 1rem)',
                '3xl': 'var(--r-3xl, 1.5rem)',
            },
            boxShadow: {
                sm: 'var(--shadow-sm, 0 1px 2px 0 rgb(0 0 0 / 0.05))',
                md: 'var(--shadow-md, 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1))',
                lg: 'var(--shadow-lg, 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1))',
                shell: '0 25px 50px -12px rgb(var(--brand-4a2070) / 0.12), 0 0 0 1px rgb(226 232 240 / 0.6)',
                'shell-inner': '0 20px 40px -15px rgb(var(--brand-632a7e) / 0.15)',
            },
            colors: {
                brand: brandPalette,
                slate: neutral('slate', SLATE),
                gray: neutral('gray', GRAY),
                ...Object.fromEntries(Object.entries(SEMANTIC).map(([n, s]) => [n, semantic(n, s)])),
                /** Escala de marca: canais RGB em resources/css/tokens.css (aceita opacidade) */
                talents: {
                    50: token('talents-50'),
                    100: token('talents-100'),
                    200: token('talents-200'),
                    300: token('talents-300'),
                    400: token('talents-400'),
                    500: token('talents-500'),
                    600: token('talents-600'),
                    700: token('talents-700'),
                    800: token('talents-800'),
                    900: token('talents-900'),
                    accent: token('talents-accent'),
                },
                /** Secundária da marca (portal white-label); sem cadastro, as variáveis caem na escala talents-* */
                secondary: {
                    DEFAULT: token('brand-secondary'),
                    50: token('brand-secondary-50'),
                    100: token('brand-secondary-100'),
                    200: token('brand-secondary-200'),
                    300: token('brand-secondary-300'),
                    400: token('brand-secondary-400'),
                    500: token('brand-secondary-500'),
                    600: token('brand-secondary-600'),
                    700: token('brand-secondary-700'),
                    800: token('brand-secondary-800'),
                    900: token('brand-secondary-900'),
                    on: token('on-secondary'),
                },
                /** Destaques tipo LMS (gráficos, CTAs) */
                highlight: {
                    DEFAULT: token('highlight'),
                    muted: token('highlight-muted'),
                },
                /** Primária semântica: default = talents-600; o tema da empresa a sobrescreve */
                primary: {
                    DEFAULT: token('primary'),
                    hover: token('primary-hover'),
                    soft: token('primary-soft'),
                    text: token('primary-text'),
                    on: token('on-primary'),
                    border: token('primary-border'),
                    ring: token('primary-ring'),
                },
                surface: {
                    DEFAULT: token('surface'),
                    muted: token('surface-muted'),
                },
                ink: {
                    DEFAULT: token('ink'),
                    muted: token('ink-muted'),
                    subtle: token('ink-subtle'),
                },
                line: token('line'),
                success: { DEFAULT: token('success'), soft: token('success-soft') },
                warning: { DEFAULT: token('warning'), soft: token('warning-soft') },
                danger: { DEFAULT: token('danger'), soft: token('danger-soft') },
                info: { DEFAULT: token('info'), soft: token('info-soft') },
                /** Faixas NR-1: sempre com ícone e texto, nunca só cor */
                risk: {
                    low: { DEFAULT: token('risk-low'), soft: token('risk-low-soft') },
                    moderate: { DEFAULT: token('risk-moderate'), soft: token('risk-moderate-soft') },
                    high: { DEFAULT: token('risk-high'), soft: token('risk-high-soft') },
                },
            },
        },
    },

    plugins: [forms],
};
