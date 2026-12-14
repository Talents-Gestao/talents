import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import {
    FOCUS_MS,
    LIGHT_MS,
    MAX_LIGHTS,
    breathingRoom,
    createLights,
    createTween,
    pointAlong,
} from '../../resources/js/utils/authFocus.js';
import { pathVertices } from '../../resources/js/utils/authStage.js';
import { WING_NODES, WING_SEGMENTS } from '../../resources/js/utils/authWingGraph.js';

test('a transição leva 500 ms e retoma do valor atual', () => {
    const focus = createTween();
    focus.set(1, 1000);
    assert.equal(focus.at(1000), 0);
    assert.equal(focus.at(1000 + FOCUS_MS), 1);
    const half = focus.at(1250);
    focus.set(0, 1250);
    assert.equal(focus.at(1250), half, 'sem salto');
    assert.equal(focus.at(1250 + FOCUS_MS), 0);
});

test('foco repetido não reinicia a transição', () => {
    const focus = createTween();
    focus.set(1, 0);
    focus.set(1, 400);
    assert.equal(focus.at(FOCUS_MS), 1);
});

test('respiro: nada junto da marca, tudo longe dela', () => {
    const area = { x: 100, y: 100, rx: 50, ry: 80 };
    assert.equal(breathingRoom(100, 100, area), 0);
    assert.equal(breathingRoom(400, 100, area), 1);
});

test('no máximo três luzes, cada uma por 350 ms', () => {
    const lights = createLights(WING_SEGMENTS.length);
    for (let i = 0; i < 10; i++) {
        lights.press(i * 10);
    }
    assert.equal(lights.active(100).length, MAX_LIGHTS);
    assert.equal(lights.active(100 + LIGHT_MS).length, 0);
});

test('cada tecla usa outro trecho e apagar refaz ao contrário', () => {
    const lights = createLights(WING_SEGMENTS.length);
    const used = [];
    for (let i = 0; i < 6; i++) {
        lights.press(i * 1000);
        used.push(lights.active(i * 1000)[0].segment);
    }
    assert.equal(new Set(used).size, used.length);
    lights.press(7000, true);
    const [back] = lights.active(7000);
    assert.equal(back.segment, used.at(-1));
    assert.equal(back.backwards, true);
    lights.press(8000, true);
    assert.equal(lights.active(8000)[0].segment, used.at(-2));
});

test('a luz anda pelo comprimento do trecho, com dobra', () => {
    const path = [[0, 0], [10, 0], [10, 30]];
    assert.deepEqual(pointAlong(path, 0), [0, 0]);
    assert.deepEqual(pointAlong(path, 0.5), [10, 10]);
    assert.deepEqual(pointAlong(path, 1), [10, 30]);
});

test('os trilhos saem do path da marca', () => {
    const svg = readFileSync(new URL('../../public/brands/talents/borboleta.svg', import.meta.url), 'utf8');
    const vertices = [...svg.matchAll(/ d="([^"]+)"/g)].flatMap((m) => pathVertices(m[1]));
    for (const [x, y] of WING_NODES) {
        const nearest = Math.min(...vertices.map(([vx, vy]) => Math.hypot(vx - x, vy - y)));
        assert.ok(nearest <= 60, `${x},${y}: ${nearest.toFixed(0)}`);
    }
});
