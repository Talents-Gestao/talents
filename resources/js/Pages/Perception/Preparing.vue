<script setup>
/**
 * Página de espera do link dos colaboradores (PRD 7.14), enquanto o questionário da equipe não está pronto: só a marca
 * do inquilino e o nome da empresa, sem vídeo, perguntas ou detalhe técnico.
 */
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';

defineProps({
    company: { type: Object, required: true },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
</script>

<template>
    <Head :title="`${company.name} — questionário em preparação`" />

    <main class="flex min-h-screen items-center justify-center bg-black px-6 text-center text-white" data-testid="perception-preparing">
        <div class="max-w-md">
            <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-14 w-auto object-contain brightness-0 invert sm:h-20" />
            <p v-else class="text-xl font-semibold">{{ brandName }}</p>
            <h1 class="mt-8 text-2xl font-semibold">Questionário em preparação</h1>
            <p class="mt-3 text-white/70">Volte a este link mais tarde para contribuir com a {{ company.name }}.</p>
        </div>
    </main>
</template>
