<script setup>
import FullScreenOverlay from '@/Components/FullScreenOverlay.vue';
import LandingInterestSourceField from '@/Components/Landing/LandingInterestSourceField.vue';
import ActionPlanQuotesDialog from '@/Components/Nr1Shell/ActionPlanQuotesDialog.vue';
import ToastHost from '@/Components/Nr1Shell/ToastHost.vue';
// Tema do modal «Orçamentos solicitados» (o mesmo do Plano de ação do NR-1), escopado em .nr1-shell.
import '../../../../css/nr1-shell.css';
import '../../../../css/nr1-shell-pages.css';
import '../../../../css/nr1-shell-buttons.css';
import '../../../../css/nr1-shell-results.css';
import '../../../../css/nr1-shell-motion.css';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { TrashIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { useAdminPermissions } from '@/composables/useAdminPermissions';

const props = defineProps({
    submissions: Object,
    sourceOptions: {
        type: Array,
        default: () => [],
    },
    correspondentUsers: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            source: '',
            qualified: '',
            created_from: '',
            created_to: '',
        }),
    },
    /** Pedidos de orçamento do NR-1 de todas as empresas; só chega para admin Talents com acesso a Empresas. */
    actionPlanQuotes: { type: Object, default: null },
});

const page = usePage();
const showCreateModal = ref(false);
const showDetailModal = ref(false);
const selectedLead = ref(null);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    company: '',
    message: '',
    source: '',
    assigned_to: '',
});

const currentUserId = computed(() => Number(page.props.auth?.user?.id ?? 0));

const defaultAssignedTo = () => {
    const me = currentUserId.value;
    if (me > 0 && props.correspondentUsers.some((user) => Number(user.id) === me)) {
        return me;
    }
    return '';
};

const assignedCorrespondent = computed(() =>
    props.correspondentUsers.find((user) => Number(user.id) === Number(form.assigned_to)) ?? null,
);

const assigningToSomeoneElse = computed(() => {
    const to = Number(form.assigned_to);
    const me = currentUserId.value;
    return Number.isFinite(to) && to > 0 && me > 0 && to !== me;
});

const notesForm = useForm({
    admin_notes: '',
    is_qualified: '',
});

const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);

/** Converter em cliente cria uma empresa: exige também a permissão de empresas. */
const { canAdmin } = useAdminPermissions();
const canConvert = computed(() => canAdmin('companies', 'create'));
const convertingId = ref(null);
const filterErrors = computed(() => page.props.errors ?? {});

const filterState = reactive({
    search: props.filters.search ?? '',
    source: props.filters.source ?? '',
    qualified: props.filters.qualified ?? '',
    created_from: props.filters.created_from ?? '',
    created_to: props.filters.created_to ?? '',
});

watch(
    () => props.filters,
    (filters) => {
        filterState.search = filters.search ?? '';
        filterState.source = filters.source ?? '';
        filterState.qualified = filters.qualified ?? '';
        filterState.created_from = filters.created_from ?? '';
        filterState.created_to = filters.created_to ?? '';
    },
    { deep: true },
);

const filterQuery = () => {
    const params = {};
    if (String(filterState.search ?? '').trim() !== '') {
        params.search = String(filterState.search).trim();
    }
    if (String(filterState.source ?? '') !== '') {
        params.source = filterState.source;
    }
    if (String(filterState.qualified ?? '') !== '') {
        params.qualified = filterState.qualified;
    }
    if (String(filterState.created_from ?? '') !== '') {
        params.created_from = filterState.created_from;
    }
    if (String(filterState.created_to ?? '') !== '') {
        params.created_to = filterState.created_to;
    }
    return params;
};

