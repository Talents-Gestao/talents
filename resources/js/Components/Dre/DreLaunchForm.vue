<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { formatDreMoney, liveTotals } from '@/utils/dreLive';
import { LockClosedIcon } from '@heroicons/vue/24/outline';
import { computed } from 'vue';

/** Modo «Lançar valores»: um campo por conta, só do mês escolhido, com os totais e resultados ao vivo. */
const props = defineProps({
    statement: { type: Array, required: true },
    grid: { type: Object, required: true },
    month: { type: Number, required: true },
    entries: { type: Object, required: true },
    can: { type: Object, required: true },
});

const status = computed(() => props.grid.months[props.month - 1]);
const groups = computed(() => Object.fromEntries(props.grid.groups.map((g) => [g.key, g])));
const totals = computed(() => liveTotals(props.grid.groups, props.entries.values, props.month));
/** Conta desativada só aparece (travada) se tem valor no mês: entra na soma. */
const accounts = (key) => (groups.value[key]?.accounts ?? []).filter((a) => a.is_active || a.months[props.month]?.cents);
const locked = computed(() => status.value.closed || !props.can.edit);
const keyOf = (account) => props.entries.keyOf(account.id, props.month);
</script>

<template>
    <form aria-label="Lançar valores" @submit.prevent="entries.save()">
        <p v-if="status.closed" class="mb-3 flex items-center gap-2 rounded-xl border border-slate-300 bg-slate-100 px-4 py-3 text-sm font-medium text-slate-800" role="status">
            <LockClosedIcon class="h-4 w-4 shrink-0" aria-hidden="true" /> Mês fechado — reabra para editar.
        </p>

        <div class="mx-auto max-w-3xl space-y-3">
            <template v-for="row in statement" :key="row.key">
                <p
                    v-if="row.kind === 'subtotal'"
                    :data-result="row.key"
                    class="flex items-baseline justify-between gap-3 rounded-xl border border-talents-200 bg-talents-50 px-4 py-2.5 text-sm font-semibold"
                >
                    <span class="text-slate-900">{{ row.label }}</span>
                    <span class="whitespace-nowrap tabular-nums" :class="totals[row.key] < 0 ? 'text-rose-700' : 'text-slate-900'">{{ formatDreMoney(totals[row.key]) }}</span>
                </p>

                <fieldset v-else :data-topic="row.key" class="surface-card px-4 py-3">
                    <legend class="sr-only">{{ row.label }}</legend>
                    <div class="flex items-baseline justify-between gap-3 text-sm font-semibold text-slate-900">
                        <span aria-hidden="true">{{ row.label }}</span>
                        <span class="whitespace-nowrap tabular-nums">{{ formatDreMoney(totals[row.key] ?? 0) }}</span>
                    </div>
                    <p v-if="!accounts(row.key).length" class="mt-2 text-sm text-slate-500">Nenhuma conta ativa. Inclua em Mais › Gerenciar contas.</p>
                    <div v-for="account in accounts(row.key)" :key="account.id" class="mt-2 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <label :for="`dre-${account.id}`" class="min-w-0 break-words text-sm text-slate-700">
                            {{ account.name }}
                            <span v-if="!account.is_active" class="text-xs text-slate-500">(desativada)</span>
                        </label>
                        <div class="sm:w-44">
                            <input
                                :id="`dre-${account.id}`"
                                v-model="entries.values[keyOf(account)]"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0,00"
                                :disabled="locked || !account.is_active"
                                :aria-invalid="entries.errorFor(keyOf(account)) ? 'true' : undefined"
                                class="w-full rounded-lg border px-3 py-1.5 text-right text-base tabular-nums focus:border-talents-500 focus:ring-talents-500 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500 sm:text-sm"
                                :class="entries.errorFor(keyOf(account)) ? 'border-rose-500' : entries.values[keyOf(account)] !== entries.original[keyOf(account)] ? 'border-amber-500' : 'border-slate-300'"
                            >
                            <p v-if="entries.errorFor(keyOf(account))" class="mt-0.5 text-right text-xs text-rose-700">{{ entries.errorFor(keyOf(account)) }}</p>
                        </div>
                    </div>
                </fieldset>
            </template>
        </div>

        <div v-if="!locked" class="sticky bottom-3 z-20 mx-auto mt-4 flex max-w-3xl flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-lg" role="region" aria-label="Salvar lançamentos">
            <p class="text-sm" :class="entries.dirtyKeys.length ? 'font-medium text-amber-800' : 'text-slate-500'" aria-live="polite">
                {{ !entries.dirtyKeys.length ? 'Nada a salvar' : entries.dirtyKeys.length === 1 ? '1 valor não salvo' : `${entries.dirtyKeys.length} valores não salvos` }}
            </p>
            <div class="flex gap-2">
                <SecondaryButton v-if="entries.dirtyKeys.length" type="button" :disabled="entries.saving" @click="entries.discard()">Descartar</SecondaryButton>
                <PrimaryButton type="submit" :disabled="!entries.dirtyKeys.length || entries.hasLocalErrors || entries.saving" :class="{ 'opacity-60': !entries.dirtyKeys.length || entries.hasLocalErrors || entries.saving }">
                    {{ entries.saving ? 'Salvando…' : 'Salvar' }}
                </PrimaryButton>
            </div>
        </div>
    </form>
</template>
