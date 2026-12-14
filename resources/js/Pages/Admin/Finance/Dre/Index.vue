<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DreAccountsModal from '@/Components/Dre/DreAccountsModal.vue';
import DreCharts from '@/Components/Dre/DreCharts.vue';
import DreEntrySection from '@/Components/Dre/DreEntrySection.vue';
import DreIndicatorCards from '@/Components/Dre/DreIndicatorCards.vue';
import DreResultBand from '@/Components/Dre/DreResultBand.vue';
import DreToolbar from '@/Components/Dre/DreToolbar.vue';
import DreTopicNav from '@/Components/Dre/DreTopicNav.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { useDreEntries } from '@/composables/useDreEntries';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({
    report: { type: Object, required: true },
    charts: { type: Object, required: true },
    grid: { type: Object, required: true },
    catalog: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({ edit: false, validate: false }) },
});

const entries = useDreEntries(() => props.grid);
const groups = computed(() => Object.fromEntries(props.grid.groups.map((g) => [g.key, g])));
/** Mês cujo fechamento o topo mostra: o último do período (no trimestre, o terceiro). */
const periodMonth = computed(() => (props.report.period.mode === 'quarter'
    ? Math.ceil(props.report.period.month / 3) * 3
    : props.report.period.month));
const status = computed(() => props.grid.months[periodMonth.value - 1]);

const mobileMonth = ref(periodMonth.value);
watch(periodMonth, (value) => {
    mobileMonth.value = value;
});

/** Período */
const loading = ref(false);
const go = async (changes, event) => {
    if (changes.ano && changes.ano !== props.report.period.year && entries.dirtyKeys.length) {
        const ok = await confirmDialog({
            title: 'Descartar os valores não salvos?',
            message: 'Ao trocar de ano, o que foi digitado e ainda não foi salvo se perde.',
            confirmLabel: 'Descartar e trocar',
        });
        if (!ok) {
            if (event) event.target.value = props.report.period.year;
            return;
        }
        entries.discard();
    }
    const period = { modo: props.report.period.mode, ano: props.report.period.year, mes: props.report.period.month, ...changes };
    router.get(route('admin.dre.index'), period, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { loading.value = true; },
        onFinish: () => { loading.value = false; },
    });
};

/** Fechar e reabrir mês */
const closeMonth = async (month) => {
    if (entries.dirtyKeys.length) {
        await confirmDialog({ title: 'Há valores não salvos', message: 'Salve ou descarte as alterações antes de fechar o mês.', confirmLabel: 'Entendi', variant: 'primary' });
        return;
    }
    const ok = await confirmDialog({
        title: `Fechar ${props.grid.months[month - 1].label} de ${props.grid.year}?`,
        message: 'Os lançamentos do mês ficam travados. Para alterar depois, será preciso reabrir o mês informando o motivo.',
        confirmLabel: 'Fechar mês',
        variant: 'primary',
    });
    if (ok) {
        router.post(route('admin.dre.meses.fechar', { year: props.grid.year, month }), {}, { preserveScroll: true, preserveState: true });
    }
};
const reopen = reactive({ show: false, month: null, reason: '', error: '', processing: false });
const openReopen = (month) => Object.assign(reopen, { show: true, month, reason: '', error: '', processing: false });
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

/** Contas (modal) */
const manage = reactive({ show: false, key: null, focusAdd: false });
const openManage = (key, mode) => Object.assign(manage, { show: true, key, focusAdd: mode === 'add' });
const managedGroup = computed(() => props.catalog.groups.find((g) => g.key === manage.key) ?? null);

const createDefaultChart = () => router.post(route('admin.dre.plano-padrao.store'), {}, { preserveScroll: true });

/** Seções recolhidas, lembradas por usuário. */
const storageKey = `dre.collapsed.${usePage().props.auth.user.id}`;
const readCollapsed = () => {
    try {
        const stored = JSON.parse(localStorage.getItem(storageKey));
        return Array.isArray(stored) ? stored : [];
    } catch {
        return [];
    }
};
const collapsed = ref(readCollapsed());
const setCollapsed = (list) => {
    collapsed.value = list;
    try {
        localStorage.setItem(storageKey, JSON.stringify(list));
    } catch {
        // Sem armazenamento (modo privado): vale só nesta visita.
    }
};
const toggleSection = (key) => setCollapsed(collapsed.value.includes(key)
    ? collapsed.value.filter((k) => k !== key)
    : [...collapsed.value, key]);

/** Índice: rola até o tópico e marca o que está visível. */
const toolbar = ref(null);
const offset = ref(160);
const active = ref(props.report.statement[0]?.key ?? null);
const sectionId = (key) => `dre-${key.replaceAll('_', '-')}`;

const goTo = async (key) => {
    if (collapsed.value.includes(key)) {
        setCollapsed(collapsed.value.filter((k) => k !== key));
        await nextTick();
    }
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.getElementById(sectionId(key))?.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
};

let frame = null;
const spy = () => {
    frame = null;
    offset.value = Math.round(toolbar.value?.offsetHeight ?? 60) + (window.innerWidth < 1024 ? 56 : 0) + 12;
    let current = props.report.statement[0]?.key ?? null;
    for (const row of props.report.statement) {
        const element = document.getElementById(sectionId(row.key));
        if (element && element.getBoundingClientRect().top <= offset.value + 24) current = row.key;
    }
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) {
        current = props.report.statement.at(-1)?.key ?? current;
    }
    active.value = current;
};
const onScroll = () => {
    frame ??= requestAnimationFrame(spy);
};
onMounted(() => {
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    spy();
});
onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    window.removeEventListener('resize', onScroll);
    if (frame) cancelAnimationFrame(frame);
});

