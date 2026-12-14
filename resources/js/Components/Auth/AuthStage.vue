<script setup>
/**
 * Palco decorativo das telas de autenticação: constelação, borboleta que se monta, frases e link para a landing.
 * Sem canvas ou sem o arquivo da borboleta, ficam o fundo e o logo estático.
 */
import { brandColor } from '@/utils/brandPalette';
import { createConstellation } from '@/utils/authConstellation';
import { LANDING_PHRASES, pathVertices, samplePoints } from '@/utils/authStage';
import { WING_NODES, WING_SEGMENTS } from '@/utils/authWingGraph';
import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';

const props = defineProps({
    brand: { type: Object, required: true },
    /** Campo de senha em foco. */
    focused: { type: Boolean, default: false },
    showLink: { type: Boolean, default: true },
});

const BUTTERFLY = '/brands/talents/borboleta.svg';

const stage = ref(null);
const canvas = ref(null);
const butterfly = ref(null);
const plate = ref(null);
const shapes = ref('');
const assembled = ref(false);
const phrase = ref(0);
const constellation = shallowRef(null);
let timer = 0;
let alive = true;

const channels = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

const assemble = async (still, coarse) => {
    const response = await fetch(BUTTERFLY, { credentials: 'same-origin' });
    if (!response.ok) {
        throw new Error(`borboleta: ${response.status}`);
    }
    const svg = new DOMParser().parseFromString(await response.text(), 'image/svg+xml');
    const paths = [...svg.querySelectorAll('path')];
    if (!alive || !paths.length) {
        return;
    }
    shapes.value = paths.map((path) => path.outerHTML).join('');

    const outline = paths.map((path) => new Path2D(path.getAttribute('d')));
    const done = () => {
        assembled.value = true;
        constellation.value?.setSubject({
            element: butterfly.value,
            shape(ctx, width, height) {
                ctx.scale(width / 1056, height / 1584);
                outline.forEach((path) => ctx.fill(path, 'evenodd'));
            },
            wings: { nodes: WING_NODES, segments: WING_SEGMENTS, viewBox: [1056, 1584], stroke: 19 },
        });
    };
    const box = butterfly.value.getBoundingClientRect();
    const origin = canvas.value.getBoundingClientRect();
    const targets = samplePoints(pathVertices(paths[0].getAttribute('d')), coarse ? 180 : 420).map(([x, y]) => [
        box.left - origin.left + (x / 1056) * box.width,
        box.top - origin.top + (y / 1584) * box.height,
    ]);

    if (still || !constellation.value) {
        done();
    } else {
        constellation.value.assemble(targets, done);
    }
};

onMounted(() => {
    const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const coarse = matchMedia('(pointer: coarse)').matches;

    try {
        const accent = props.brand.accent ?? channels(brandColor('bea1f7'));
        constellation.value = createConstellation(canvas.value, {
            host: stage.value,
            colors: { line: accent, node: accent, halo: accent },
            still,
            coarse,
        });
    } catch (error) {
        console.warn('Palco sem constelação:', error);
    }

    constellation.value?.setFocus(props.focused);

    // Borboleta e frases são só da Talents; nos demais inquilinos ficam a constelação e o logo deles, sem luzes.
    if (!props.brand.isTalents) {
        nextTick(() =>
            constellation.value?.setSubject({
                element: plate.value,
                shape(ctx, width, height) {
                    ctx.beginPath();
                    ctx.roundRect?.(0, 0, width, height, 20);
                    ctx.fill();
                },
            }),
        );

        return;
    }

    assemble(still, coarse).catch((error) => console.warn('Palco sem borboleta:', error));

    if (!still) {
        timer = window.setInterval(() => {
            if (!document.hidden) {
                phrase.value = (phrase.value + 1) % LANDING_PHRASES.length;
            }
        }, 5000);
    }
});

watch(
    () => props.focused,
    (on) => constellation.value?.setFocus(on),
);

onBeforeUnmount(() => {
    alive = false;
    window.clearInterval(timer);
    constellation.value?.destroy();
});

defineExpose({
    alert: () => constellation.value?.alert(),
    pulse: () => constellation.value?.pulse(),
    type: (backwards) => constellation.value?.type(backwards),
});
</script>

<template>
    <aside ref="stage" class="auth-stage">
        <canvas ref="canvas" class="auth-stage__canvas" aria-hidden="true" />

        <img
            v-if="brand.isTalents"
            class="auth-stage__logo"
            src="/mail/talents-branco.png"
            alt="Talents Gestão de Pessoas"
            width="168"
            height="66"
        />

        <div v-if="!brand.isTalents" class="auth-stage__center">
            <div ref="plate" class="auth-plate">
                <img v-if="brand.logoUrl" :src="brand.logoUrl" :alt="brand.name" />
                <span v-else>{{ brand.name }}</span>
            </div>
        </div>

        <div v-else class="auth-stage__center" aria-hidden="true">
            <div ref="butterfly" class="auth-butterfly" :class="{ 'is-ready': assembled }">
                <!-- O path original da marca, sem transformação. -->
                <svg class="auth-butterfly__svg" viewBox="0 0 1056 1584" focusable="false" v-html="shapes" />
            </div>
        </div>

        <div v-if="brand.isTalents" class="auth-stage__foot">
            <div class="auth-stage__phrases">
                <Transition name="auth-phrase" mode="out-in">
                    <p :key="phrase">{{ LANDING_PHRASES[phrase] }}</p>
                </Transition>
            </div>
            <a v-if="showLink" href="/" class="auth-stage__link">Conhecer a Talents <span aria-hidden="true">→</span></a>
        </div>
    </aside>
</template>
