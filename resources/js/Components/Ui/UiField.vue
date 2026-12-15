<script setup>
defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    hint: { type: String, default: null },
    error: { type: String, default: null },
});
</script>

<template>
    <div>
        <label class="ui-label" :for="id">{{ label }}</label>
        <p v-if="hint" :id="`${id}-dica`" class="ui-hint mb-1">{{ hint }}</p>
        <slot />
        <p v-if="error" :id="`${id}-erro`" class="ui-error" role="alert">{{ error }}</p>
    </div>
</template>
