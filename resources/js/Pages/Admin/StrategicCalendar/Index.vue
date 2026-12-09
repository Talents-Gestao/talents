<script setup>
import DayModal from '@/Components/StrategicCalendar/DayModal.vue';
import CompanySearchSelect from '@/Components/CompanySearchSelect.vue';
import StrategicCalendar from '@/Components/StrategicCalendar.vue';
import StrategicKindBadge from '@/Components/StrategicKindBadge.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline';
import { formatStrategicCalendarDateRange, isMultiDayRange } from '@/utils/strategicCalendarDate';
import { computed, ref, watch } from 'vue';
import { orgName } from '@/utils/orgName';

const props = defineProps({
    items: Object,
    monthItems: Array,
    agendaItems: Array,
    calendarYear: Number,
    calendarMonth: Number,
    filters: Object,
    companies: Array,
    kindLabels: Object,
    recurrenceLabels: { type: Object, default: () => ({}) },
    kinds: { type: Array, default: () => [] },
    recurrences: { type: Array, default: () => [] },
    maxAttachmentMb: { type: Number, default: 512 },
});

function audienceLabel(row) {
    if (row.audience_label) {
        return row.audience_label;
    }

    if (row.companies?.length) {
        return row.companies.map((company) => company.name).join(', ');
    }

    return row.company?.name ?? 'Todas as empresas';
}

const companyFilter = ref(props.filters?.company_id ? String(props.filters.company_id) : '');
const kindFilter = ref(props.filters?.kind ?? '');
/** Origem: ambas, agenda Talents ou agenda interna das empresas (mesmo filtro do portal). */
const agendaFilter = ref(['talents', 'company'].includes(props.filters?.agenda) ? props.filters.agenda : 'all');
const agendaOptions = [
    { value: 'all', label: 'Ambas' },
    { value: 'talents', label: `${orgName()}` },
    { value: 'company', label: 'Empresa' },
];
const dayModalOpen = ref(false);
const dayModalIso = ref(null);

const navigateMonth = (delta) => {
    let y = props.calendarYear;
    let m = props.calendarMonth + delta;
    if (m < 1) {
        m = 12;
        y -= 1;
    } else if (m > 12) {
        m = 1;
        y += 1;
    }
    goToMonth(y, m);
};

