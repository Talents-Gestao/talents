<script setup>
import '@/../css/dre.css';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import DreAccountsDrawer from '@/Components/Dre/DreAccountsDrawer.vue';
import DreDistributionChart from '@/Components/Dre/DreDistributionChart.vue';
import DreEvolutionChart from '@/Components/Dre/DreEvolutionChart.vue';
import DreGuide from '@/Components/Dre/DreGuide.vue';
import DreHero from '@/Components/Dre/DreHero.vue';
import DreHistoryDrawer from '@/Components/Dre/DreHistoryDrawer.vue';
import DreImportModal from '@/Components/Dre/DreImportModal.vue';
import DreLaunchForm from '@/Components/Dre/DreLaunchForm.vue';
import DreLinesChart from '@/Components/Dre/DreLinesChart.vue';
import DreTable from '@/Components/Dre/DreTable.vue';
import DreToolbar from '@/Components/Dre/DreToolbar.vue';
import DreWaterfallChart from '@/Components/Dre/DreWaterfallChart.vue';
import DreYearTable from '@/Components/Dre/DreYearTable.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { useDreEntries } from '@/composables/useDreEntries';
import { Head, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({
    report: { type: Object, required: true },
    view: { type: Object, required: true },
    initialColumns: { type: String, default: 'month' },
    charts: { type: Object, required: true },
    grid: { type: Object, required: true },
    catalog: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({ edit: false, validate: false }) },
    yearView: { type: Object, default: null },
    history: { type: Object, default: null },
});

const entries = useDreEntries(() => props.grid);
const month = computed(() => props.report.period.month);
const status = computed(() => props.grid.months[month.value - 1]);

const mode = ref('view');
/** Alternador do cabeçalho: Mês, Acumulado do ano ou Mesmo mês do ano anterior. Os gráficos seguem Mês ou Acumulado. */
const columns = ref(props.initialColumns);
const chartPeriod = computed(() => (columns.value === 'ytd' ? 'ytd' : 'month'));
const hero = computed(() => props.view.heroes[columns.value] ?? props.view.heroes.month);
const launch = () => { mode.value = 'launch'; };

/** Ano inteiro e histórico chegam só quando pedidos. */
const yearOpen = ref(false);
const loadYear = () => router.reload({ only: ['yearView'] });
const openYear = () => {
    yearOpen.value = true;
    loadYear();
};
const drawer = ref(null);
const historyLoading = ref(false);
const loadHistory = (type = 'all', page = 1) => router.reload({
    only: ['history'],
    data: { historico_tipo: type, historico_pagina: page },
    onStart: () => { historyLoading.value = true; },
    onFinish: () => { historyLoading.value = false; },
});
const openHistory = () => {
    drawer.value = 'history';
    loadHistory();
};

/** Mês e ano: os valores não salvos são sempre do mês na tela, então trocar pede para descartar. */
const loading = ref(false);
const go = async (changes, event) => {
    if (entries.dirtyKeys.length) {
        const ok = await confirmDialog({
            title: 'Descartar os valores não salvos?',
            message: 'O que foi digitado neste mês e ainda não foi salvo se perde.',
            confirmLabel: 'Descartar e trocar',
        });
        if (!ok) {
            if (event) event.target.value = changes.ano ? props.report.period.year : month.value;
            return;
        }
        entries.discard();
    }
    const period = { modo: columns.value === 'ytd' ? 'ytd' : 'month', ano: props.report.period.year, mes: month.value, ...changes };
    router.get(route('admin.dre.index'), period, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { loading.value = true; },
        onSuccess: () => { if (yearOpen.value) loadYear(); },
        onFinish: () => { loading.value = false; },
    });
};

/** Altura do cabeçalho fixo: o cabeçalho da tabela e o painel do «Lançar» grudam logo abaixo dele. */
const head = ref(null);
const stick = ref(0);
let headObserver = null;
const measure = () => {
    if (head.value) stick.value = (parseFloat(getComputedStyle(head.value).top) || 0) + head.value.offsetHeight;
};

