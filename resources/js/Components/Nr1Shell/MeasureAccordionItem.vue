<script setup>
import DimensionBadge from './DimensionBadge.vue';
import LevelPill from './LevelPill.vue';

/**
 * Medida do plano de ação em accordion (somente leitura): o cabeçalho mostra o fator/dimensão e a faixa; aberto, só o
 * texto da ação a ser realizada. <details>/<summary> nativo: teclado e leitor de tela sem JS.
 */
defineProps({
    measure: { type: Object, required: true },
});
</script>

<template>
    <details class="n1-acc" data-measure-accordion>
        <summary class="n1-acc-head">
            <span class="n1-acc-title">
                <DimensionBadge :title="measure.factor_label" :size="26" />
                <span>{{ measure.factor_label }}</span>
            </span>
            <span class="n1-acc-side">
                <LevelPill v-if="measure.risk_level && measure.band_label" :risk="measure.risk_level" :label="measure.band_label" />
                <svg class="n1-acc-caret" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M5 8l5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </span>
        </summary>
        <div class="n1-acc-body">
            <span class="n1-cap">Ação a ser realizada</span>
            <p>{{ measure.measure_description }}</p>
        </div>
    </details>
</template>
