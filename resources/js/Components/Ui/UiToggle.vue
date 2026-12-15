<script setup>
defineProps({ label: { type: String, required: true } });

const model = defineModel({ type: Boolean, default: false });
</script>

<template>
    <label class="inline-flex items-center gap-2.5 text-sm">
        <button type="button" role="switch" class="ui-toggle" :aria-checked="model" :aria-label="label" @click="model = !model" />
        {{ label }}
    </label>
</template>
