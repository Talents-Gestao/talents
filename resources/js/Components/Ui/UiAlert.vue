<script setup>
import { UI_TONES } from '@/Components/Ui/uiTones';

defineProps({ tone: { type: String, default: 'info' } });
</script>

<template>
    <div class="ui-alert" :class="UI_TONES[tone].class" :role="tone === 'danger' ? 'alert' : 'status'">
        <component :is="UI_TONES[tone].icon" class="h-5 w-5 shrink-0" aria-hidden="true" />
        <div><slot /></div>
    </div>
</template>
