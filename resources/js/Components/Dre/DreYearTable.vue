<script setup>
/** O ano inteiro, só leitura: a única visão com doze colunas, rolando dentro do quadro. */
defineProps({
    data: { type: Object, default: null },
});
const emit = defineEmits(['back']);
</script>

<template>
    <section aria-label="Ano inteiro" class="surface-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-2.5 sm:px-4">
            <h2 class="text-sm font-semibold text-slate-900">Ano inteiro{{ data ? ` de ${data.year}` : '' }} (só leitura)</h2>
            <button type="button" class="text-sm font-medium text-talents-700 hover:underline" @click="emit('back')">Voltar ao mês</button>
        </div>
        <p v-if="!data" class="px-4 py-6 text-sm text-slate-500" role="status">Carregando…</p>
        <div v-else class="overflow-x-auto" tabindex="0" role="region" :aria-label="`Demonstrativo de ${data.year}, mês a mês`">
            <table class="min-w-full border-separate border-spacing-0 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th scope="col" class="sticky left-0 z-10 border-b border-slate-200 bg-slate-50 px-3 py-2 text-left font-medium">Tópico</th>
                        <th v-for="m in data.months" :key="m" scope="col" class="border-b border-slate-200 px-3 py-2 text-right font-medium">{{ m }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in data.rows" :key="row.key" :class="row.kind === 'subtotal' ? 'bg-talents-50 font-semibold' : 'bg-white'">
                        <th scope="row" class="sticky left-0 z-10 max-w-[10rem] border-b border-slate-100 bg-inherit px-3 py-2 text-left font-[inherit] text-slate-900 sm:max-w-none sm:whitespace-nowrap">{{ row.label }}</th>
                        <td v-for="(value, i) in row.values" :key="i" class="whitespace-nowrap border-b border-slate-100 px-3 py-2 text-right tabular-nums" :class="value.negative ? 'text-rose-700' : 'text-slate-800'">{{ value.amount }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
