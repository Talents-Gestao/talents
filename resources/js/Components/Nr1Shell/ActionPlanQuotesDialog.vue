<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Nr1Button from './Nr1Button.vue';
import { useNr1Toast } from './useNr1Toast';

/**
 * «Orçamentos solicitados» (só Talents): lista os pedidos de orçamento da campanha e muda a situação
 * (Nova / Em análise / Respondida). A lista só chega nas props da Talents; a rota de status também recusa a empresa.
 */
const props = defineProps({
    quotes: { type: Object, required: true },
});

const { push } = useNr1Toast();
const dialog = ref(null);
const saving = ref(null);

const open = () => dialog.value?.showModal();
const close = () => dialog.value?.close();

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
                <h2 id="quotes-title">Orçamentos solicitados</h2>
                <Nr1Button variant="icon" size="sm" aria-label="Fechar" @click="close">
                    <svg viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M5 5l10 10M15 5L5 15" stroke-linecap="round" />
                    </svg>
                </Nr1Button>
            </div>

            <p v-if="!props.quotes.rows.length" class="n1-tiny">Nenhum orçamento foi solicitado para esta campanha.</p>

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
                            <td>{{ row.company }}</td>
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
            <p class="n1-tiny" style="margin-top: 10px">Os pedidos também aparecem na fila de Oportunidades NR-1, com a lista de medidas do plano.</p>
        </div>
    </dialog>
</template>
