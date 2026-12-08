<script setup>
import { CheckBadgeIcon } from '@heroicons/vue/24/outline';
import Nr1HelpTip from './Nr1HelpTip.vue';
import Nr1SectionHeader from './Nr1SectionHeader.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InventoryBlock from './InventoryBlock.vue';
import Nr1Button from './Nr1Button.vue';
import PublicationChecklist from './PublicationChecklist.vue';
import ReviewStepper from './ReviewStepper.vue';
import ReviewTimeline from './ReviewTimeline.vue';
import TechnicalOpinionCard from './TechnicalOpinionCard.vue';
import { useNr1Toast } from './useNr1Toast';

/**
 * «Parecer» da campanha V11 (antiga Central de documentos): parecer técnico (Talents), revisão e publicação e, por
 * último, o Inventário de Riscos Psicossocial. Na revisão: iniciar, gerar os documentos e publicar (com o MFA recente).
 * Rodadas paradas no antigo fluxo de revisão externa podem ser publicadas ou voltar para edição. A empresa só vê a rodada publicada, a ciência e a integração ao PGR. Só apresentação:
 * cada ação posta para a rota que já existe.
 */
const props = defineProps({
    documents: { type: Object, required: true },
});

const { push } = useNr1Toast();
const isTalents = computed(() => props.documents.mode === 'talents');
const round = computed(() => props.documents.round);
const shown = computed(() => (isTalents.value ? (round.value?.versions?.length ? round.value : (props.documents.publishedRound ?? round.value)) : round.value));
const inventory = computed(() => shown.value?.versions?.find((version) => version.type === 'technical_report') ?? null);
const inventoryUrl = computed(() => (inventory.value?.download_url && inventory.value?.pdf_ready ? inventory.value.download_url : null));
const inventoryMeta = computed(() =>
    inventory.value ? `Versão ${inventory.value.version_number} · ${inventory.value.public_identifier} · gerado em ${inventory.value.generated_at}` : '',
);

const HELP = {
    draft: 'Gere os documentos, confira as pendências e publique.',
    // Estados do fluxo de revisão externa encerrado: a rodada pode ser publicada ou voltar para edição.
    in_review: 'Rodada parada no fluxo de revisão externa, que foi encerrado. Publique os documentos já gerados ou volte para edição.',
    changes_requested: 'Rodada parada no fluxo de revisão externa, que foi encerrado. Volte para edição para ajustar e gerar novas versões, ou publique como está.',
    approved: 'Rodada parada no fluxo de revisão externa, que foi encerrado. Publique os documentos ou volte para edição.',
    published: 'Documentos publicados para a empresa.',
};
const help = computed(() => HELP[round.value?.status] ?? '');

const back = () => ({ _nr1_return: window.location.pathname + window.location.search });
// O controller responde com redirect e mensagem: erro de regra vira toast de erro, não de sucesso.
const notify = (page, message) => {
    const flash = page?.props?.flash ?? {};
    if (flash.error) {
        push(flash.error, 'error');
    } else if (message) {
        push(message);
    }
};
const post = (url, message, data = {}, confirm = null) => {
    if (confirm && !window.confirm(confirm)) return;
    router.post(url, { ...data, ...back() }, { preserveScroll: true, onSuccess: (page) => notify(page, message) });
};

// Empresa: integração ao PGR
const pgrForm = useForm({ evidence: null, note: '' });
const confirmPgr = () => pgrForm.post(props.documents.urls.pgrIntegration, { preserveScroll: true, forceFormData: true, onSuccess: () => push('Integração ao PGR confirmada.') });
</script>

