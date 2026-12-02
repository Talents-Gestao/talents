<script setup>
import ClientActionPlanBody from '@/Components/Nr1Legacy/ClientActionPlanBody.vue';
import LaudoBody from '@/Components/Nr1Legacy/LaudoBody.vue';
import { computed } from 'vue';
import InventoryBlock from './InventoryBlock.vue';
import Nr1HelpTip from './Nr1HelpTip.vue';

/**
 * Parecer (modelo anterior): o texto, o plano e a publicação ficam na mesma tela e, por último, o Inventário de Riscos
 * Psicossocial (antes na seção Documentos). O cadastro técnico abre pelo fluxo de publicação (prévia do inventário).
 * A empresa só recebe o arquivo depois da publicação do parecer; sem «Planos de ação», vê só o inventário.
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
                <h1>Parecer técnico.<Nr1HelpTip label="o parecer" text="Parecer técnico com a Mia e Inventário de Riscos Psicossocial. O parecer abre expandido; o plano de ação e os anexos, recolhidos. A publicação do parecer exige o inventário psicossocial no painel da empresa." /></h1>
            </div>
            <div v-else>
                <div class="n1-eyebrow">Parecer</div>
                <h1>Parecer da sua empresa.<Nr1HelpTip label="o parecer" text="O parecer técnico e os documentos publicados pela Talents aparecem aqui, para consulta da sua empresa." /></h1>
            </div>
        </div>

        <template v-if="laudo">
            <div class="nr1-theme">
                <LaudoBody v-bind="laudo" shell-mode />
            </div>
        </template>

        <template v-else-if="documents.actionPlan">
            <div class="nr1-theme">
                <ClientActionPlanBody v-bind="documents.actionPlan" />
            </div>
        </template>

        <!-- Último bloco: o Inventário de Riscos Psicossocial -->
        <div v-if="inventory" class="n1-g12" style="margin-top: 17px">
            <InventoryBlock
                :title="inventory.title"
                :text="inventory.text"
                :url="inventory.url"
                :button-label="laudo ? 'Imprimir ↓' : 'Baixar'"
                :pending="inventory.pending"
            >
                <template v-if="inventory.history">
                    <div class="n1-divider"></div>
                    <h3>Histórico</h3>
                    <p v-if="!inventory.history.length" class="n1-tiny">Publicações do parecer e versões liberadas dos documentos aparecem aqui.</p>
                    <ul v-else class="n1-history">
                        <li v-for="(row, index) in inventory.history" :key="index">
                            <time>{{ row.at }}</time>
                            <span>{{ row.label }}</span>
                        </li>
                    </ul>
                </template>
            </InventoryBlock>
        </div>
    </div>
</template>
