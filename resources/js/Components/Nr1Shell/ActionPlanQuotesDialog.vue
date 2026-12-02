<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Nr1Button from './Nr1Button.vue';
import { useNr1Toast } from './useNr1Toast';

/**
 * «Orçamentos solicitados» (só Talents): lista os pedidos de orçamento e muda a situação (Nova / Em análise /
 * Respondida). A lista só chega nas props da Talents; a rota de status também recusa a empresa.
 * Dois usos, o mesmo componente e a mesma rota: Plano de ação do NR-1 (pedidos da campanha) e Leads (todas as empresas).
 * Em Leads cada pedido traz `details`: clicar abre os detalhes, com «Cancelar» e «Abrir lead» (emite `open-lead` com o
 * pré-preenchimento do formulário de novo lead; nada é criado aqui).
 */
const props = defineProps({
    quotes: { type: Object, required: true },
    emptyText: { type: String, default: 'Nenhum orçamento foi solicitado para esta campanha.' },
    footnote: { type: String, default: 'Os pedidos também aparecem na fila de Oportunidades NR-1, com a lista de medidas do plano.' },
});
const emit = defineEmits(['open-lead']);

const { push } = useNr1Toast();
const dialog = ref(null);
const saving = ref(null);
const selectedId = ref(null);

const selected = computed(() => props.quotes.rows.find((row) => row.id === selectedId.value) ?? null);
const hasDetails = computed(() => props.quotes.rows.some((row) => row.details));

const open = () => {
    selectedId.value = null;
    dialog.value?.showModal();
};
const close = () => dialog.value?.close();
const showDetails = (row) => {
    selectedId.value = row.id;
};
const openLead = () => {
    if (!selected.value?.details) return;
    emit('open-lead', { ...selected.value.details.lead });
    close();
};

const changeStatus = (row, status) => {
    if (!row.url || status === row.status) {
        return;
    }
    saving.value = row.id;
    router.patch(
        row.url,
        { status },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                const flash = page.props.flash ?? {};
                if (flash.error) {
                    push(flash.error, 'error');
                } else {
                    push(flash.success ?? 'Situação do orçamento atualizada.');
                }
            },
            onFinish: () => {
                saving.value = null;
            },
        },
    );
};
</script>

