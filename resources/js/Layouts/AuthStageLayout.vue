<script setup>
/**
 * Layout das telas de autenticação: palco interativo (na marca do inquilino) e cartão do formulário. O GuestLayout
 * continua para as demais telas (MFA, escolha de workspace, assinatura pública de feedback). Também serve às telas públicas
 * de aviso (pesquisa fechada, agradecimento, link indisponível): slot `icon` antes do título e sem o link do palco.
 */
import '../../css/auth-stage.css';
import AuthStage from '@/Components/Auth/AuthStage.vue';
import { authBrand, greetingFor } from '@/utils/authStage';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, provide, ref } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    greeting: { type: Boolean, default: false },
    portal: { type: Object, default: null },
    /** Link «Conhecer a Talents» no palco; as telas públicas de aviso não o mostram. */
    stageLink: { type: Boolean, default: true },
});

const page = usePage();
const brand = computed(() => authBrand(page.props.tenant));

const stage = ref(null);
const card = ref(null);
const passwordFocused = ref(false);
const shaking = ref(false);
const hello = ref('');
let motion = false;
let shakeTimer = 0;

/** O que o campo de senha conta ao palco: foco, tecla (sem o conteúdo) e mostrar/ocultar. */
provide('authStage', {
    focus: (on) => (passwordFocused.value = on),
    type: (backwards) => stage.value?.type(backwards),
    reveal: () => stage.value?.pulse(),
});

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
    <div class="auth" :style="brand.vars">
        <Head>
            <link rel="preconnect" href="https://fonts.googleapis.com" />
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="" />
            <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
        </Head>

        <AuthStage ref="stage" :brand="brand" :focused="passwordFocused" :show-link="!portal && stageLink" />

        <main class="auth__panel" @pointermove="onPointerMove" @pointerleave="resting">
            <div ref="card" class="auth-card" :class="{ 'is-shaking': shaking }" @focusin="resting">
                <slot name="icon" />
                <p v-if="greeting" class="auth-card__hello">{{ hello }}</p>
                <h1 class="auth-card__title">{{ title }}</h1>
                <slot />
            </div>
        </main>
    </div>
</template>
