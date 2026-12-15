<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    variant: { type: String, default: 'primary' },
    small: { type: Boolean, default: false },
    type: { type: String, default: 'button' },
    href: { type: String, default: null },
    disabled: { type: Boolean, default: false },
});

const VARIANTS = {
    primary: 'ui-btn--primary',
    secondary: 'ui-btn--secondary',
    ghost: 'ui-btn--ghost',
    danger: 'ui-btn--danger',
    light: 'ui-btn--light',
    icon: 'ui-btn--icon',
};

const classes = computed(() => ['ui-btn', VARIANTS[props.variant], props.small && 'ui-btn--sm']);
</script>

<template>
    <Link v-if="href" :href="href" :class="classes"><slot /></Link>
    <button v-else :type="type" :disabled="disabled" :class="classes"><slot /></button>
</template>
