<script setup>
/**
 * Link dos colaboradores (PRD 7.14): vídeo do colaborador → pesquisa NR-1 de 39 perguntas da campanha ativa, por
 * redirecionamento do navegador. Anônimo: nada que identifique a pessoa vai ao servidor; a regra de assistir ao vídeo
 * é a do fluxo (sem pular adiante).
 */
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import PerceptionFlow from '@/Components/Perception/PerceptionFlow.vue';

const props = defineProps({
    company: { type: Object, required: true },
    /** Só o vídeo (sem perguntas). */
    flow: { type: Object, required: true },
    /** Pesquisa NR-1 da campanha ativa (próxima etapa). */
    survey_url: { type: String, required: true },
});

const page = usePage();
const tenant = computed(() => page.props.tenant ?? {});
const brandName = computed(() => tenant.value.name || 'Talents');
const brandLogo = computed(() => tenant.value.logo_url || (tenant.value.is_default !== false ? '/images/logo.png' : ''));

function goToSurvey() {
    window.location.assign(props.survey_url);
}
</script>

<template>
    <Head :title="`${company.name} — sua opinião`" />

    <div class="min-h-screen bg-black">
        <PerceptionFlow
            :flow="flow"
            :brand-name="brandName"
            :brand-logo="brandLogo"
            :subtitle="company.name"
            title="Sua opinião"
            @video-done="goToSurvey"
        />
    </div>
</template>
