<script setup>
import ClientActionPlanBody from '@/Components/Nr1Legacy/ClientActionPlanBody.vue';
import LaudoBody from '@/Components/Nr1Legacy/LaudoBody.vue';
import { computed } from 'vue';
import InventoryBlock from './InventoryBlock.vue';
import Nr1HelpTip from './Nr1HelpTip.vue';

/**
 * Parecer (modelo anterior): o texto e o plano e, por último, o Inventário de Riscos Psicossocial (antes na seção
 * Documentos). Talents: o inventário e a publicação são um card só dentro do LaudoBody (com «Imprimir» e o histórico),
 * seguido do botão de publicar e da Zona de perigo. Empresa (e prévia «Ver como o cliente»): só o bloco do inventário,
 * sem publicar nem histórico; o arquivo chega depois da publicação do parecer; sem «Planos de ação», vê só o inventário.
 */
const props = defineProps({
    documents: { type: Object, required: true },
    inventory: { type: Object, default: null },
    notice: { type: String, default: 'Pesquisa no modelo anterior' },
});

const laudo = computed(() => props.documents.laudo ?? null);
</script>

<template>
    <div>
        <div class="n1-intro">
            <div v-if="laudo">
                <div class="n1-eyebrow">Parecer</div>
                <h1>Parecer técnico.<Nr1HelpTip label="o parecer" text="Parecer técnico com a Mia e Inventário de Riscos Psicossocial. O parecer abre expandido e o plano de ação, recolhido; o inventário e a publicação ficam no fim da página. A publicação do parecer exige o inventário psicossocial no painel da empresa." /></h1>
            </div>
            <div v-else>
                <div class="n1-eyebrow">Parecer</div>
                <h1>Parecer da sua empresa.<Nr1HelpTip label="o parecer" :text="`O parecer técnico e os documentos publicados pela ${$org} aparecem aqui, para consulta da sua empresa.`" /></h1>
            </div>
        </div>

        <template v-if="laudo">
            <div class="nr1-theme">
                <LaudoBody v-bind="laudo" :inventory="inventory" shell-mode />
            </div>
        </template>

        <template v-else-if="documents.actionPlan">
            <div class="nr1-theme">
                <ClientActionPlanBody v-bind="documents.actionPlan" />
            </div>
        </template>

        <!-- Empresa: último bloco, o Inventário de Riscos Psicossocial (na Talents ele já está unificado com a publicação) -->
        <div v-if="inventory && !laudo" class="n1-g12" style="margin-top: 17px">
            <InventoryBlock :title="inventory.title" :text="inventory.text" :url="inventory.url" button-label="Baixar" :pending="inventory.pending" />
        </div>
    </div>
</template>
