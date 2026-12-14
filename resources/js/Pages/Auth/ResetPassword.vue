<script setup>
import AuthButton from '@/Components/Auth/AuthButton.vue';
import AuthField from '@/Components/Auth/AuthField.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const layout = ref(null);

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onError: () => layout.value?.fail(),
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <AuthStageLayout ref="layout" title="Redefinir senha">
        <Head title="Redefinir senha" />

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

            <AuthField
                id="password"
                v-model="form.password"
                type="password"
                label="Senha"
                autocomplete="new-password"
                :error="form.errors.password"
            />

            <AuthField
                id="password_confirmation"
                v-model="form.password_confirmation"
                type="password"
                label="Confirmar senha"
                autocomplete="new-password"
                :error="form.errors.password_confirmation"
            />

            <AuthButton :loading="form.processing" loading-text="Salvando…">Redefinir senha</AuthButton>
        </form>
    </AuthStageLayout>
</template>
