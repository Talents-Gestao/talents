<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';

const props = defineProps({
    company: { type: Object, required: true },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
</script>

<template>
    <Head title="Obrigado!" />

    <main class="flex min-h-screen items-center justify-center bg-gradient-to-b from-neutral-950 via-black to-neutral-950 px-4 py-12">
        <section class="perception-thanks w-full max-w-[560px] rounded-[28px] bg-white px-8 py-12 text-center shadow-2xl sm:px-12">
            <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-10 w-auto max-w-[180px] object-contain" />
            <div class="mx-auto mt-8 flex h-14 w-14 items-center justify-center rounded-full bg-talents-50 text-talents-700">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5" />
                </svg>
            </div>
            <h1 class="mt-6 text-2xl font-semibold text-slate-900 sm:text-3xl">Obrigado por responder!</h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600">
                Suas respostas são anônimas e ajudam a {{ company.name }} a cuidar melhor do ambiente de trabalho.
            </p>
            <p class="mt-8 text-sm text-slate-400">Você já pode fechar esta página.</p>
        </section>
    </main>
</template>

<style scoped>
.perception-thanks {
    animation: thanks-in 500ms cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes thanks-in {
    from {
        opacity: 0;
        transform: scale(0.98);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}
@media (prefers-reduced-motion: reduce) {
    .perception-thanks {
        animation: none;
    }
}
</style>
