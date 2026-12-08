<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    message: { type: String, required: true },
});
</script>

<template>
    <Head title="Acompanhamento indisponível" />

    <div class="app-shell flex min-h-screen flex-col items-center justify-center px-4 text-center text-slate-900">
        <div class="surface-glass max-w-md px-8 py-10">
            <ApplicationLogo class="mx-auto h-14 w-auto" />
            <h1 class="mt-6 text-xl font-semibold text-slate-900">Pesquisa indisponível</h1>
            <p class="mt-3 text-sm text-slate-600">{{ message }}</p>
        </div>
    </div>
</template>
