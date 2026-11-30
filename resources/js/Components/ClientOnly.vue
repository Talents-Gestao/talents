<script setup>
import { onMounted, ref } from 'vue';

/**
 * Renderiza o conteúdo só no navegador, depois de montar. No SSR (e no render de hidratação)
 * sai um comentário vazio, então servidor e cliente geram a mesma árvore.
 */
const mounted = ref(false);

onMounted(() => {
    mounted.value = true;
});
</script>

<template>
    <slot v-if="mounted" />
</template>
