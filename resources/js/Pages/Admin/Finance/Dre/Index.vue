<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DreTabs from '@/Components/Dre/DreTabs.vue';
import DreStatementTable from '@/Components/Dre/DreStatementTable.vue';
import DreComparisonTable from '@/Components/Dre/DreComparisonTable.vue';
import DreIndicatorCards from '@/Components/Dre/DreIndicatorCards.vue';
import DreCharts from '@/Components/Dre/DreCharts.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    report: { type: Object, required: true },
    charts: { type: Object, required: true },
    hasChart: { type: Boolean, default: false },
    years: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({ edit: false, validate: false }) },
});

const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const MODES = [
    { value: 'month', label: 'Mês' },
    { value: 'quarter', label: 'Trimestre' },
    { value: 'ytd', label: 'Acumulado do ano' },
];

const loading = ref(false);
const go = (changes) => {
    const period = { modo: props.report.period.mode, ano: props.report.period.year, mes: props.report.period.month, ...changes };
    router.get(route('admin.financeiro.dre.index'), period, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { loading.value = true; },
        onFinish: () => { loading.value = false; },
    });
};

const quarterOf = (month) => Math.floor((month - 1) / 3) + 1;
const section = ref('statement');
const sections = [
    { key: 'statement', label: 'Demonstrativo' },
    { key: 'comparisons', label: 'Comparativos' },
    { key: 'indicators', label: 'Indicadores' },
    { key: 'charts', label: 'Gráficos' },
];

const baseLabel = computed(() => (props.report.period.mode === 'month' ? 'Mês anterior' : 'Ano anterior'));

/** Exportações do período em tela (download direto, gerado no servidor). */
const exportUrl = (kind) => route(`admin.financeiro.dre.exportar.${kind}`, {
    modo: props.report.period.mode,
    ano: props.report.period.year,
    mes: props.report.period.month,
});
</script>

<template>
    <Head title="DRE gerencial" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm text-slate-500">Financeiro · DRE gerencial</p>
                    <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ report.period.title }}</h2>
                    <p class="mt-1 text-sm text-slate-600">Período: {{ report.period.range }}</p>
                </div>
                <div v-if="hasChart" class="flex flex-wrap gap-2">
                    <a :href="exportUrl('pdf')" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-talents-500">Exportar PDF</a>
                    <a :href="exportUrl('excel')" class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-talents-500">Exportar Excel</a>
                </div>
            </div>
            <div class="mt-4">
                <DreTabs />
            </div>
        </template>

        <FlashBanner />

        <!-- Período -->
        <div class="surface-card mb-4 grid grid-cols-2 items-end gap-3 p-4 sm:flex sm:flex-wrap" :aria-busy="loading">
            <label class="col-span-2 flex flex-col text-sm text-slate-700">
                <span>Visão</span>
                <select
                    class="mt-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                    :value="report.period.mode"
                    @change="go({ modo: $event.target.value })"
                >
                    <option v-for="m in MODES" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>
            </label>
            <label class="flex flex-col text-sm text-slate-700">
                <span>Ano</span>
                <select
                    class="mt-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                    :value="report.period.year"
                    @change="go({ ano: $event.target.value })"
                >
                    <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                </select>
            </label>
            <label v-if="report.period.mode === 'quarter'" class="flex flex-col text-sm text-slate-700">
                <span>Trimestre</span>
                <select
                    class="mt-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                    :value="quarterOf(report.period.month)"
                    @change="go({ mes: Number($event.target.value) * 3 })"
                >
                    <option v-for="q in 4" :key="q" :value="q">{{ q }}º trimestre</option>
                </select>
            </label>
            <label v-else class="flex flex-col text-sm text-slate-700">
                <span>{{ report.period.mode === 'ytd' ? 'Até o mês' : 'Mês' }}</span>
                <select
                    class="mt-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                    :value="report.period.month"
                    @change="go({ mes: $event.target.value })"
                >
                    <option v-for="(name, i) in MONTHS" :key="i" :value="i + 1">{{ name }}</option>
                </select>
            </label>
            <p v-if="loading" class="pb-2 text-sm text-slate-500" role="status">Carregando…</p>
        </div>

        <!-- Vazio: sem plano de contas -->
        <div v-if="!hasChart" class="surface-card px-5 py-10 text-center">
            <h3 class="text-base font-semibold text-slate-900">O DRE ainda não tem contas</h3>
            <p class="mx-auto mt-2 max-w-xl text-sm text-slate-600">
                Crie o plano de contas padrão e lance os valores de cada mês. O demonstrativo, os comparativos e os
                indicadores são calculados a partir dos lançamentos.
            </p>
            <Link :href="route('admin.financeiro.dre.contas.index')" class="mt-5 inline-block">
                <PrimaryButton type="button">Ir para o plano de contas</PrimaryButton>
            </Link>
        </div>

        <template v-else>
            <div
                v-if="!report.has_data"
                class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
                role="status"
            >
                Nenhum lançamento em {{ report.period.range }}. Os valores abaixo estão zerados.
                <Link :href="route('admin.financeiro.dre.lancamentos.index', { ano: report.period.year })" class="font-medium underline">
                    Lançar valores
                </Link>
            </div>

            <nav aria-label="Visões do DRE" class="mb-4 flex flex-wrap gap-2">
                <button
                    v-for="s in sections"
                    :key="s.key"
                    type="button"
                    class="whitespace-nowrap rounded-full px-3.5 py-1.5 text-sm font-medium transition"
                    :class="section === s.key ? 'bg-talents-600 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50'"
                    :aria-pressed="section === s.key"
                    @click="section = s.key"
                >
                    {{ s.label }}
                </button>
            </nav>

            <section v-show="section === 'statement'" aria-label="Demonstrativo">
                <DreStatementTable :report="report" :base-label="baseLabel" />
            </section>

            <section v-show="section === 'comparisons'" aria-label="Comparativos" class="space-y-6">
                <DreComparisonTable v-for="c in report.comparisons" :key="c.key" :comparison="c" />
            </section>

            <section v-show="section === 'indicators'" aria-label="Indicadores" class="space-y-6">
                <DreIndicatorCards :indicators="report.indicators" :revenue-by-line="report.revenue_by_line" :period="report.period" />
            </section>

            <section v-if="section === 'charts'" aria-label="Gráficos">
                <DreCharts :charts="charts" />
            </section>

            <p class="mt-6 text-xs text-slate-500">{{ report.note }}</p>
        </template>
    </AdminLayout>
</template>
