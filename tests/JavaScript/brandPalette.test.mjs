import test from 'node:test';
import assert from 'node:assert/strict';
import { brandColor, brandVar } from '../../resources/js/utils/brandPalette.js';

const root = (vars) => ({ vars });
globalThis.getComputedStyle = (el) => ({ getPropertyValue: (name) => el.vars[name] ?? '' });

test('brandColor lê o token do inquilino e devolve #rrggbb', () => {
    assert.equal(brandColor('632a7e', root({ '--brand-632a7e': ' 27 42 74' })), '#1b2a4a');
    assert.equal(brandColor('#632A7E', root({ '--brand-632a7e': '27 42 74' })), '#1b2a4a');
});

test('sem token (SSR ou fora do navegador) usa o tom da Talents', () => {
    assert.equal(brandColor('632a7e', root({})), '#632a7e');
    assert.equal(brandColor('632a7e', undefined), '#632a7e');
});

test('brandVar monta a referência CSS com e sem opacidade', () => {
    assert.equal(brandVar('632a7e'), 'rgb(var(--brand-632a7e))');
    assert.equal(brandVar('#4A2070', 0.5), 'rgb(var(--brand-4a2070) / 0.5)');
});
