<script setup>
import ApexChart from '@/Components/Charts/ApexChart.vue';
import DreChartCard from '@/Components/Dre/DreChartCard.vue';
import { baseOptions, drePalette, tooltipBox } from '@/utils/dreCharts';
import { ExclamationTriangleIcon } from '@heroicons/vue/20/solid';
import { computed, ref, watch } from 'vue';

/**
 * Cada R$ 100 de receita bruta: uma barra 100% com impostos e devoluções, custos, despesas, investimentos, diretoria
 * e o lucro. Com prejuízo o lucro some, a barra passa a ser o total dos gastos e uma marca mostra onde a receita acaba.
 */
const props = defineProps({
    data: { type: Object, required: true },
    canLaunch: { type: Boolean, default: false },
});
defineEmits(['launch']);

const palette = drePalette();
const ready = ref(false);
watch(() => props.data.has_data, () => { ready.value = false; });

const segments = computed(() => props.data.segments);
const colorOf = (segment) => palette.segments[segment.key];
/** Texto claro sobre as fatias escuras. */
const DARK = ['deductions', 'investments', 'net_profit'];

const options = computed(() => {
    const base = baseOptions(palette);

    return {
        ...base,
        chart: { ...base.chart, type: 'bar', stacked: true, stackType: '100%', sparkline: { enabled: true } },
        plotOptions: { bar: { horizontal: true, barHeight: '100%', borderRadius: 0 } },
        colors: segments.value.map(colorOf),
        stroke: { width: 2, colors: [palette.card] },
        dataLabels: {
            enabled: true,
            // Rótulo só nas fatias largas o bastante; as demais têm o valor na legenda e no tooltip.
            formatter: (_, { seriesIndex }) => (((segments.value[seriesIndex]?.per100 ?? 0) * 100) / props.data.scale >= 9 ? segments.value[seriesIndex].per100_text : ''),
            style: { fontSize: '11px', fontWeight: 700, colors: segments.value.map((s) => (DARK.includes(s.key) ? palette.card : palette.ink)) },
            dropShadow: { enabled: false },
        },
        xaxis: { categories: ['Receita'] },
        annotations: props.data.loss
            ? { xaxis: [{ x: props.data.revenue_mark, borderColor: palette.ink, strokeDashArray: 4 }] }
            : {},
        tooltip: {
            custom: ({ seriesIndex }) => {
                const s = segments.value[seriesIndex];
                return tooltipBox(s.label, [['Valor', s.text, colorOf(s)], ['De cada R$ 100', s.per100_text], ['Da receita', s.share]]);
            },
        },
    };
});
const series = computed(() => segments.value.map((s) => ({ name: s.label, data: [s.value] })));
const profit = computed(() => segments.value.find((s) => s.key === 'net_profit'));
const summary = computed(() => `De cada R$ 100 de receita em ${props.data.period}: ${segments.value.map((s) => `${s.label} ${s.per100_text}`).join('; ')}.${props.data.loss ? ` ${props.data.loss_text}.` : ''}`);
</script>

<template>
    <DreChartCard
        title="Para onde vai cada R$ 100 de receita"
        :subtitle="data.has_data ? `${data.period} · receita bruta de ${data.gross}` : data.period"
        :summary="summary"
        :has-data="data.has_data"
        :ready="ready"
        :height="64"
        :can-launch="canLaunch"
        @launch="$emit('launch')"
    >
        <div class="pt-4">
            <ApexChart type="bar" height="56" :options="options" :series="series" @mounted="ready = true" />
        </div>
        <template #after>
            <p v-if="profit" class="mt-4 flex items-baseline gap-2">
                <strong class="text-3xl font-extrabold tracking-tight text-[rgb(var(--ui-accent))]">{{ profit.per100_text }}</strong>
                <span class="text-sm text-[rgb(var(--ui-muted))]">de cada R$ 100 ficaram como lucro líquido</span>
            </p>
            <ul class="dre-legend mt-4">
                <li v-for="s in segments" :key="s.key" class="dre-legend__item">
                    <span class="dre-legend__swatch" :style="{ background: colorOf(s) }" aria-hidden="true" />
                    <span class="min-w-0 flex-1 truncate text-[rgb(var(--ui-muted))]" :title="s.label">{{ s.label }}</span>
                    <strong class="whitespace-nowrap">{{ s.per100_text }}</strong>
                </li>
            </ul>
            <p v-if="data.loss" class="dre-alert mt-4" role="status">
                <ExclamationTriangleIcon class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                {{ data.loss_text }}
            </p>
        </template>
        <template #data>
            <table class="dre-data-table">
                <thead><tr><th scope="col" class="text-left">Destino</th><th scope="col" class="text-right">Valor</th><th scope="col" class="text-right">De R$ 100</th></tr></thead>
                <tbody>
                    <tr v-for="s in segments" :key="s.key">
                        <th scope="row" class="text-left font-[inherit]">{{ s.label }}</th>
                        <td>{{ s.text }}</td>
                        <td>{{ s.per100_text }}</td>
                    </tr>
                </tbody>
            </table>
            <p v-if="data.loss" class="dre-alert mt-3">{{ data.loss_text }}</p>
        </template>
    </DreChartCard>
</template>
