<script setup>
import { SparklesIcon } from '@heroicons/vue/24/outline';
import { onMounted } from 'vue';
import Nr1HelpTip from './Nr1HelpTip.vue';
import Nr1SectionHeader from './Nr1SectionHeader.vue';

/**
 * «Soluções Talents» no fim da Visão geral (só Talents): o título e os três serviços numerados. Os serviços do
 * catálogo, as recomendações das regras e os pedidos da empresa ficam no Plano de ação (ServicesBlock).
 */
const props = defineProps({
    solutions: { type: Object, required: true },
});

const TONES = { ok: 'ok', info: 'blue', warn: 'warn' };

// /nr1/solucoes redireciona a Talents com #solucoes-talents: rola até o bloco ao abrir.
onMounted(() => {
    if (typeof window === 'undefined' || window.location.hash !== `#${props.solutions.anchor}`) return;
    document.getElementById(props.solutions.anchor)?.scrollIntoView({ block: 'start' });
});
</script>

<template>
    <section :id="solutions.anchor" class="n1-card c12 n1-solutions" aria-labelledby="solutions-title" data-solutions-block>
        <Nr1SectionHeader id="solutions-title" :title="`Soluções ${$org}`" :icon="SparklesIcon">
            <template #title>
                <Nr1HelpTip label="as soluções" text="Serviços que podem apoiar o plano de ação, a partir dos fatores sinalizados na pesquisa." />
            </template>
        </Nr1SectionHeader>

        <div class="n1-g12 n1-solutions-cards">
            <article v-for="card in solutions.cards" :key="card.number" class="n1-card c4 n1-servicecard" :class="TONES[card.tone]">
                <span class="n1-svc-num" aria-hidden="true">{{ card.number }}</span>
                <h3>{{ card.title }}</h3>
                <span class="n1-pill" :class="TONES[card.tone]" style="align-self: flex-start">{{ card.status }}</span>
                <p>{{ card.text }}</p>
            </article>
        </div>
    </section>
</template>
