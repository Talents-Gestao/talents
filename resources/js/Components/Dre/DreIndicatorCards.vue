<script setup>
/** Indicadores do DRE (cartões). A participação por linha de serviço fica na seção de Receitas. */
defineProps({
    indicators: { type: Object, required: true },
});
</script>

<template>
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div v-for="card in indicators.cards" :key="card.key" class="surface-card p-4">
            <p class="text-sm text-slate-600">{{ card.label }}</p>
            <p class="mt-1 break-words text-xl font-semibold tabular-nums sm:text-2xl" :class="card.negative ? 'text-rose-700' : 'text-slate-900'">
                {{ card.value }}
            </p>
            <p class="mt-1 text-xs text-slate-500">{{ card.hint }}</p>
        </div>
    </div>
</template>