const historyOpen = ref(false);
</script>

<template>
    <Head title="DRE gerencial" />

    <AdminLayout>
        <template #header>
            <div>
                <p class="text-sm text-slate-500">DRE gerencial</p>
                <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ report.period.title }}</h2>
                <p class="mt-1 text-sm text-slate-600">Período: {{ report.period.range }}</p>
            </div>
        </template>

        <div class="dre-page">
            <FlashBanner />

            <div ref="toolbar" class="sticky top-14 z-20 -mx-4 mb-5 space-y-2 border-b border-slate-200 bg-white/95 px-4 py-2.5 backdrop-blur sm:-mx-6 sm:px-6 lg:top-0 lg:-mx-8 lg:px-8">
                <DreToolbar
                    :period="report.period"
                    :years="years"
                    :status="status"
                    :can="can"
                    :loading="loading"
                    @change="go"
                    @close-month="closeMonth"
                    @reopen-month="openReopen"
                />
                <DreTopicNav class="lg:hidden" orientation="horizontal" :topics="report.statement" :active="active" @go="goTo" />
            </div>

            <div v-if="!grid.has_chart" class="surface-card mb-5 px-5 py-8 text-center">
                <h3 class="text-base font-semibold text-slate-900">Comece pelo plano de contas</h3>
                <p class="mx-auto mt-2 max-w-xl text-sm text-slate-600">
                    O plano padrão cria as linhas de serviço NR-1, Contratação e Direcionamento, «Outras receitas» e as
                    contas de cada tópico. Depois é possível ajustar em cada seção.
                </p>
                <PrimaryButton v-if="can.edit" type="button" class="mt-4" @click="createDefaultChart">Criar plano de contas padrão</PrimaryButton>
            </div>
            <p v-else-if="!report.year_has_data" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                Ainda não há lançamentos em {{ report.period.year }}. Digite os valores em cada tópico abaixo e salve.
            </p>
            <p v-else-if="!report.has_data" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                Nenhum lançamento em {{ report.period.range }}. Os valores do período estão zerados.
            </p>

            <section aria-label="Resumo" class="mb-6 space-y-6">
                <DreIndicatorCards :indicators="report.indicators" />
                <DreCharts :charts="charts" />
            </section>

            <div class="lg:grid lg:grid-cols-[12.5rem_minmax(0,1fr)] lg:gap-5">
                <aside class="hidden lg:block">
                    <DreTopicNav class="sticky" :style="{ top: `${offset}px` }" :topics="report.statement" :active="active" @go="goTo" />
                </aside>

                <div class="min-w-0 space-y-4">
                    <section
                        v-for="row in report.statement"
                        :id="sectionId(row.key)"
                        :key="row.key"
                        :aria-label="row.label"
                        :style="{ scrollMarginTop: `${offset}px` }"
                    >
                        <DreResultBand v-if="row.kind === 'subtotal'" :row="row" :period="report.period" />
                        <DreEntrySection
                            v-else
                            v-model:mobile-month="mobileMonth"
                            :row="row"
                            :group="groups[row.key]"
                            :months="grid.months"
                            :period="report.period"
                            :comparisons="report.comparisons"
                            :revenue-by-line="row.key === 'revenue' ? report.revenue_by_line : null"
                            :entries="entries"
                            :can="can"
                            :collapsed="collapsed.includes(row.key)"
                            @toggle="toggleSection(row.key)"
                            @manage="openManage(row.key, $event)"
                        />
                    </section>

                    <section class="surface-card overflow-hidden">
                        <button type="button" class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-semibold text-slate-900" :aria-expanded="historyOpen" @click="historyOpen = !historyOpen">
                            Histórico de alterações
                            <span class="text-xs font-normal text-slate-500">{{ historyOpen ? 'Ocultar' : 'Mostrar' }}</span>
                        </button>
                        <div v-if="historyOpen" class="border-t border-slate-100">
                            <p v-if="!grid.history.length" class="px-4 py-3 text-sm text-slate-500">Nenhuma alteração registrada.</p>
                            <ul v-else class="divide-y divide-slate-100">
                                <li v-for="item in grid.history" :key="item.id" class="px-4 py-2.5 text-sm">
                                    <p class="break-words text-slate-800">{{ item.description }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ item.when }} · {{ item.user }}</p>
                                    <p v-if="item.reason" class="mt-0.5 break-words text-xs text-slate-600">Motivo: {{ item.reason }}</p>
                                </li>
                            </ul>
                        </div>
                    </section>

                    <p class="text-xs text-slate-500">{{ report.note }}</p>
                </div>
            </div>

            <div
                v-if="entries.dirtyKeys.length"
                class="sticky bottom-3 z-20 mt-4 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 shadow-lg"
                role="region"
                aria-label="Alterações não salvas"
            >
                <p class="text-sm text-amber-900" aria-live="polite">
                    {{ entries.dirtyKeys.length === 1 ? '1 valor não salvo' : `${entries.dirtyKeys.length} valores não salvos` }}
                </p>
                <div class="flex gap-2">
                    <SecondaryButton type="button" :disabled="entries.saving" @click="entries.discard()">Descartar</SecondaryButton>
                    <PrimaryButton type="button" :disabled="entries.hasLocalErrors || entries.saving" :class="{ 'opacity-60': entries.hasLocalErrors || entries.saving }" @click="entries.save()">
                        {{ entries.saving ? 'Salvando…' : 'Salvar' }}
                    </PrimaryButton>
                </div>
            </div>
        </div>

        <DreAccountsModal
            :show="manage.show"
            :group="managedGroup"
            :service-lines="catalog.service_lines"
            :focus-add="manage.focusAdd"
            @close="manage.show = false"
        />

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
