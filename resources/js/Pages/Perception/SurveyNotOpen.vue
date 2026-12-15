<script setup>
/**
 * Link dos colaboradores (PRD 7.14) sem campanha NR-1 aberta, enquanto as 7 perguntas da equipe não estão prontas:
 * só a marca do inquilino, o nome da empresa e o aviso de que a pesquisa ainda não abriu.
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
    <Head :title="`${company.name} — pesquisa`" />

    <main class="flex min-h-screen items-center justify-center bg-black px-6 text-center text-white" data-testid="perception-survey-not-open">
        <div class="max-w-md">
            <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-14 w-auto object-contain brightness-0 invert sm:h-20" />
            <p v-else class="text-xl font-semibold">{{ brandName }}</p>
            <h1 class="mt-8 text-2xl font-semibold">A pesquisa ainda não foi aberta</h1>
            <p class="mt-3 text-white/70">Avisaremos quando estiver disponível. Obrigado por contribuir com a {{ company.name }}.</p>
        </div>
    </main>
</template>