const applyFilters = () => {
    router.get(route('admin.landing-interest.index'), filterQuery(), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};

const clearFilters = () => {
    filterState.search = '';
    filterState.source = '';
    filterState.qualified = '';
    filterState.created_from = '';
    filterState.created_to = '';
    applyFilters();
};

const formatFilterDate = (ymd) => {
    const raw = String(ymd ?? '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        return raw;
    }
    const [y, m, d] = raw.split('-');
    return `${d}/${m}/${y}`;
};

const sourceFilterLabel = (value) => {
    const found = props.sourceOptions.find((option) => option.value === value);
    return found?.label ?? value;
};

const qualifiedFilterLabel = (value) => {
    if (value === 'yes') {
        return 'Sim';
    }
    if (value === 'no') {
        return 'Não';
    }
    if (value === 'pending') {
        return 'Ainda não avaliado';
    }
    return '';
};

const activeFilterChips = computed(() => {
    const chips = [];
    if (String(filterState.search ?? '').trim() !== '') {
        chips.push({
            key: 'search',
            label: `Busca: ${String(filterState.search).trim()}`,
        });
    }
    if (String(filterState.source ?? '') !== '') {
        chips.push({
            key: 'source',
            label: `Origem: ${sourceFilterLabel(filterState.source)}`,
        });
    }
    if (String(filterState.qualified ?? '') !== '') {
        chips.push({
            key: 'qualified',
            label: `Qualificado: ${qualifiedFilterLabel(filterState.qualified)}`,
        });
    }
    if (filterState.created_from || filterState.created_to) {
        const from = filterState.created_from ? formatFilterDate(filterState.created_from) : '…';
        const to = filterState.created_to ? formatFilterDate(filterState.created_to) : '…';
        chips.push({
            key: 'created',
            label: `Data: ${from} – ${to}`,
        });
    }
    return chips;
});

const hasActiveFilters = computed(() => activeFilterChips.value.length > 0);

const clearActiveFilter = (key) => {
    if (key === 'search') {
        filterState.search = '';
    }
    if (key === 'source') {
        filterState.source = '';
    }
    if (key === 'qualified') {
        filterState.qualified = '';
    }
    if (key === 'created') {
        filterState.created_from = '';
        filterState.created_to = '';
    }
    applyFilters();
};

function qualifiedLabel(value) {
    if (value === true) {
        return 'Sim';
    }
    if (value === false) {
        return 'Não';
    }
    return '—';
}

function qualifiedBadgeClass(value) {
    if (value === true) {
        return 'bg-emerald-100 text-emerald-800';
    }
    if (value === false) {
        return 'bg-slate-100 text-slate-600';
    }
    return 'bg-amber-50 text-amber-800';
}

function mailErrorPresent(value) {
    return value !== null && value !== undefined && String(value).trim() !== '';
}

function mailErrorText(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return typeof value === 'string' ? value : String(value);
}

function formatDateTime(iso) {
    if (!iso) {
        return '—';
    }
    return new Date(iso).toLocaleString('pt-BR', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

function openCreateModal() {
    form.clearErrors();
    form.reset();
    form.source = '';
    form.assigned_to = defaultAssignedTo();
    showCreateModal.value = true;
}

/**
 * «Abrir lead» a partir de um pedido de orçamento: abre o formulário de NOVO lead já preenchido (empresa, nome, e-mail,
 * telefone e mensagem). A origem fica para o admin escolher; nada é criado até ele salvar.
 */
function openLeadFromQuote(prefill) {
    openCreateModal();
    form.name = prefill.name ?? '';
    form.email = prefill.email ?? '';
    form.phone = prefill.phone ?? '';
    form.company = prefill.company ?? '';
    form.message = prefill.message ?? '';
}

function closeCreateModal() {
    showCreateModal.value = false;
}

function openDetailModal(lead) {
    selectedLead.value = lead;
    notesForm.clearErrors();
    notesForm.admin_notes = lead.admin_notes ?? '';
    notesForm.is_qualified = lead.is_qualified === true ? '1' : lead.is_qualified === false ? '0' : '';
    showDetailModal.value = true;
}

function closeDetailModal() {
    showDetailModal.value = false;
    selectedLead.value = null;
    notesForm.reset();
    notesForm.clearErrors();
}

watch(
    () => page.props.submissions,
    (submissions) => {
        if (!showDetailModal.value || !selectedLead.value) {
            return;
        }
        const fresh = (submissions?.data ?? []).find((row) => row.id === selectedLead.value.id);
        if (fresh) {
            selectedLead.value = fresh;
            if (!notesForm.isDirty) {
                notesForm.admin_notes = fresh.admin_notes ?? '';
                notesForm.is_qualified = fresh.is_qualified === true
                    ? '1'
                    : fresh.is_qualified === false
                        ? '0'
                        : '';
            }
        }
    },
    { deep: true },
);

function submitLead() {
    form.post(route('admin.landing-interest.store'), {
        preserveScroll: true,
        onSuccess: () => {
            closeCreateModal();
            form.reset();
            form.source = '';
            form.assigned_to = defaultAssignedTo();
        },
    });
}

function saveNotes() {
    if (!selectedLead.value) {
        return;
    }
    notesForm
        .transform((data) => ({
            admin_notes: data.admin_notes,
            is_qualified: data.is_qualified === '' ? null : data.is_qualified === '1',
        }))
        .patch(route('admin.landing-interest.update', selectedLead.value.id), {
            preserveScroll: true,
        });
}

async function destroyLead(lead, event) {
    event?.stopPropagation?.();
    if (!(await confirmDialog(`Excluir o lead «${lead.name}»? Esta ação não pode ser desfeita.`))) {
        return;
    }
    if (selectedLead.value?.id === lead.id) {
        closeDetailModal();
    }
    router.delete(route('admin.landing-interest.destroy', lead.id), {
        preserveScroll: true,
    });
}

async function convertLead(lead, event) {
    event?.stopPropagation?.();
    if (lead.converted_at || convertingId.value) {
        return;
    }
    const companyName = lead.company || lead.name;
    if (
        !(await confirmDialog(
            `Converter o lead «${lead.name}» em cliente?\n\nSerá criada a empresa «${companyName}» e ${lead.email} receberá o convite de acesso ao portal como administrador da empresa.`,
        ))
    ) {
        return;
    }
    convertingId.value = lead.id;
    router.post(route('admin.landing-interest.convert', lead.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            convertingId.value = null;
        },
    });
}

function onKeydown(e) {
    if (e.key !== 'Escape') {
        return;
    }
    if (showDetailModal.value) {
        closeDetailModal();
        return;
    }
    if (showCreateModal.value) {
        closeCreateModal();
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onUnmounted(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Head title="Leads" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold leading-tight text-gray-900">Leads</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        Interessados captados pelo site ou cadastrados manualmente pelo time comercial.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <!-- Mesmo modal do Plano de ação do NR-1, com os pedidos de todas as empresas (só admin Talents). -->
                    <div v-if="actionPlanQuotes" class="nr1-shell">
                        <ActionPlanQuotesDialog
                            :quotes="actionPlanQuotes"
                            empty-text="Nenhuma empresa solicitou orçamento do plano de ação."
                            footnote="Pedidos de todas as empresas, do mais recente para o mais antigo. Também aparecem na fila de Oportunidades NR-1."
                            @open-lead="openLeadFromQuote"
                        />
                        <ToastHost />
                    </div>
                    <button type="button" class="btn-primary shrink-0" @click="openCreateModal">Novo Lead</button>
                </div>
            </div>
        </template>

        <div
            v-if="flashError"
            class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
            role="alert"
        >
            {{ flashError }}
        </div>
        <div
            v-if="flashSuccess"
            class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
        >
            {{ flashSuccess }}
        </div>

        <div class="surface-card p-6">
            <form class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-6" @submit.prevent="applyFilters">
                <div class="xl:col-span-2">
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500" for="leads-filter-search">
                        Buscar
                    </label>
                    <input
                        id="leads-filter-search"
                        v-model="filterState.search"
                        type="search"
                        class="mt-1 w-full rounded-xl border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                        placeholder="Nome, e-mail, empresa ou telefone"
                    />
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500" for="leads-filter-source">
                        Origem
                    </label>
                    <select
                        id="leads-filter-source"
                        v-model="filterState.source"
                        class="mt-1 w-full rounded-xl border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                    >
                        <option value="">Todas</option>
                        <option v-for="option in sourceOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </option>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500" for="leads-filter-qualified">
                        Qualificado
                    </label>
                    <select
                        id="leads-filter-qualified"
                        v-model="filterState.qualified"
                        class="mt-1 w-full rounded-xl border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                    >
                        <option value="">Todos</option>
                        <option value="yes">Sim</option>
                        <option value="no">Não</option>
                        <option value="pending">Ainda não avaliado</option>
                    </select>
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500" for="leads-filter-from">
                        Data de
                    </label>
                    <input
                        id="leads-filter-from"
                        v-model="filterState.created_from"
                        type="date"
                        class="mt-1 w-full rounded-xl border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                    />
                    <p v-if="filterErrors.created_from" class="mt-1 text-xs text-rose-600">
                        {{ filterErrors.created_from }}
                    </p>
                </div>
                <div>
                    <label class="text-xs font-medium uppercase tracking-wide text-slate-500" for="leads-filter-to">
                        até
                    </label>
                    <input
                        id="leads-filter-to"
                        v-model="filterState.created_to"
                        type="date"
                        class="mt-1 w-full rounded-xl border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                    />
                    <p v-if="filterErrors.created_to" class="mt-1 text-xs text-rose-600">
                        {{ filterErrors.created_to }}
                    </p>
                </div>
                <div class="flex items-end justify-end gap-2 md:col-span-2 xl:col-span-6">
                    <button
                        type="button"
                        class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
                        @click="clearFilters"
                    >
                        Limpar
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800"
                    >
                        Filtrar
                    </button>
                </div>
            </form>

            <div
                v-if="activeFilterChips.length"
                class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4"
            >
                <button
                    v-for="chip in activeFilterChips"
                    :key="chip.key"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-full border border-talents-200 bg-talents-50 px-2.5 py-1 text-xs font-medium text-talents-800 transition hover:bg-talents-100"
                    :title="`Remover filtro ${chip.label}`"
                    @click="clearActiveFilter(chip.key)"
                >
                    <span>{{ chip.label }}</span>
                    <XMarkIcon class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
                <button
                    type="button"
                    class="text-xs font-semibold text-slate-500 underline-offset-2 transition hover:text-talents-700 hover:underline"
                    @click="clearFilters"
                >
                    Limpar tudo
                </button>
            </div>
        </div>

        <div class="mt-6 surface-card overflow-hidden">
            <div v-if="!submissions.data.length" class="px-4 py-10 text-center text-sm text-gray-600">
                {{ hasActiveFilters ? 'Nenhum lead encontrado para os filtros selecionados.' : 'Nenhum lead encontrado.' }}
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm text-gray-900">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Data</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Nome</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">E-mail</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Telefone</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Empresa</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Origem</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Responsável</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">Qualificado</th>
                            <th class="min-w-[12rem] px-4 py-3 text-left font-medium text-gray-700">Mensagem</th>
                            <th class="whitespace-nowrap px-4 py-3 text-left font-medium text-gray-700">E-mail aviso</th>
                            <th class="whitespace-nowrap px-4 py-3 text-right font-medium text-gray-700">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <tr
                            v-for="s in submissions.data"
                            :key="s.id"
                            class="cursor-pointer transition hover:bg-talents-50/60"
                            @click="openDetailModal(s)"
                        >
                            <td class="whitespace-nowrap px-4 py-3 align-middle text-gray-600">
                                {{ formatDateTime(s.created_at) }}
                            </td>
                            <td class="px-4 py-3 align-middle font-medium text-talents-800">{{ s.name }}</td>
                            <td class="px-4 py-3 align-middle">
                                <a
                                    :href="'mailto:' + s.email"
                                    class="font-medium text-talents-700 hover:underline"
                                    @click.stop
                                >
                                    {{ s.email }}
                                </a>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 align-middle text-gray-700">{{ s.phone || '—' }}</td>
                            <td class="max-w-xs truncate px-4 py-3 align-middle">{{ s.company || '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 align-middle">
                                <span
                                    class="inline-flex rounded-full bg-talents-50 px-2 py-0.5 text-xs font-medium text-talents-800 ring-1 ring-talents-100"
                                >
                                    {{ s.source_label || '—' }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 align-middle text-gray-700">
                                {{ s.assigned_to_name || s.created_by_name || '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 align-middle">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="qualifiedBadgeClass(s.is_qualified)"
                                >
                                    {{ qualifiedLabel(s.is_qualified) }}
                                </span>
                            </td>
                            <td class="max-w-md px-4 py-3 align-middle">
                                <span class="line-clamp-3 whitespace-pre-wrap">{{ s.message || '—' }}</span>
                            </td>
                            <td class="px-4 py-3 align-middle">
                                <span
                                    v-if="s.mail_sent_at"
                                    class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                >
                                    Enviado
                                </span>
                                <span
                                    v-else-if="mailErrorPresent(s.mail_error)"
                                    class="inline-flex max-w-[14rem] flex-col gap-1"
                                    :title="mailErrorText(s.mail_error)"
                                >
                                    <span
                                        class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"
                                    >
                                        Falha SMTP
                                    </span>
                                    <span class="line-clamp-2 text-xs text-gray-500">{{ mailErrorText(s.mail_error) }}</span>
                                </span>
                                <span v-else class="text-gray-400">—</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 align-middle text-right">
                                <Link
                                    v-if="s.converted_company"
                                    :href="route('admin.companies.show', s.converted_company.id)"
                                    class="mr-2 inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-900 hover:underline"
                                    :title="`Convertido em cliente: ${s.converted_company.name}`"
                                    @click.stop
                                >
                                    Cliente
                                </Link>
                                <span
                                    v-else-if="s.converted_at"
                                    class="mr-2 inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-900"
                                >
                                    Convertido
                                </span>
                                <button
                                    v-else-if="canConvert"
                                    type="button"
                                    class="mr-2 font-medium text-talents-700 hover:underline disabled:opacity-60"
                                    :disabled="convertingId === s.id"
                                    data-lead-convert
                                    @click="convertLead(s, $event)"
                                >
                                    {{ convertingId === s.id ? 'Convertendo…' : 'Converter em cliente' }}
                                </button>
                                <button
                                    type="button"
                                    class="mr-2 font-medium text-talents-700 hover:underline"
                                    @click.stop="openDetailModal(s)"
                                >
                                    Ver
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-700"
                                    title="Excluir lead"
                                    aria-label="Excluir lead"
                                    @click="destroyLead(s, $event)"
                                >
                                    <TrashIcon class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="submissions.data.length && submissions.links && submissions.links.length > 3"
                class="flex flex-wrap justify-end gap-2 border-t border-gray-200 px-4 py-3"
            >
                <template v-for="(link, i) in submissions.links" :key="i">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="rounded px-2 py-1 text-sm"
                        :class="link.active ? 'bg-talents-600 text-white' : 'text-talents-700 hover:bg-talents-50'"
                        preserve-scroll
                        v-html="link.label"
                    />
                    <span
                        v-else
                        class="cursor-not-allowed rounded px-2 py-1 text-sm text-gray-400"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>

        <FullScreenOverlay :show="showCreateModal" @close="closeCreateModal">
            <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white p-6 shadow-xl">
                <h3 class="text-lg font-semibold text-gray-900">Novo Lead</h3>
                <p class="mt-1 text-sm text-gray-600">Cadastro manual para leads captados fora do site.</p>

                <form class="mt-5 space-y-4" @submit.prevent="submitLead">
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-name">Nome</label>
                        <input id="lead-name" v-model="form.name" type="text" required class="field-input" />
                        <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-email">E-mail</label>
                        <input id="lead-email" v-model="form.email" type="email" required class="field-input" />
                        <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-phone">
                            Telefone / WhatsApp <span class="font-normal text-gray-500">(opcional)</span>
                        </label>
                        <input id="lead-phone" v-model="form.phone" type="tel" class="field-input" />
                        <p v-if="form.errors.phone" class="mt-1 text-sm text-red-600">{{ form.errors.phone }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-company">
                            Empresa <span class="font-normal text-gray-500">(opcional)</span>
                        </label>
                        <input id="lead-company" v-model="form.company" type="text" class="field-input" />
                        <p v-if="form.errors.company" class="mt-1 text-sm text-red-600">{{ form.errors.company }}</p>
                    </div>
                    <LandingInterestSourceField
                        id="lead-source"
                        v-model="form.source"
                        empty-option
                        :error="form.errors.source"
                    />
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-assigned-to">
                            Responsável comercial
                        </label>
                        <p class="mt-0.5 text-xs text-gray-500">
                            Quem deve acompanhar este lead. Pode ser você ou outra pessoa da equipe.
                        </p>
                        <select
                            id="lead-assigned-to"
                            v-model="form.assigned_to"
                            class="field-input mt-2"
                        >
                            <option value="">Selecione o responsável</option>
                            <option
                                v-for="user in correspondentUsers"
                                :key="user.id"
                                :value="user.id"
                            >
                                {{ user.name }}{{ Number(user.id) === currentUserId ? ' (você)' : '' }}
                            </option>
                        </select>
                        <p v-if="form.errors.assigned_to" class="mt-1 text-sm text-red-600">
                            {{ form.errors.assigned_to }}
                        </p>
                        <p
                            v-if="assigningToSomeoneElse && assignedCorrespondent"
                            class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950"
                        >
                            Este lead será atribuído a
                            <span class="font-semibold">{{ assignedCorrespondent.name }}</span>.
                            Administradores e os perfis comerciais receberão um aviso de que
                            {{ page.props.auth?.user?.name || 'você' }} fez o cadastro.
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-message">
                            Mensagem <span class="font-normal text-gray-500">(opcional)</span>
                        </label>
                        <textarea id="lead-message" v-model="form.message" rows="3" class="field-input" />
                        <p v-if="form.errors.message" class="mt-1 text-sm text-red-600">{{ form.errors.message }}</p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="btn-secondary" @click="closeCreateModal">Cancelar</button>
                        <button type="submit" class="btn-primary" :disabled="form.processing">
                            {{ form.processing ? 'Salvando…' : 'Salvar lead' }}
                        </button>
                    </div>
                </form>
            </div>
        </FullScreenOverlay>

        <FullScreenOverlay :show="showDetailModal" @close="closeDetailModal">
            <div
                v-if="selectedLead"
                class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-6 shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="lead-detail-title"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="lead-detail-title" class="text-lg font-semibold text-gray-900">
                            {{ selectedLead.name }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-600">Detalhe do lead</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-700"
                        title="Excluir lead"
                        aria-label="Excluir lead"
                        @click="destroyLead(selectedLead, $event)"
                    >
                        <TrashIcon class="h-5 w-5" />
                    </button>
                </div>

                <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Data</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ formatDateTime(selectedLead.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Origem</dt>
                        <dd class="mt-1">
                            <span
                                class="inline-flex rounded-full bg-talents-50 px-2 py-0.5 text-xs font-medium text-talents-800 ring-1 ring-talents-100"
                            >
                                {{ selectedLead.source_label || '—' }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">E-mail</dt>
                        <dd class="mt-1 text-sm">
                            <a :href="'mailto:' + selectedLead.email" class="font-medium text-talents-700 hover:underline">
                                {{ selectedLead.email }}
                            </a>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Telefone / WhatsApp</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ selectedLead.phone || '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Empresa</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ selectedLead.company || '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Mensagem</dt>
                        <dd class="mt-1 whitespace-pre-wrap text-sm text-slate-900">
                            {{ selectedLead.message || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Responsável</dt>
                        <dd class="mt-1 text-sm text-slate-900">
                            {{ selectedLead.assigned_to_name || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Cadastrado por</dt>
                        <dd class="mt-1 text-sm text-slate-900">
                            {{ selectedLead.created_by_name || 'Site / formulário público' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">E-mail aviso</dt>
                        <dd class="mt-1 text-sm">
                            <span
                                v-if="selectedLead.mail_sent_at"
                                class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                            >
                                Enviado em {{ formatDateTime(selectedLead.mail_sent_at) }}
                            </span>
                            <span
                                v-else-if="mailErrorPresent(selectedLead.mail_error)"
                                class="text-amber-800"
                            >
                                Falha SMTP — {{ mailErrorText(selectedLead.mail_error) }}
                            </span>
                            <span v-else class="text-slate-500">—</span>
                        </dd>
                    </div>
                </dl>

                <form class="mt-6 border-t border-slate-100 pt-5 space-y-4" @submit.prevent="saveNotes">
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-is-qualified">
                            Qualificado
                        </label>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Após a reunião com o cliente, indique se o lead foi qualificado.
                        </p>
                        <select
                            id="lead-is-qualified"
                            v-model="notesForm.is_qualified"
                            class="field-input mt-2"
                        >
                            <option value="">Ainda não avaliado</option>
                            <option value="1">Sim</option>
                            <option value="0">Não</option>
                        </select>
                        <p v-if="notesForm.errors.is_qualified" class="mt-1 text-sm text-red-600">
                            {{ notesForm.errors.is_qualified }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700" for="lead-admin-notes">
                            Anotações internas
                        </label>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Use este campo para registar follow-ups, combinações e observações da equipe.
                        </p>
                        <textarea
                            id="lead-admin-notes"
                            v-model="notesForm.admin_notes"
                            rows="5"
                            class="field-input mt-2"
                            placeholder="Ex.: Ligar na sexta; pediu proposta de NR-1…"
                        />
                        <p v-if="notesForm.errors.admin_notes" class="mt-1 text-sm text-red-600">
                            {{ notesForm.errors.admin_notes }}
                        </p>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn-secondary" @click="closeDetailModal">Fechar</button>
                        <button type="submit" class="btn-primary" :disabled="notesForm.processing">
                            {{ notesForm.processing ? 'Salvando…' : 'Salvar' }}
                        </button>
                    </div>
                </form>
            </div>
        </FullScreenOverlay>
    </AdminLayout>
</template>
