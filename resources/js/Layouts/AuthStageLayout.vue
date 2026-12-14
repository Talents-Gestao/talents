<script setup>
/**
 * Layout das telas de autenticação: palco interativo e cartão do formulário. O GuestLayout continua para as
 * demais telas (MFA, escolha de workspace, assinatura pública de feedback).
 */
import '../../css/auth-stage.css';
import AuthStage from '@/Components/Auth/AuthStage.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { greetingFor } from '@/utils/authStage';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, provide, ref } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    greeting: { type: Boolean, default: false },
    portal: { type: Object, default: null },
});

const page = usePage();
/** O palco é da Talents; nos demais inquilinos vale o layout neutro. */
const staged = computed(() => page.props.tenant?.is_default !== false);

const stage = ref(null);
const card = ref(null);
const privacy = ref('open');
const shaking = ref(false);
const hello = ref('');
let motion = false;
let shakeTimer = 0;

provide('setAuthPrivacy', (state) => (privacy.value = state));

onMounted(() => {
    motion = !matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (props.greeting) {
        hello.value = greetingFor(new Date().getHours());
    }
});

onBeforeUnmount(() => window.clearTimeout(shakeTimer));

const resting = () => {
    card.value?.style.removeProperty('--rx');
    card.value?.style.removeProperty('--ry');
};

/** Luz que segue o cursor e inclinação de até 3 graus, parada enquanto um campo está em foco. */
const onPointerMove = (event) => {
    if (!motion || event.pointerType === 'touch' || !card.value) {
        return;
    }
    const box = card.value.getBoundingClientRect();
    card.value.style.setProperty('--mx', `${event.clientX - box.left}px`);
    card.value.style.setProperty('--my', `${event.clientY - box.top}px`);

    if (card.value.querySelector('input:focus')) {
        resting();

        return;
    }
    const x = (event.clientX - box.left) / box.width - 0.5;
    const y = (event.clientY - box.top) / box.height - 0.5;
    card.value.style.setProperty('--rx', `${(-y * 3).toFixed(2)}deg`);
    card.value.style.setProperty('--ry', `${(x * 3).toFixed(2)}deg`);
};

defineExpose({
    /** Resposta visual a um envio recusado; a mensagem em si vem do campo. */
    fail() {
        stage.value?.alert();
        if (!motion) {
            return;
        }
        shaking.value = false;
        window.clearTimeout(shakeTimer);
        requestAnimationFrame(() => (shaking.value = true));
        shakeTimer = window.setTimeout(() => (shaking.value = false), 500);
    },
});
</script>

<template>
    <div v-if="staged" class="auth">
        <Head>
            <link rel="preconnect" href="https://fonts.googleapis.com" />
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
            <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
        </Head>

        <AuthStage ref="stage" :privacy="privacy" :show-link="!portal" />

        <main class="auth__panel" @pointermove="onPointerMove" @pointerleave="resting">
            <div ref="card" class="auth-card" :class="{ 'is-shaking': shaking }" @focusin="resting">
                <p v-if="greeting" class="auth-card__hello">{{ hello }}</p>
                <h1 class="auth-card__title">{{ title }}</h1>
                <slot />
            </div>
        </main>
    </div>

    <GuestLayout v-else :portal="portal">
        <h1 class="mb-6 text-xl font-semibold text-gray-900">{{ title }}</h1>
        <slot />
    </GuestLayout>
</template>
