<script setup>
import { ArrowUpTrayIcon } from '@heroicons/vue/24/outline';

defineProps({
    label: { type: String, default: 'Escolher arquivo' },
    accept: { type: String, default: null },
});

const emit = defineEmits(['change']);
</script>

<template>
    <label class="ui-upload">
        <ArrowUpTrayIcon class="mx-auto mb-1 h-5 w-5" aria-hidden="true" />
        {{ label }}
        <input type="file" class="sr-only" :accept="accept" @change="emit('change', $event)" />
    </label>
</template>
