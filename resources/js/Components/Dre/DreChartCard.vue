<script setup>
import { ChartBarIcon, TableCellsIcon } from '@heroicons/vue/24/outline';
import { ref } from 'vue';

/**
 * Quadro de um gráfico do DRE: título em forma de resposta, subtítulo, resumo em texto para leitor de tela,
 * esqueleto até o gráfico montar, estado vazio e, em «Ver dados», a tabela com os mesmos valores.
 */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    summary: { type: String, required: true },
    hasData: { type: Boolean, default: true },
    ready: { type: Boolean, default: false },
    canLaunch: { type: Boolean, default: false },
    /** Altura reservada do gráfico (evita salto ao carregar). */
    height: { type: Number, default: 280 },
});
const emit = defineEmits(['launch']);

const showData = ref(false);
</script>

<template>
    <figure class="dre-card dre-chart" :aria-label="title">
        <header class="dre-chart__head">
            <div class="min-w-0">
                <figcaption class="dre-chart__title">{{ title }}</figcaption>
                <p v-if="subtitle" class="dre-chart__subtitle">{{ subtitle }}</p>
            </div>
            <button
                v-if="hasData"
                type="button"
                class="dre-link shrink-0"
                :aria-expanded="showData"
                @click="showData = !showData"
            >
                <component :is="showData ? ChartBarIcon : TableCellsIcon" class="h-4 w-4" aria-hidden="true" />
                {{ showData ? 'Ver gráfico' : 'Ver dados' }}
            </button>
        </header>

        <div v-if="!hasData" class="dre-chart__empty" :style="{ minHeight: `${Math.min(height, 220)}px` }">
            <span class="dre-chart__empty-icon"><ChartBarIcon class="h-6 w-6" aria-hidden="true" /></span>
            <p class="font-semibold text-[rgb(var(--ui-ink))]">Lance os valores do mês para ver este gráfico</p>
            <button v-if="canLaunch" type="button" class="dre-link mt-1" @click="emit('launch')">Lançar valores</button>
        </div>

        <template v-else>
            <div v-show="!showData">
                <div class="relative" role="img" :aria-label="summary">
                    <div v-if="!ready" class="dre-chart__skeleton" :style="{ height: `${height}px` }" aria-hidden="true">
                        <span v-for="n in 5" :key="n" :style="{ width: `${90 - n * 12}%` }" />
                    </div>
                    <div :class="{ 'dre-chart__loading': !ready }" aria-hidden="true">
                        <slot />
                    </div>
                </div>
                <slot name="after" />
            </div>
            <div v-if="showData" class="dre-chart__data">
                <slot name="data" />
            </div>
        </template>
    </figure>
</template>
