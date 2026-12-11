<script setup>
/**
 * Modal de sucesso das boas-vindas (PRD 7.14): aparece só depois que o servidor confirma as respostas. Mesmo overlay
 * translúcido do fluxo; check verde com o traço desenhado; «Continuar» na cor primária do inquilino. Sem ESC nem
 * clique fora; foco no botão. `autoCloseMs` fecha sozinho (modal do empresário); nulo, não fecha.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { lockBackgroundScroll, unlockBackgroundScroll } from '@/utils/lockBackgroundScroll';
import PerceptionJourneySteps from '@/Components/Perception/PerceptionJourneySteps.vue';

const props = defineProps({
    title: { type: String, default: 'Respostas enviadas!' },
    message: { type: String, required: true },
    autoCloseMs: { type: Number, default: null },
    primaryColor: { type: String, default: '' },
    /** Jornada por link da empresa: posição na barra de etapas (null = sem barra, como no modal do primeiro login). */
    journeyCurrent: { type: Number, default: null },
    buttonLabel: { type: String, default: 'Continuar' },
});

const emit = defineEmits(['close']);

const uid = `perception-success-${Math.random().toString(36).slice(2, 9)}`;
const buttonRef = ref(null);
const dialogRef = ref(null);
const visible = ref(false);
let timer = null;

function close() {
    clearTimeout(timer);
    emit('close');
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();

        return;
    }
    // Um único foco possível: o botão.
    if (event.key === 'Tab') {
        event.preventDefault();
        buttonRef.value?.focus();
    }
}

onMounted(() => {
    lockBackgroundScroll();
    requestAnimationFrame(() => {
        visible.value = true;
        buttonRef.value?.focus();
    });
    if (props.autoCloseMs) {
        timer = setTimeout(close, props.autoCloseMs);
    }
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    unlockBackgroundScroll();
});
</script>

<template>
    <Teleport to="body">
        <div
            ref="dialogRef"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="`${uid}-title`"
            :aria-describedby="`${uid}-message`"
            class="perception-success-overlay fixed inset-0 z-[210] flex items-center justify-center px-4"
            :class="{ 'is-visible': visible }"
            data-testid="perception-success"
            @keydown="onKeydown"
        >
            <PerceptionJourneySteps v-if="journeyCurrent !== null" class="absolute inset-x-0 top-0" :current="journeyCurrent" />
            <section class="perception-success-card w-full max-w-[420px] rounded-3xl bg-white px-8 pb-8 pt-10 text-center shadow-[0_24px_60px_-24px_rgb(var(--brand-120620)/0.45)]">
                <div class="perception-success-check mx-auto flex h-[88px] w-[88px] items-center justify-center rounded-full bg-success text-white" aria-hidden="true">
                    <svg class="h-11 w-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">
                        <path class="perception-success-path" stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5" />
                    </svg>
                </div>
                <div aria-live="polite">
                    <h2 :id="`${uid}-title`" class="mt-6 text-2xl font-semibold text-slate-900">{{ title }}</h2>
                    <p :id="`${uid}-message`" class="mt-3 text-base leading-relaxed text-slate-600">{{ message }}</p>
                </div>
                <button
                    ref="buttonRef"
                    type="button"
                    class="mt-8 inline-flex min-h-[48px] w-full items-center justify-center rounded-full px-8 text-base font-semibold text-white shadow-sm transition hover:brightness-110 focus:outline-none focus-visible:ring-4 focus-visible:ring-offset-2"
                    :class="primaryColor ? '' : 'bg-talents-600 focus-visible:ring-talents-300'"
                    :style="primaryColor ? { backgroundColor: primaryColor } : null"
                    data-testid="perception-success-continue"
                    @click="close"
                >
                    {{ buttonLabel }}
                </button>
            </section>
        </div>
    </Teleport>
</template>

<style scoped>
.perception-success-overlay {
    background: rgb(var(--brand-120620) / 0.55);
    -webkit-backdrop-filter: blur(4px);
    backdrop-filter: blur(4px);
    opacity: 0;
    transition: opacity 300ms ease-out;
}
.perception-success-overlay.is-visible {
    opacity: 1;
}
.perception-success-card {
    transform: scale(0.94);
    transition: transform 400ms cubic-bezier(0.22, 1, 0.36, 1);
}
.is-visible .perception-success-card {
    transform: scale(1);
}
.perception-success-check {
    transform: scale(0.8);
    transition: transform 450ms cubic-bezier(0.34, 1.56, 0.64, 1) 80ms;
}
.is-visible .perception-success-check {
    transform: scale(1);
}
/* Desenho do traço do check (~600 ms). */
.perception-success-path {
    stroke-dasharray: 24;
    stroke-dashoffset: 24;
}
.is-visible .perception-success-path {
    animation: perception-draw 600ms ease-out 200ms forwards;
}
@keyframes perception-draw {
    to {
        stroke-dashoffset: 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .perception-success-overlay,
    .perception-success-card,
    .perception-success-check {
        transition: none;
        transform: none;
    }
    .perception-success-path,
    .is-visible .perception-success-path {
        animation: none;
        stroke-dashoffset: 0;
    }
}
</style>
