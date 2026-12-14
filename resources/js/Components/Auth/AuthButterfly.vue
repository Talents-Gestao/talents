<script setup>
/**
 * Borboleta do palco (só Talents). Corpo: o path da marca, parado. Asas: nós e linhas reposicionados a cada
 * quadro (ver utils/authButterfly.js). Com movimento reduzido não há rotação, só as asas mais apagadas.
 */
import { BODY_CLIP, LINE_WIDTH, POSES, WINGS, createFlap, project } from '@/utils/authButterfly';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    /** Conteúdo de public/brands/talents/borboleta.svg (os dois paths). */
    shapes: { type: String, required: true },
    privacy: { type: String, default: 'open' },
});

const root = ref(null);
const flap = createFlap(performance.now());
let parts = null;
let still = false;
let visible = true;
let frame = 0;
let observer = null;

const collect = () =>
    Object.entries(WINGS).map(([name, wing]) => {
        const group = root.value.querySelector(`[data-wing="${name}"]`);

        return {
            name,
            wing,
            group,
            edges: wing.edges.map((edge, i) => [[...edge], group.querySelectorAll('polyline')[i]]),
            nodes: [...group.querySelectorAll('g[data-node]')].map((el) => [el.dataset.node, el]),
        };
    });

const paint = (angles) => {
    for (const { name, wing, group, edges, nodes } of parts) {
        const angle = angles[name];
        const at = Object.fromEntries(
            Object.entries(wing.nodes).map(([key, node]) => [key, project(node, angle).map((v) => v.toFixed(1))]),
        );
        for (const [keys, line] of edges) {
            line.setAttribute('points', keys.map((key) => at[key].join(',')).join(' '));
        }
        for (const [key, el] of nodes) {
            el.setAttribute('transform', `translate(${at[key].join(' ')})`);
        }
        // Quanto mais de perfil, menos luz.
        group.setAttribute('opacity', (1 - 0.3 * (angle / POSES.closed.upper)).toFixed(3));
    }
};

const loop = (now) => {
    frame = 0;
    if (!visible) {
        return;
    }
    paint(flap.at(now));
    frame = requestAnimationFrame(loop);
};

const wake = () => {
    if (!frame && visible && !still) {
        frame = requestAnimationFrame(loop);
    }
};

const dim = (state) => {
    const opacity = { open: [1, 1], closed: [0.4, 0.4], peek: [0.64, 0.4] }[state];
    parts.forEach(({ group }, i) => group.setAttribute('opacity', opacity[i]));
};

watch(
    () => props.privacy,
    (state) => (still ? dim(state) : flap.set(state, performance.now())),
);

onMounted(() => {
    still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    parts = collect();
    paint(POSES.open);
    if (still) {
        dim(props.privacy);

        return;
    }
    flap.set(props.privacy, performance.now());
    observer = new IntersectionObserver((entries) => {
        visible = entries[entries.length - 1].isIntersecting;
        wake();
    });
    observer.observe(root.value);
    wake();
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
});
</script>

<template>
    <svg ref="root" class="auth-butterfly__svg" viewBox="0 0 1056 1584" focusable="false" aria-hidden="true">
        <defs>
            <clipPath id="auth-butterfly-body">
                <polygon :points="BODY_CLIP" />
            </clipPath>
        </defs>

        <g v-for="(wing, name) in WINGS" :key="name" :data-wing="name">
            <polyline
                v-for="edge in wing.edges"
                :key="edge"
                class="auth-butterfly__line"
                :stroke-width="LINE_WIDTH"
            />
            <template v-for="([, , radius, core, gap], key) in wing.nodes" :key="key">
                <g v-if="radius" :data-node="key">
                    <template v-if="gap">
                        <circle
                            class="auth-butterfly__ring"
                            :r="(radius + gap) / 2"
                            :stroke-width="radius - gap"
                        />
                    </template>
                    <circle v-else class="auth-butterfly__dot" :r="radius" />
                    <circle v-if="core" class="auth-butterfly__core" :r="core" />
                    <circle v-if="key === 'B'" class="auth-butterfly__dash" r="37" />
                </g>
            </template>
        </g>

        <g clip-path="url(#auth-butterfly-body)" data-body v-html="shapes" />
    </svg>
</template>
