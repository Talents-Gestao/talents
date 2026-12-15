<script setup>
defineProps({
    label: { type: String, required: true },
    radio: { type: Boolean, default: false },
    value: { type: [String, Number, Boolean], default: true },
});

const model = defineModel({ type: [Boolean, String, Number, Array], default: false });
</script>

<template>
    <label class="inline-flex items-center gap-2.5 text-sm">
        <input v-if="radio" v-model="model" type="radio" class="ui-check" :value="value" />
        <input v-else v-model="model" type="checkbox" class="ui-check rounded-[5px]" :value="value" />
        {{ label }}
    </label>
</template>
