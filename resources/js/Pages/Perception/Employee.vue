<script setup>
/**
 * Página pública dos colaboradores (PRD 7.14): vídeo → questionário, anônima. A repetição é evitada só neste
 * navegador (localStorage); nada que identifique a pessoa vai ao servidor.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';
import PerceptionSuccess from '@/Components/Perception/PerceptionSuccess.vue';
import { SUCCESS_MESSAGES, employeeDoneKey, submitReducer, successAutoCloseMs } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    token: { type: String, required: true },
    company: { type: Object, required: true },
    flow: { type: Object, required: true },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const doneKey = computed(() => employeeDoneKey(tenant.value.key, props.token));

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
        alreadyAnswered.value = window.localStorage.getItem(doneKey.value) === '1';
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
            dispatch({ type: 'success' });
            showSuccess.value = true;
        },
        onError: (errors) => dispatch({ type: 'error', message: Object.values(errors)[0] }),
        onFinish: () => dispatch({ type: 'finish' }),
    });
}

function closeSuccess() {
    showSuccess.value = false;
    alreadyAnswered.value = true;
}
</script>

<template>
    <Head :title="`${company.name} — sua opinião`" />

    <div class="min-h-screen bg-black">
        <div
            v-if="mounted && alreadyAnswered && !showSuccess"
            class="flex min-h-screen items-center justify-center px-6 text-center text-white"
            data-testid="perception-already-answered"
        >
            <div class="max-w-md">
                <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="mx-auto h-12 w-auto object-contain" />
                <h1 class="mt-8 text-2xl font-semibold">Você já respondeu por este navegador.</h1>
                <p class="mt-3 text-white/70">Obrigado por contribuir com a {{ company.name }}.</p>
            </div>
        </div>

        <PerceptionSuccess
            v-if="showSuccess"
            :message="SUCCESS_MESSAGES.employee"
            :auto-close-ms="successAutoCloseMs('employee')"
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
            :submitting="submitting"
            :error-message="errorMessage"
            @submit="submit"
        />
    </div>
</template>
