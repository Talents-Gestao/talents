import assert from 'node:assert/strict';
import { test } from 'node:test';
import { placeTooltip } from '../../resources/js/utils/tooltipPosition.js';

const rect = (left, top, width = 16, height = 16) => ({ left, top, width, height, right: left + width, bottom: top + height });
const tip = { width: 200, height: 40 };
const viewport = { width: 1440, height: 900 };

test('acima e centrado no ícone por padrão, com a seta no centro', () => {
    const at = placeTooltip(rect(500, 400), tip, viewport);
    assert.equal(at.placement, 'top');
    assert.equal(at.top, 400 - 8 - 40);
    assert.equal(at.left, 508 - 100);
    assert.equal(at.arrow, 100);
});

test('inverte para baixo quando não cabe em cima', () => {
    const at = placeTooltip(rect(500, 20), tip, viewport);
    assert.equal(at.placement, 'bottom');
    assert.equal(at.top, 36 + 8);
});

test('não sai da janela pelas laterais em 390px e a seta segue o ícone', () => {
    const narrow = { width: 390, height: 844 };
    const right = placeTooltip(rect(340, 400), tip, narrow);
    assert.equal(right.left, 390 - 8 - 200);
    assert.equal(right.arrow, 348 - right.left);
    const left = placeTooltip(rect(2, 400), tip, narrow);
    assert.equal(left.left, 8);
    assert.equal(left.arrow, 12, 'seta nunca fora do balão');
});

test('perto do rodapé fica em cima; sem espaço em cima nem embaixo, vai para o lado', () => {
    assert.equal(placeTooltip(rect(500, 880), tip, viewport).placement, 'top');
    const short = { width: 1440, height: 60 };
    assert.equal(placeTooltip(rect(500, 22), tip, short).placement, 'right');
});
