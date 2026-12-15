<script setup>
defineProps({
    title: { type: String, required: true },
    kicker: { type: String, default: null },
    subtitle: { type: String, default: null },
});
</script>

<template>
    <div class="ui-banner">
        <div class="ui-banner__text">
            <slot name="before" />
            <p v-if="kicker" class="ui-banner__kicker">{{ kicker }}</p>
            <h1 class="ui-banner__title">{{ title }}</h1>
            <p v-if="subtitle" class="ui-banner__subtitle">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.default" class="ui-banner__actions"><slot /></div>
    </div>
</template>
