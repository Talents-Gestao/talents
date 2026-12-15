<script setup>
import { UI_TONES } from '@/Components/Ui/uiTones';

defineProps({ tone: { type: String, default: 'neutral' } });
</script>

<template>
    <span class="ui-badge" :class="UI_TONES[tone].class">
        <component :is="UI_TONES[tone].icon" class="h-3 w-3" aria-hidden="true" />
        <slot />
    </span>
</template>
