<script setup>
import { computed } from 'vue';

/**
 * Minitendência de um indicador (últimos meses), desenhada em SVG: a linha some nos meses sem dados (sem zero falso)
 * e o último ponto fica marcado. Os valores vêm prontos do servidor; o texto equivalente vai para o leitor de tela.
 */
const props = defineProps({
    /** [{ label, value: number|null, text }] */
    points: { type: Array, required: true },
    color: { type: String, required: true },
    label: { type: String, required: true },
});

const W = 112;
const H = 32;
const PAD = 4;

const geometry = computed(() => {
    const values = props.points.map((p) => p.value).filter((v) => v !== null);
    if (!values.length) return { segments: [], last: null };
    const min = Math.min(...values);
    const max = Math.max(...values);
    const span = max - min || 1;
    const step = (W - PAD * 2) / Math.max(props.points.length - 1, 1);
    const xy = props.points.map((p, i) => (p.value === null ? null : [PAD + i * step, H - PAD - ((p.value - min) / span) * (H - PAD * 2)]));

    const segments = [];
    let current = [];
    for (const point of xy) {
        if (point) current.push(point);
        else if (current.length) { segments.push(current); current = []; }
    }
    if (current.length) segments.push(current);

    return { segments, last: xy[xy.length - 1] };
});
const text = computed(() => `${props.label}, últimos meses: ${props.points.map((p) => `${p.label} ${p.text}`).join('; ')}`);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${H}`" :width="W" :height="H" role="img" :aria-label="text" class="shrink-0 overflow-visible">
        <title>{{ text }}</title>
        <template v-for="(segment, i) in geometry.segments" :key="i">
            <polyline v-if="segment.length > 1" :points="segment.map((p) => p.join(',')).join(' ')" fill="none" :stroke="color" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            <circle v-else :cx="segment[0][0]" :cy="segment[0][1]" r="1.5" :fill="color" />
        </template>
        <circle v-if="geometry.last" :cx="geometry.last[0]" :cy="geometry.last[1]" r="3.5" :fill="color" stroke="rgb(var(--ui-card))" stroke-width="2" />
    </svg>
</template>
