<script setup>
import { ChevronRightIcon, InformationCircleIcon } from '@heroicons/vue/20/solid';
import { computed, ref } from 'vue';

/**
 * O demonstrativo do modo «Ver DRE»: tópicos na ordem do DRE, contas sob demanda, resultados em faixa destacada e
 * as colunas do alternador do cabeçalho (Mês, Acumulado do ano ou Mesmo mês do ano anterior).
 */
const props = defineProps({
    tables: { type: Object, required: true },
    columns: { type: String, required: true },
});
const emit = defineEmits(['year']);

const OPTIONS = {
    month: { current: 'Valor', base: 'Mês anterior', change: 'Variação' },
    ytd: { current: 'Acumulado', base: 'Ano anterior', change: 'Variação' },
    last_year: { current: 'Valor', base: 'Ano anterior', change: 'Variação' },
};
const option = computed(() => OPTIONS[props.columns] ?? OPTIONS.month);
const table = computed(() => props.tables[props.columns] ?? props.tables.month);

const open = ref([]);
const toggle = (key) => {
    open.value = open.value.includes(key) ? open.value.filter((k) => k !== key) : [...open.value, key];
};
const formula = ref(null);
const cell = 'whitespace-nowrap px-3 py-2.5 text-right';
</script>

<template>
    <section aria-label="Demonstrativo" class="dre-card dre-table-card">
        <header class="flex flex-wrap items-end justify-between gap-2 px-4 pb-3 pt-4 sm:px-5">
            <div>
                <h2 class="text-base font-bold">Demonstrativo</h2>
                <p class="text-[0.8125rem] text-[rgb(var(--ui-muted))]">
                    {{ table.current_title }} comparado com {{ table.base_title }}
                    <template v-if="!table.base_has_data"> · sem lançamentos para comparar</template>
                    <template v-else-if="table.base_partial"> · comparação parcial, faltam meses</template>
                </p>
            </div>
            <button type="button" class="dre-link" @click="emit('year')">Ver ano inteiro</button>
        </header>

        <table class="dre-table">
            <thead>
                <tr>
                    <th scope="col" class="text-left sm:pl-5">Tópico</th>
                    <th scope="col" class="text-right" :title="table.current_title">{{ option.current }}</th>
                    <th scope="col" class="hidden text-right sm:table-cell" title="Quanto a linha representa da receita líquida do período">% da receita</th>
                    <th scope="col" class="hidden text-right sm:table-cell" :title="table.base_title">{{ option.base }}</th>
                    <th scope="col" class="text-right sm:pr-5" :title="`Quanto mudou em relação a ${table.base_title}`"><span class="sm:hidden" aria-hidden="true">Var.</span><span class="sr-only sm:not-sr-only">{{ option.change }}</span></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in table.rows" :key="row.key">
                    <tr :data-row="row.key" :class="row.kind === 'subtotal' ? 'dre-row--result' : 'dre-row--group'">
                        <th scope="row" class="px-3 py-2.5 text-left font-[inherit] sm:pl-5">
                            <button
                                v-if="row.kind === 'group'"
                                type="button"
                                class="dre-focus -ml-1 flex items-center gap-1 rounded-md px-1 text-left font-semibold"
                                :aria-expanded="open.includes(row.key)"
                                @click="toggle(row.key)"
                            >
                                <ChevronRightIcon class="h-4 w-4 shrink-0 text-[rgb(var(--ui-muted))] transition-transform duration-200 motion-reduce:transition-none" :class="{ 'rotate-90': open.includes(row.key) }" aria-hidden="true" />
                                {{ row.label }}
                            </button>
                            <span v-else class="flex items-center gap-1">
                                {{ row.label }}
                                <button type="button" class="dre-focus shrink-0 rounded-full text-[rgb(var(--ui-muted))] hover:text-[rgb(var(--ui-primary))]" :title="row.formula" :aria-label="`Como é calculado: ${row.formula}`" :aria-expanded="formula === row.key" @click="formula = formula === row.key ? null : row.key">
                                    <InformationCircleIcon class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </span>
                            <span v-if="formula === row.key" class="mt-1 block text-xs font-medium text-[rgb(var(--ui-muted))]">{{ row.formula }}</span>
                        </th>
                        <td :class="[cell, { 'dre-negative': row.negative }]">
                            {{ row.amount }}
                            <span v-if="row.share !== '—'" class="block whitespace-normal text-xs font-medium text-[rgb(var(--ui-muted))] sm:hidden">{{ row.share }} da receita</span>
                        </td>
                        <td :class="cell" class="hidden text-[rgb(var(--ui-muted))] sm:table-cell">{{ row.share }}</td>
                        <td :class="[cell, row.base_negative ? 'dre-negative' : 'text-[rgb(var(--ui-muted))]']" class="hidden sm:table-cell">{{ row.base }}</td>
                        <td :class="cell" class="sm:pr-5">{{ row.change }}</td>
                    </tr>
                    <template v-if="open.includes(row.key)">
                        <tr v-for="child in row.children" :key="`${row.key}-${child.key}`" class="dre-row--child">
                            <th scope="row" class="break-words py-2 pl-9 pr-2 text-left font-medium sm:pl-12">{{ child.label }}</th>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                {{ child.amount }}
                                <span v-if="child.share !== '—'" class="block whitespace-normal text-xs sm:hidden">{{ child.share }} da receita</span>
                            </td>
                            <td class="hidden whitespace-nowrap px-3 py-2 text-right sm:table-cell">{{ child.share }}</td>
                            <td class="hidden whitespace-nowrap px-3 py-2 text-right sm:table-cell">{{ child.base }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right sm:pr-5">{{ child.change }}</td>
                        </tr>
                        <tr v-if="!row.children.length" class="dre-row--child">
                            <td colspan="5" class="py-2 pl-9 pr-3 sm:pl-12">Nenhuma conta neste tópico.</td>
                        </tr>
                    </template>
                </template>
            </tbody>
        </table>
    </section>
</template>
