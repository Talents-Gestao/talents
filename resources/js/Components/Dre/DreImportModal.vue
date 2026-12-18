<script setup>
import Modal from '@/Components/Modal.vue';
import UiAlert from '@/Components/Ui/UiAlert.vue';
import UiBadge from '@/Components/Ui/UiBadge.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import UiField from '@/Components/Ui/UiField.vue';
import UiSelect from '@/Components/Ui/UiSelect.vue';
import { ArrowDownTrayIcon, ArrowUpTrayIcon, DocumentIcon } from '@heroicons/vue/24/outline';
import { ExclamationTriangleIcon, XCircleIcon } from '@heroicons/vue/20/solid';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, reactive, ref, watch } from 'vue';

/**
 * Importar planilha no DRE: (1) envio do .xlsx/.csv com o ano (o da planilha, se houver) e o modelo para baixar;
 * (2) prévia sem gravar — o que vai mudar por conta e mês, contadores, erros e avisos por linha; (3) resumo depois de
 * confirmar. Quem grava e audita é o servidor (mesmo caminho do lançamento manual); a tela só mostra.
 */
const props = defineProps({
    show: { type: Boolean, default: false },
    year: { type: Number, required: true },
    years: { type: Array, default: () => [] },
});
const emit = defineEmits(['close']);

const SHEET_YEAR = '';
const state = reactive({ step: 'upload', file: null, year: SHEET_YEAR, busy: false, error: '', preview: null, summary: null });
const fileInput = ref(null);

const yearOptions = computed(() => [...new Set([...props.years, props.year, new Date().getFullYear()])].sort((a, b) => b - a));
const templateYear = computed(() => (state.year === SHEET_YEAR ? props.year : Number(state.year)));
const templateUrl = computed(() => route('admin.dre.importacao.modelo', { ano: templateYear.value }));
const counts = computed(() => state.preview?.counts ?? {});
const toSave = computed(() => (counts.value.new ?? 0) + (counts.value.changed ?? 0));
const errors = computed(() => (state.preview?.issues ?? []).filter((i) => i.level === 'error'));
const warnings = computed(() => (state.preview?.issues ?? []).filter((i) => i.level === 'warning'));
const hiddenChanges = computed(() => Math.max(0, toSave.value - (state.preview?.changes?.length ?? 0)));

const reset = () => Object.assign(state, { step: 'upload', file: null, year: SHEET_YEAR, busy: false, error: '', preview: null, summary: null });
watch(() => props.show, (show) => { if (show) reset(); });

const message = (error) => error?.response?.data?.errors?.file?.[0]
    ?? error?.response?.data?.errors?.year?.[0]
    ?? error?.response?.data?.message
    ?? 'Não foi possível concluir. Tente de novo.';

const pick = (event) => {
    state.file = event.target.files?.[0] ?? null;
    state.error = '';
};

const upload = async () => {
    if (!state.file) {
        state.error = 'Escolha a planilha (.xlsx ou .csv).';
        return;
    }
    const data = new FormData();
    data.append('file', state.file);
    if (state.year !== SHEET_YEAR) data.append('year', state.year);
    state.busy = true;
    state.error = '';
    try {
        state.preview = (await axios.post(route('admin.dre.importacao.store'), data)).data;
        state.year = state.preview.year;
        state.step = 'preview';
    } catch (error) {
        state.error = message(error);
    } finally {
        state.busy = false;
    }
};

const changeYear = async (year) => {
    state.busy = true;
    state.error = '';
    try {
        state.preview = (await axios.post(route('admin.dre.importacao.previa', { token: state.preview.token }), { year })).data;
        state.year = state.preview.year;
    } catch (error) {
        state.error = message(error);
    } finally {
        state.busy = false;
    }
};

