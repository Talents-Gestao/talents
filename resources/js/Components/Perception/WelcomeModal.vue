<script setup>
/**
 * Boas-vindas do empresário (PRD 7.14): aparece enquanto a prop compartilhada `welcome` vier preenchida (admins do
 * /admin e company_admin que ainda não salvaram as respostas). Some quando o servidor grava e a prop volta nula.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';
import PerceptionSuccess from '@/Components/Perception/PerceptionSuccess.vue';
import { SUCCESS_MESSAGES, submitReducer, successAutoCloseMs } from '@/utils/perceptionQuestionnaire';

const page = usePage();
const flow = computed(() => page.props.welcome ?? null);
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const state = ref(submitReducer(null, {}));
const submitting = computed(() => state.value.phase === 'sending');
const errorMessage = computed(() => state.value.error);
/** Sucesso mostrado; some ao «Continuar» ou depois de 6 s. Recarregar não traz de volta (a prop `welcome` já é nula). */
const showSuccess = ref(false);
const dispatch = (event) => {
    state.value = submitReducer(state.value, event);
};
/** A página carrega primeiro; o modal abre ~400 ms depois, por cima. */
const OPEN_DELAY_MS = 400;
const armed = ref(false);
let openTimer = null;

onMounted(() => {
    openTimer = setTimeout(() => {
        armed.value = true;
    }, OPEN_DELAY_MS);
});

onBeforeUnmount(() => clearTimeout(openTimer));

function submit(payload) {
    if (!flow.value?.submit_url) {
        return;
    }
    dispatch({ type: 'submit' });
    router.post(flow.value.submit_url, payload, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            dispatch({ type: 'success' });
            showSuccess.value = true;
        },
        onError: (errors) => dispatch({ type: 'error', message: Object.values(errors)[0] }),
        onFinish: () => dispatch({ type: 'finish' }),
    });
}
</script>

<template>
    <PerceptionSuccess
        v-if="showSuccess"
        :message="SUCCESS_MESSAGES.owner"
        :auto-close-ms="successAutoCloseMs('owner')"
        :primary-color="tenant.primary_color || ''"
        @close="showSuccess = false"
    />
    <PerceptionFlow
        v-else-if="flow && armed"
        :flow="flow"
        overlay="soft"
        :brand-name="brandName"
        :brand-logo="brandLogo"
        title="Boas-vindas"
        :submitting="submitting"
        :error-message="errorMessage"
        @submit="submit"
    />
</template>
