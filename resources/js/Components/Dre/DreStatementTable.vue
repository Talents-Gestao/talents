<script setup>
import { ref } from 'vue';

/** Demonstrativo do DRE na ordem fixa: grupos (com as contas abertas), subtotais em destaque, AV% e AH%. */
defineProps({
    report: { type: Object, required: true },
    baseLabel: { type: String, default: 'Base' },
});

const showAccounts = ref(true);
</script>

<template>
    <div class="surface-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
            <div class="min-w-0">
                <h3 class="text-sm font-semibold text-slate-900">Demonstração do resultado</h3>
                <p class="text-xs text-slate-600">
                    AV% sobre a receita líquida · AH% sobre {{ report.period.base_title }} ({{ report.period.base_range }})
                </p>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input v-model="showAccounts" type="checkbox" class="rounded border-slate-300 text-talents-600 focus:ring-talents-500">
                Mostrar contas
            </label>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm sm:min-w-[36rem]">
                <thead class="bg-slate-50 text-slate-700">
                    <tr>
                        <th scope="col" class="px-4 py-2 text-left font-medium">Linha</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">Valor</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">AV%</th>
                        <th scope="col" class="px-3 py-2 text-right font-medium">{{ baseLabel }}</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">AH%</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="row in report.statement" :key="row.key">
                        <tr
                            :class="row.kind === 'subtotal'
                                ? 'border-y border-talents-100 bg-talents-50/60 font-semibold text-slate-900'
                                : 'border-t border-slate-100 font-medium text-slate-800'"
                        >
                            <th scope="row" class="px-4 py-2 text-left" :class="row.kind === 'subtotal' ? 'font-semibold' : 'font-medium'">
                                {{ row.label }}
                            </th>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums" :class="{ 'text-rose-700': row.negative }">
                                {{ row.amount }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-600">{{ row.av }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-600">{{ row.base_amount }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-slate-600">{{ row.ah }}</td>
                        </tr>
                        <template v-if="showAccounts">
                            <tr v-for="child in row.children" :key="`${row.key}-${child.id}`" class="text-slate-600">
                                <th scope="row" class="py-1.5 pl-9 pr-4 text-left font-normal">{{ child.label }}</th>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">{{ child.amount }}</td>
                                <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">{{ child.av }}</td>
                                <td class="px-3 py-1.5" />
                                <td class="px-4 py-1.5" />
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</template>
