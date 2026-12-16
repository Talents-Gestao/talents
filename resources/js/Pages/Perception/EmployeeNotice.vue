<script setup>
/**
 * Avisos do link dos colaboradores (PRD 7.14): pesquisa ainda não aberta, encerrada, só por convite ou link
 * indisponível. No layout do login (palco na marca do inquilino) com o aviso no cartão; nada técnico.
 */
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthStatusIcon from '@/Components/Auth/AuthStatusIcon.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';

const props = defineProps({
    company: { type: Object, default: null },
    title: { type: String, required: true },
    message: { type: String, required: true },
});

const pageTitle = computed(() => (props.company ? `${props.company.name} — pesquisa` : props.title));
</script>

<template>
    <Head :title="pageTitle" />

    <AuthStageLayout :title="title" :stage-link="false">
        <template #icon><AuthStatusIcon /></template>
        <p class="auth-card__text" data-testid="perception-employee-notice">{{ message }}</p>
    </AuthStageLayout>
</template>
