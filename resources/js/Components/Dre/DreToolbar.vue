<script setup>
import Dropdown from '@/Components/Dropdown.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import { ArrowUpTrayIcon, ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon, LockClosedIcon, LockOpenIcon } from '@heroicons/vue/20/solid';
import { computed, ref } from 'vue';

/**
 * Cabeçalho fixo do DRE: título e situação do mês, período com setas, alternador Mês / Acumulado do ano / Mesmo mês
 * do ano anterior (no modo «Ver DRE»), «Lançar valores» (e, nele, «Importar planilha») e o menu «Mais». No celular: título e «Mais», depois o
 * período e «Lançar valores», depois o alternador.
 */
const props = defineProps({
    period: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    status: { type: Object, required: true },
    can: { type: Object, required: true },
    mode: { type: String, required: true },
    columns: { type: String, required: true },
    exportMode: { type: String, default: 'month' },
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['change', 'update:mode', 'update:columns', 'accounts', 'import', 'history', 'close-month', 'reopen-month']);

const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const COLUMNS = [
    { value: 'month', label: 'Mês', short: 'Mês' },
    { value: 'ytd', label: 'Acumulado do ano', short: 'Acumulado' },
    { value: 'last_year', label: 'Mesmo mês do ano anterior', short: 'Mês do ano anterior' },
];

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

const item = 'block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none';
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2.5" :aria-busy="loading">
        <div class="order-1 flex min-w-0 items-center gap-2">
            <h1 class="dre-title">DRE gerencial</h1>
            <span
                class="dre-chip"
                :class="status.closed ? 'dre-chip--closed' : 'dre-chip--open'"
                :title="status.closed ? `Fechado em ${status.closed_at}${status.closed_by ? ' por ' + status.closed_by : ''}` : 'Os valores do mês ainda podem ser alterados'"
                role="status"
            >
                <component :is="status.closed ? LockClosedIcon : LockOpenIcon" class="h-3.5 w-3.5" aria-hidden="true" />
                {{ status.closed ? 'Fechado' : 'Aberto' }}
            </span>
        </div>

        <div class="order-2 ml-auto xl:order-5 xl:ml-0">
            <Dropdown :key="menuKey" align="right" width="48">
                <template #trigger>
                    <UiButton variant="secondary" small aria-haspopup="menu">
                        Mais <ChevronDownIcon class="-mr-1 h-4 w-4" aria-hidden="true" />
                    </UiButton>
                </template>
                <template #content>
                    <div @click="closeMenu">
                        <a :href="exportUrl('pdf')" :class="item" role="menuitem">Exportar PDF</a>
                        <a :href="exportUrl('excel')" :class="item" role="menuitem">Exportar Excel</a>
                        <button v-if="can.edit" type="button" :class="item" role="menuitem" @click="emit('accounts')">Plano de contas</button>
                        <button v-if="can.edit" type="button" :class="item" role="menuitem" @click="emit('import')">Importar planilha</button>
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

        <div class="order-3 h-0 basis-full xl:hidden" aria-hidden="true" />

        <div class="dre-period order-4 xl:order-2" role="group" aria-label="Mês do DRE">
            <button type="button" class="dre-period__arrow" aria-label="Mês anterior" :disabled="atStart" @click="step(-1)">
                <ChevronLeftIcon class="h-5 w-5" aria-hidden="true" />
            </button>
            <select class="dre-period__select" aria-label="Mês" :value="period.month" @change="emit('change', { mes: Number($event.target.value) }, $event)">
                <option v-for="(name, i) in MONTHS" :key="i" :value="i + 1">{{ name }}</option>
            </select>
            <select class="dre-period__select" aria-label="Ano" :value="period.year" @change="emit('change', { ano: Number($event.target.value) }, $event)">
                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
            </select>
            <button type="button" class="dre-period__arrow" aria-label="Mês seguinte" :disabled="atEnd" @click="step(1)">
                <ChevronRightIcon class="h-5 w-5" aria-hidden="true" />
            </button>
        </div>

        <div v-if="can.edit" class="order-5 ml-auto flex items-center gap-2 xl:order-4">
            <UiButton v-if="mode === 'launch'" variant="secondary" small @click="emit('import')">
                <ArrowUpTrayIcon class="-ml-0.5 h-4 w-4" aria-hidden="true" /> Importar planilha
            </UiButton>
            <UiButton :variant="mode === 'view' ? 'primary' : 'secondary'" small @click="emit('update:mode', mode === 'view' ? 'launch' : 'view')">
                {{ mode === 'view' ? 'Lançar valores' : 'Ver DRE' }}
            </UiButton>
        </div>

        <div v-if="mode === 'view'" class="order-6 w-full xl:order-3 xl:ml-auto xl:w-auto">
            <div class="dre-segmented" role="group" aria-label="Período e comparação">
                <button
                    v-for="o in COLUMNS"
                    :key="o.value"
                    type="button"
                    :aria-pressed="columns === o.value"
                    @click="emit('update:columns', o.value)"
                >
                    <span class="sm:hidden">{{ o.short }}</span><span class="hidden sm:inline">{{ o.label }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
