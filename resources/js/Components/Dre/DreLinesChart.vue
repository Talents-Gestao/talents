<script setup>
import ApexChart from '@/Components/Charts/ApexChart.vue';
import DreChartCard from '@/Components/Dre/DreChartCard.vue';
import { baseOptions, drePalette, tooltipBox } from '@/utils/dreCharts';
import { computed, ref, watch } from 'vue';

/** Receita bruta por linha de serviço (barras deitadas), da maior para a menor, com o valor e o % do total sob o nome de cada linha. */
const props = defineProps({
    data: { type: Object, required: true },
    canLaunch: { type: Boolean, default: false },
});
defineEmits(['launch']);

const palette = drePalette();
const ready = ref(false);
watch(() => props.data.has_data, () => { ready.value = false; });

const rows = computed(() => props.data.rows);
const height = computed(() => rows.value.length * 64 + 16);

const options = computed(() => {
    const base = baseOptions(palette);

    return {
        ...base,
        chart: { ...base.chart, type: 'bar' },
        colors: [palette.revenue],
        plotOptions: { bar: { horizontal: true, barHeight: '52%', borderRadius: 4, borderRadiusApplication: 'end' } },
        // Nome da linha e, embaixo, valor curto e % do total (rótulo de três linhas do eixo).
        xaxis: { categories: rows.value.map((r) => [r.label, r.short, r.share]), labels: { show: false }, axisBorder: { show: false }, axisTicks: { show: false } },
        yaxis: { labels: { align: 'left', minWidth: 118, maxWidth: 140, style: { fontSize: '12px', fontWeight: 600, colors: [palette.ink] } } },
        grid: { ...base.grid, xaxis: { lines: { show: false } }, yaxis: { lines: { show: false } }, padding: { left: 12, right: 12 } },
        tooltip: {
            custom: ({ dataPointIndex }) => {
                const r = rows.value[dataPointIndex];
                return tooltipBox(r.label, [['Receita', r.text, palette.revenue], ['Do total', r.share]]);
            },
        },
    };
});
const series = computed(() => [{ name: 'Receita', data: rows.value.map((r) => r.value) }]);
const summary = computed(() => `Receita por linha de serviço em ${props.data.period}: ${rows.value.map((r) => `${r.label} ${r.text} (${r.share})`).join('; ')}.`);
const leader = computed(() => rows.value.reduce((a, b) => (b.value > a.value ? b : a), rows.value[0]));
</script>

<template>
    <DreChartCard
        :title="data.has_data ? `${leader.label} trouxe ${leader.share} da receita` : 'De onde veio a receita'"
        :subtitle="data.has_data ? `Receita bruta por linha de serviço · ${data.period} · total ${data.total}` : data.period"
        :summary="summary"
        :has-data="data.has_data"
        :ready="ready"
        :height="height"
        :can-launch="canLaunch"
        @launch="$emit('launch')"
    >
        <ApexChart type="bar" :height="height" :options="options" :series="series" @mounted="ready = true" />
        <template #data>
            <table class="dre-data-table">
                <thead><tr><th scope="col" class="text-left">Linha</th><th scope="col" class="text-right">Receita</th><th scope="col" class="text-right">%</th></tr></thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.key">
                        <th scope="row" class="text-left font-[inherit]">{{ r.label }}</th>
                        <td>{{ r.text }}</td>
                        <td>{{ r.share }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
    </DreChartCard>
</template>
