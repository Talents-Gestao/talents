<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Abas do DRE: demonstrativo, lançamentos e plano de contas. */
const tabs = computed(() =>
    [
        { name: 'admin.financeiro.dre.index', label: 'Demonstrativo' },
        { name: 'admin.financeiro.dre.lancamentos.index', label: 'Lançamentos' },
        { name: 'admin.financeiro.dre.contas.index', label: 'Plano de contas' },
    ].filter((tab) => route().has(tab.name)),
);
</script>

<template>
    <nav aria-label="Seções do DRE" class="-mb-px flex gap-1 overflow-x-auto border-b border-slate-200">
        <Link
            v-for="tab in tabs"
            :key="tab.name"
            :href="route(tab.name)"
            class="whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium transition"
            :class="route().current(tab.name)
                ? 'border-talents-600 text-talents-700'
                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-slate-900'"
            :aria-current="route().current(tab.name) ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
