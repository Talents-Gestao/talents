<script setup>
defineProps({ lines: { type: Number, default: 3 } });
</script>

<template>
    <div class="space-y-2.5" role="status" aria-label="Carregando">
        <div v-for="n in lines" :key="n" class="ui-skeleton" :style="{ width: n % 2 ? '85%' : '100%' }" />
    </div>
</template>
