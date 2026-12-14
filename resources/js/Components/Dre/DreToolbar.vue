<script setup>
import { LockClosedIcon, LockOpenIcon } from '@heroicons/vue/24/outline';
import { computed } from 'vue';

const props = defineProps({
    period: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    status: { type: Object, required: true },
    can: { type: Object, required: true },
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['change', 'close-month', 'reopen-month']);

const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const MODES = [
    { value: 'month', label: 'Mês' },
    { value: 'quarter', label: 'Trimestre' },
    { value: 'ytd', label: 'Acumulado' },
];

const quarter = computed(() => Math.floor((props.period.month - 1) / 3) + 1);
const exportUrl = (kind) => route(`admin.dre.exportar.${kind}`, {
    modo: props.period.mode,
    ano: props.period.year,
    mes: props.period.month,
});

const select = 'w-full rounded-lg border-slate-300 py-1.5 pl-2.5 pr-7 text-sm focus:border-talents-500 focus:ring-talents-500';
const action = 'inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 sm:px-3 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-talents-500';
</script>

<template>
    <div class="flex flex-wrap items-center gap-2" :aria-busy="loading">
        <div class="grid w-full grid-cols-[1fr_1.2fr_1.3fr] gap-2 sm:flex sm:w-auto">
            <select :class="select" aria-label="Ano" :value="period.year" @change="emit('change', { ano: Number($event.target.value) }, $event)">
                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
            </select>
            <select :class="select" aria-label="Visão" :value="period.mode" @change="emit('change', { modo: $event.target.value })">
                <option v-for="m in MODES" :key="m.value" :value="m.value">{{ m.label }}</option>
            </select>
            <select
                v-if="period.mode === 'quarter'"
                :class="select"
                aria-label="Trimestre"
                :value="quarter"
                @change="emit('change', { mes: Number($event.target.value) * 3 })"
            >
                <option v-for="q in 4" :key="q" :value="q">{{ q }}º tri</option>
            </select>
            <select
                v-else
                :class="select"
                :aria-label="period.mode === 'ytd' ? 'Até o mês' : 'Mês'"
                :value="period.month"
                @change="emit('change', { mes: Number($event.target.value) })"
            >
                <option v-for="(name, i) in MONTHS" :key="i" :value="i + 1">{{ name }}</option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 sm:ml-auto sm:gap-2">
            <span
                class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium"
                :class="status.closed ? 'bg-slate-200 text-slate-800' : 'bg-emerald-50 text-emerald-800'"
                :title="status.closed ? `Fechado em ${status.closed_at}${status.closed_by ? ' por ' + status.closed_by : ''}` : undefined"
                role="status"
            >
                <component :is="status.closed ? LockClosedIcon : LockOpenIcon" class="h-3.5 w-3.5" aria-hidden="true" />
                {{ status.short }}: {{ status.closed ? 'fechado' : 'aberto' }}
            </span>
            <button
                v-if="can.validate"
                type="button"
                :class="action"
                @click="status.closed ? emit('reopen-month', status.month) : emit('close-month', status.month)"
            >
                {{ status.closed ? 'Reabrir' : 'Fechar' }}<span class="hidden sm:inline">&nbsp;mês</span>
            </button>
            <a :href="exportUrl('pdf')" :class="action" aria-label="Exportar PDF"><span class="hidden sm:inline">Exportar&nbsp;</span>PDF</a>
            <a :href="exportUrl('excel')" :class="action" aria-label="Exportar Excel"><span class="hidden sm:inline">Exportar&nbsp;</span>Excel</a>
        </div>
    </div>
</template>
