<script setup>
/**
 * Jornada do empresário pelo link da empresa (PRD 7.14): vídeo → 7 perguntas → pesquisa NR-1 da campanha ativa.
 * Uma conclusão das 7 perguntas por empresa e mês, imposta no servidor: quem volta vê «Esta etapa já foi respondida»
 * e segue direto para a pesquisa. Sem login; a página só conhece o nome da empresa e a marca do inquilino.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';
import PerceptionJourneySteps from '@/Components/Perception/PerceptionJourneySteps.vue';
import PerceptionSuccess from '@/Components/Perception/PerceptionSuccess.vue';
import { clearProgress, perceptionProgressKey, submitReducer } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    token: { type: String, required: true },
    company: { type: Object, required: true },
    /** Já houve conclusão das 7 perguntas neste mês para a empresa. */
    answered: { type: Boolean, default: false },
    /** A tentativa que acabou de chegar perdeu a corrida: outra aba ou pessoa já tinha concluído. */
    already: { type: Boolean, default: false },
    /** Pesquisa NR-1 da campanha ativa (próxima etapa); nulo quando não há campanha aberta. */
    survey_url: { type: String, default: null },
    flow: { type: Object, default: null },
});

const GO_DELAY_MS = 2500;

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const progressKey = computed(() => perceptionProgressKey(tenant.value.key, 'owner', props.token));

const mounted = ref(false);
const submittedHere = ref(false);
const showSuccess = ref(false);
const state = ref(submitReducer(null, {}));
const submitting = computed(() => state.value.phase === 'sending');
const errorMessage = computed(() => state.value.error);
const dispatch = (event) => {
    state.value = submitReducer(state.value, event);
};
let goTimer = null;

const NEXT_STEP_MESSAGE = 'Obrigado! Suas respostas foram registradas. Agora falta só a pesquisa da empresa, que leva alguns minutos.';
const NO_SURVEY_MESSAGE = 'Obrigado! Suas respostas foram registradas. A pesquisa ainda não foi aberta; avisaremos quando estiver disponível.';

const showAnswered = computed(() => mounted.value && props.answered && !showSuccess.value);

function goToSurvey() {
    if (props.survey_url) {
        window.location.assign(props.survey_url);
    }
}

onMounted(() => {
    mounted.value = true;
    // Segunda visita no mesmo mês: segue sozinho para a pesquisa (o botão continua na tela).
    if (props.answered && !submittedHere.value && props.survey_url) {
        goTimer = setTimeout(goToSurvey, GO_DELAY_MS);
    }
});

onBeforeUnmount(() => clearTimeout(goTimer));

function submit(payload) {
    dispatch({ type: 'submit' });
    submittedHere.value = true;
    router.post(props.flow.submit_url, payload, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            clearProgress(window.localStorage, progressKey.value);
            dispatch({ type: 'success' });
            showSuccess.value = !props.already;
        },
        onError: (errors) => {
            submittedHere.value = false;
            dispatch({ type: 'error', message: Object.values(errors)[0] });
        },
        onFinish: () => dispatch({ type: 'finish' }),
    });
}

function closeSuccess() {
    showSuccess.value = false;
    if (props.survey_url) {
        goToSurvey();
    }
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
            <PerceptionJourneySteps v-if="survey_url" class="absolute inset-x-0 top-0" :current="2" />
            <div class="max-w-md">
                <!-- Logo em branco sobre o fundo preto (como na abertura e na página de espera): brightness(0) invert(1). -->
                <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-12 w-auto object-contain brightness-0 invert" />
                <h1 class="mt-8 text-2xl font-semibold">Esta etapa já foi respondida.</h1>
                <p v-if="survey_url" class="mt-3 text-white/70">Vamos levar você à pesquisa da {{ company.name }}.</p>
                <p v-else class="mt-3 text-white/70">
                    A pesquisa ainda não foi aberta; avisaremos quando estiver disponível.
                </p>
                <a
                    v-if="survey_url"
                    :href="survey_url"
                    class="mt-8 inline-flex min-h-[48px] items-center justify-center rounded-full bg-white px-8 text-base font-semibold text-black transition hover:scale-[1.03] focus:outline-none focus-visible:ring-4 focus-visible:ring-white/60"
                    data-testid="perception-go-survey"
                >Ir para a pesquisa</a>
            </div>
        </div>

        <PerceptionSuccess
            v-if="showSuccess"
            :message="survey_url ? NEXT_STEP_MESSAGE : NO_SURVEY_MESSAGE"
            :journey-current="survey_url ? 2 : 1"
            :button-label="survey_url ? 'Ir para a pesquisa' : 'Concluir'"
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
            journey
            :progress-key="progressKey"
            :submitting="submitting"
            :error-message="errorMessage"
            @submit="submit"
        />
    </div>
</template>
