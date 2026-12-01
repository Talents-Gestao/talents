<script setup>
import { ShoppingCartIcon } from '@heroicons/vue/24/outline';
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import Nr1HelpTip from './Nr1HelpTip.vue';
import EmptyState from './EmptyState.vue';
import CountUp from './CountUp.vue';
import MeasureAccordionItem from './MeasureAccordionItem.vue';
import Nr1Button from './Nr1Button.vue';
import MeasureDuplicatesPanel from './MeasureDuplicatesPanel.vue';
import ActionPlanQuotesDialog from './ActionPlanQuotesDialog.vue';
import SolutionsBlock from './SolutionsBlock.vue';
import { useNr1Toast } from './useNr1Toast';

/** Plano de ação: ações (accordion) com «Solicitar Orçamento Talents» no fim do card e, depois, as Soluções Talents. */
defineProps({
    plan: { type: Object, required: true },
    solutions: { type: Object, default: null },
    opportunitiesUrl: { type: String, default: null },
});

const { push } = useNr1Toast();
const requesting = ref(false);
const list = ref(null);

// Na impressão («Imprimir ↓» do cabeçalho ou Ctrl+P), todas as medidas saem abertas.
const openAllMeasures = () => {
    list.value?.querySelectorAll('details').forEach((item) => {
        item.open = true;
    });
};
onMounted(() => window.addEventListener('beforeprint', openAllMeasures));
onBeforeUnmount(() => window.removeEventListener('beforeprint', openAllMeasures));

const requestQuote = (url) => {
    requesting.value = true;
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash ?? {};
                if (flash.error) {
                    push(flash.error, 'error');
                } else {
                    push(flash.success ?? 'Orçamento solicitado. A Talents entrará em contato.');
                }
            },
            onFinish: () => {
                requesting.value = false;
            },
        },
    );
};
</script>

<template>
    <div>
        <div class="n1-intro">
            <div>
                <div class="n1-eyebrow">Plano de ação</div>
                <h1>Da análise à execução.<Nr1HelpTip label="o plano de ação" text="Ações sugeridas pela Talents para cada fator apontado na pesquisa. Para executá-las com o apoio da Talents, solicite um orçamento." /></h1>
            </div>
            <div v-if="plan.quotes" class="n1-row no-print" style="gap: 8px; flex-wrap: wrap">
                <ActionPlanQuotesDialog v-if="plan.quotes" :quotes="plan.quotes" />
            </div>
        </div>

        <div class="n1-g12">
            <div class="n1-card n1-stat teal c4 n1-lift">
                <div class="n1-cap">Ações propostas</div>
                <div class="n1-big"><CountUp :value="String(plan.counters.total)" /></div>
            </div>

            <MeasureDuplicatesPanel v-if="plan.duplicates" :duplicates="plan.duplicates" />

            <!-- 1. Ações -->
            <div ref="list" class="n1-card c12">
                <div class="n1-sectiontop">
                    <h2>Medidas preventivas e acompanhamento</h2>
                </div>
                <EmptyState v-if="!plan.measures.length" title="Ainda não há medidas no plano" text="As ações sugeridas para cada prioridade aparecem aqui assim que o plano for gerado." />
                <MeasureAccordionItem v-for="measure in plan.measures" :key="measure.id" :measure="measure" />

                <!-- Único «Solicitar Orçamento Talents» da página: no fim do card, logo depois da última medida. -->
                <div v-if="plan.quote && (plan.quote.url || plan.quote.open)" class="n1-quote-inline no-print" data-quote-cta>
                    <p v-if="plan.quote.open" id="quote-status" class="n1-tiny" role="status">
                        Orçamento solicitado em {{ plan.quote.open.requested_at }} · {{ plan.quote.open.status_label }}. A Talents entrará em contato.
                    </p>
                    <p v-else id="quote-status" class="n1-tiny">Envie as medidas deste plano para a Talents e receba um orçamento para executá-las.</p>
                    <Nr1Button
                        v-if="plan.quote.url"
                        variant="primary"
                        size="lg"
                        block
                        class="n1-quote-btn"
                        aria-describedby="quote-status"
                        :loading="requesting"
                        :disabled="Boolean(plan.quote.open)"
                        @click="requestQuote(plan.quote.url)"
                    >
                        <ShoppingCartIcon class="n1-quote-icon" aria-hidden="true" />
                        Solicitar Orçamento Talents
                    </Nr1Button>
                </div>

                <!-- Só para a Talents (a empresa não recebe fullUrl). -->
                <p v-if="plan.fullUrl" class="n1-tiny no-print" style="margin-top: 12px">
                    Para incluir medidas e registrar a revisão da Talents, use o <a :href="plan.fullUrl">cadastro de medidas</a>.
                </p>
            </div>

            <!-- 2. Soluções Talents -->
            <SolutionsBlock v-if="solutions" :solutions="solutions" :opportunities-url="opportunitiesUrl" />
        </div>
    </div>
</template>
