<script setup>
import { EyeIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';
import CampaignSelect from './CampaignSelect.vue';
import ClientPreviewDialog from './ClientPreviewDialog.vue';
import CompanyAvatar from './CompanyAvatar.vue';
import Nr1Button from './Nr1Button.vue';
import StatusChip from './StatusChip.vue';
import { canPreview } from './nr1Preview';

/**
 * Cabeçalho do shell NR-1: monograma + «NR-1 · PESQUISA PSICOSSOCIAL», nome da empresa em destaque, linha de contexto,
 * e à direita voltar, seletor de campanha, estado e ações contextuais. O colaborador não vê o nome da empresa.
 * Talents: «Ver como o cliente» nas seções que a empresa abre (os links da prévia só vêm para a Talents), no header principal.
 */
const props = defineProps({
    shell: { type: Object, required: true },
    context: { type: Object, required: true },
});

const PRINTABLE = ['visao-geral', 'resultados', 'plano-de-acao', 'parecer'];
const canPrint = computed(() => !props.context.collaborator && PRINTABLE.includes(props.shell.current));
const print = () => window.print();

const previewable = computed(() => canPreview(props.shell.preview, props.shell.current));
const previewDialog = ref(null);

// Só a meta curta abaixo do nome: o nome da campanha fica no seletor (linha 2), sem repetir.
const contextLine = computed(() => {
    const survey = props.context.survey;
    if (props.context.collaborator) return 'Sua campanha de participação';
    if (!survey) return '';
    if (survey.insufficientSample) return 'Amostra insuficiente';

    return survey.respondents !== null && survey.respondents !== undefined ? `${survey.respondents} respostas` : '';
});
const title = computed(() => (props.context.collaborator ? 'Campanha NR-1' : (props.context.company?.name ?? 'NR-1')));
const hasCampaignBar = computed(() => (props.context.survey && !props.context.collaborator) || props.context.survey?.statusBadge || canPrint.value);
</script>

<template>
    <header class="n1-header">
        <!-- Linha 1: identificação (o nome da empresa é o destaque) e o voltar discreto -->
        <div class="n1-header-row">
            <div class="n1-header-main">
                <CompanyAvatar v-if="!context.collaborator && context.company" :name="context.company.name" :passeg="context.company.passeg ?? null" />
                <CompanyAvatar v-else name="NR" />
                <div class="n1-header-titles">
                    <div class="n1-header-eyebrow">NR-1 · Pesquisa psicossocial</div>
                    <div class="n1-header-title" :title="title">{{ title }}<span v-if="context.company?.passeg && !context.collaborator" class="ui-origin-badge ui-origin--passeg n1-header-seal">PASSEG</span></div>
                    <div v-if="contextLine" class="n1-header-context">{{ contextLine }}</div>
                </div>
            </div>
            <Nr1Button v-if="shell.backUrl" variant="link" size="sm" class="n1-header-back no-print" :href="shell.backUrl">{{ shell.backLabel ?? ('← Voltar ao ' + $org + '') }}</Nr1Button>
        </div>

        <!-- Linha 2: a campanha (seletor flexível), o estado e imprimir -->
        <div v-if="hasCampaignBar" class="n1-header-controls" role="group" aria-label="Contexto da campanha">
            <CampaignSelect v-if="context.survey && !context.collaborator" :context="context" :shell="shell" />
            <div class="n1-header-tail">
                <StatusChip v-if="context.survey?.statusBadge" :label="context.survey.statusBadge.label" :tone="context.survey.statusBadge.tone" />
                <Nr1Button v-if="canPrint" variant="secondary" size="sm" class="no-print" @click="print">Imprimir ↓</Nr1Button>
            </div>
        </div>

        <!--
            «Ver como o cliente» fica no header principal, à esquerda do jornal: o layout oferece áreas genéricas de ações
            (#app-header-actions e #app-header-actions-mobile) e só o NR-1 as preenche, por Teleport. Desktop: botão roxo
            com texto; celular: só o ícone, com aria-label e dica. O modal continua aqui, dentro de .nr1-shell.
        -->
        <template v-if="previewable">
            <Teleport defer to="#app-header-actions">
                <button type="button" class="nr1-preview-trigger no-print" aria-haspopup="dialog" data-client-preview @click="previewDialog?.open()">
                    <EyeIcon class="nr1-preview-trigger-icon" aria-hidden="true" />Ver como o cliente
                </button>
            </Teleport>
            <Teleport defer to="#app-header-actions-mobile">
                <button
                    type="button"
                    class="nr1-preview-trigger is-icon no-print"
                    aria-haspopup="dialog"
                    aria-label="Ver como o cliente"
                    title="Ver como o cliente"
                    data-client-preview-mobile
                    @click="previewDialog?.open()"
                >
                    <EyeIcon class="nr1-preview-trigger-icon" aria-hidden="true" />
                </button>
            </Teleport>
        </template>

        <ClientPreviewDialog
            v-if="previewable"
            ref="previewDialog"
            :links="shell.preview"
            :menu="shell.menu"
            :current="shell.current"
            :company-name="context.company?.name ?? ''"
            :survey-title="context.survey?.title ?? ''"
        />
    </header>
</template>
