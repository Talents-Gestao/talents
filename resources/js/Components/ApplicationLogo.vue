<script setup>
/**
 * Logo da organização do inquilino: a da Talents na raiz; no inquilino (ex.: PASSEG) a logo dele
 * ou, sem logo cadastrada, o nome em texto. Nunca a logo da Talents fora da Talents.
 */
defineOptions({ inheritAttrs: false });
</script>

<template>
    <img
        v-if="$orgLogo"
        v-bind="$attrs"
        :src="$orgLogo"
        :alt="$org"
        class="block w-auto max-w-full object-contain"
    />
    <span
        v-else
        v-bind="$attrs"
        class="flex items-center justify-center text-center text-2xl font-bold leading-none tracking-tight text-talents-700"
        style="height: auto"
    >{{ $org }}</span>
</template>
