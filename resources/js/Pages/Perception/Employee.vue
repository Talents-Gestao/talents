<script setup>
/**
 * Página pública dos colaboradores (PRD 7.14): vídeo → questionário, anônima. A repetição é evitada só neste
 * navegador (localStorage); nada que identifique a pessoa vai ao servidor.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';
import PerceptionSuccess from '@/Components/Perception/PerceptionSuccess.vue';
import PerceptionJourneySteps from '@/Components/Perception/PerceptionJourneySteps.vue';
import { SUCCESS_MESSAGES, clearProgress, employeeDoneKey, perceptionProgressKey, submitReducer, successAutoCloseMs } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    token: { type: String, required: true },
    company: { type: Object, required: true },
    flow: { type: Object, required: true },
    /** Pesquisa NR-1 da campanha aberta (próxima etapa); nulo quando não há campanha aberta. */
    survey_url: { type: String, default: null },
    /** Só o vídeo, enquanto as 7 perguntas não estão prontas: ao terminar, segue para a pesquisa NR-1. */
    video_only: { type: Boolean, default: false },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const doneKey = computed(() => employeeDoneKey(tenant.value.key, props.token));
const progressKey = computed(() => perceptionProgressKey(tenant.value.key, 'employee', props.token));
const NEXT_STEP_MESSAGE = 'Obrigado! Suas respostas são anônimas. Agora falta só a pesquisa da empresa, que leva alguns minutos.';
const NO_SURVEY_MESSAGE = 'Obrigado! Suas respostas são anônimas. A pesquisa ainda não foi aberta; avisaremos quando estiver disponível.';

const alreadyAnswered = ref(false);
const mounted = ref(false);
const state = ref(submitReducer(null, {}));
const submitting = computed(() => state.value.phase === 'sending');
const errorMessage = computed(() => state.value.error);
/** Sucesso no lugar da antiga página de agradecimento; «Continuar» leva à tela «Você já respondeu» (nada de sistema). */
const showSuccess = ref(false);
const dispatch = (event) => {
    state.value = submitReducer(state.value, event);
};

onMounted(() => {
    try {
        alreadyAnswered.value = !props.video_only && window.localStorage.getItem(doneKey.value) === '1';
    } catch {
        alreadyAnswered.value = false;
    }
    mounted.value = true;
});

function submit(payload) {
    dispatch({ type: 'submit' });
    router.post(props.flow.submit_url, payload, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            try {
                window.localStorage.setItem(doneKey.value, '1');
            } catch {
                // Sem localStorage (navegação privada): segue sem a trava local.
            }
            clearProgress(window.localStorage, progressKey.value);
            dispatch({ type: 'success' });
            showSuccess.value = true;
        },
        onError: (errors) => dispatch({ type: 'error', message: Object.values(errors)[0] }),
        onFinish: () => dispatch({ type: 'finish' }),
    });
}

function goToSurvey() {
    if (props.survey_url) {
        window.location.assign(props.survey_url);
    }
}

function closeSuccess() {
    // Próxima etapa: só um redirecionamento do navegador. Nada liga as 7 respostas às da pesquisa no servidor (anonimato).
    if (props.survey_url) {
        window.location.assign(props.survey_url);

        return;
    }
    showSuccess.value = false;
    alreadyAnswered.value = true;
}
</script>

<template>
    <Head :title="`${company.name} — sua opinião`" />

    <div class="min-h-screen bg-black">
        <div
            v-if="mounted && alreadyAnswered && !showSuccess"
            class="relative flex min-h-screen items-center justify-center px-6 text-center text-white"
            data-testid="perception-already-answered"
        >
            <div class="max-w-md">
                <!-- Logo em branco sobre o fundo preto (como na abertura e na página de espera): brightness(0) invert(1). -->
                <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-12 w-auto object-contain brightness-0 invert" />
                <h1 class="mt-8 text-2xl font-semibold">Você já respondeu por este navegador.</h1>
                <p class="mt-3 text-white/70">Obrigado por contribuir com a {{ company.name }}.</p>
                <!-- Retomada: quem recarregou depois das 7 perguntas segue para a pesquisa (o servidor não sabe quem respondeu). -->
                <a
                    v-if="props.survey_url"
                    :href="props.survey_url"
                    class="mt-8 inline-flex min-h-[48px] items-center justify-center rounded-full bg-white px-8 text-base font-semibold text-black transition hover:scale-[1.03] focus:outline-none focus-visible:ring-4 focus-visible:ring-white/60"
                    data-testid="perception-go-survey"
                >Ir para a pesquisa</a>
            </div>
            <PerceptionJourneySteps v-if="props.survey_url" class="absolute inset-x-0 top-0" :current="2" />
        </div>

        <PerceptionSuccess
            v-if="showSuccess"
            :message="props.survey_url ? NEXT_STEP_MESSAGE : NO_SURVEY_MESSAGE"
            :auto-close-ms="successAutoCloseMs('employee')"
            :journey-current="props.survey_url ? 2 : 1"
            :button-label="props.survey_url ? 'Ir para a pesquisa' : 'Concluir'"
            :primary-color="tenant.primary_color || ''"
            @close="closeSuccess"
        />
        <PerceptionFlow
            v-else-if="mounted && !alreadyAnswered"
            :flow="flow"
            :brand-name="brandName"
            :brand-logo="brandLogo"
            :subtitle="company.name"
            title="Sua opinião"
            journey
            :progress-key="progressKey"
            :submitting="submitting"
            :error-message="errorMessage"
            @submit="submit"
            @video-done="goToSurvey"
        />
    </div>
</template>
