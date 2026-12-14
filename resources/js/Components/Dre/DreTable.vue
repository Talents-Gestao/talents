<script setup>
import { ChevronRightIcon, InformationCircleIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';

/** A tabela única do modo «Ver DRE»: tópicos na ordem do demonstrativo, contas sob demanda e resultados em faixa. */
const props = defineProps({
    tables: { type: Object, required: true },
    columns: { type: String, required: true },
});
const emit = defineEmits(['update:columns', 'year']);

const OPTIONS = [
    { value: 'month', label: 'Mês', current: 'Mês atual', base: 'Mês anterior', change: 'vs. mês anterior' },
    { value: 'ytd', label: 'Acumulado do ano', current: 'Acumulado', base: 'Ano anterior', change: 'vs. ano anterior' },
    { value: 'last_year', label: 'Mesmo mês do ano anterior', current: 'Mês atual', base: 'Mesmo mês', change: 'vs. ano anterior' },
];
const option = computed(() => OPTIONS.find((o) => o.value === props.columns) ?? OPTIONS[0]);
const table = computed(() => props.tables[option.value.value]);

const open = ref([]);
const toggle = (key) => {
    open.value = open.value.includes(key) ? open.value.filter((k) => k !== key) : [...open.value, key];
};
const formula = ref(null);
</script>

<template>
    <section aria-label="Demonstrativo" class="surface-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-2.5 sm:px-4">
            <div class="flex flex-wrap gap-1" role="group" aria-label="Comparação">
                <button
                    v-for="o in OPTIONS"
                    :key="o.value"
                    type="button"
                    class="rounded-full border px-3 py-1 text-sm font-medium"
                    :class="columns === o.value ? 'border-talents-700 bg-talents-700 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                    :aria-pressed="columns === o.value"
                    @click="emit('update:columns', o.value)"
                >
                    {{ o.label }}
                </button>
            </div>
            <button type="button" class="text-sm font-medium text-talents-700 hover:underline" @click="emit('year')">Ver ano inteiro</button>
        </div>

        <p v-if="!table.base_has_data" class="border-b border-slate-100 px-3 py-1.5 text-xs text-slate-500 sm:px-4">Sem lançamentos em {{ table.base_title }} para comparar.</p>
        <p v-else-if="table.base_partial" class="border-b border-slate-100 px-3 py-1.5 text-xs text-slate-500 sm:px-4">Comparação parcial: faltam meses em {{ table.base_title }}.</p>

        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-600">
                <tr>
                    <th scope="col" class="px-3 py-2 text-left font-medium sm:px-4">Tópico</th>
                    <th scope="col" class="px-2 py-2 text-right font-medium" :title="table.current_title">{{ option.current }}</th>
                    <th scope="col" class="hidden px-2 py-2 text-right font-medium sm:table-cell" title="Quanto a linha representa da receita líquida do período">% da receita</th>
                    <th scope="col" class="hidden px-2 py-2 text-right font-medium sm:table-cell" :title="table.base_title">{{ option.base }}</th>
                    <th scope="col" class="px-3 py-2 text-right font-medium sm:px-4" :title="`Quanto mudou em relação a ${table.base_title}`">{{ option.change }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in table.rows" :key="row.key">
                    <tr
                        :data-row="row.key"
                        class="border-t"
                        :class="row.kind === 'subtotal' ? 'border-talents-200 bg-talents-50 font-semibold' : 'border-slate-100'"
                    >
                        <th scope="row" class="px-3 py-2.5 text-left font-[inherit] text-slate-900 sm:px-4">
                            <button
                                v-if="row.kind === 'group'"
                                type="button"
                                class="flex items-center gap-1 text-left font-medium"
                                :aria-expanded="open.includes(row.key)"
                                @click="toggle(row.key)"
                            >
                                <ChevronRightIcon class="h-4 w-4 shrink-0 text-slate-500 transition-transform motion-reduce:transition-none" :class="{ 'rotate-90': open.includes(row.key) }" aria-hidden="true" />
                                {{ row.label }}
                            </button>
                            <span v-else class="flex items-center gap-1">
                                {{ row.label }}
                                <button type="button" class="shrink-0 text-slate-500 hover:text-talents-700" :title="row.formula" :aria-label="`Como é calculado: ${row.formula}`" :aria-expanded="formula === row.key" @click="formula = formula === row.key ? null : row.key">
                                    <InformationCircleIcon class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </span>
                            <span v-if="formula === row.key" class="mt-1 block text-xs font-normal text-slate-600">{{ row.formula }}</span>
                        </th>
                        <td class="whitespace-nowrap px-2 py-2.5 text-right tabular-nums" :class="row.negative ? 'text-rose-700' : 'text-slate-900'">
                            {{ row.amount }}
                            <span v-if="row.share !== '—'" class="block text-xs font-normal text-slate-500 sm:hidden">{{ row.share }} da receita</span>
                        </td>
                        <td class="hidden whitespace-nowrap px-2 py-2.5 text-right tabular-nums text-slate-700 sm:table-cell">{{ row.share }}</td>
                        <td class="hidden whitespace-nowrap px-2 py-2.5 text-right tabular-nums sm:table-cell" :class="row.base_negative ? 'text-rose-700' : 'text-slate-700'">{{ row.base }}</td>
                        <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-700 sm:px-4">{{ row.change }}</td>
                    </tr>
                    <template v-if="open.includes(row.key)">
                        <tr v-for="child in row.children" :key="`${row.key}-${child.key}`" class="border-t border-slate-100 bg-slate-50/60 text-slate-700">
                            <th scope="row" class="break-words py-2 pl-8 pr-2 text-left font-normal sm:pl-10">{{ child.label }}</th>
                            <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums">
                                {{ child.amount }}
                                <span v-if="child.share !== '—'" class="block text-xs text-slate-500 sm:hidden">{{ child.share }} da receita</span>
                            </td>
                            <td class="hidden whitespace-nowrap px-2 py-2 text-right tabular-nums sm:table-cell">{{ child.share }}</td>
                            <td class="hidden whitespace-nowrap px-2 py-2 text-right tabular-nums sm:table-cell">{{ child.base }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums sm:px-4">{{ child.change }}</td>
                        </tr>
                        <tr v-if="!row.children.length" class="border-t border-slate-100 bg-slate-50/60">
                            <td colspan="5" class="py-2 pl-8 pr-3 text-slate-500 sm:pl-10">Nenhuma conta neste tópico.</td>
                        </tr>
                    </template>
                </template>
            </tbody>
        </table>
    </section>
</template>
