<script setup>
import ApexChart from '@/Components/Charts/ApexChart.vue';
import DreChartCard from '@/Components/Dre/DreChartCard.vue';
import { baseOptions, drePalette, formatShortMoney, mix, tooltipBox } from '@/utils/dreCharts';
import { computed, ref } from 'vue';

/**
 * Os 12 meses do ano: receita líquida em barras e lucro líquido em linha, no mesmo eixo em reais. O mês escolhido
 * fica em destaque; mês sem lançamento não tem barra nem ponto (nunca aparece como zero).
 */
const props = defineProps({
    data: { type: Object, required: true },
});

const palette = drePalette();
const ready = ref(false);
const months = computed(() => props.data.months);
const selected = computed(() => props.data.selected);
const faded = mix(palette.total, palette.card, 0.32);
const NAME = { revenue: 'Receita líquida', profit: 'Lucro líquido' };

const options = computed(() => {
    const base = baseOptions(palette);
    const negatives = months.value
        .map((m, i) => (m.net_profit !== null && m.net_profit < 0 ? { seriesIndex: 1, dataPointIndex: i, fillColor: palette.loss, strokeColor: palette.card, size: 5 } : null))
        .filter(Boolean);

    return {
        ...base,
        chart: { ...base.chart, type: 'line', stacked: false },
        colors: [({ dataPointIndex }) => (dataPointIndex === selected.value ? palette.total : faded), palette.profit],
        plotOptions: { bar: { columnWidth: '58%', borderRadius: 4, borderRadiusApplication: 'end' } },
        stroke: { width: [0, 2], curve: 'straight' },
        markers: { size: [0, 4], strokeWidth: 2, strokeColors: palette.card, hover: { sizeOffset: 2 }, discrete: negatives },
        xaxis: {
            categories: months.value.map((m) => m.label),
            labels: { style: { fontSize: '11px', colors: months.value.map((m, i) => (i === selected.value ? palette.ink : palette.muted)) } },
            axisBorder: { show: false },
            axisTicks: { show: false },
            tooltip: { enabled: false },
        },
        yaxis: { tickAmount: 4, labels: { formatter: (v) => formatShortMoney(Number(v)), style: { fontSize: '11px' } } },
        grid: { ...base.grid, xaxis: { lines: { show: false } } },
        annotations: { yaxis: [{ y: 0, borderColor: palette.muted }] },
        tooltip: {
            shared: true,
            intersect: false,
            custom: ({ dataPointIndex }) => {
                const m = months.value[dataPointIndex];
                return m.has_data
                    ? tooltipBox(`${m.name} de ${props.data.year}`, [[NAME.revenue, m.net_revenue_text, palette.total], [NAME.profit, m.net_profit_text, palette.profit]])
                    : tooltipBox(`${m.name} de ${props.data.year}`, [['Sem dados', 'nenhum lançamento']]);
            },
        },
    };
});
const series = computed(() => [
    { name: NAME.revenue, type: 'column', data: months.value.map((m) => m.net_revenue) },
    { name: NAME.profit, type: 'line', data: months.value.map((m) => m.net_profit) },
]);
const withData = computed(() => months.value.filter((m) => m.has_data));
const summary = computed(() => `Evolução em ${props.data.year}: ${withData.value.map((m) => `${m.name}, receita líquida ${m.net_revenue_text} e lucro líquido ${m.net_profit_text}`).join('; ')}. Meses sem lançamento ficam sem dados.`);
</script>

<template>
    <DreChartCard
        :title="`Como o lucro evoluiu em ${data.year}`"
        subtitle="Receita líquida e lucro líquido por mês · meses sem lançamento ficam em branco"
        :summary="summary"
        :has-data="data.has_data"
        :ready="ready"
        :height="280"
    >
        <ul class="mb-1 flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold text-[rgb(var(--ui-muted))]" aria-hidden="true">
            <li class="flex items-center gap-1.5"><span class="dre-legend__swatch" :style="{ background: palette.total }" />{{ NAME.revenue }}</li>
            <li class="flex items-center gap-1.5"><span class="h-0.5 w-4 rounded" :style="{ background: palette.profit }" />{{ NAME.profit }}</li>
        </ul>
        <!-- Celular: o gráfico rola dentro do quadro, sem apertar os rótulos. -->
        <div class="-mx-1 overflow-x-auto px-1" tabindex="0" aria-label="Gráfico (role para os lados no celular)">
            <div class="min-w-[520px]">
                    <ApexChart type="line" height="280" :options="options" :series="series" @mounted="ready = true" />
            </div>
        </div>
        <template #data>
            <table class="dre-data-table">
                <thead><tr><th scope="col" class="text-left">Mês</th><th scope="col" class="text-right">{{ NAME.revenue }}</th><th scope="col" class="text-right">{{ NAME.profit }}</th></tr></thead>
                <tbody>
                    <tr v-for="(m, i) in months" :key="m.label" :class="{ 'font-semibold': i === selected }">
                        <th scope="row" class="text-left font-[inherit]">{{ m.name }}</th>
                        <td>{{ m.net_revenue_text }}</td>
                        <td :class="{ 'dre-negative': m.net_profit !== null && m.net_profit < 0 }">{{ m.net_profit_text }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
    </DreChartCard>
</template>
