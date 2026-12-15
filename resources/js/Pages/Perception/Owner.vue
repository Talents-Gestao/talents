<script setup>
/**
 * Boas-vindas do empresário pelo link da empresa (PRD 7.14): vídeo do empresário → 7 perguntas → agradecimento. O
 * empresário não segue para a pesquisa NR-1. Uma conclusão das 7 perguntas por empresa e mês, imposta no servidor:
 * quem volta vê «Esta etapa já foi respondida». Sem login; a página só conhece o nome da empresa e a marca do inquilino.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';
import PerceptionSuccess from '@/Components/Perception/PerceptionSuccess.vue';
import { SUCCESS_MESSAGES, clearProgress, perceptionProgressKey, submitReducer } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    token: { type: String, required: true },
    company: { type: Object, required: true },
    /** Já houve conclusão das 7 perguntas neste mês para a empresa. */
    answered: { type: Boolean, default: false },
    /** A tentativa que acabou de chegar perdeu a corrida: outra aba ou pessoa já tinha concluído. */
    already: { type: Boolean, default: false },
    flow: { type: Object, default: null },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const progressKey = computed(() => perceptionProgressKey(tenant.value.key, 'owner', props.token));

const mounted = ref(false);
const showSuccess = ref(false);
const state = ref(submitReducer(null, {}));
const submitting = computed(() => state.value.phase === 'sending');
const errorMessage = computed(() => state.value.error);
const dispatch = (event) => {
    state.value = submitReducer(state.value, event);
};
/** Concluído nesta página: depois do agradecimento, mostra a tela de etapa respondida. */
const doneHere = ref(false);

const showAnswered = computed(() => mounted.value && (props.answered || doneHere.value) && !showSuccess.value);

onMounted(() => {
    mounted.value = true;
});

function submit(payload) {
    dispatch({ type: 'submit' });
    router.post(props.flow.submit_url, payload, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            clearProgress(window.localStorage, progressKey.value);
            dispatch({ type: 'success' });
            showSuccess.value = !props.already;
        },
        onError: (errors) => {
            dispatch({ type: 'error', message: Object.values(errors)[0] });
        },
        onFinish: () => dispatch({ type: 'finish' }),
    });
}

function closeSuccess() {
    showSuccess.value = false;
    doneHere.value = true;
}
</script>

<template>
    <Head :title="`${company.name} — boas-vindas`" />

    <div class="min-h-screen bg-black">
        <div
            v-if="showAnswered"
            class="relative flex min-h-screen items-center justify-center px-6 text-center text-white"
            data-testid="perception-owner-answered"
        >
            <div class="max-w-md">
                <!-- Logo em branco sobre o fundo preto (como na abertura e na página de espera): brightness(0) invert(1). -->
                <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-12 w-auto object-contain brightness-0 invert" />
                <h1 class="mt-8 text-2xl font-semibold">Esta etapa já foi respondida.</h1>
                <p class="mt-3 text-white/70">Obrigado por contribuir com a {{ company.name }}.</p>
            </div>
        </div>

        <PerceptionSuccess
            v-if="showSuccess"
            :message="SUCCESS_MESSAGES.owner"
            button-label="Concluir"
            :primary-color="tenant.primary_color || ''"
            @close="closeSuccess"
        />
        <PerceptionFlow
            v-else-if="mounted && !answered && flow"
            :flow="flow"
            :brand-name="brandName"
            :brand-logo="brandLogo"
            :subtitle="company.name"
            title="Boas-vindas"
            :progress-key="progressKey"
            :submitting="submitting"
            :error-message="errorMessage"
            @submit="submit"
        />
    </div>
</template>