/** Aviso ao sair da página com valores não salvos. */
const beforeUnload = (event) => {
    if (entries.dirtyKeys.length) {
        event.preventDefault();
        event.returnValue = '';
    }
};
let removeVisitGuard = null;
onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('resize', measure);
    headObserver = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null;
    if (head.value) headObserver?.observe(head.value);
    measure();
    const here = window.location.pathname;
    removeVisitGuard = router.on('before', (event) => {
        if (entries.dirtyKeys.length && !event.detail.visit.url.pathname.startsWith(here)) {
            return window.confirm('Há valores não salvos no DRE. Sair mesmo assim?');
        }
        return true;
    });
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    window.removeEventListener('resize', measure);
    headObserver?.disconnect();
    removeVisitGuard?.();
});

/** Fechar e reabrir mês */
const closeMonth = async (target) => {
    if (entries.dirtyKeys.length) {
        await confirmDialog({ title: 'Há valores não salvos', message: 'Salve ou descarte as alterações antes de fechar o mês.', confirmLabel: 'Entendi', variant: 'primary' });
        return;
    }
    const ok = await confirmDialog({
        title: `Fechar ${props.grid.months[target - 1].label} de ${props.grid.year}?`,
        message: 'Os lançamentos do mês ficam travados. Para alterar depois, será preciso reabrir o mês informando o motivo.',
        confirmLabel: 'Fechar mês',
        variant: 'primary',
    });
    if (ok) {
        router.post(route('admin.dre.meses.fechar', { year: props.grid.year, month: target }), {}, { preserveScroll: true, preserveState: true });
    }
};
const reopen = reactive({ show: false, month: null, reason: '', error: '', processing: false });
const openReopen = (target) => Object.assign(reopen, { show: true, month: target, reason: '', error: '', processing: false });
const submitReopen = () => {
    if (reopen.reason.trim().length < 10) {
        reopen.error = 'Informe o motivo da reabertura (pelo menos 10 caracteres).';
        return;
    }
    reopen.processing = true;
    router.post(route('admin.dre.meses.reabrir', { year: props.grid.year, month: reopen.month }), { reason: reopen.reason }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => { reopen.show = false; },
        onError: (errors) => { reopen.error = errors.reason ?? 'Não foi possível reabrir o mês.'; },
        onFinish: () => { reopen.processing = false; },
    });
};

/** Importar planilha: com valores não salvos na tela, pede para salvar ou descartar antes (a importação recarrega). */
const importOpen = ref(false);
const openImport = async () => {
    if (entries.dirtyKeys.length) {
        await confirmDialog({ title: 'Há valores não salvos', message: 'Salve ou descarte as alterações antes de importar uma planilha.', confirmLabel: 'Entendi', variant: 'primary' });
        return;
    }
    importOpen.value = true;
};

const createDefaultChart = () => router.post(route('admin.dre.plano-padrao.store'), {}, { preserveScroll: true, preserveState: true });
</script>