const confirmImport = async () => {
    state.busy = true;
    state.error = '';
    try {
        state.summary = (await axios.post(route('admin.dre.importacao.confirmar', { token: state.preview.token }), { year: state.preview.year })).data.summary;
        state.step = 'done';
        router.reload({ preserveScroll: true });
    } catch (error) {
        state.error = message(error);
    } finally {
        state.busy = false;
    }
};

/** Cancelar apaga o arquivo guardado (também some sozinho em 24 h). */
const discard = () => {
    if (state.preview?.token && state.step === 'preview') {
        axios.delete(route('admin.dre.importacao.cancelar', { token: state.preview.token })).catch(() => {});
    }
};
const close = () => {
    if (state.busy) return;
    discard();
    emit('close');
};
const another = () => {
    discard();
    reset();
};

const plural = (n, one, many) => `${n.toLocaleString('pt-BR')} ${n === 1 ? one : many}`;
const STATUS = { new: { tone: 'success', label: 'Novo' }, changed: { tone: 'info', label: 'Alterado' } };
</script>

<template>
    <Modal :show="show" max-width="4xl" :closeable="!state.busy" @close="close">
        <div class="flex max-h-[85vh] flex-col">
            <header class="border-b border-slate-200 px-5 py-4 sm:px-6">
                <h2 class="text-lg font-semibold text-slate-900">Importar planilha</h2>
                <p class="mt-0.5 text-sm text-slate-600">
                    <template v-if="state.step === 'upload'">Envie os lançamentos do ano numa planilha. Antes de gravar, você vê o que vai mudar.</template>
                    <template v-else-if="state.step === 'preview'">Prévia de {{ state.preview.file_name }} — nada foi gravado ainda.</template>
                    <template v-else>Importação concluída.</template>
                </p>
            </header>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4 sm:px-6">
                <UiAlert v-if="state.error" tone="danger" class="mb-4">{{ state.error }}</UiAlert>

                <!-- 1) Envio -->
                <form v-if="state.step === 'upload'" id="dre-import-upload" class="space-y-4" @submit.prevent="upload">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <UiField id="dre-import-year" label="Ano dos lançamentos" hint="Sem escolher, vale o ano informado na planilha.">
                            <UiSelect id="dre-import-year" v-model="state.year">
                                <option :value="SHEET_YEAR">Ano da planilha</option>
                                <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                            </UiSelect>
                        </UiField>
                        <div class="flex flex-col justify-end">
                            <!-- Link comum (não o Link do Inertia): o navegador baixa o arquivo. -->
                            <a :href="templateUrl" download class="ui-btn ui-btn--secondary self-start">
                                <ArrowDownTrayIcon class="-ml-0.5 h-4 w-4" aria-hidden="true" /> Baixar modelo de {{ templateYear }}
                            </a>
                            <p class="mt-1 text-xs text-slate-600">O modelo já vem com as contas e os valores atuais do ano.</p>
                        </div>
                    </div>

                    <label class="ui-upload block cursor-pointer">
                        <ArrowUpTrayIcon class="mx-auto mb-1 h-5 w-5" aria-hidden="true" />
                        <span v-if="!state.file">Escolher planilha (.xlsx ou .csv, até 5 MB)</span>
                        <span v-else class="inline-flex max-w-full items-center gap-1.5 break-all font-semibold">
                            <DocumentIcon class="h-4 w-4 shrink-0" aria-hidden="true" /> {{ state.file.name }}
                        </span>
                        <input ref="fileInput" type="file" class="sr-only" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" @change="pick" />
                    </label>

                    <ul class="list-disc space-y-1 pl-5 text-sm text-slate-600">
                        <li>Célula vazia não altera o valor gravado; 0 grava zero.</li>
                        <li>Conta que não existe no plano de contas não é criada: aparece como erro.</li>
                        <li>Meses fechados e linhas de resultado (Receita líquida, Lucros) são ignorados.</li>
                        <li>Planilhas com macro (.xlsm) não são aceitas.</li>
                    </ul>
                </form>

                <!-- 2) Prévia -->
                <div v-else-if="state.step === 'preview'" class="space-y-4">
                    <div class="flex flex-wrap items-end gap-3">
                        <UiField id="dre-import-preview-year" label="Ano">
                            <UiSelect id="dre-import-preview-year" :model-value="state.preview.year" :disabled="state.busy" @update:model-value="changeYear(Number($event))">
                                <option v-for="y in [...new Set([...yearOptions, state.preview.year])].sort((a, b) => b - a)" :key="y" :value="y">{{ y }}</option>
                            </UiSelect>
                        </UiField>
                        <p v-if="state.preview.sheet_year && state.preview.sheet_year !== state.preview.year" class="pb-2 text-sm font-semibold text-[rgb(var(--ui-warn))]">
                            A planilha diz {{ state.preview.sheet_year }}.
                        </p>
                    </div>

                    <ul class="grid grid-cols-2 gap-2 sm:grid-cols-5" aria-label="Resumo da prévia">
                        <li class="dre-card px-3 py-2"><p class="text-xs text-slate-600">Novos</p><p class="text-lg font-bold">{{ counts.new }}</p></li>
                        <li class="dre-card px-3 py-2"><p class="text-xs text-slate-600">Alterados</p><p class="text-lg font-bold">{{ counts.changed }}</p></li>
                        <li class="dre-card px-3 py-2"><p class="text-xs text-slate-600">Sem mudança</p><p class="text-lg font-bold">{{ counts.unchanged }}</p></li>
                        <li class="dre-card px-3 py-2"><p class="text-xs text-slate-600">Ignorados</p><p class="text-lg font-bold">{{ counts.ignored }}</p></li>
                        <li class="dre-card col-span-2 px-3 py-2 sm:col-span-1">
                            <p class="text-xs text-slate-600">Com erro</p>
                            <p class="text-lg font-bold" :class="counts.errors ? 'text-red-600' : ''">{{ counts.errors }}</p>
                        </li>
                    </ul>

                    <section v-if="errors.length" aria-labelledby="dre-import-errors">
                        <h3 id="dre-import-errors" class="mb-1.5 text-sm font-bold text-slate-900">Erros — essas linhas não serão importadas</h3>
                        <ul class="space-y-1.5">
                            <li v-for="(issue, i) in errors" :key="`e${i}`" class="flex gap-2 text-sm text-slate-800">
                                <XCircleIcon class="mt-0.5 h-4 w-4 shrink-0 text-red-600" aria-hidden="true" />
                                <span>{{ issue.message }}<span v-if="issue.hint" class="block text-xs text-slate-600">{{ issue.hint }}</span></span>
                            </li>
                        </ul>
                    </section>

                    <section v-if="warnings.length" aria-labelledby="dre-import-warnings">
                        <h3 id="dre-import-warnings" class="mb-1.5 text-sm font-bold text-slate-900">Avisos</h3>
                        <ul class="space-y-1.5">
                            <li v-for="(issue, i) in warnings" :key="`w${i}`" class="flex gap-2 text-sm text-slate-800">
                                <ExclamationTriangleIcon class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" aria-hidden="true" />
                                <span>{{ issue.message }}</span>
                            </li>
                        </ul>
                    </section>

                    <section aria-labelledby="dre-import-changes">
                        <h3 id="dre-import-changes" class="mb-1.5 text-sm font-bold text-slate-900">O que vai mudar</h3>
                        <p v-if="!state.preview.changes.length" class="text-sm text-slate-600">Nenhum valor novo ou alterado.</p>
                        <div v-else class="ui-table-wrap max-h-80 overflow-auto">
                            <table class="ui-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="hidden sm:table-cell">Linha</th>
                                        <th scope="col">Conta</th>
                                        <th scope="col" class="hidden sm:table-cell">Mês</th>
                                        <th scope="col" class="hidden !text-right sm:table-cell">Atual</th>
                                        <th scope="col" class="!text-right">Novo</th>
                                        <th scope="col" class="hidden sm:table-cell">Situação</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="change in state.preview.changes" :key="`${change.line}-${change.month}`">
                                        <td class="hidden tabular-nums sm:table-cell">{{ change.line }}</td>
                                        <td class="sm:min-w-[10rem]">
                                            {{ change.account }}
                                            <span class="block text-xs text-slate-600">{{ change.group }}<template v-if="change.service_line"> · {{ change.service_line }}</template></span>
                                            <!-- Celular: mês, linha da planilha e situação na própria célula (sem rolar para o lado). -->
                                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-600 sm:hidden">
                                                <span class="font-semibold text-slate-800">{{ change.month_label }}</span> · linha {{ change.line }}
                                                <UiBadge :tone="STATUS[change.status].tone">{{ STATUS[change.status].label }}</UiBadge>
                                            </span>
                                        </td>
                                        <td class="hidden sm:table-cell">{{ change.month_label }}</td>
                                        <td class="hidden whitespace-nowrap text-right tabular-nums text-slate-600 sm:table-cell">{{ change.old ?? '—' }}</td>
                                        <td class="whitespace-nowrap text-right font-semibold tabular-nums">
                                            {{ change.new }}
                                            <span class="block text-xs font-normal text-slate-600 sm:hidden">{{ change.old ? `antes ${change.old}` : 'sem valor antes' }}</span>
                                        </td>
                                        <td class="hidden sm:table-cell"><UiBadge :tone="STATUS[change.status].tone">{{ STATUS[change.status].label }}</UiBadge></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p v-if="hiddenChanges" class="mt-1.5 text-xs text-slate-600">
                            E mais {{ plural(hiddenChanges, 'valor', 'valores') }} (a lista mostra os primeiros {{ state.preview.listed_limit }}).
                        </p>
                    </section>
                </div>

                <!-- 3) Resumo -->
                <div v-else class="space-y-3">
                    <UiAlert tone="success">
                        {{ plural(state.summary.changed, 'valor gravado', 'valores gravados') }} em {{ state.summary.year }}
                        ({{ state.summary.new }} {{ state.summary.new === 1 ? 'novo' : 'novos' }}, {{ state.summary.updated }} {{ state.summary.updated === 1 ? 'alterado' : 'alterados' }}).
                    </UiAlert>
                    <ul class="space-y-1 text-sm text-slate-700">
                        <li>Sem mudança: {{ state.summary.unchanged }}</li>
                        <li>Ignorados (meses fechados e linhas de resultado): {{ state.summary.ignored }}</li>
                        <li>Não importados por erro: {{ state.summary.errors }}</li>
                    </ul>
                    <p class="text-sm text-slate-600">A importação ficou registrada no Histórico, com cada valor alterado.</p>
                </div>
            </div>

            <footer class="flex flex-col-reverse gap-2 border-t border-slate-200 px-5 py-3 sm:flex-row sm:justify-end sm:px-6">
                <template v-if="state.step === 'upload'">
                    <UiButton variant="secondary" :disabled="state.busy" @click="close">Cancelar</UiButton>
                    <UiButton type="submit" form="dre-import-upload" :disabled="state.busy || !state.file">{{ state.busy ? 'Lendo a planilha…' : 'Ver prévia' }}</UiButton>
                </template>
                <template v-else-if="state.step === 'preview'">
                    <UiButton variant="secondary" :disabled="state.busy" @click="close">Cancelar</UiButton>
                    <UiButton variant="secondary" :disabled="state.busy" @click="another">Enviar outro arquivo</UiButton>
                    <UiButton :disabled="state.busy || toSave === 0" @click="confirmImport">
                        {{ state.busy ? 'Gravando…' : toSave ? `Confirmar importação (${toSave})` : 'Nada para gravar' }}
                    </UiButton>
                </template>
                <UiButton v-else @click="emit('close')">Fechar</UiButton>
            </footer>
        </div>
    </Modal>
</template>
