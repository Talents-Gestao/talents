import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { BODY_CLIP, DURATION, HINGE, LAG, POSES, WINGS, createFlap, ease, project } from '../../resources/js/utils/authButterfly.js';
import { pathVertices } from '../../resources/js/utils/authStage.js';

const nodes = Object.values(WINGS).flatMap((wing) => Object.values(wing.nodes));

test('os nós das asas saem do próprio path da marca', () => {
    const svg = readFileSync(new URL('../../public/brands/talents/borboleta.svg', import.meta.url), 'utf8');
    const vertices = [...svg.matchAll(/ d="([^"]+)"/g)].flatMap((m) => pathVertices(m[1]));
    // O ponto de encontro das linhas é um borrão largo no desenho, sem vértice no centro.
    for (const [x, y, radius] of nodes.filter(([x]) => x !== HINGE.x)) {
        const nearest = Math.min(...vertices.map(([vx, vy]) => Math.hypot(vx - x, vy - y)));
        assert.ok(nearest <= Math.max(radius, 12) + 6, `nó ${x},${y}: vértice mais próximo a ${nearest.toFixed(0)}`);
    }
});

test('toda linha liga nós que existem', () => {
    for (const wing of Object.values(WINGS)) {
        for (const edge of wing.edges) {
            assert.ok([...edge].every((key) => wing.nodes[key]), edge);
        }
    }
});

test('o recorte do corpo não leva nó de asa', () => {
    const polygon = BODY_CLIP.split(' ').map((p) => p.split(',').map(Number));
    const inside = ([x, y]) =>
        polygon.reduce((odd, [ax, ay], i) => {
            const [bx, by] = polygon[(i + 1) % polygon.length];

            return (ay > y) !== (by > y) && x < ((bx - ax) * (y - ay)) / (by - ay) + ax ? !odd : odd;
        }, false);
    assert.equal(nodes.filter(inside).length, 0);
});

test('a dobradiça não anda e as asas giram até quase de perfil', () => {
    assert.deepEqual(project([HINGE.x, HINGE.y], 78), [HINGE.x, HINGE.y]);
    assert.deepEqual(project([100, 100], 0), [100, 100]);
    assert.equal(project([HINGE.x, 100], 78)[0], HINGE.x);
    const [x] = project([75, 1152], 78);
    assert.ok(HINGE.x - x < (HINGE.x - 75) * 0.3 && x < HINGE.x);
});

test('easing começa em 0, termina em 1 e não recua', () => {
    const samples = Array.from({ length: 21 }, (_, i) => ease(i / 20));
    assert.equal(samples[0], 0);
    assert.equal(samples[20], 1);
    assert.ok(samples.every((v, i) => !i || v >= samples[i - 1]));
});

test('fecha em 450 ms, com a asa inferior um pouco depois', () => {
    const flap = createFlap(1000);
    assert.deepEqual(flap.at(1000), POSES.open, 'começa sem salto');
    flap.set('closed', 1000);
    const early = flap.at(1000 + LAG);
    assert.ok(early.upper > 0 && early.lower === 0);
    assert.deepEqual(flap.at(1000 + DURATION + LAG), POSES.closed);
    assert.deepEqual(flap.at(60000), POSES.closed, 'fechada não respira');
});

test('trocar no meio do caminho parte do ângulo atual, sem salto', () => {
    const flap = createFlap();
    flap.set('closed', 1000);
    for (const [state, now] of [['open', 1200], ['closed', 1250], ['peek', 1400], ['open', 1900]]) {
        const before = flap.at(now);
        flap.set(state, now);
        const after = flap.at(now);
        assert.ok(Math.abs(after.upper - before.upper) < 1e-9 && Math.abs(after.lower - before.lower) < 1e-9, state);
    }
});

test('repetir o mesmo estado não reinicia a animação', () => {
    const flap = createFlap();
    flap.set('closed', 1000);
    flap.set('closed', 1200);
    assert.deepEqual(flap.at(1000 + DURATION + LAG), POSES.closed);
});

test('espiando abre só a asa superior; reaberta, a respiração recomeça do zero', () => {
    assert.ok(POSES.peek.upper < POSES.closed.upper);
    assert.equal(POSES.peek.lower, POSES.closed.lower);
    const flap = createFlap();
    flap.set('closed', 1000);
    flap.set('open', 3000);
    assert.deepEqual(flap.at(3000 + DURATION + LAG), { upper: 0, lower: 0 });
    assert.ok(flap.at(3000 + DURATION + LAG + 2500).upper > 10);
});
