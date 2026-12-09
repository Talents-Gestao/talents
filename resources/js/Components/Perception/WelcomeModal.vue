<script setup>
/**
 * Boas-vindas do empresário (PRD 7.14): aparece enquanto a prop compartilhada `welcome` vier preenchida (admins do
 * /admin e company_admin que ainda não salvaram as respostas). Some quando o servidor grava e a prop volta nula.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';

const page = usePage();
const flow = computed(() => page.props.welcome ?? null);
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));
const submitting = ref(false);
const errorMessage = ref('');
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
    submitting.value = true;
    errorMessage.value = '';
    router.post(flow.value.submit_url, payload, {
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => {
            errorMessage.value = Object.values(errors)[0] || 'Não foi possível enviar. Tente de novo.';
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
}
</script>

<template>
    <PerceptionFlow
        v-if="flow && armed"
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
