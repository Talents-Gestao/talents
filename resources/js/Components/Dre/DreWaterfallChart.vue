<script setup>
import ApexChart from '@/Components/Charts/ApexChart.vue';
import DreChartCard from '@/Components/Dre/DreChartCard.vue';
import { baseOptions, drePalette, formatShortMoney, stepColor, tooltipBox, waterfallSeries, waterfallShift } from '@/utils/dreCharts';
import { computed, ref, watch } from 'vue';

/**
 * Cascata do período, de cima para baixo na ordem do demonstrativo: receitas, cada dedução flutuando a partir do
 * nível anterior e os resultados como barras cheias. Deitada para os rótulos caberem também no celular.
 */
const props = defineProps({
    data: { type: Object, required: true },
    canLaunch: { type: Boolean, default: false },
});
defineEmits(['launch']);

const palette = drePalette();
const ready = ref(false);
watch(() => props.data.has_data, () => { ready.value = false; });

const steps = computed(() => props.data.steps);
const height = computed(() => steps.value.length * 32 + 36);

const shift = computed(() => waterfallShift(steps.value));
const options = computed(() => {
    const max = Math.max(0, ...steps.value.flatMap((s) => [s.from, s.to]));
    const base = baseOptions(palette);

    return {
        ...base,
        chart: { ...base.chart, type: 'rangeBar' },
        plotOptions: {
            bar: {
                horizontal: true,
                barHeight: '68%',
                borderRadius: 4,
                dataLabels: { position: 'top', hideOverflowingLabels: false },
            },
        },
        dataLabels: {
            enabled: true,
            textAnchor: 'start',
            offsetX: 6,
            formatter: (_, { dataPointIndex }) => steps.value[dataPointIndex]?.short ?? '',
            style: { fontSize: '11px', fontWeight: 700, colors: [palette.ink] },
            background: { enabled: false },
            dropShadow: { enabled: false },
        },
        xaxis: {
            min: 0,
            max: max * 1.3 + shift.value || 1,
            tickAmount: 4,
            labels: { formatter: (v) => formatShortMoney(Number(v) - shift.value), style: { fontSize: '11px' } },
            axisBorder: { show: false },
            axisTicks: { show: false },
        },
        yaxis: { labels: { style: { fontSize: '12px', colors: [palette.ink] }, maxWidth: 120 } },
        grid: { ...base.grid, xaxis: { lines: { show: true } }, yaxis: { lines: { show: false } } },
        annotations: { xaxis: [{ x: shift.value, borderColor: palette.muted, strokeDashArray: 0 }] },
        tooltip: {
            custom: ({ dataPointIndex }) => {
                const step = steps.value[dataPointIndex];
                const label = step.kind === 'deduction' ? 'Saiu' : step.kind === 'total' ? 'Entrou' : 'Resultado';
                return tooltipBox(step.label, [[label, step.text, stepColor(step, palette)]]);
            },
        },
    };
});
const series = computed(() => waterfallSeries(steps.value, palette, shift.value));
const summary = computed(() => `Cascata de ${props.data.period}: ${steps.value.map((s) => `${s.label} ${s.text}`).join('; ')}.`);
</script>

<template>
    <DreChartCard
        :title="data.has_data ? data.headline : 'Do faturamento ao lucro'"
        :subtitle="`Cascata do DRE · ${data.period}`"
        :summary="summary"
        :has-data="data.has_data"
        :ready="ready"
        :height="height"
        :can-launch="canLaunch"
        @launch="$emit('launch')"
    >
        <!-- Celular: o gráfico rola dentro do quadro, sem apertar os rótulos. -->
        <div class="-mx-1 overflow-x-auto px-1" tabindex="0" aria-label="Gráfico (role para os lados no celular)">
            <div class="min-w-[560px]">
                    <ApexChart type="rangeBar" :height="height" :options="options" :series="series" @mounted="ready = true" />
            </div>
        </div>
        <template #data>
            <table class="dre-data-table">
                <thead><tr><th scope="col" class="text-left">Linha</th><th scope="col" class="text-right">Valor</th></tr></thead>
                <tbody>
                    <tr v-for="step in steps" :key="step.key" :class="{ 'font-semibold': step.kind !== 'deduction' }">
                        <th scope="row" class="text-left font-[inherit]">{{ step.label }}</th>
                        <td :class="{ 'dre-negative': step.negative }">{{ step.text }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
    </DreChartCard>
</template>
