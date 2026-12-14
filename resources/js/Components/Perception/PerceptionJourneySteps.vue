<script setup>
/**
 * Barra de progresso da jornada por link da empresa (PRD 7.14): Vídeo → Perguntas → Pesquisa. Só mostra onde a pessoa
 * está; não guarda nada. Fundo escuro translúcido, para ficar legível sobre o vídeo, o fundo preto e o cartão.
 */
import { computed } from 'vue';
import { JOURNEY_STEPS } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    /** Posição atual: 0 vídeo, 1 perguntas, 2 pesquisa. */
    current: { type: Number, default: 0 },
});

const items = computed(() => JOURNEY_STEPS.map((label, index) => ({
    label,
    state: index < props.current ? 'done' : index === props.current ? 'current' : 'todo',
})));
</script>

<template>
    <nav class="bg-black/70 px-4 py-2.5 text-white backdrop-blur-sm" aria-label="Etapas" data-testid="journey-steps">
        <ol class="mx-auto flex max-w-[720px] items-center gap-2 text-xs font-semibold sm:gap-3">
            <li
                v-for="(item, index) in items"
                :key="item.label"
                class="flex flex-1 flex-col gap-1.5"
                :aria-current="item.state === 'current' ? 'step' : undefined"
                :data-state="item.state"
            >
                <span class="h-1 rounded-full" :class="item.state === 'todo' ? 'bg-white/20' : 'bg-white'" aria-hidden="true" />
                <span :class="item.state === 'todo' ? 'text-white/60' : 'text-white'">{{ index + 1 }}. {{ item.label }}</span>
            </li>
        </ol>
    </nav>
</template>
