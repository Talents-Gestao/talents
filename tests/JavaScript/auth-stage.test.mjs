import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import {
    LANDING_PHRASES,
    authBrand,
    greetingFor,
    nodeCount,
    pathVertices,
    privacyState,
    samplePoints,
} from '../../resources/js/utils/authStage.js';

test('saudação conforme o horário', () => {
    assert.equal(greetingFor(5), 'Bom dia');
    assert.equal(greetingFor(11), 'Bom dia');
    assert.equal(greetingFor(12), 'Boa tarde');
    assert.equal(greetingFor(18), 'Boa noite');
    assert.equal(greetingFor(4), 'Boa noite');
});

test('menos nós em celular e em aparelho fraco, sempre dentro do limite', () => {
    const desktop = nodeCount({ width: 800, height: 900 });
    const phone = nodeCount({ width: 390, height: 300, coarse: true });
    assert.ok(desktop <= 90 && phone <= 34 && phone < desktop);
    assert.ok(nodeCount({ width: 800, height: 900, cores: 4 }) < desktop);
    assert.equal(nodeCount({ width: 10, height: 10 }), 12);
});

test('vértices do path: fim de cada comando', () => {
    assert.deepEqual(pathVertices('M 1 2 C 3 4, 5 6, 7.5 8 L 9 10 Z'), [[1, 2], [7.5, 8], [9, 10]]);
});

test('a borboleta da marca tem vértices dentro do viewBox', () => {
    const svg = readFileSync(new URL('../../public/brands/talents/borboleta.svg', import.meta.url), 'utf8');
    const points = pathVertices(svg.match(/ d="([^"]+)"/)[1]);
    assert.ok(points.length > 500);
    assert.ok(points.every(([x, y]) => x >= 0 && x <= 1056 && y >= 0 && y <= 1584));
    assert.equal(samplePoints(points, 420).length, 420);
});

test('asas: fecham no campo de senha e abrem uma ao mostrar', () => {
    assert.equal(privacyState({ focused: false, revealed: true }), 'open');
    assert.equal(privacyState({ focused: true, revealed: false }), 'closed');
    assert.equal(privacyState({ focused: true, revealed: true }), 'peek');
});

test('as frases do palco existem na landing', () => {
    const landing = readFileSync(new URL('../../resources/views/landing/home.blade.php', import.meta.url), 'utf8')
        .replace(/<br\s*\/?>/g, ' ')
        .replace(/<[^>]+>/g, '')
        .replace(/\s+/g, ' ');
    const squeeze = (s) => s.replace(/\s+/g, '');
    for (const phrase of LANDING_PHRASES) {
        assert.ok(squeeze(landing).includes(squeeze(phrase)), phrase);
    }
});

test('a Talents usa os tokens do CSS', () => {
    assert.deepEqual(authBrand({ is_default: true }).vars, {});
    assert.equal(authBrand(undefined).isTalents, true);
});

test('outro inquilino usa as próprias cores e o próprio logo', () => {
    const brand = authBrand({
        is_default: false,
        name: 'PASSEG',
        primary_color: '#1B2A4A',
        secondary_color: '#93C983',
        logo_url: '/brands/passeg/logo.png',
    });
    assert.equal(brand.isTalents, false);
    assert.equal(brand.vars['--c-deep'], '27 42 74');
    assert.equal(brand.vars['--c-accent'], '147 201 131');
    assert.equal(brand.logoUrl, '/brands/passeg/logo.png');
    assert.equal(brand.name, 'PASSEG');
    assert.doesNotMatch(JSON.stringify([brand.vars, brand.logoUrl, brand.name]), /talents/i);
});
