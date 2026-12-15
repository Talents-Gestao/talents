<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DreAccountsDrawer from '@/Components/Dre/DreAccountsDrawer.vue';
import DreCharts from '@/Components/Dre/DreCharts.vue';
import DreGuide from '@/Components/Dre/DreGuide.vue';
import DreHistoryDrawer from '@/Components/Dre/DreHistoryDrawer.vue';
import DreLaunchForm from '@/Components/Dre/DreLaunchForm.vue';
import DreSummary from '@/Components/Dre/DreSummary.vue';
import DreTable from '@/Components/Dre/DreTable.vue';
import DreToolbar from '@/Components/Dre/DreToolbar.vue';
import DreYearTable from '@/Components/Dre/DreYearTable.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { useDreEntries } from '@/composables/useDreEntries';
import { Head, router } from '@inertiajs/vue3';
import { ChevronDownIcon } from '@heroicons/vue/24/outline';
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
const columns = ref(props.initialColumns);
const chartsOpen = ref(false);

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

const createDefaultChart = () => router.post(route('admin.dre.plano-padrao.store'), {}, { preserveScroll: true, preserveState: true });
</script>

<template>
    <Head title="DRE gerencial" />

    <AdminLayout>
        <div class="dre-page">
            <div class="sticky top-14 z-20 -mx-4 mb-4 border-b border-slate-200 bg-white/95 px-4 py-2.5 backdrop-blur sm:-mx-6 sm:px-6 lg:top-0 lg:-mx-8 lg:px-8">
                <DreToolbar
                    v-model:mode="mode"
                    :period="report.period"
                    :years="years"
                    :status="status"
                    :can="can"
                    :export-mode="columns === 'ytd' ? 'ytd' : 'month'"
                    :loading="loading"
                    @change="go"
                    @accounts="drawer = 'accounts'"
                    @history="openHistory"
                    @close-month="closeMonth"
                    @reopen-month="openReopen"
                />
            </div>

            <FlashBanner />

            <template v-if="mode === 'view'">
                <p v-if="entries.dirtyKeys.length" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900" role="status">
                    Há valores não salvos, que ainda não entram nos números abaixo.
                    <button type="button" class="font-semibold underline" @click="mode = 'launch'">Voltar a lançar</button>
                </p>

                <div class="space-y-4">
                    <DreGuide
                        v-if="!report.year_has_data"
                        :year="report.period.year"
                        :has-chart="grid.has_chart"
                        :can="can"
                        @accounts="drawer = 'accounts'"
                        @create-chart="createDefaultChart"
                        @launch="mode = 'launch'"
                    />
                    <DreSummary v-else :cards="view.summary" :more="view.more" :revenue-by-line="report.revenue_by_line" />

                    <DreYearTable v-if="yearOpen" :data="yearView" @back="yearOpen = false" />
                    <DreTable v-else v-model:columns="columns" :tables="view.tables" @year="openYear" />

                    <section v-if="report.year_has_data">
                        <button type="button" class="inline-flex items-center gap-1 text-sm font-medium text-talents-700 hover:underline" :aria-expanded="chartsOpen" @click="chartsOpen = !chartsOpen">
                            Gráficos
                            <ChevronDownIcon class="h-4 w-4 transition-transform motion-reduce:transition-none" :class="{ 'rotate-180': chartsOpen }" aria-hidden="true" />
                        </button>
                        <DreCharts v-if="chartsOpen" class="mt-3" :charts="charts" />
                    </section>
                </div>
            </template>

            <DreLaunchForm v-else :statement="report.statement" :grid="grid" :month="month" :entries="entries" :can="can" />

            <p class="mt-5 text-xs text-slate-500">{{ report.note }}</p>
        </div>

        <DreAccountsDrawer
            v-if="can.edit"
            :show="drawer === 'accounts'"
            :groups="catalog.groups"
            :service-lines="catalog.service_lines"
            @close="drawer = null"
            @create-chart="createDefaultChart"
        />
        <DreHistoryDrawer :show="drawer === 'history'" :history="history" :loading="historyLoading" @close="drawer = null" @load="loadHistory" />

        <Modal :show="reopen.show" max-width="md" @close="reopen.show = false">
            <form class="p-6" @submit.prevent="submitReopen">
                <h3 class="text-lg font-semibold text-slate-900">
                    Reabrir {{ reopen.month ? grid.months[reopen.month - 1]?.label : '' }} de {{ grid.year }}
                </h3>
                <p class="mt-1 text-sm text-slate-600">O motivo fica registrado no histórico.</p>
                <label for="dre-reopen-reason" class="mt-4 block text-sm font-medium text-slate-700">Motivo</label>
                <textarea id="dre-reopen-reason" v-model="reopen.reason" rows="3" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-talents-500 focus:ring-talents-500" />
                <p v-if="reopen.error" class="mt-1 text-sm text-rose-700">{{ reopen.error }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <SecondaryButton type="button" @click="reopen.show = false">Cancelar</SecondaryButton>
                    <PrimaryButton type="submit" :disabled="reopen.processing">Reabrir mês</PrimaryButton>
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
