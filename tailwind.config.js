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
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            borderRadius: {
                shell: '1.75rem',
            },
            boxShadow: {
                shell: '0 25px 50px -12px rgb(var(--brand-4a2070) / 0.12), 0 0 0 1px rgb(226 232 240 / 0.6)',
                'shell-inner': '0 20px 40px -15px rgb(var(--brand-632a7e) / 0.15)',
            },
            colors: {
                brand: brandPalette,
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
