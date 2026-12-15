<script setup>
import { InboxIcon } from '@heroicons/vue/24/outline';

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: null },
});
</script>

<template>
    <div class="ui-empty">
        <span class="ui-empty__icon"><InboxIcon class="h-6 w-6" aria-hidden="true" /></span>
        <p class="font-semibold">{{ title }}</p>
        <p v-if="description">{{ description }}</p>
        <div v-if="$slots.default" class="mt-3 flex justify-center gap-2"><slot /></div>
    </div>
</template>
