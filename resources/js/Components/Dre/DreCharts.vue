<script setup>
import ApexChart from '@/Components/Charts/ApexChart.vue';
import { computed } from 'vue';

/**
 * Gráficos do DRE (dados e textos já formatados pelo servidor; aqui só a forma):
 * evolução mensal da receita líquida × lucro líquido, receita por linha de serviço ao longo dos meses,
 * composição de custos e despesas por grupo e margens mês a mês. Cada gráfico tem legenda, valores no tooltip
 * e a tabela com os mesmos valores (acessibilidade e contraste das cores de dados).
 *
 * Cores de dados: paleta categórica validada, em ordem fixa (a cor segue a série, nunca a posição).
 */
const props = defineProps({
    charts: { type: Object, required: true },
});

const SERIES = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'];
const TEXT = '#475569';
const GRID = '#e2e8f0';

const base = (formatted, extra = {}) => ({
    chart: { toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', foreColor: TEXT, animations: { enabled: !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches } },
    grid: { borderColor: GRID, strokeDashArray: 3 },
    legend: { position: 'bottom', horizontalAlign: 'left', fontSize: '13px', markers: { size: 6 } },
    dataLabels: { enabled: false },
    xaxis: { categories: props.charts.months, axisBorder: { color: GRID }, axisTicks: { color: GRID } },
    tooltip: {
        shared: true,
        intersect: false,
        y: { formatter: (value, { seriesIndex, dataPointIndex }) => formatted[seriesIndex]?.[dataPointIndex] ?? '—' },
    },
    ...extra,
});

const reaisAxis = { labels: { formatter: (v) => (Math.abs(v) >= 1000 ? `${Math.round(v / 1000)} mil` : `${Math.round(v)}`) } };

const resultChart = computed(() => {
    const c = props.charts.result;
    return {
        series: c.series.map((s) => ({ name: s.name, data: s.values })),
        options: base(c.series.map((s) => s.formatted), {
            colors: [SERIES[0], SERIES[1]],
            stroke: { width: 2, curve: 'straight' },
            markers: { size: 4, strokeWidth: 2, strokeColors: '#ffffff' },
            yaxis: reaisAxis,
            annotations: { yaxis: [{ y: 0, borderColor: '#94a3b8' }] },
        }),
    };
});

const linesChart = computed(() => {
    const c = props.charts.revenue_by_line;
    return {
        series: c.series.map((s) => ({ name: s.name, data: s.values })),
        options: base(c.series.map((s) => s.formatted), {
            chart: { type: 'bar', stacked: true, toolbar: { show: false }, fontFamily: 'inherit', foreColor: TEXT },
            colors: c.series.map((s, i) => SERIES[i % SERIES.length]),
            plotOptions: { bar: { columnWidth: '55%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
            stroke: { width: 2, colors: ['#ffffff'] },
            yaxis: reaisAxis,
        }),
    };
});

const compositionChart = computed(() => {
    const c = props.charts.composition;
    return {
        series: c.values,
        options: {
            chart: { type: 'donut', fontFamily: 'inherit', foreColor: TEXT },
            labels: c.labels,
            colors: SERIES,
            stroke: { width: 2, colors: ['#ffffff'] },
            legend: { position: 'bottom', horizontalAlign: 'left', fontSize: '13px' },
            dataLabels: { enabled: false },
            tooltip: { y: { formatter: (value, { seriesIndex }) => `${c.formatted[seriesIndex]} (${c.shares[seriesIndex]})` } },
            plotOptions: { pie: { donut: { size: '62%' } } },
        },
    };
});

const marginsChart = computed(() => {
    const c = props.charts.margins;
    return {
        series: c.series.map((s) => ({ name: s.name, data: s.values })),
        options: base(c.series.map((s) => s.formatted), {
            colors: SERIES.slice(0, c.series.length),
            stroke: { width: 2, curve: 'straight' },
            markers: { size: 4, strokeWidth: 2, strokeColors: '#ffffff' },
            yaxis: { labels: { formatter: (v) => `${Math.round(v)}%` } },
            annotations: { yaxis: [{ y: 0, borderColor: '#94a3b8' }] },
        }),
    };
});
</script>

<template>
    <div v-if="!charts.has_data" class="surface-card px-5 py-8 text-center text-sm text-slate-600">
        Sem lançamentos em {{ charts.year }} até {{ charts.months[charts.months.length - 1] }}: os gráficos aparecem quando houver valores.
    </div>
    <div v-else class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <figure class="surface-card min-w-0 p-4">
            <figcaption class="text-sm font-semibold text-slate-900">Receita líquida × lucro líquido</figcaption>
            <p class="text-xs text-slate-600">Evolução mensal de {{ charts.year }}</p>
            <ApexChart type="line" height="280" :options="resultChart.options" :series="resultChart.series" />
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-slate-600">Ver valores em tabela</summary>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[20rem] text-xs">
                        <thead><tr><th scope="col" class="py-1 text-left font-medium">Mês</th><th v-for="s in charts.result.series" :key="s.name" scope="col" class="py-1 text-right font-medium">{{ s.name }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(m, i) in charts.months" :key="m" class="border-t border-slate-100">
                                <th scope="row" class="py-1 text-left font-normal">{{ m }}</th>
                                <td v-for="s in charts.result.series" :key="s.name" class="whitespace-nowrap py-1 text-right tabular-nums">{{ s.formatted[i] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>

        <figure class="surface-card min-w-0 p-4">
            <figcaption class="text-sm font-semibold text-slate-900">Receita por linha de serviço</figcaption>
            <p class="text-xs text-slate-600">Receita bruta por mês em {{ charts.year }}</p>
            <ApexChart type="bar" height="280" :options="linesChart.options" :series="linesChart.series" />
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-slate-600">Ver valores em tabela</summary>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[24rem] text-xs">
                        <thead><tr><th scope="col" class="py-1 text-left font-medium">Mês</th><th v-for="s in charts.revenue_by_line.series" :key="s.name" scope="col" class="py-1 text-right font-medium">{{ s.name }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(m, i) in charts.months" :key="m" class="border-t border-slate-100">
                                <th scope="row" class="py-1 text-left font-normal">{{ m }}</th>
                                <td v-for="s in charts.revenue_by_line.series" :key="s.name" class="whitespace-nowrap py-1 text-right tabular-nums">{{ s.formatted[i] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>

        <figure class="surface-card min-w-0 p-4">
            <figcaption class="text-sm font-semibold text-slate-900">Composição de custos e despesas</figcaption>
            <p class="text-xs text-slate-600">{{ charts.composition.period }} · total {{ charts.composition.total }}</p>
            <ApexChart v-if="charts.composition.has_data" type="donut" height="300" :options="compositionChart.options" :series="compositionChart.series" />
            <p v-else class="py-8 text-center text-sm text-slate-500">Sem custos e despesas no período.</p>
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-slate-600">Ver valores em tabela</summary>
                <table class="mt-2 w-full text-xs">
                    <tbody>
                        <tr v-for="(label, i) in charts.composition.labels" :key="label" class="border-t border-slate-100">
                            <th scope="row" class="py-1 text-left font-normal">{{ label }}</th>
                            <td class="whitespace-nowrap py-1 text-right tabular-nums">{{ charts.composition.formatted[i] }}</td>
                            <td class="whitespace-nowrap py-1 pl-3 text-right tabular-nums">{{ charts.composition.shares[i] }}</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </figure>

        <figure class="surface-card min-w-0 p-4">
            <figcaption class="text-sm font-semibold text-slate-900">Margens ao longo dos meses</figcaption>
            <p class="text-xs text-slate-600">Sobre a receita líquida; mês sem receita fica sem ponto</p>
            <ApexChart type="line" height="280" :options="marginsChart.options" :series="marginsChart.series" />
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-slate-600">Ver valores em tabela</summary>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[20rem] text-xs">
                        <thead><tr><th scope="col" class="py-1 text-left font-medium">Mês</th><th v-for="s in charts.margins.series" :key="s.name" scope="col" class="py-1 text-right font-medium">{{ s.name }}</th></tr></thead>
                        <tbody>
                            <tr v-for="(m, i) in charts.months" :key="m" class="border-t border-slate-100">
                                <th scope="row" class="py-1 text-left font-normal">{{ m }}</th>
                                <td v-for="s in charts.margins.series" :key="s.name" class="whitespace-nowrap py-1 text-right tabular-nums">{{ s.formatted[i] }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    </div>
</template>