const goToMonth = (year, month) => {
    router.get(
        route('admin.strategic-calendar.index'),
        {
            year,
            month,
            company_id: companyFilter.value || undefined,
            kind: kindFilter.value || undefined,
            agenda: agendaFilter.value !== 'all' ? agendaFilter.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

const goToday = () => {
    const t = new Date();
    router.get(
        route('admin.strategic-calendar.index'),
        {
            year: t.getFullYear(),
            month: t.getMonth() + 1,
            company_id: companyFilter.value || undefined,
            kind: kindFilter.value || undefined,
            agenda: agendaFilter.value !== 'all' ? agendaFilter.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(companyFilter, (v) => {
    router.get(
        route('admin.strategic-calendar.index'),
        {
            year: props.calendarYear,
            month: props.calendarMonth,
            company_id: v || undefined,
            kind: kindFilter.value || undefined,
            agenda: agendaFilter.value !== 'all' ? agendaFilter.value : undefined,
        },
        { preserveState: true, replace: true },
    );
});

watch(kindFilter, (v) => {
    router.get(
        route('admin.strategic-calendar.index'),
        {
            year: props.calendarYear,
            month: props.calendarMonth,
            company_id: companyFilter.value || undefined,
            kind: v || undefined,
            agenda: agendaFilter.value !== 'all' ? agendaFilter.value : undefined,
        },
        { preserveState: true, replace: true },
    );
});

watch(agendaFilter, (v) => {
    router.get(
        route('admin.strategic-calendar.index'),
        {
            year: props.calendarYear,
            month: props.calendarMonth,
            company_id: companyFilter.value || undefined,
            kind: kindFilter.value || undefined,
            agenda: v !== 'all' ? v : undefined,
        },
        { preserveState: true, replace: true },
    );
});

function setKind(v) {
    kindFilter.value = v;
}

function updateRowDate(row, newDate) {
    if (!newDate || newDate === row.occurs_on) return;
    router.patch(route('admin.strategic-calendar.update-date', row.id), { occurs_on: newDate }, {
        preserveScroll: true,
        preserveState: true,
    });
}

const dayModalItems = computed(() => {
    if (!dayModalIso.value) return [];
    return (props.monthItems ?? []).filter((item) => {
        const iso = item.occurs_on?.slice?.(0, 10) ?? String(item.occurs_on);
        return iso === dayModalIso.value;
    });
});

function openDayModal(iso) {
    dayModalIso.value = iso;
    dayModalOpen.value = true;
}

function closeDayModal() {
    dayModalOpen.value = false;
}
</script>

<template>
    <Head title="Calendário estratégico" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-xl font-semibold leading-tight text-slate-900">Calendário estratégico</h2>
                <Link :href="route('admin.strategic-calendar.create')" class="btn-primary !py-2.5 text-sm">
                    Novo evento ou Ritual
                </Link>
            </div>
        </template>

        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between">
            <div class="flex flex-col gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tipo</span>
                <div class="inline-flex rounded-full border border-slate-200 bg-slate-50/90 p-0.5">
                    <button
                        type="button"
                        class="rounded-full px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                        :class="kindFilter === '' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        @click="setKind('')"
                    >
                        Todos
                    </button>
                    <button
                        v-for="kind in kinds"
                        :key="kind.value"
                        type="button"
                        class="rounded-full px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                        :class="
                            kindFilter === kind.value
                                ? 'bg-white text-slate-900 shadow-sm'
                                : 'text-slate-600 hover:text-slate-900'
                        "
                        @click="setKind(kind.value)"
                    >
                        {{ kind.label }}
                    </button>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <span id="agenda-filter-label" class="text-xs font-semibold uppercase tracking-wide text-slate-500">Origem</span>
                <div
                    class="inline-flex rounded-full border border-slate-200 bg-slate-50/90 p-0.5"
                    role="group"
                    aria-labelledby="agenda-filter-label"
                    data-agenda-filter
                >
                    <button
                        v-for="opt in agendaOptions"
                        :key="opt.value"
                        type="button"
                        class="rounded-full px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                        :class="agendaFilter === opt.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        :aria-pressed="agendaFilter === opt.value ? 'true' : 'false'"
                        @click="agendaFilter = opt.value"
                    >
                        {{ opt.label }}
                    </button>
                </div>
            </div>

            <div class="flex min-w-[min(100%,20rem)] flex-col gap-2 sm:max-w-md">
                <label class="text-xs font-semibold uppercase tracking-wide text-slate-500">Empresa</label>
                <CompanySearchSelect
                    v-model="companyFilter"
                    :companies="companies"
                    as-string
                    empty-label="Todas"
                    input-class="field-input rounded-xl border-slate-200 bg-white text-sm text-slate-900 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                />
            </div>
        </div>

        <div class="mb-10">
            <StrategicCalendar
                :year="calendarYear"
                :month="calendarMonth"
                :items="monthItems"
                :agenda-items="agendaItems"
                :kind-labels="kindLabels"
                editable
                update-date-route="admin.strategic-calendar.update-date"
                edit-item-route="admin.strategic-calendar.edit"
                @navigate-month="navigateMonth"
                @pick-month="({ year, month }) => goToMonth(year, month)"
                @go-today="goToday"
                @edit-day="openDayModal"
            />
        </div>

        <DayModal
            :show="dayModalOpen"
            :iso="dayModalIso"
            :items="dayModalItems"
            :companies="companies"
            :kinds="kinds"
            :recurrences="recurrences"
            :kind-labels="kindLabels"
            :recurrence-labels="recurrenceLabels"
            :max-attachment-mb="maxAttachmentMb"
            @close="closeDayModal"
        />

        <div class="surface-card overflow-hidden">
            <div class="border-b border-slate-200/80 px-4 py-3 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Itens cadastrados</p>
            </div>

            <ul class="divide-y divide-slate-100">
                <li
                    v-for="row in items.data"
                    :key="row.id"
                    class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-6"
                >
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <template v-if="isMultiDayRange(row.occurs_on, row.ends_on)">
                                <span class="rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-sm tabular-nums text-slate-700">
                                    {{ formatStrategicCalendarDateRange(row.occurs_on, row.ends_on) }}
                                </span>
                            </template>
                            <input
                                v-else
                                type="date"
                                :value="row.occurs_on || ''"
                                class="rounded-md border border-slate-200 px-2 py-1 text-sm tabular-nums text-slate-700"
                                @change="updateRowDate(row, $event.target.value)"
                            />
                            <StrategicKindBadge :kind="row.kind" :label="kindLabels[row.kind] ?? row.kind" compact />
                            <span
                                v-if="row.recurrence && recurrenceLabels?.[row.recurrence]"
                                class="text-xs font-medium text-brand-7c3aed"
                            >
                                ↻ {{ recurrenceLabels[row.recurrence] }}
                            </span>
                        </div>
                        <p class="font-medium text-slate-900">{{ row.title }}</p>
                        <p class="text-sm text-slate-500">{{ audienceLabel(row) }}</p>
                        <p v-if="row.attachments_count" class="text-xs text-talents-700">
                            {{ row.attachments_count === 1 ? '1 anexo' : `${row.attachments_count} anexos` }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2 sm:flex-col sm:items-end">
                        <Link
                            :href="route('admin.strategic-calendar.edit', row.id)"
                            class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800"
                            :title="'Editar'"
                        >
                            <span class="sr-only">Editar</span>
                            <PencilSquareIcon class="h-5 w-5" aria-hidden="true" />
                        </Link>
                        <Link
                            :href="route('admin.strategic-calendar.destroy', row.id)"
                            method="delete"
                            as="button"
                            class="rounded-lg p-2 text-slate-400 transition hover:bg-red-50 hover:text-red-600"
                            preserve-scroll
                            :title="'Excluir'"
                        >
                            <span class="sr-only">Excluir</span>
                            <TrashIcon class="h-5 w-5" aria-hidden="true" />
                        </Link>
                    </div>
                </li>
                <li v-if="!items.data?.length" class="px-4 py-10 text-center text-sm text-slate-500 sm:px-6">
                    Nenhum item encontrado.
                </li>
            </ul>

            <div v-if="items.links?.length > 3" class="border-t border-slate-100 px-4 py-3 sm:px-6">
                <div class="flex flex-wrap gap-1">
                    <template v-for="(l, i) in items.links" :key="i">
                        <Link
                            v-if="l.url"
                            :href="l.url"
                            class="rounded-full px-3 py-1.5 text-sm font-medium transition"
                            :class="l.active ? 'bg-talents-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                            preserve-scroll
                            v-html="l.label"
                        />
                        <span v-else class="rounded-full px-3 py-1.5 text-sm text-slate-400" v-html="l.label" />
                    </template>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
