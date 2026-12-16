<script setup>
import AuthStatusIcon from '@/Components/Auth/AuthStatusIcon.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({ message: String });
</script>

<template>
    <Head title="Pesquisa indisponível" />

    <AuthStageLayout title="Pesquisa indisponível" :stage-link="false">
        <template #icon><AuthStatusIcon /></template>
        <p class="auth-card__text">{{ message }}</p>
    </AuthStageLayout>
</template>
