import assert from 'node:assert/strict';
import { test } from 'node:test';
import { drePalette, formatShortMoney, mix, stepColor, waterfallSeries } from '../../resources/js/utils/dreCharts.js';

const tokens = { deep: '#3b1a5c', primary: '#542168', accent: '#823493', danger: '#a8233b', muted: '#5f5866', 'line-strong': '#cdc7d4', line: '#e7e3ea', ink: '#2b2b2b', card: '#ffffff' };
const palette = drePalette((name) => tokens[name]);

test('rótulo curto em reais, como no servidor', () => {
    assert.equal(formatShortMoney(12345.67), 'R$ 12,3 mil');
    assert.equal(formatShortMoney(60000), 'R$ 60 mil');
    assert.equal(formatShortMoney(-17800), '-R$ 17,8 mil');
    assert.equal(formatShortMoney(850), 'R$ 850');
    assert.equal(formatShortMoney(1234567.89), 'R$ 1,2 mi');
    assert.equal(formatShortMoney(0), 'R$ 0');
});

test('mistura de cores e paleta derivada dos tokens', () => {
    assert.equal(mix('#000000', '#ffffff', 0.5), '#808080');
    assert.equal(palette.segments.net_profit, tokens.accent);
    assert.equal(palette.total, tokens.deep);
    assert.equal(palette.loss, tokens.danger);
    const segments = Object.values(palette.segments);
    assert.equal(new Set(segments).size, segments.length, 'cada fatia com a sua cor');
});

test('cascata: deduções na cor da categoria, resultado positivo na marca e negativo em vermelho', () => {
    const steps = [
        { key: 'revenue', label: 'Receitas', kind: 'total', from: 0, to: 100, negative: false },
        { key: 'taxes', label: 'Impostos', kind: 'deduction', from: 90, to: 100, negative: false },
        { key: 'costs', label: 'Custos', kind: 'deduction', from: 30, to: 90, negative: false },
        { key: 'profit_2', label: 'Lucro 2', kind: 'subtotal', from: 0, to: -5, negative: true },
        { key: 'net_profit', label: 'Lucro líquido', kind: 'result', from: 0, to: -20, negative: true },
    ];
    assert.equal(stepColor(steps[0], palette), palette.total);
    assert.equal(stepColor(steps[1], palette), palette.segments.deductions);
    assert.equal(stepColor(steps[2], palette), palette.segments.costs);
    assert.equal(stepColor(steps[3], palette), palette.loss);
    assert.equal(stepColor({ ...steps[4], to: 20, negative: false }, palette), palette.profit);
    assert.equal(stepColor(steps[4], palette), palette.loss);

    const [series] = waterfallSeries(steps, palette);
    assert.deepEqual(series.data.map((d) => d.x), steps.map((s) => s.label));
    assert.deepEqual(series.data[1].y, [90, 100]);
    assert.deepEqual(series.data[4].y, [-20, 0], 'faixa sempre do menor para o maior');
});

test('cascata com prejuízo: o desenho começa no ponto mais baixo e o zero se desloca junto', async () => {
    const { waterfallShift } = await import('../../resources/js/utils/dreCharts.js');
    const steps = [
        { key: 'revenue', label: 'Receitas', kind: 'total', from: 0, to: 100, negative: false },
        { key: 'net_profit', label: 'Lucro líquido', kind: 'result', from: 0, to: -40, negative: true },
    ];
    assert.equal(waterfallShift(steps), 54);
    assert.equal(waterfallShift([steps[0]]), 0, 'sem valor negativo, sem deslocamento');
    const [series] = waterfallSeries(steps, palette, waterfallShift(steps));
    assert.deepEqual(series.data.map((d) => d.y), [[54, 154], [14, 54]]);
});
