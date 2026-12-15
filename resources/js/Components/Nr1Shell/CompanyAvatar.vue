<script setup>
import { computed } from 'vue';

/** Monograma quadrado arredondado: as iniciais da empresa sobre o gradiente da marca. */
const props = defineProps({
    name: { type: String, required: true },
    size: { type: Number, default: 46 },
    /** Marcação «Cliente PASSEG» (admin da Talents): true = verde, false = roxo; nulo = cor padrão da marca. */
    passeg: { type: Boolean, default: null },
});

const initials = computed(() => {
    const words = props.name.replace(/\(.*?\)/g, '').trim().split(/\s+/).filter((word) => word.length > 2 || /^[A-Za-zÀ-ÿ]/.test(word));
    const letters = words.length > 1 ? words[0][0] + words[1][0] : (words[0] ?? '?').slice(0, 2);

    return letters.toUpperCase();
});
</script>

<template>
    <span class="n1-avatar" :class="passeg === null ? '' : (passeg ? 'n1-avatar--passeg' : 'n1-avatar--talents')" :style="{ width: size + 'px', height: size + 'px', fontSize: Math.round(size * 0.38) + 'px' }" aria-hidden="true">
        {{ initials }}
    </span>
</template>
