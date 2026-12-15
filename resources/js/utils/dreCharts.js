/**
 * Forma dos gráficos do DRE. Os números chegam prontos do servidor (App\Services\Dre\DreChartData, sobre o
 * DreReportBuilder); aqui só cores, rótulos de eixo e a conversão para as séries do ApexCharts.
 *
 * Cores só por tokens do design system (--ui-*), que seguem o inquilino: resultados na marca, gastos em tons
 * rosados e neutros (misturas do vermelho semântico e dos neutros com o fundo do cartão), prejuízo no vermelho.
 * A mesma categoria tem a mesma cor em todos os gráficos.
 */

import { brandColor } from './brandPalette.js';

/** Fora do navegador: tons de marca pelo brandColor (tokens) e neutros/semânticos do design system. */
const BRAND_FALLBACK = { deep: '3b1a5c', primary: '542168', accent: '823493' };
const FALLBACK = {
    danger: '#a8233b',
    muted: '#5f5866',
    'line-strong': '#cdc7d4',
    line: '#e7e3ea',
    ink: '#2b2b2b',
    card: '#ffffff',
};

/** Token `--ui-{name}` («R G B») como #rrggbb; fora do navegador (testes), o tom da Talents. */
export function uiColor(name, root = globalThis.document?.documentElement) {
    const raw = root && typeof getComputedStyle === 'function' ? getComputedStyle(root).getPropertyValue(`--ui-${name}`) : '';
    const channels = String(raw).trim().split(/\s+/).map(Number);
    if (channels.length === 3 && channels.every((c) => Number.isFinite(c) && c >= 0 && c <= 255)) {
        return toHex(channels);
    }

    return BRAND_FALLBACK[name] ? brandColor(BRAND_FALLBACK[name], null) : (FALLBACK[name] ?? '#000000');
}

/** Mistura `amount` (0–1) de `color` sobre `base`. */
export function mix(color, base, amount) {
    const a = toChannels(color);
    const b = toChannels(base);

    return toHex(a.map((c, i) => c * amount + b[i] * (1 - amount)));
}

/** Paleta dos gráficos do DRE a partir dos tokens. */
export function drePalette(read = uiColor) {
    const card = read('card');
    const danger = read('danger');

    return {
        total: read('deep'),
        profit: read('accent'),
        loss: danger,
        revenue: read('primary'),
        ink: read('ink'),
        muted: read('muted'),
        grid: read('line'),
        card,
        /** Gastos: claro e escuro alternados, para fatias vizinhas não se confundirem. */
        segments: {
            deductions: mix(danger, card, 0.9),
            costs: read('line-strong'),
            administrative_expenses: mix(danger, card, 0.55),
            investments: read('muted'),
            director_expenses: mix(danger, card, 0.27),
            net_profit: read('accent'),
        },
    };
}

/** Linha da cascata → grupo de cor (devoluções e impostos juntos, como em «cada R$ 100»). */
const STEP_SEGMENT = { returns: 'deductions', taxes: 'deductions' };

export function stepColor(step, palette) {
    if (step.kind === 'deduction') {
        return palette.segments[STEP_SEGMENT[step.key] ?? step.key];
    }
    if (step.kind === 'result') {
        return step.negative ? palette.loss : palette.profit;
    }

    return step.negative ? palette.loss : palette.total;
}

/**
 * Deslocamento da cascata quando algum resultado fica abaixo de zero: o ApexCharts põe o rótulo de uma faixa que
 * começa em valor negativo por dentro da barra, então o desenho começa no ponto mais baixo (com folga) e o eixo e a
 * linha do zero descontam o deslocamento. Só muda onde se desenha; os valores exibidos vêm do servidor.
 */
export function waterfallShift(steps) {
    const min = Math.min(0, ...steps.flatMap((s) => [s.from, s.to]));

    return min < 0 ? -min * 1.35 : 0;
}

/** Série do ApexCharts (rangeBar horizontal) para a cascata. */
export function waterfallSeries(steps, palette, shift = 0) {
    return [{
        name: 'Cascata',
        data: steps.map((step) => ({
            x: step.label,
            y: [Math.min(step.from, step.to) + shift, Math.max(step.from, step.to) + shift],
            fillColor: stepColor(step, palette),
        })),
    }];
}

/** Rótulo de eixo em reais: «R$ 12,3 mil», «R$ 1,2 mi», «-R$ 850». */
export function formatShortMoney(value) {
    const abs = Math.abs(value);
    const sign = value < 0 ? '-' : '';
    const decimal = (n) => {
        const text = (Math.round(n * 10) / 10).toFixed(1).replace('.', ',');
        return text.endsWith(',0') ? text.slice(0, -2) : text;
    };
    if (abs >= 999_950) return `${sign}R$ ${decimal(abs / 1_000_000)} mi`;
    if (abs >= 999.5) return `${sign}R$ ${decimal(abs / 1_000)} mil`;

    return `${sign}R$ ${String(Math.round(abs)).replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

/** Animação discreta, desligada com movimento reduzido. */
export function chartAnimations() {
    const reduced = globalThis.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

    return { enabled: !reduced, speed: 220, animateGradually: { enabled: false }, dynamicAnimation: { enabled: !reduced, speed: 200 } };
}

/** Opções comuns: sem barra de ferramentas, fonte da página, grade discreta. */
export function baseOptions(palette) {
    return {
        chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: palette.muted, animations: chartAnimations(), parentHeightOffset: 0 },
        grid: { borderColor: palette.grid, strokeDashArray: 0, padding: { left: 4, right: 8 } },
        states: { hover: { filter: { type: 'darken', value: 0.92 } }, active: { filter: { type: 'none' } } },
        legend: { show: false },
        dataLabels: { enabled: false },
    };
}

/** Caixa do tooltip com o valor completo (texto vindo do servidor). */
export function tooltipBox(title, rows) {
    const escape = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
    const lines = rows.map(([label, value, color]) => `<div class="dre-tip__row">${color ? `<span class="dre-tip__dot" style="background:${color}"></span>` : ''}<span>${escape(label)}</span><strong>${escape(value)}</strong></div>`).join('');

    return `<div class="dre-tip"><div class="dre-tip__title">${escape(title)}</div>${lines}</div>`;
}

function toChannels(hex) {
    const h = String(hex).replace('#', '');

    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
}

function toHex(channels) {
    return `#${channels.map((c) => Math.round(c).toString(16).padStart(2, '0')).join('')}`;
}
