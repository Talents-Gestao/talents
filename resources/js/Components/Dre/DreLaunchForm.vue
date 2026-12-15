<script setup>
import UiButton from '@/Components/Ui/UiButton.vue';
import { formatDreMoney, liveTotals } from '@/utils/dreLive';
import { CheckCircleIcon, ChevronUpIcon, ExclamationCircleIcon, LockClosedIcon } from '@heroicons/vue/20/solid';
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

/**
 * Modo «Lançar valores»: só o mês escolhido, um cartão por tópico com um campo por conta (R$, pt-BR) e o resumo dos
 * resultados recalculado ao vivo num painel fixo ao lado (no celular, numa barra inferior recolhível). Tab segue a
 * ordem dos campos e Enter avança para o próximo. A prévia é só prévia: ao salvar, vale o que o servidor calcula.
 */
const props = defineProps({
    statement: { type: Array, required: true },
    grid: { type: Object, required: true },
    month: { type: Number, required: true },
    entries: { type: Object, required: true },
    can: { type: Object, required: true },
});

const RESULTS = [
    ['net_revenue', 'Receita líquida'],
    ['gross_profit', 'Lucro bruto'],
    ['profit_1', 'Lucro 1'],
    ['profit_2', 'Lucro 2'],
    ['net_profit', 'Lucro líquido'],
];

const status = computed(() => props.grid.months[props.month - 1]);
const groups = computed(() => Object.fromEntries(props.grid.groups.map((g) => [g.key, g])));
const totals = computed(() => liveTotals(props.grid.groups, props.entries.values, props.month));
/** Conta desativada só aparece (travada) se tem valor no mês: entra na soma. */
const accounts = (key) => (groups.value[key]?.accounts ?? []).filter((a) => a.is_active || a.months[props.month]?.cents);
const locked = computed(() => status.value.closed || !props.can.edit);
const keyOf = (account) => props.entries.keyOf(account.id, props.month);
const dirty = (account) => props.entries.values[keyOf(account)] !== props.entries.original[keyOf(account)];

const form = ref(null);
const saveButton = ref(null);
/** Enter avança para o próximo campo; no último, vai para «Salvar». */
const onEnter = (event) => {
    if (!event.target.matches?.('[data-dre-input]')) return;
    event.preventDefault();
    const inputs = [...form.value.querySelectorAll('[data-dre-input]:not(:disabled)')];
    const next = inputs[inputs.indexOf(event.target) + 1];
    (next ?? saveButton.value?.$el ?? saveButton.value)?.focus?.();
};

/** «Salvo» discreto por alguns segundos depois de gravar sem erro. */
const saved = ref(false);
let savedTimer = null;
watch(() => props.entries.saving, (now, before) => {
    if (before && !now && !props.entries.dirtyKeys.length && !usePage().props.flash?.error) {
        saved.value = true;
        clearTimeout(savedTimer);
        savedTimer = setTimeout(() => { saved.value = false; }, 3500);
    }
});
onBeforeUnmount(() => clearTimeout(savedTimer));

const pending = computed(() => props.entries.dirtyKeys.length);
const statusText = computed(() => {
    if (props.entries.saving) return 'Salvando…';
    if (props.entries.hasLocalErrors) return 'Corrija os campos destacados';
    if (pending.value) return pending.value === 1 ? '1 valor não salvo' : `${pending.value} valores não salvos`;
    return saved.value ? 'Alterações salvas' : 'Nada a salvar';
});
const statusTone = computed(() => (props.entries.hasLocalErrors ? 'text-[rgb(var(--ui-danger))]' : pending.value ? 'text-[rgb(var(--ui-warn))]' : saved.value ? 'text-[rgb(var(--ui-ok))]' : 'text-[rgb(var(--ui-muted))]'));
const canSave = computed(() => pending.value && !props.entries.hasLocalErrors && !props.entries.saving);
const mobileOpen = ref(false);
</script>

