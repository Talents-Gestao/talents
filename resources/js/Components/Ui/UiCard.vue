<script setup>
defineProps({
    title: { type: String, default: null },
    /** Sem o respiro interno (tabelas e listas). */
    flush: { type: Boolean, default: false },
});
</script>

<template>
    <section class="ui-card" :class="flush ? 'overflow-hidden' : 'ui-card__body'">
        <h2 v-if="title" class="ui-section-title mb-3" :class="flush ? 'px-5 pt-5' : ''">{{ title }}</h2>
        <slot />
    </section>
</template>
