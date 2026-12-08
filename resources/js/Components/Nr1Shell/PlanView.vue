<script setup>
import { ClipboardDocumentCheckIcon, ShoppingCartIcon } from '@heroicons/vue/24/outline';
import Nr1SectionHeader from './Nr1SectionHeader.vue';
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
import { orgName } from '@/utils/orgName';

/** Plano de ação: ações (accordion) com «Solicitar Orçamento Talents» no fim do card e, depois, «Serviços que a empresa pode contratar» (o título «Soluções Talents» e os três serviços ficam no fim da Visão geral). */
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
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            // Só quando a visita começa: na prévia «Ver como o cliente» ela é cancelada antes e o botão não fica carregando.
            onStart: () => {
                requesting.value = true;
            },
            onSuccess: (page) => {
                const flash = page.props.flash ?? {};
                if (flash.error) {
                    push(flash.error, 'error');
                } else {
                    push(flash.success ?? `Orçamento solicitado. A ${orgName()} entrará em contato.`);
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
                <h1>Da análise à execução.<Nr1HelpTip label="o plano de ação" :text="`Ações sugeridas pela ${$org} para cada fator apontado na pesquisa. Para executá-las com o apoio da ${$org}, solicite um orçamento.`" /></h1>
            </div>
            <div v-if="plan.quotes" class="n1-row no-print" style="gap: 8px; flex-wrap: wrap">
                <ActionPlanQuotesDialog v-if="plan.quotes" :quotes="plan.quotes" />
            </div>
        </div>

        <div class="n1-g12">
            <div class="n1-card n1-stat n1-stat-wide teal c12 n1-lift">
                <div class="n1-cap">Ações propostas</div>
                <div class="n1-big"><CountUp :value="String(plan.counters.total)" /></div>
            </div>

            <MeasureDuplicatesPanel v-if="plan.duplicates" :duplicates="plan.duplicates" />

            <!-- 1. Ações -->
            <div ref="list" class="n1-card c12">
                <Nr1SectionHeader title="Medidas preventivas e acompanhamento" :icon="ClipboardDocumentCheckIcon" subtitle="Ações do plano para cada fator sinalizado na pesquisa." />
                <EmptyState v-if="!plan.measures.length" title="Ainda não há medidas no plano" text="As ações sugeridas para cada prioridade aparecem aqui assim que o plano for gerado." />
                <MeasureAccordionItem v-for="measure in plan.measures" :key="measure.id" :measure="measure" />

                <!-- Único «Solicitar Orçamento Talents» da página: no fim do card, logo depois da última medida. -->
                <!-- Empresa (e prévia «Ver como o cliente»): sempre que há medidas no plano publicado, nos dois modelos. Só com
                     «ver» no Plano de ação, o botão vem desabilitado com o motivo; na prévia, o clique mostra o aviso de ação bloqueada. -->
                <div v-if="plan.quote && (plan.quote.show || plan.quote.url || plan.quote.open)" class="n1-quote-inline no-print" data-quote-cta>
                    <p v-if="plan.quote.open" id="quote-status" class="n1-tiny" role="status">
                        Orçamento solicitado em {{ plan.quote.open.requested_at }} · {{ plan.quote.open.status_label }}. A {{ $org }} entrará em contato.
                    </p>
                    <p v-else-if="plan.quote.disabledReason" id="quote-status" class="n1-tiny" data-quote-reason>{{ plan.quote.disabledReason }}</p>
                    <p v-else id="quote-status" class="n1-tiny">Envie as medidas deste plano para a {{ $org }} e receba um orçamento para executá-las.</p>
                    <Nr1Button
                        v-if="plan.quote.url || plan.quote.show"
                        variant="primary"
                        size="lg"
                        block
                        class="n1-quote-btn"
                        aria-describedby="quote-status"
                        :loading="requesting"
                        :disabled="Boolean(plan.quote.open) || !plan.quote.url"
                        :disabled-reason="plan.quote.open ? 'Já existe um orçamento solicitado para este plano.' : plan.quote.disabledReason"
                        @click="requestQuote(plan.quote.url)"
                    >
                        <ShoppingCartIcon class="n1-quote-icon" aria-hidden="true" />
                        Solicitar Orçamento {{ $org }}
                    </Nr1Button>
                </div>

                <!-- Só para a Talents (a empresa não recebe fullUrl). -->
                <p v-if="plan.fullUrl" class="n1-tiny no-print" style="margin-top: 12px">
                    Para incluir medidas e registrar a revisão da {{ $org }}, use o <a :href="plan.fullUrl">cadastro de medidas</a>.
                </p>
            </div>

            <!-- 2. Serviços que a empresa pode contratar (catálogo, recomendações e pedidos) -->
            <ServicesBlock v-if="solutions" :solutions="solutions" :opportunities-url="opportunitiesUrl" />
        </div>
    </div>
</template>
