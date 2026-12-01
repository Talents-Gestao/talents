<script setup>
import { SparklesIcon } from '@heroicons/vue/24/outline';
import Nr1HelpTip from './Nr1HelpTip.vue';
import Nr1SectionHeader from './Nr1SectionHeader.vue';
import { router } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import CountUp from './CountUp.vue';
import DimensionBadge from './DimensionBadge.vue';
import EmptyState from './EmptyState.vue';
import ServiceSuggestionList from './ServiceSuggestionList.vue';
import LevelPill from './LevelPill.vue';
import Nr1Button from './Nr1Button.vue';
import { useNr1Toast } from './useNr1Toast';

/**
 * Bloco «Soluções Talents» do Plano de ação (antiga seção do painel): os três serviços (só Talents), os serviços do
 * catálogo liberados, as recomendações das regras e os pedidos da empresa. Mesmas regras de antes: a empresa só recebe
 * regra ativa e revisada, depois da publicação; sem nada a mostrar, o servidor nem envia o bloco.
 */
const props = defineProps({
    solutions: { type: Object, required: true },
    opportunitiesUrl: { type: String, default: null },
});

const { push } = useNr1Toast();
const TONES = { ok: 'ok', info: 'blue', warn: 'warn' };
const isCompany = props.solutions.mode === 'company';
const request = (item) => {
    const url = props.solutions.requestUrlBase.replace('__MATCH__', item.id);
    router.post(url, {}, { preserveScroll: true, onSuccess: () => push('Conversa solicitada. A Talents entrará em contato.') });
};

// /nr1/solucoes redireciona com #solucoes-talents: rola até o bloco ao abrir.
onMounted(() => {
    if (typeof window === 'undefined' || window.location.hash !== `#${props.solutions.anchor}`) return;
    document.getElementById(props.solutions.anchor)?.scrollIntoView({ block: 'start' });
});
</script>

<template>
    <section :id="solutions.anchor" class="n1-card c12 n1-solutions" aria-labelledby="solutions-title" data-solutions-block>
        <Nr1SectionHeader id="solutions-title" title="Soluções Talents" :icon="SparklesIcon">
            <template #title>
                <Nr1HelpTip
                    label="as soluções"
                    :text="isCompany ? 'Caminhos indicados pela Talents a partir do que a pesquisa mostrou na sua empresa.' : 'Serviços que podem apoiar o plano de ação, a partir dos fatores sinalizados na pesquisa.'"
                />
            </template>
            <template v-if="solutions.recommendations.length" #actions>
                <span class="n1-badge-total"><CountUp :value="String(solutions.recommendations.length)" /> {{ solutions.recommendations.length === 1 ? 'frente de atenção' : 'frentes de atenção' }}</span>
            </template>
        </Nr1SectionHeader>

        <p v-if="solutions.locked" class="n1-notice warn" role="status">Recomendações disponíveis quando o relatório for publicado.</p>

        <div v-if="!isCompany && solutions.cards?.length" class="n1-g12 n1-solutions-cards">
            <article v-for="card in solutions.cards" :key="card.number" class="n1-card c4 n1-servicecard" :class="TONES[card.tone]">
                <span class="n1-svc-num" aria-hidden="true">{{ card.number }}</span>
                <h3>{{ card.title }}</h3>
                <span class="n1-pill" :class="TONES[card.tone]" style="align-self: flex-start">{{ card.status }}</span>
                <p>{{ card.text }}</p>
            </article>
        </div>

        <ServiceSuggestionList
            v-if="!isCompany || solutions.serviceSuggestions?.items?.length"
            :suggestions="solutions.serviceSuggestions"
            :can-request="solutions.canRequest"
            embedded
        />

        <div v-if="!isCompany || solutions.recommendations.length" class="n1-solutions-part">
            <h3>Recomendações relacionadas aos resultados</h3>
            <template v-if="!isCompany">
                <EmptyState v-if="solutions.locked" title="Recomendações ainda bloqueadas" text="Elas aparecem para a empresa e para a consultoria quando o relatório da campanha for publicado." />
                <EmptyState v-else-if="!solutions.recommendations.length" title="Ainda não há recomendações para esta campanha" text="Elas aparecem quando uma dimensão fica em atenção e a Talents libera o serviço correspondente." />
            </template>

            <div v-if="solutions.recommendations.length" class="n1-g12">
                <article v-for="item in solutions.recommendations" :key="item.id" class="n1-offer c6" :style="{ '--dim': '#7c4dbd' }">
                    <div class="n1-row" style="justify-content: flex-start; flex-wrap: wrap; gap: 8px">
                        <DimensionBadge :title="item.factor" :size="26" />
                        <LevelPill :risk="item.risk_level" :label="`${item.factor} · ${item.score_label}/5 · ${item.band_label}`" />
                    </div>
                    <h3>{{ item.service_name }}</h3>
                    <p>{{ item.text }}</p>
                    <p><b>{{ item.eligible_services }}</b></p>
                    <p class="n1-tiny">Confiança da recomendação: {{ item.confidence_label }}. Sugestão consultiva a partir de uma faixa do questionário; não é diagnóstico nem classificação de risco do PGR.</p>
                    <div class="n1-tools">
                        <span v-if="item.requested" class="n1-pill warn">Conversa solicitada</span>
                        <Nr1Button v-else-if="solutions.canRequest" size="sm" @click="request(item)">Solicitar conversa →</Nr1Button>
                        <Nr1Button v-else-if="!isCompany && opportunitiesUrl" size="sm" inertia :href="opportunitiesUrl">Consultar oportunidade →</Nr1Button>
                    </div>
                </article>
            </div>
        </div>

        <div v-if="solutions.requests?.length" class="n1-solutions-part">
            <h3>Seus pedidos à Talents</h3>
            <ul class="n1-reqlist">
                <li v-for="row in solutions.requests" :key="row.id">
                    <div><b>{{ row.subject }}</b><small>{{ row.kind }} · pedido em {{ row.requested_at }}</small></div>
                    <span class="n1-pill blue">{{ row.status_label }}</span>
                </li>
            </ul>
        </div>

        <p v-if="solutions.rulesUrl" class="n1-tiny no-print" style="margin-top: 12px">Regras de recomendação (revisão dos textos): <a :href="solutions.rulesUrl">abrir as regras das Soluções</a>.</p>
    </section>
</template>
