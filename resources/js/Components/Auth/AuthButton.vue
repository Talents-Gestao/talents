<script setup>
/** Botão principal: efeito magnético no mouse, brilho e estado de carregamento anunciado. */
import { ref } from 'vue';

const props = defineProps({
    loading: { type: Boolean, default: false },
    loadingText: { type: String, default: 'Enviando…' },
});

const button = ref(null);

const onPointerMove = (event) => {
    if (event.pointerType !== 'mouse' || props.loading || matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    const box = button.value.getBoundingClientRect();
    const x = (event.clientX - box.left - box.width / 2) * 0.08;
    const y = (event.clientY - box.top - box.height / 2) * 0.25;
    button.value.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px)`;
};

const onPointerLeave = () => {
    button.value.style.transform = '';
};
</script>

<template>
    <button
        ref="button"
        type="submit"
        class="auth-button"
        :class="{ 'is-loading': loading }"
        :disabled="loading"
        :aria-busy="loading"
        @pointermove="onPointerMove"
        @pointerleave="onPointerLeave"
    >
        <span v-if="loading" class="auth-button__spinner" aria-hidden="true" />
        <span><slot /></span>
    </button>
    <span class="sr-only" role="status">{{ loading ? loadingText : '' }}</span>
</template>
