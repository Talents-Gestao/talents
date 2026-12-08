<script setup>
import { ClipboardDocumentCheckIcon } from '@heroicons/vue/24/outline';
import Nr1HelpTip from './Nr1HelpTip.vue';
import Nr1SectionHeader from './Nr1SectionHeader.vue';
import { computed } from 'vue';
import EmptyState from './EmptyState.vue';
import MeasureCard from './MeasureCard.vue';
import Nr1Button from './Nr1Button.vue';
import SolutionsBlock from './SolutionsBlock.vue';

/**
 * Plano de ação de uma campanha do modelo anterior. As medidas geradas (e as incluídas à mão) aparecem para a
 * Talents e, depois da publicação do parecer, para a empresa. Itens antigos do parecer ficam na lista quando
 * ainda não há medidas. Logo depois das ações, o bloco «Serviços que a empresa pode contratar».
 */
const props = defineProps({
    plan: { type: Object, required: true },
    notice: { type: String, default: 'Pesquisa no modelo anterior' },
    solutions: { type: Object, default: null },
    opportunitiesUrl: { type: String, default: null },
});

const STATUS = { pending: 'Pendente', in_progress: 'Em andamento', done: 'Concluída', completed: 'Concluída', open: 'Aberta' };
const measures = computed(() => props.plan.measures ?? []);
const usingMeasures = computed(() => measures.value.length > 0);
const proposedCount = computed(() => (usingMeasures.value ? measures.value.length : props.plan.items.length));
const withResponsible = computed(() => (usingMeasures.value
    ? measures.value.filter((measure) => measure.confirmed).length
    : props.plan.items.filter((item) => item.responsible).length));
</script>

<template>
    <div>
        <div class="n1-intro">
            <div>
                <div class="n1-eyebrow">Plano de ação</div>
                <h1>Da análise à execução.<Nr1HelpTip label="o plano de ação" text="Medidas do plano registrado no parecer técnico desta campanha, com responsáveis e prazos." /></h1>
            </div>
        </div>

        <EmptyState v-if="plan.locked" :title="`O plano aparece quando a ${$org} publicar o parecer`" text="Você será avisado quando o parecer técnico e o plano de ação estiverem disponíveis." />

        <div v-else class="n1-g12">
            <div class="n1-card n1-stat teal c4"><div class="n1-cap">Ações propostas</div><div class="n1-big">{{ proposedCount }}</div></div>
            <div class="n1-card n1-stat purple c4"><div class="n1-cap">Com responsável</div><div class="n1-big">{{ withResponsible }}</div></div>
            <div class="n1-card n1-stat gold c4"><div class="n1-cap">Sem responsável</div><div class="n1-big">{{ proposedCount - withResponsible }}</div></div>

            <section class="n1-card c12" aria-labelledby="legacy-plan-title">
                <Nr1SectionHeader id="legacy-plan-title" :title="usingMeasures ? 'Medidas do plano de ação' : 'Medidas do parecer'" :icon="ClipboardDocumentCheckIcon">
                    <template #actions><span class="n1-pill" :class="plan.published ? 'ok' : 'gray'">{{ plan.published ? `Publicado em ${plan.publishedAt}` : 'Rascunho' }}</span></template>
                </Nr1SectionHeader>
                <template v-if="usingMeasures">
                    <MeasureCard
                        v-for="measure in measures"
                        :key="measure.id"
                        :measure="measure"
                        :users="plan.users ?? []"
                        :effectiveness-results="plan.effectivenessResults ?? {}"
                    />
                </template>
                <EmptyState v-else-if="!plan.items.length" title="Plano de ação ainda não elaborado" text="As medidas aparecem aqui quando a pesquisa encerra e a Mia gera o plano." />
                <ul v-else class="n1-planlist">
                    <li v-for="item in plan.items" :key="item.id">
                        <div>
                            <b>{{ item.title }}</b>
                            <p v-if="item.description">{{ item.description }}</p>
                            <p>Responsável: {{ item.responsible || 'a definir' }} · Prazo: {{ item.due || 'a definir' }}</p>
                        </div>
                        <span class="n1-pill blue">{{ STATUS[item.status] ?? item.status }}</span>
                    </li>
                </ul>
                <div class="n1-tools no-print" style="margin-top: 12px">
                    <Nr1Button v-if="plan.pdfUrl" size="sm" :href="plan.pdfUrl" external>Ver impressão do plano ↓</Nr1Button>
                    <Nr1Button v-if="plan.editUrl" size="sm" variant="primary" inertia :href="plan.editUrl">Editar no Parecer →</Nr1Button>
                </div>
            </section>
        </div>

        <!-- Serviços que a empresa pode contratar, logo depois das ações -->
        <div v-if="solutions" class="n1-g12" style="margin-top: 17px">
            <ServicesBlock :solutions="solutions" :opportunities-url="opportunitiesUrl" />
        </div>
    </div>
</template>
