<script setup>
/**
 * Avisos do link dos colaboradores (PRD 7.14): pesquisa ainda não aberta, encerrada, só por convite ou link
 * indisponível. Só a marca do inquilino, o nome da empresa (quando há) e o aviso; nada técnico.
 */
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';

const props = defineProps({
    company: { type: Object, default: null },
    title: { type: String, required: true },
    message: { type: String, required: true },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const pageTitle = computed(() => (props.company ? `${props.company.name} — pesquisa` : props.title));
</script>

<template>
    <Head :title="pageTitle" />

    <main class="flex min-h-screen items-center justify-center bg-black px-6 text-center text-white" data-testid="perception-employee-notice">
        <div class="max-w-md">
            <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-14 w-auto object-contain brightness-0 invert sm:h-20" />
            <p v-else class="text-xl font-semibold">{{ brandName }}</p>
            <h1 class="mt-8 text-2xl font-semibold">{{ title }}</h1>
            <p class="mt-3 text-white/70">{{ message }}</p>
        </div>
    </main>
</template>