<template>
    <form ref="form" aria-label="Lançar valores" class="mx-auto max-w-5xl" @submit.prevent="entries.save()" @keydown.enter="onEnter">
        <p v-if="status.closed" class="dre-card mb-4 flex items-center gap-2 px-4 py-3 text-sm font-semibold text-[rgb(var(--ui-primary))]" role="status">
            <LockClosedIcon class="h-4 w-4 shrink-0" aria-hidden="true" /> Mês fechado — reabra para editar.
        </p>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_17.5rem] lg:items-start">
            <div class="space-y-3">
                <template v-for="row in statement" :key="row.key">
                    <p v-if="row.kind === 'subtotal'" :data-result="row.key" class="dre-result-band">
                        <span>{{ row.label }}</span>
                        <span class="whitespace-nowrap" :class="{ 'dre-negative': totals[row.key] < 0 }">{{ formatDreMoney(totals[row.key]) }}</span>
                    </p>

                    <fieldset v-else :data-topic="row.key" class="dre-card px-4 py-3.5 sm:px-5">
                        <legend class="sr-only">{{ row.label }}</legend>
                        <div class="flex items-baseline justify-between gap-3 border-b border-[rgb(var(--ui-line))] pb-2.5 text-sm font-bold">
                            <span aria-hidden="true">{{ row.label }}</span>
                            <span class="whitespace-nowrap">{{ formatDreMoney(totals[row.key] ?? 0) }}</span>
                        </div>
                        <p v-if="!accounts(row.key).length" class="mt-2.5 text-sm text-[rgb(var(--ui-muted))]">Nenhuma conta ativa. Inclua em Mais › Gerenciar contas.</p>
                        <div v-for="account in accounts(row.key)" :key="account.id" class="mt-2.5 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <label :for="`dre-${account.id}`" class="min-w-0 break-words text-sm">
                                {{ account.name }}
                                <span v-if="!account.is_active" class="text-xs text-[rgb(var(--ui-muted))]">(desativada)</span>
                            </label>
                            <div class="sm:w-48">
                                <div class="relative">
                                    <span class="dre-input-prefix" aria-hidden="true">R$</span>
                                    <input
                                        :id="`dre-${account.id}`"
                                        v-model="entries.values[keyOf(account)]"
                                        data-dre-input
                                        type="text"
                                        inputmode="decimal"
                                        autocomplete="off"
                                        enterkeyhint="next"
                                        placeholder="0,00"
                                        :disabled="locked || !account.is_active"
                                        :aria-invalid="entries.errorFor(keyOf(account)) ? 'true' : undefined"
                                        :aria-describedby="entries.errorFor(keyOf(account)) ? `dre-${account.id}-erro` : undefined"
                                        class="dre-input"
                                        :class="{ 'dre-input--dirty': dirty(account) && !entries.errorFor(keyOf(account)) }"
                                    >
                                </div>
                                <p v-if="entries.errorFor(keyOf(account))" :id="`dre-${account.id}-erro`" class="mt-0.5 text-right text-xs font-semibold text-[rgb(var(--ui-danger))]">{{ entries.errorFor(keyOf(account)) }}</p>
                            </div>
                        </div>
                    </fieldset>
                </template>
            </div>

            <aside class="dre-card hidden p-4 lg:sticky lg:block" :style="{ top: 'calc(var(--dre-stick, 0px) + 1rem)' }" aria-label="Resultados do mês">
                <h2 class="text-sm font-bold">Resultado de {{ status.label }}</h2>
                <p class="text-xs text-[rgb(var(--ui-muted))]">Recalculado enquanto você digita</p>
                <dl class="mt-3 space-y-2 text-sm">
                    <div v-for="[key, label] in RESULTS" :key="key" class="flex items-baseline justify-between gap-3" :class="{ 'border-t border-[rgb(var(--ui-line))] pt-2 font-bold': key === 'net_profit' }">
                        <dt class="text-[rgb(var(--ui-muted))]" :class="{ 'text-[rgb(var(--ui-ink))]': key === 'net_profit' }">{{ label }}</dt>
                        <dd class="whitespace-nowrap font-semibold" :class="{ 'dre-negative': totals[key] < 0 }">{{ formatDreMoney(totals[key]) }}</dd>
                    </div>
                </dl>
                <template v-if="!locked">
                    <p class="mt-4 flex items-center gap-1.5 text-xs font-semibold" :class="statusTone" aria-live="polite">
                        <CheckCircleIcon v-if="saved && !pending" class="h-4 w-4" aria-hidden="true" />
                        <ExclamationCircleIcon v-else-if="entries.hasLocalErrors" class="h-4 w-4" aria-hidden="true" />
                        {{ statusText }}
                    </p>
                    <div class="mt-3 flex flex-col gap-2">
                        <UiButton ref="saveButton" type="submit" :disabled="!canSave">{{ entries.saving ? 'Salvando…' : 'Salvar' }}</UiButton>
                        <UiButton v-if="pending" variant="ghost" small :disabled="entries.saving" @click="entries.discard()">Descartar alterações</UiButton>
                    </div>
                </template>
            </aside>
        </div>

        <!-- Celular: barra inferior com o lucro líquido, recolhível para os demais resultados, e «Salvar». -->
        <div class="dre-card sticky bottom-2 z-20 mt-4 px-4 py-3 lg:hidden" role="region" aria-label="Salvar lançamentos">
            <dl v-if="mobileOpen" id="dre-resultados-celular" class="mb-3 space-y-1.5 border-b border-[rgb(var(--ui-line))] pb-3 text-sm">
                <div v-for="[key, label] in RESULTS.slice(0, 4)" :key="key" class="flex justify-between gap-3">
                    <dt class="text-[rgb(var(--ui-muted))]">{{ label }}</dt>
                    <dd class="whitespace-nowrap font-semibold" :class="{ 'dre-negative': totals[key] < 0 }">{{ formatDreMoney(totals[key]) }}</dd>
                </div>
                <div v-if="pending && !locked" class="pt-1">
                    <UiButton variant="ghost" small :disabled="entries.saving" @click="entries.discard()">Descartar alterações</UiButton>
                </div>
            </dl>
            <div class="flex items-center justify-between gap-3">
                <button type="button" class="dre-focus min-w-0 rounded-lg text-left" :aria-expanded="mobileOpen" aria-controls="dre-resultados-celular" @click="mobileOpen = !mobileOpen">
                    <span class="flex items-center gap-1 text-xs font-semibold text-[rgb(var(--ui-muted))]">
                        Lucro líquido <ChevronUpIcon class="h-4 w-4 transition-transform duration-200 motion-reduce:transition-none" :class="{ 'rotate-180': mobileOpen }" aria-hidden="true" />
                    </span>
                    <span class="block whitespace-nowrap text-base font-bold" :class="{ 'dre-negative': totals.net_profit < 0 }">{{ formatDreMoney(totals.net_profit) }}</span>
                </button>
                <div v-if="!locked" class="flex shrink-0 items-center gap-2">
                    <span class="hidden text-xs font-semibold min-[380px]:inline" :class="statusTone" aria-live="polite">{{ pending ? `${pending} não salvo${pending > 1 ? 's' : ''}` : saved ? 'Salvo' : '' }}</span>
                    <UiButton type="submit" small :disabled="!canSave">{{ entries.saving ? 'Salvando…' : 'Salvar' }}</UiButton>
                </div>
            </div>
        </div>
    </form>
</template>
