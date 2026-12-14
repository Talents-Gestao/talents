<script setup>
import AuthButton from '@/Components/Auth/AuthButton.vue';
import AuthField from '@/Components/Auth/AuthField.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const layout = ref(null);

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onError: () => layout.value?.fail(),
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <AuthStageLayout ref="layout" title="Confirmar senha">
        <Head title="Confirmar senha" />

        <p class="auth-card__text">
            Esta é uma área segura da aplicação. Confirme a sua senha antes de continuar.
        </p>

        <form @submit.prevent="submit">
            <AuthField
                id="password"
                v-model="form.password"
                type="password"
                label="Senha"
                autocomplete="current-password"
                autofocus
                :error="form.errors.password"
            />

            <AuthButton :loading="form.processing" loading-text="Confirmando…">Confirmar</AuthButton>
        </form>
    </AuthStageLayout>
</template>
