<script setup>
/** Um comparativo do DRE (atual × base): valores, variação absoluta e percentual; sem base ou base zero = «—». */
defineProps({
    comparison: { type: Object, required: true },
});

const tone = (row) => {
    if (row.pct_tenths === null || row.diff_cents === null || row.diff_cents === 0) {
        return 'text-slate-600';
    }
    // Para receitas e lucros, subir é bom; para deduções, custos e despesas, subir é ruim.
    const good = ['revenue', 'net_revenue', 'gross_profit', 'profit_1', 'profit_2', 'net_profit'].includes(row.key);
    return (row.diff_cents > 0) === good ? 'text-emerald-700' : 'text-rose-700';
};
</script>

<template>
    <div class="surface-card overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3">
            <h3 class="text-sm font-semibold text-slate-900">{{ comparison.title }}</h3>
            <p class="text-xs text-slate-600">
                {{ comparison.current_title }} ({{ comparison.current_range }}) × {{ comparison.base_title }} ({{ comparison.base_range }})
            </p>
            <p v-if="!comparison.base_has_data" class="mt-1 text-xs text-amber-800">
                Sem lançamentos no período de comparação: as variações aparecem como «—».
            </p>
            <p v-else-if="comparison.base_partial" class="mt-1 text-xs text-amber-800">
                O período de comparação tem valores em {{ comparison.base_months_with_data }} dos meses comparados (base parcial).
            </p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm sm:min-w-[36rem]">
                <thead class="bg-slate-50 text-slate-700">
                    <tr>
                        <th scope="col" class="px-4 py-2 text-left font-medium">Linha</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Atual</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Comparação</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Variação</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">%</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in comparison.rows"
                        :key="row.key"
                        :class="row.kind === 'subtotal' ? 'border-y border-talents-100 bg-talents-50/60 font-semibold' : 'border-t border-slate-100'"
                    >
                        <th scope="row" class="px-4 py-2 text-left" :class="row.kind === 'subtotal' ? 'font-semibold text-slate-900' : 'font-normal text-slate-800'">
                            {{ row.label }}
                        </th>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums" :class="row.current_negative ? 'text-rose-700' : 'text-slate-800'">{{ row.current }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-600">{{ row.base }}</td>
                        <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums" :class="tone(row)">{{ row.diff }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums" :class="tone(row)">{{ row.pct }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