<template>
    <Nr1Button class="no-print" data-quotes-button @click="open">
        Orçamentos solicitados
        <span class="n1-quote-count" :aria-label="props.quotes.open_count + ' em aberto'">{{ props.quotes.open_count }}</span>
    </Nr1Button>

    <dialog ref="dialog" class="n1-dialog" aria-labelledby="quotes-title" @click.self="close">
        <div class="n1-dialog-box">
            <div class="n1-sectiontop">
                <h2 id="quotes-title">{{ selected ? 'Pedido de orçamento' : 'Orçamentos solicitados' }}</h2>
                <Nr1Button variant="icon" size="sm" aria-label="Fechar" @click="close">
                    <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M5 5l10 10M15 5L5 15" stroke-linecap="round" />
                    </svg>
                </Nr1Button>
            </div>

            <!-- Detalhes do pedido (Leads) -->
            <template v-if="selected && selected.details">
                <Nr1Button variant="link" size="sm" class="n1-quote-back" @click="selectedId = null">← Todos os pedidos</Nr1Button>
                <dl class="n1-quote-details" data-quote-details>
                    <div>
                        <dt>Empresa</dt>
                        <dd>
                            <b>{{ selected.details.company.legal_name || selected.details.company.name }}</b>
                            <span v-if="selected.details.company.legal_name && selected.details.company.name !== selected.details.company.legal_name"> ({{ selected.details.company.name }})</span>
                            <br />CNPJ: {{ selected.details.company.cnpj || 'não informado no cadastro da empresa' }}
                            <template v-if="selected.details.company.contact">
                                <br />Contato:
                                {{ [selected.details.company.contact.name, selected.details.company.contact.email, selected.details.company.contact.phone].filter(Boolean).join(' · ') }}
                            </template>
                        </dd>
                    </div>
                    <div>
                        <dt>Quem pediu</dt>
                        <dd>
                            <b>{{ selected.details.requester.name || '—' }}</b>
                            <template v-if="selected.details.requester.email"><br />{{ selected.details.requester.email }}</template>
                            <template v-if="selected.details.requester.phone"><br />{{ selected.details.requester.phone }}</template>
                            <br />Em {{ selected.requested_at }}
                        </dd>
                    </div>
                    <div>
                        <dt>Campanha</dt>
                        <dd>
                            <a v-if="selected.details.survey.url" :href="selected.details.survey.url" class="n1-quote-link">{{ selected.details.survey.title }} — abrir no painel NR-1</a>
                            <span v-else>{{ selected.details.survey.title || '—' }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt>Medidas do plano</dt>
                        <dd>
                            <ul v-if="selected.details.measures.length" class="n1-quote-measures">
                                <li v-for="(measure, index) in selected.details.measures" :key="index">
                                    <span>{{ measure.factor }}</span>
                                    <span v-if="measure.band" class="n1-pill">{{ measure.band }}</span>
                                </li>
                            </ul>
                            <span v-else>Nenhuma medida no plano.</span>
                        </dd>
                    </div>
                    <div>
                        <dt><label :for="`quote-status-${selected.id}`">Status</label></dt>
                        <dd>
                            <select
                                v-if="selected.url"
                                :id="`quote-status-${selected.id}`"
                                :value="selected.status"
                                class="n1-field"
                                :disabled="saving === selected.id"
                                @change="changeStatus(selected, $event.target.value)"
                            >
                                <option v-for="(label, value) in props.quotes.statuses" :key="value" :value="value">{{ label }}</option>
                            </select>
                            <span v-else class="n1-pill">{{ selected.closed_label ?? selected.status_label }}</span>
                        </dd>
                    </div>
                </dl>
                <div class="n1-quote-footer">
                    <Nr1Button @click="close">Cancelar</Nr1Button>
                    <Nr1Button variant="primary" data-open-lead @click="openLead">Abrir lead</Nr1Button>
                </div>
            </template>

            <template v-else>
                <p v-if="!props.quotes.rows.length" class="n1-tiny">{{ props.emptyText }}</p>

                <div v-else class="n1-quote-table-wrap">
                    <table class="n1-quote-table">
                        <thead>
                            <tr>
                                <th scope="col">Empresa</th>
                                <th scope="col">Campanha</th>
                                <th scope="col">Solicitante</th>
                                <th scope="col">Data</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in props.quotes.rows" :key="row.id">
                                <td>
                                    <button v-if="row.details" type="button" class="n1-linkbtn n1-quote-open" :aria-label="'Ver detalhes do pedido de ' + row.company" @click="showDetails(row)">{{ row.company }}</button>
                                    <template v-else>{{ row.company }}</template>
                                </td>
                                <td>{{ row.survey }}</td>
                                <td>{{ row.requester }}</td>
                                <td>{{ row.requested_at }}</td>
                                <td>
                                    <select
                                        v-if="row.url"
                                        :value="row.status"
                                        class="n1-field"
                                        :disabled="saving === row.id"
                                        :aria-label="'Status do orçamento de ' + row.requester"
                                        @change="changeStatus(row, $event.target.value)"
                                    >
                                        <option v-for="(label, value) in props.quotes.statuses" :key="value" :value="value">{{ label }}</option>
                                    </select>
                                    <span v-else class="n1-pill">{{ row.closed_label ?? row.status_label }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="hasDetails" class="n1-tiny" style="margin-top: 10px">Clique na empresa para ver os detalhes do pedido e abrir um lead.</p>
                <p class="n1-tiny" style="margin-top: 10px">{{ props.footnote }}</p>
            </template>
        </div>
    </dialog>
</template>
