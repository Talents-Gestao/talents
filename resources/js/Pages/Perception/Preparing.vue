<script setup>
/**
 * Página de espera do link dos colaboradores (PRD 7.14), enquanto o questionário da equipe não está pronto: layout do
 * login na marca do inquilino e o nome da empresa, sem vídeo, perguntas ou detalhe técnico.
 */
import { Head } from '@inertiajs/vue3';
import AuthStatusIcon from '@/Components/Auth/AuthStatusIcon.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';

defineProps({
    company: { type: Object, required: true },
});
</script>

<template>
    <Head :title="`${company.name} — questionário em preparação`" />

    <AuthStageLayout title="Questionário em preparação" :stage-link="false">
        <template #icon><AuthStatusIcon /></template>
        <p class="auth-card__text" data-testid="perception-preparing">Volte a este link mais tarde para contribuir com a {{ company.name }}.</p>
    </AuthStageLayout>
</template>