<template>
    <div>
        <div class="n1-intro">
            <div v-if="isTalents">
                <div class="n1-eyebrow">Parecer</div>
                <h1>Parecer técnico.<Nr1HelpTip label="o parecer" text="Parecer técnico com a Mia, revisão e publicação dos documentos e, por último, o Inventário de Riscos Psicossocial." /></h1>
            </div>
            <div v-else>
                <div class="n1-eyebrow">Parecer</div>
                <h1>Parecer da sua empresa.<Nr1HelpTip label="o parecer" :text="`A publicação da ${$org}, o registro de ciência, a integração ao PGR e o Inventário de Riscos Psicossocial.`" /></h1>
            </div>
        </div>

        <div class="n1-g12">
            <TechnicalOpinionCard v-if="isTalents && documents.opinion" :opinion="documents.opinion" />

            <!-- Talents: revisão e publicação -->
            <section v-if="isTalents" class="n1-card c12" aria-labelledby="parecer-publication-title">
                <Nr1SectionHeader id="parecer-publication-title" title="Revisão e publicação" :icon="CheckBadgeIcon">
                    <template v-if="round" #actions>
                        <span class="n1-pill" :class="round.status === 'published' ? 'ok' : round.status === 'approved' ? 'blue' : round.status === 'draft' ? 'gray' : 'warn'">{{ round.status_label }}</span>
                    </template>
                </Nr1SectionHeader>

                <template v-if="round">
                    <ReviewStepper :status="round.status" />
                    <div class="n1-doc-approval">
                        <div class="n1-row"><b>{{ round.status === 'published' ? 'Documento publicado' : round.status_label }}</b><span class="n1-tag">Versão {{ round.number }}</span></div>
                        <p class="n1-tiny">{{ help }}</p>

                        <div v-if="round.change_request" class="n1-notice warn" role="status" data-change-request>
                            <b>Alteração solicitada por {{ round.change_request.by }} em {{ round.change_request.at }}:</b>
                            <p style="margin: 6px 0 0; white-space: pre-line">{{ round.change_request.text }}</p>
                        </div>

                        <PublicationChecklist v-if="round.status !== 'published'" :pending="round.pending" :company-url="documents.urls.company" />

                        <div class="n1-docactions no-print">
                            <Nr1Button size="sm" :disabled="!documents.canStart" @click="post(documents.urls.start, 'Nova revisão iniciada.')">Iniciar nova revisão</Nr1Button>
                            <Nr1Button size="sm" :disabled="!round.actions.regenerate" @click="post(documents.urls.regenerate, 'Documentos gerados: nova versão congelada, com hash.')">{{ round.versions.length ? 'Gerar novas versões' : 'Gerar documentos' }}</Nr1Button>
                            <Nr1Button v-if="round.actions.reopen" size="sm" data-reopen @click="post(documents.urls.reopen, 'Rodada de volta para edição.')">Voltar para edição</Nr1Button>
                        </div>

                        <div class="n1-docactions no-print">
                            <Nr1Button variant="primary" size="sm" :disabled="!round.actions.publish" @click="post(documents.urls.publish, 'Documentos publicados para a empresa.', {}, 'Publicar os documentos para a empresa? A publicação pede a verificação em duas etapas recente.')">Publicar</Nr1Button>
                        </div>

                        <dl v-if="round.published_at" class="n1-docmeta">
                            <div><dt class="n1-cap">Publicado em</dt><dd>{{ round.published_at }} por {{ round.published_by }}</dd></div>
                            <div><dt class="n1-cap">Protocolo de encaminhamento</dt><dd>{{ round.protocol }}</dd></div>
                            <div><dt class="n1-cap">Ciência da empresa</dt><dd>{{ round.acknowledgement ? `${round.acknowledgement.by} em ${round.acknowledgement.at}` : 'Pendente' }}</dd></div>
                            <div><dt class="n1-cap">Integração ao PGR</dt><dd>{{ round.pgr_integration ? `Confirmada por ${round.pgr_integration.by} em ${round.pgr_integration.at}` : 'Pendente' }}</dd></div>
                        </dl>
                    </div>
                </template>
                <div v-else class="n1-docactions no-print">
                    <p class="n1-tiny">Ainda não há revisão nesta campanha.</p>
                    <Nr1Button variant="primary" size="sm" :disabled="!documents.canStart" @click="post(documents.urls.start, 'Revisão iniciada. Gere os documentos para começar.')">Iniciar revisão</Nr1Button>
                </div>

                <div v-if="documents.publishedRound" class="n1-smallbox" style="margin-top: 12px">
                    <div class="n1-mini-head">Última rodada publicada: revisão {{ documents.publishedRound.number }}</div>
                    <p class="n1-tiny">Publicada em {{ documents.publishedRound.published_at }}. A empresa continua vendo esta versão enquanto a nova revisão não for publicada.</p>
                </div>

                <div class="n1-divider"></div>
                <h3>Histórico</h3>
                <ReviewTimeline :history="round?.history ?? documents.publishedRound?.history ?? []" />
            </section>

            <!-- Empresa: publicação, ciência e integração ao PGR -->
            <section v-else class="n1-card c12" aria-labelledby="parecer-company-title">
                <Nr1SectionHeader id="parecer-company-title" title="Publicação" :icon="CheckBadgeIcon">
                    <template v-if="round" #actions>
                        <span class="n1-status ok"><span class="n1-dot" aria-hidden="true"></span>Publicado</span>
                    </template>
                </Nr1SectionHeader>

                <p v-if="!round" class="n1-notice warn" role="status">Documento em revisão pela {{ $org }}.</p>

                <template v-else>
                    <dl class="n1-docmeta">
                        <div><dt class="n1-cap">Versão publicada</dt><dd>Revisão {{ round.number }}</dd></div>
                        <div><dt class="n1-cap">Publicado em</dt><dd>{{ round.published_at }}</dd></div>
                        <div><dt class="n1-cap">Protocolo</dt><dd>{{ round.protocol }}</dd></div>
                        <div><dt class="n1-cap">Ciência da empresa</dt><dd>{{ round.acknowledgement ? `${round.acknowledgement.by} em ${round.acknowledgement.at}` : 'Pendente' }}</dd></div>
                    </dl>

                    <div v-if="documents.canRecord" class="n1-docactions no-print">
                        <Nr1Button v-if="!round.acknowledgement" variant="primary" size="sm" @click="post(documents.urls.acknowledge, 'Ciência registrada.')">Registrar ciência dos documentos</Nr1Button>
                        <form v-if="!round.pgr_integration" class="n1-smallbox" @submit.prevent="confirmPgr">
                            <div class="n1-mini-head">Confirmar a integração ao PGR</div>
                            <p class="n1-tiny">Só com a evidência (documento de SST). Campo separado da ciência.</p>
                            <div class="n1-fields">
                                <div>
                                    <label class="n1-label" for="pgr-evidence">Evidência (até 20 MB)</label>
                                    <input id="pgr-evidence" type="file" class="n1-field" required @input="pgrForm.evidence = $event.target.files[0]" />
                                    <p v-if="pgrForm.errors.evidence" class="n1-tiny" style="color: #a6334b">{{ pgrForm.errors.evidence }}</p>
                                </div>
                                <div>
                                    <label class="n1-label" for="pgr-note">Observação (opcional)</label>
                                    <input id="pgr-note" v-model="pgrForm.note" type="text" class="n1-field" />
                                </div>
                            </div>
                            <div style="margin-top: 10px"><Nr1Button type="submit" size="sm" :loading="pgrForm.processing">Confirmar integração ao PGR</Nr1Button></div>
                        </form>
                        <p v-else class="n1-tiny">Integração ao PGR confirmada por {{ round.pgr_integration.by }} em {{ round.pgr_integration.at }}.</p>
                    </div>

                    <div class="n1-divider"></div>
                    <h3>Histórico</h3>
                    <ReviewTimeline :history="round.history" />
                </template>
            </section>

            <!-- Último bloco: o Inventário de Riscos Psicossocial -->
            <InventoryBlock
                text="Documento único centralizado: dados da empresa, metodologia, resultados, pontos fortes, prioridades, medidas, responsáveis, prazos, evidências e acompanhamento."
                :url="inventoryUrl"
                :meta="inventoryMeta"
                :pending="isTalents ? 'Ainda não gerado.' : ('Disponível quando a ' + $org + ' publicar o parecer.')"
            />
        </div>
    </div>
</template>
