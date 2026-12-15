<script setup>
const model = defineModel({ type: String, default: '' });
</script>

<template>
    <textarea v-model="model" class="ui-input" />
</template>
