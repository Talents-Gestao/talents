<script setup>
import Dropdown from '@/Components/Dropdown.vue';
import { ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon, LockClosedIcon, LockOpenIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';

const props = defineProps({
    period: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    status: { type: Object, required: true },
    can: { type: Object, required: true },
    mode: { type: String, required: true },
    exportMode: { type: String, default: 'month' },
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['change', 'update:mode', 'accounts', 'history', 'close-month', 'reopen-month']);

const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

const atStart = computed(() => props.period.month === 1 && props.period.year <= Math.min(...props.years));
const atEnd = computed(() => props.period.month === 12 && props.period.year >= Math.max(...props.years));
const step = (delta) => {
    const index = props.period.year * 12 + props.period.month - 1 + delta;
    emit('change', { ano: Math.floor(index / 12), mes: (index % 12) + 1 });
};
const exportUrl = (kind) => route(`admin.dre.exportar.${kind}`, { modo: props.exportMode, ano: props.period.year, mes: props.period.month });

/** O Dropdown não fecha ao escolher um item: remontar fecha (depois do clique, para o link ainda abrir). */
const menuKey = ref(0);
const closeMenu = () => setTimeout(() => { menuKey.value += 1; }, 0);

const select = 'rounded-lg border-slate-300 py-1.5 pl-2.5 pr-7 text-sm focus:border-talents-500 focus:ring-talents-500';
const arrow = 'inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-40';
const item = 'block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50';
const segment = (active) => ['rounded-md px-3 py-1.5 text-sm font-medium', active ? 'bg-talents-700 text-white' : 'text-slate-700 hover:bg-slate-50'];
</script>

<template>
    <div class="space-y-2" :aria-busy="loading">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <h1 class="text-base font-semibold tracking-tight text-slate-900 sm:text-xl">DRE gerencial · {{ period.title }}</h1>
            <div class="flex items-center gap-3">
                <p class="hidden text-sm text-slate-600 sm:block">Período: {{ period.range }}</p>
                <span
                    class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium"
                    :class="status.closed ? 'bg-slate-200 text-slate-800' : 'bg-emerald-50 text-emerald-800'"
                    :title="status.closed ? `Fechado em ${status.closed_at}${status.closed_by ? ' por ' + status.closed_by : ''}` : undefined"
                    role="status"
                >
                    <component :is="status.closed ? LockClosedIcon : LockOpenIcon" class="h-3.5 w-3.5" aria-hidden="true" />
                    {{ status.closed ? 'Fechado' : 'Aberto' }}
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="flex items-center gap-1">
                <button type="button" :class="arrow" aria-label="Mês anterior" :disabled="atStart" @click="step(-1)">
                    <ChevronLeftIcon class="h-4 w-4" aria-hidden="true" />
                </button>
                <select :class="select" aria-label="Mês" :value="period.month" @change="emit('change', { mes: Number($event.target.value) }, $event)">
                    <option v-for="(name, i) in MONTHS" :key="i" :value="i + 1">{{ name }}</option>
                </select>
                <select :class="select" aria-label="Ano" :value="period.year" @change="emit('change', { ano: Number($event.target.value) }, $event)">
                    <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                </select>
                <button type="button" :class="arrow" aria-label="Mês seguinte" :disabled="atEnd" @click="step(1)">
                    <ChevronRightIcon class="h-4 w-4" aria-hidden="true" />
                </button>
            </div>
            <div class="flex w-full items-center justify-between gap-2 sm:ml-auto sm:w-auto">
                <div v-if="can.edit" class="inline-flex rounded-lg border border-slate-200 bg-white p-0.5" role="group" aria-label="Modo">
                    <button type="button" :class="segment(mode === 'view')" :aria-pressed="mode === 'view'" @click="emit('update:mode', 'view')">Ver DRE</button>
                    <button type="button" :class="segment(mode === 'launch')" :aria-pressed="mode === 'launch'" @click="emit('update:mode', 'launch')">Lançar valores</button>
                </div>

                <Dropdown :key="menuKey" align="right" width="48" class="ml-auto">
                    <template #trigger>
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" aria-haspopup="menu">
                            Mais <ChevronDownIcon class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </template>
                    <template #content>
                        <div @click="closeMenu">
                        <a :href="exportUrl('pdf')" :class="item" role="menuitem">Exportar PDF</a>
                        <a :href="exportUrl('excel')" :class="item" role="menuitem">Exportar Excel</a>
                        <button v-if="can.edit" type="button" :class="item" role="menuitem" @click="emit('accounts')">Gerenciar contas</button>
                        <button type="button" :class="item" role="menuitem" @click="emit('history')">Histórico</button>
                        <button
                            v-if="can.validate"
                            type="button"
                            :class="item"
                            role="menuitem"
                            @click="status.closed ? emit('reopen-month', status.month) : emit('close-month', status.month)"
                        >
                            {{ status.closed ? 'Reabrir mês' : 'Fechar mês' }}
                        </button>
                        </div>
                    </template>
                </Dropdown>
            </div>
        </div>
    </div>
</template>
