<script setup>
import { computed } from 'vue';
import AuthButton from '@/Components/Auth/AuthButton.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <AuthStageLayout title="Verificação de e-mail">
        <Head title="Verificação de e-mail" />

        <p class="auth-card__text">
            Obrigado por se cadastrar! Antes de começar, verifique o seu endereço de e-mail clicando
            no link que acabamos de enviar. Se não recebeu o e-mail, teremos prazer em enviar outro.
        </p>

        <div v-if="verificationLinkSent" class="auth-card__notice auth-card__notice--ok" role="status">
            Um novo link de verificação foi enviado para o e-mail informado no cadastro.
        </div>

        <form @submit.prevent="submit">
            <AuthButton :loading="form.processing">Reenviar e-mail de verificação</AuthButton>
        </form>

        <p class="mt-5 text-center">
            <Link :href="route('logout')" method="post" as="button" class="auth-card__link">Sair</Link>
        </p>
    </AuthStageLayout>
</template>
