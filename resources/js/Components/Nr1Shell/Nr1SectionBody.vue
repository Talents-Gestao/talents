<script setup>
import CampaignView from './CampaignView.vue';
import JourneyView from './JourneyView.vue';
import LegacyCampaignView from './LegacyCampaignView.vue';
import LegacyDocumentsView from './LegacyDocumentsView.vue';
import LegacyOverviewView from './LegacyOverviewView.vue';
import LegacyPlanView from './LegacyPlanView.vue';
import LegacyResultsView from './LegacyResultsView.vue';
import Nr1Button from './Nr1Button.vue';
import Nr1SectionHeader from './Nr1SectionHeader.vue';
import OpportunitiesView from './OpportunitiesView.vue';
import OverviewView from './OverviewView.vue';
import ParecerView from './ParecerView.vue';
import PlanView from './PlanView.vue';
import ResultsView from './ResultsView.vue';
import { sectionView } from './nr1Preview';
import { useNr1PreviewGuard } from './useNr1PreviewGuard';
import { computed, provide, ref } from 'vue';

/**
 * Miolo de uma seção do painel NR-1: escolhe a tela pelo payload do servidor. Usado pela página (Pages/Nr1/Section) e,
 * com `preview`, pela prévia «Ver como o cliente» da Talents — as MESMAS telas, sem versão paralela. Em `preview`, as
 * ações ficam visíveis mas não gravam: links, envios e visitas do Inertia são bloqueados com o aviso da prévia.
 */
const props = defineProps({
    section: { type: Object, required: true },
    context: { type: Object, required: true },
    menu: { type: Array, default: () => [] },
    profileLabel: { type: String, default: '' },
    preview: { type: Boolean, default: false },
});

provide('nr1Preview', props.preview);

const root = ref(null);
useNr1PreviewGuard(root, () => props.preview);

const menuUrl = (key) => props.menu.find((item) => item.key === key)?.href ?? null;
const planUrl = computed(() => menuUrl('plano-de-acao'));
const view = computed(() => sectionView(props.section));
</script>

<template>
    <div ref="root" :data-nr1-preview="preview ? 'true' : undefined">
        <template v-if="section.legacy">
            <LegacyOverviewView v-if="section.key === 'visao-geral'" :overview="section.legacy.overview" :notice="section.legacy.notice" :results-url="menuUrl('resultados')" :documents-url="menuUrl('parecer')" :solutions="section.solutions" />
            <LegacyCampaignView v-else-if="section.key === 'campanha'" :campaign="section.legacy.campaign" :notice="section.legacy.notice" />
            <LegacyResultsView v-else-if="section.key === 'resultados'" :results="section.legacy.results" :notice="section.legacy.notice" :min-per-sector="section.legacy.minPerSector" :for-talents="section.legacy.forTalents" />
            <PlanView v-else-if="section.key === 'plano-de-acao' && section.legacy.plan.action" :plan="section.legacy.plan.action" :solutions="section.solutions" :opportunities-url="menuUrl('oportunidades')" />
            <LegacyPlanView v-else-if="section.key === 'plano-de-acao'" :plan="section.legacy.plan" :notice="section.legacy.notice" :solutions="section.solutions" :opportunities-url="menuUrl('oportunidades')" />
            <LegacyDocumentsView v-else-if="section.key === 'parecer'" :documents="section.legacy.documents" :inventory="section.legacy.inventory" :notice="section.legacy.notice" />
        </template>

        <OverviewView v-else-if="view === 'overview'" :overview="section.overview" :plan-url="planUrl" :solutions="section.solutions" />
        <CampaignView v-else-if="view === 'campaign'" :campaign="section.campaign" :company-name="context.company?.name ?? ''" />
        <ResultsView v-else-if="view === 'results'" :results="section.results" />
        <PlanView v-else-if="view === 'plan'" :plan="section.plan" :solutions="section.solutions" :opportunities-url="menuUrl('oportunidades')" />
        <ParecerView v-else-if="view === 'documents'" :documents="section.documents" />
        <OpportunitiesView v-else-if="view === 'opportunities'" :opportunities="section.opportunities" />
        <JourneyView v-else-if="view === 'journey'" :journey="section.journey" :mode="section.key" />

        <template v-else>
            <div class="n1-intro">
                <div>
                    <div v-if="profileLabel" class="n1-eyebrow">{{ profileLabel }}</div>
                    <h1>{{ section.label }}</h1>
                </div>
            </div>

            <section v-if="section.kpis?.length" class="n1-grid n1-stack" aria-label="Indicadores da campanha">
                <div v-for="kpi in section.kpis" :key="kpi.label" class="n1-card">
                    <div class="n1-cap">{{ kpi.label }}</div>
                    <div class="n1-big">{{ kpi.value }}</div>
                    <p v-if="kpi.hint" class="n1-tiny">{{ kpi.hint }}</p>
                </div>
            </section>

            <section v-if="section.links?.length" class="n1-card" aria-labelledby="n1-support-title">
                <Nr1SectionHeader id="n1-support-title" title="Tela completa" subtitle="Abra a tela de apoio desta seção." />
                <div class="n1-tools">
                    <Nr1Button v-for="link in section.links" :key="link.href" variant="primary" :href="link.href">{{ link.label }} →</Nr1Button>
                </div>
            </section>
            <section v-else-if="!context.awaitingPublication" class="n1-card">
                <p class="n1-tiny">Nenhuma campanha disponível para exibir nesta seção.</p>
            </section>
        </template>
    </div>
</template>
