<script setup>
import AuthStatusIcon from '@/Components/Auth/AuthStatusIcon.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({ surveyTitle: String });
</script>

<template>
    <Head title="Obrigado" />

    <AuthStageLayout title="Obrigado!" :stage-link="false">
        <template #icon><AuthStatusIcon kind="ok" /></template>
        <p class="auth-card__text">
            Suas respostas foram registradas de forma anônima para a pesquisa
            <strong>{{ surveyTitle }}</strong>.
        </p>
        <p class="auth-card__text">Você pode fechar esta página.</p>
    </AuthStageLayout>
</template>
