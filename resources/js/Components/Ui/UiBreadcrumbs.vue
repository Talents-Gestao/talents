<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    /** [{ label, href? }]; o último é a tela atual. */
    items: { type: Array, required: true },
});
</script>

<template>
    <nav aria-label="Trilha" class="text-xs">
        <ol class="flex flex-wrap items-center gap-1.5">
            <li v-for="(item, index) in items" :key="item.label" class="flex items-center gap-1.5">
                <span v-if="index" aria-hidden="true">/</span>
                <Link v-if="item.href" :href="item.href" class="underline-offset-2 hover:underline">{{ item.label }}</Link>
                <span v-else class="font-bold" aria-current="page">{{ item.label }}</span>
            </li>
        </ol>
    </nav>
</template>
