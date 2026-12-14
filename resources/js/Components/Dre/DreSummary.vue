<script setup>
import { ChevronDownIcon } from '@heroicons/vue/24/outline';
import { ref } from 'vue';

/** Resumo do mês: quatro cartões e, recolhidos, os demais indicadores e a participação por linha de serviço. */
defineProps({
    cards: { type: Array, required: true },
    more: { type: Array, required: true },
    revenueByLine: { type: Object, required: true },
});

const open = ref(false);
</script>

<template>
    <section aria-label="Resumo">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="card in cards" :key="card.key" class="surface-card px-4 py-3">
                <p class="text-sm text-slate-600">{{ card.label }}</p>
                <p class="mt-1 break-words text-lg font-semibold tabular-nums sm:text-2xl" :class="card.negative ? 'text-rose-700' : 'text-slate-900'">{{ card.value }}</p>
            </div>
        </div>

        <button type="button" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-talents-700 hover:underline" :aria-expanded="open" @click="open = !open">
            Mais indicadores
            <ChevronDownIcon class="h-4 w-4 transition-transform motion-reduce:transition-none" :class="{ 'rotate-180': open }" aria-hidden="true" />
        </button>

        <div v-if="open" class="surface-card mt-2 grid gap-5 p-4 lg:grid-cols-2">
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div v-for="card in more" :key="card.key">
                    <dt class="text-xs text-slate-600">{{ card.label }}</dt>
                    <dd class="text-base font-semibold tabular-nums" :class="card.negative ? 'text-rose-700' : 'text-slate-900'">{{ card.value }}</dd>
                    <dd class="text-xs text-slate-500">{{ card.hint }}</dd>
                </div>
            </dl>
            <div>
                <h3 class="text-xs text-slate-600">Participação por linha de serviço</h3>
                <ul class="mt-2 space-y-2">
                    <li v-for="line in revenueByLine.rows" :key="line.key">
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="min-w-0 break-words text-slate-800">{{ line.label }}</span>
                            <span class="whitespace-nowrap tabular-nums text-slate-700">{{ line.amount }} · <strong>{{ line.share }}</strong></span>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-slate-100" aria-hidden="true">
                            <div class="h-1.5 rounded-full bg-talents-500" :style="{ width: `${(line.share_tenths ?? 0) / 10}%` }" />
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