<template>
    <Head title="DRE gerencial" />

    <AdminLayout>
        <div class="dre-page" :style="{ '--dre-stick': `${stick}px` }">
            <div ref="head" class="dre-head sticky top-14 z-30 -mx-4 mb-5 px-4 py-3 sm:-mx-6 sm:px-6 lg:top-0 lg:-mx-8 lg:px-8">
                <DreToolbar
                    v-model:mode="mode"
                    v-model:columns="columns"
                    :period="report.period"
                    :years="years"
                    :status="status"
                    :can="can"
                    :export-mode="columns === 'ytd' ? 'ytd' : 'month'"
                    :loading="loading"
                    @change="go"
                    @accounts="drawer = 'accounts'"
                    @import="openImport"
                    @history="openHistory"
                    @close-month="closeMonth"
                    @reopen-month="openReopen"
                />
            </div>

            <FlashBanner />

            <template v-if="mode === 'view'">
                <p v-if="entries.dirtyKeys.length" class="dre-card mb-4 px-4 py-2.5 text-sm font-semibold text-[rgb(var(--ui-warn))]" role="status">
                    Há valores não salvos, que ainda não entram nos números abaixo.
                    <button type="button" class="underline" @click="launch">Voltar a lançar</button>
                </p>

                <!-- Celular: destaque, cada R$ 100, demonstrativo, cascata, evolução, linhas. Telas largas: grade de 12 colunas. -->
                <div class="grid gap-5 xl:grid-cols-12">
                    <div class="order-1 min-w-0 xl:col-span-12">
                        <DreGuide
                            v-if="!report.year_has_data"
                            :year="report.period.year"
                            :has-chart="grid.has_chart"
                            :can="can"
                            @accounts="drawer = 'accounts'"
                            @create-chart="createDefaultChart"
                            @launch="launch"
                        />
                        <DreHero v-else :hero="hero" :trends="charts.trends" />
                    </div>

                    <template v-if="report.year_has_data">
                        <div class="order-4 min-w-0 xl:order-2 xl:col-span-8">
                            <DreWaterfallChart :data="charts.waterfall[chartPeriod]" :can-launch="can.edit" @launch="launch" />
                        </div>
                        <div class="order-2 min-w-0 xl:order-3 xl:col-span-4">
                            <DreDistributionChart :data="charts.distribution[chartPeriod]" :can-launch="can.edit" @launch="launch" />
                        </div>
                    </template>

                    <div class="order-3 min-w-0 xl:order-4 xl:col-span-12">
                        <DreYearTable v-if="yearOpen" :data="yearView" @back="yearOpen = false" />
                        <DreTable v-else :columns="columns" :tables="view.tables" @year="openYear" />
                    </div>

                    <template v-if="report.year_has_data">
                        <div class="order-5 min-w-0 xl:col-span-8">
                            <DreEvolutionChart :data="charts.evolution" />
                        </div>
                        <div class="order-6 min-w-0 xl:col-span-4">
                            <DreLinesChart :data="charts.lines[chartPeriod]" :can-launch="can.edit" @launch="launch" />
                        </div>
                    </template>
                </div>
            </template>

            <DreLaunchForm v-else :statement="report.statement" :grid="grid" :month="month" :entries="entries" :can="can" />

            <p class="mt-6 text-xs text-[rgb(var(--ui-muted))]">{{ report.note }}</p>
        </div>

        <DreAccountsDrawer
            v-if="can.edit"
            :show="drawer === 'accounts'"
            :groups="catalog.groups"
            :service-lines="catalog.service_lines"
            @close="drawer = null"
            @create-chart="createDefaultChart"
        />
        <DreImportModal v-if="can.edit" :show="importOpen" :year="grid.year" :years="years" @close="importOpen = false" />
        <DreHistoryDrawer :show="drawer === 'history'" :history="history" :loading="historyLoading" @close="drawer = null" @load="loadHistory" />

        <Modal :show="reopen.show" max-width="md" @close="reopen.show = false">
            <form class="p-6" @submit.prevent="submitReopen">
                <h3 class="text-lg font-semibold text-slate-900">
                    Reabrir {{ reopen.month ? grid.months[reopen.month - 1]?.label : '' }} de {{ grid.year }}
                </h3>
                <p class="mt-1 text-sm text-slate-600">O motivo fica registrado no histórico.</p>
                <label for="dre-reopen-reason" class="ui-label mt-4">Motivo</label>
                <textarea id="dre-reopen-reason" v-model="reopen.reason" rows="3" maxlength="500" class="ui-input" />
                <p v-if="reopen.error" class="ui-error">{{ reopen.error }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <UiButton variant="secondary" @click="reopen.show = false">Cancelar</UiButton>
                    <UiButton type="submit" :disabled="reopen.processing">Reabrir mês</UiButton>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>

<style>
/* O painel do layout recorta o conteúdo (overflow), o que prende o topo fixo do DRE; só nesta página ele é liberado. */
.app-shell:has(.dre-page) .app-shell-panel,
.app-shell:has(.dre-page) [data-shell-main-row] {
    overflow: clip;
}

.app-shell:has(.dre-page) .app-shell-main-scroll {
    overflow: visible;
}
</style>
