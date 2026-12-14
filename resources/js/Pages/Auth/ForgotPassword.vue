<script setup>
import AuthButton from '@/Components/Auth/AuthButton.vue';
import AuthField from '@/Components/Auth/AuthField.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    status: {
        type: String,
    },
});

const layout = ref(null);
const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'), {
        onError: () => layout.value?.fail(),
    });
};
</script>

<template>
    <AuthStageLayout ref="layout" title="Esqueceu a senha?">
        <Head title="Esqueci a senha" />

        <p class="auth-card__text">
            Sem problema. Informe o seu e-mail e enviaremos um link para redefinir a senha e
            escolher uma nova.
        </p>

        <div v-if="status" class="auth-card__notice auth-card__notice--ok" role="status">
            {{ status }}
        </div>

        <form @submit.prevent="submit">
            <AuthField
                id="email"
                v-model="form.email"
                type="email"
                label="E-mail"
                autocomplete="username"
                autofocus
                :error="form.errors.email"
            />

            <AuthButton :loading="form.processing">Enviar link de redefinição</AuthButton>
        </form>

        <p class="mt-5 text-center">
            <Link :href="route('login')" class="auth-card__link">Voltar para o login</Link>
        </p>
    </AuthStageLayout>
</template>
