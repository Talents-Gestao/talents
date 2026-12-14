<script setup>
/** Indicadores do DRE (cartões) e participação de cada linha de serviço na receita bruta do período. */
defineProps({
    indicators: { type: Object, required: true },
    revenueByLine: { type: Object, required: true },
    period: { type: Object, required: true },
});

const barWidth = (tenths) => `${Math.max(0, Math.min(100, (tenths ?? 0) / 10))}%`;
</script>

<template>
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div v-for="card in indicators.cards" :key="card.key" class="surface-card p-4">
            <p class="text-sm text-slate-600">{{ card.label }}</p>
            <p class="mt-1 break-words text-2xl font-semibold tabular-nums" :class="card.negative ? 'text-rose-700' : 'text-slate-900'">
                {{ card.value }}
            </p>
            <p class="mt-1 text-xs text-slate-500">{{ card.hint }}</p>
        </div>
    </div>

    <div class="surface-card overflow-hidden">
        <div class="border-b border-slate-100 px-4 py-3">
            <h3 class="text-sm font-semibold text-slate-900">Receita por linha de serviço</h3>
            <p class="text-xs text-slate-600">{{ period.title }} · participação sobre a receita bruta ({{ revenueByLine.total }})</p>
        </div>
        <ul class="divide-y divide-slate-100">
            <li v-for="line in revenueByLine.rows" :key="line.key" class="px-4 py-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                    <span class="font-medium text-slate-800">{{ line.label }}</span>
                    <span class="tabular-nums text-slate-700">{{ line.amount }} · <strong class="font-semibold">{{ line.share }}</strong></span>
                </div>
                <div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                    <div class="h-full rounded-full bg-talents-500" :style="{ width: barWidth(line.share_tenths) }" />
                </div>
            </li>
        </ul>
    </div>
</template>
