<script setup>
import AuthButton from '@/Components/Auth/AuthButton.vue';
import AuthField from '@/Components/Auth/AuthField.vue';
import Checkbox from '@/Components/Checkbox.vue';
import AuthStageLayout from '@/Layouts/AuthStageLayout.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, onMounted, ref } from 'vue';

const props = defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    sessionExpired: {
        type: Boolean,
        default: false,
    },
    portal: {
        type: Object,
        default: null,
    },
});

/** Mantém o aviso mesmo depois de limpar o query param da URL. */
const showExpiredNotice = ref(props.sessionExpired);
const expiredModalVisible = ref(false);

onMounted(() => {
    if (!props.sessionExpired) {
        return;
    }

    // Abre o modal após o paint — evita conflito com autofocus do e-mail no <dialog>.
    nextTick(() => {
        expiredModalVisible.value = true;
    });
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const layout = ref(null);

const loginRoute = () =>
    props.portal?.slug
        ? route('portal.login', { slug: props.portal.slug })
        : route('login');

const submit = () => {
    const url = props.portal?.slug
        ? route('portal.login.store', { slug: props.portal.slug })
        : route('login');

    const animate = !matchMedia('(prefers-reduced-motion: reduce)').matches;

    form.post(url, {
        // A saída (borboleta voando) é desenhada pelo navegador sobre a troca de página: não atrasa o redirecionamento.
        viewTransition: animate ? cleanUpTransition : false,
        onBefore: () => {
            if (animate) {
                document.documentElement.classList.add('auth-vt');
            }
        },
        onBeforeUpdate: (next) => {
            if (animate && next.component !== 'Auth/Login') {
                document.documentElement.classList.add('auth-leaving');
            }
        },
        onError: () => layout.value?.fail(),
        onFinish: () => form.reset('password'),
    });
};

const cleanUpTransition = (transition) => {
    transition.finished.finally(() => {
        document.documentElement.classList.remove('auth-vt', 'auth-leaving');
    });
};

const dismissExpiredNotice = () => {
    expiredModalVisible.value = false;
    showExpiredNotice.value = false;

    if (window.location.search.includes('session_expired')) {
        window.history.replaceState({}, '', loginRoute());
    }
};
</script>

<template>
    <AuthStageLayout ref="layout" title="Entre na sua conta" greeting :portal="portal">
        <Head title="Entrar" />

        <Modal
            :show="expiredModalVisible"
            max-width="md"
            @close="dismissExpiredNotice"
        >
            <div class="p-6">
                <h2 class="text-lg font-semibold text-gray-900">
                    Sessão expirada
                </h2>
                <p class="mt-3 text-sm text-gray-600">
                    A sua sessão expirou por inatividade. É necessário fazer
                    login novamente para continuar.
                </p>
                <div class="mt-6 flex justify-end">
                    <PrimaryButton type="button" @click="dismissExpiredNotice">
                        Entendi
                    </PrimaryButton>
                </div>
            </div>
        </Modal>

        <div
            v-if="showExpiredNotice"
            class="auth-card__notice auth-card__notice--warn"
            role="status"
        >
            A sua sessão expirou por inatividade. Faça login novamente para
            continuar.
        </div>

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
                :autofocus="!sessionExpired"
                :error="form.errors.email"
            />

            <AuthField
                id="password"
                v-model="form.password"
                type="password"
                label="Senha"
                autocomplete="current-password"
                :error="form.errors.password"
            />

            <div class="auth-card__row">
                <label class="relative z-10 flex min-h-[44px] items-center">
                    <Checkbox name="remember" v-model:checked="form.remember" />
                    <span class="ms-2 text-sm text-gray-600">Lembrar-me</span>
                </label>

                <Link v-if="canResetPassword" :href="route('password.request')" class="auth-card__link">
                    Esqueceu a senha?
                </Link>
            </div>

            <AuthButton :loading="form.processing" loading-text="Entrando…">Entrar</AuthButton>
        </form>
    </AuthStageLayout>
</template>
