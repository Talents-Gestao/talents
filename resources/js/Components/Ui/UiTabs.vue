<script setup>
defineProps({
    /** [{ id, label }] */
    items: { type: Array, required: true },
});

const model = defineModel({ type: String, required: true });
</script>

<template>
    <div class="ui-tabs" role="tablist">
        <button
            v-for="item in items"
            :key="item.id"
            type="button"
            role="tab"
            class="ui-tab"
            :aria-selected="model === item.id"
            @click="model = item.id"
        >
            {{ item.label }}
        </button>
    </div>
</template>
