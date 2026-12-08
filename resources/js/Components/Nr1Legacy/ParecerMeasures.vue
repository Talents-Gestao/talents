<script setup>
import ParecerMeasureCard from '@/Components/Nr1Legacy/ParecerMeasureCard.vue';
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, watch } from 'vue';

/**
 * Bloco «Plano de ação» do Parecer (Talents): as ações geradas pela Mia, com «Atualizar medidas» e a «Ação proposta»
 * editável por card. A empresa vê no Plano de ação só fator, faixa e ação; responsável, prazo, indicador, andamento,
 * evidências e «Nova medida» saíram daqui (o cadastro completo de medidas segue em /admin/…/medidas).
 */
const props = defineProps({
    companyId: { type: Number, required: true },
    surveyId: { type: Number, required: true },
    measures: { type: Array, default: () => [] },
    canEditSuggestion: { type: Boolean, default: true },
    measuresAi: {
        type: Object,
        default: () => ({ generated_at: null, pending: false, refresh_url: null }),
    },
});

const refreshMeasures = () => {
    if (!props.measuresAi?.refresh_url || props.measuresAi.pending) {
        return;
    }
    router.post(props.measuresAi.refresh_url, {}, { preserveScroll: true });
};

let refreshTimer = null;

const watchRefresh = () => {
    if (refreshTimer) {
        clearInterval(refreshTimer);
        refreshTimer = null;
    }
    if (props.measuresAi?.pending) {
        refreshTimer = setInterval(() => {
            router.reload({ only: ['section'], preserveScroll: true });
        }, 5000);
    }
};

onMounted(watchRefresh);
onUnmounted(() => {
    if (refreshTimer) {
        clearInterval(refreshTimer);
    }
});
watch(() => props.measuresAi?.pending, watchRefresh);
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <p class="text-sm text-slate-600">
                Revise as ações geradas pela Mia antes de publicar.
                <span v-if="measuresAi.generated_at"> Última geração da Mia: {{ measuresAi.generated_at }}.</span>
            </p>
            <button
                type="button"
                class="no-print rounded-full border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                :disabled="measuresAi.pending"
                @click="refreshMeasures"
            >
                {{ measuresAi.pending ? 'Atualizando…' : 'Atualizar medidas' }}
            </button>
        </div>
        <p v-if="measuresAi.pending" class="no-print text-sm text-sky-800">
            Geração em andamento. A lista atualiza sozinha em alguns segundos.
        </p>

        <p v-if="measures.length === 0" class="text-sm text-slate-600">Nenhuma medida ainda. Elas aparecem quando a pesquisa encerra e a Mia gera o plano.</p>
        <div v-else class="space-y-4">
            <ParecerMeasureCard v-for="measure in measures" :key="measure.id" :measure="measure" />
            <p v-if="!canEditSuggestion" class="text-xs text-slate-500">Campanha publicada: a ação proposta não é mais editada pela {{ $org }}.</p>
        </div>
    </div>
</template>
