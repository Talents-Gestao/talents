<script setup>
import { ChevronDownIcon, PlusIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';

const props = defineProps({
    row: { type: Object, required: true },
    group: { type: Object, required: true },
    months: { type: Array, required: true },
    period: { type: Object, required: true },
    comparisons: { type: Array, required: true },
    revenueByLine: { type: Object, default: null },
    entries: { type: Object, required: true },
    can: { type: Object, required: true },
    collapsed: { type: Boolean, default: false },
    mobileMonth: { type: Number, required: true },
});
const emit = defineEmits(['toggle', 'manage', 'update:mobileMonth']);

const comparisonsOpen = ref(false);
const bodyId = computed(() => `dre-corpo-${props.group.key}`);
const month = computed({
    get: () => props.mobileMonth,
    set: (value) => emit('update:mobileMonth', value),
});
const disabled = (account, number) => !props.can.edit || !account.is_active || props.months[number - 1]?.closed === true;
const comparisonRows = computed(() => props.comparisons.map((c) => ({ ...c, row: c.rows.find((r) => r.key === props.group.key) })));

const inputClass = (key) => {
    if (props.entries.errorFor(key)) return 'border-rose-400 bg-rose-50';
    return props.entries.values[key] !== props.entries.original[key] ? 'border-amber-300 bg-amber-50' : 'border-slate-200';
};
</script>

<template>
    <div class="surface-card overflow-hidden">
        <header class="flex flex-wrap items-start justify-between gap-3 px-4 py-4 sm:px-5">
            <button type="button" class="flex min-w-0 items-start gap-2 text-left" :aria-expanded="!collapsed" :aria-controls="bodyId" @click="emit('toggle')">
                <ChevronDownIcon class="mt-1 h-4 w-4 shrink-0 text-slate-500 transition" :class="collapsed ? '-rotate-90' : ''" aria-hidden="true" />
                <span class="min-w-0">
                    <span class="block text-base font-semibold text-slate-900">{{ row.label }}</span>
                    <span class="block text-sm text-slate-600">{{ row.description }}</span>
                </span>
            </button>
            <dl class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm text-slate-600">
                <div><dt class="sr-only">Total do período</dt><dd class="text-xl font-semibold tabular-nums text-slate-900">{{ row.amount }}</dd></div>
                <div class="flex gap-1"><dt title="Análise vertical: sobre a receita líquida">AV</dt><dd class="font-medium tabular-nums text-slate-800">{{ row.av }}</dd></div>
                <div class="flex gap-1"><dt :title="`Análise horizontal: sobre ${period.base_title}`">AH</dt><dd class="font-medium tabular-nums text-slate-800">{{ row.ah }}</dd></div>
            </dl>
        </header>

        <div v-show="!collapsed" :id="bodyId" class="border-t border-slate-100">
            <ul v-if="revenueByLine" class="grid gap-x-6 gap-y-3 border-b border-slate-100 px-4 py-4 sm:grid-cols-2 sm:px-5" aria-label="Participação por linha de serviço">
                <li v-for="line in revenueByLine.rows" :key="line.key">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="min-w-0 break-words text-slate-800">{{ line.label }}</span>
                        <span class="whitespace-nowrap tabular-nums text-slate-700">{{ line.amount }} · <strong>{{ line.share }}</strong></span>
                    </div>
                    <div class="mt-1 h-1.5 rounded-full bg-slate-100" aria-hidden="true">
                        <div class="h-1.5 rounded-full bg-talents-500" :style="{ width: `${(line.share_tenths ?? 0) / 10}%` }" />
                    </div>
                </li>
            </ul>

            <p v-if="!group.accounts.length" class="px-5 py-4 text-sm text-slate-500">Nenhuma conta ativa neste tópico.</p>
            <template v-else>
                <!-- Desktop: 12 meses -->
                <div class="hidden overflow-x-auto lg:block">
                    <table class="min-w-full border-separate border-spacing-0 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="sticky left-0 z-10 min-w-[12rem] border-b border-slate-200 bg-slate-50 px-3 py-2 text-left font-medium text-slate-700">Conta</th>
                                <th v-for="m in months" :key="m.month" scope="col" class="min-w-[7.25rem] border-b border-slate-200 px-2 py-2 text-right font-medium text-slate-700">
                                    {{ m.short }}<span v-if="m.closed" class="ml-1 text-xs font-normal text-slate-500">(fechado)</span>
                                </th>
                                <th scope="col" class="min-w-[8.5rem] border-b border-slate-200 px-3 py-2 text-right font-medium text-slate-700">Total do ano</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="account in group.accounts" :key="account.id">
                                <th scope="row" class="sticky left-0 z-10 border-b border-slate-100 bg-white px-3 py-1.5 text-left font-normal text-slate-800">
                                    {{ account.name }}
                                    <span v-if="!account.is_active" class="ml-1 text-xs text-slate-500">(desativada)</span>
                                </th>
                                <td v-for="m in months" :key="m.month" class="border-b border-slate-100 px-1 py-1 align-top">
                                    <input
                                        v-model="entries.values[entries.keyOf(account.id, m.month)]"
                                        type="text"
                                        inputmode="decimal"
                                        autocomplete="off"
                                        placeholder="0,00"
                                        :aria-label="`${account.name}, ${m.label}`"
                                        :aria-invalid="entries.errorFor(entries.keyOf(account.id, m.month)) ? 'true' : undefined"
                                        :disabled="disabled(account, m.month)"
                                        class="w-full rounded-md border px-2 py-1 text-right text-sm tabular-nums focus:border-talents-500 focus:ring-talents-500 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500"
                                        :class="inputClass(entries.keyOf(account.id, m.month))"
                                        @keydown.enter.prevent="entries.save()"
                                    >
                                    <p v-if="entries.errorFor(entries.keyOf(account.id, m.month))" class="mt-0.5 text-right text-xs text-rose-700">
                                        {{ entries.errorFor(entries.keyOf(account.id, m.month)) }}
                                    </p>
                                </td>
                                <td class="whitespace-nowrap border-b border-slate-100 px-3 py-1.5 text-right tabular-nums text-slate-700">{{ account.total }}</td>
                            </tr>
                            <tr class="bg-slate-50 font-semibold text-slate-900">
                                <th scope="row" class="sticky left-0 z-10 bg-slate-50 px-3 py-2 text-left">Total</th>
                                <td v-for="m in months" :key="m.month" class="whitespace-nowrap px-2 py-2 text-right tabular-nums">{{ group.months[m.month] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ group.total }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Celular: um mês por vez -->
                <div class="px-4 py-3 lg:hidden">
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <span class="whitespace-nowrap">Lançar em</span>
                        <select v-model.number="month" class="min-w-0 flex-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500">
                            <option v-for="m in months" :key="m.month" :value="m.month">{{ m.label }}{{ m.closed ? ' (fechado)' : '' }}</option>
                        </select>
                    </label>
                    <ul class="mt-2 divide-y divide-slate-100">
                        <li v-for="account in group.accounts" :key="account.id" class="py-2">
                            <label :for="`dre-m-${account.id}`" class="block text-sm text-slate-800">
                                {{ account.name }}
                                <span v-if="!account.is_active" class="text-xs text-slate-500">(desativada)</span>
                            </label>
                            <input
                                :id="`dre-m-${account.id}`"
                                v-model="entries.values[entries.keyOf(account.id, month)]"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0,00"
                                :disabled="disabled(account, month)"
                                class="mt-1 w-full rounded-lg border px-3 py-2 text-right text-base tabular-nums focus:border-talents-500 focus:ring-talents-500 disabled:bg-slate-50 disabled:text-slate-500"
                                :class="inputClass(entries.keyOf(account.id, month))"
                            >
                            <p v-if="entries.errorFor(entries.keyOf(account.id, month))" class="mt-1 text-xs text-rose-700">
                                {{ entries.errorFor(entries.keyOf(account.id, month)) }}
                            </p>
                        </li>
                    </ul>
                    <p class="mt-1 flex justify-between text-sm font-semibold text-slate-900">
                        <span>Total do mês</span><span class="tabular-nums">{{ group.months[month] }}</span>
                    </p>
                </div>
            </template>

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-4 py-3 sm:px-5">
                <button type="button" class="text-sm font-medium text-talents-700 hover:underline" :aria-expanded="comparisonsOpen" @click="comparisonsOpen = !comparisonsOpen">
                    {{ comparisonsOpen ? 'Ocultar comparativos' : 'Ver comparativos' }}
                </button>
                <div v-if="can.edit" class="flex flex-wrap gap-2">
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="emit('manage', 'add')">
                        <PlusIcon class="h-4 w-4" aria-hidden="true" /> Adicionar conta
                    </button>
                    <button type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-600 hover:bg-slate-50" @click="emit('manage', 'list')">
                        Gerenciar contas
                    </button>
                </div>
            </div>

            <ul v-if="comparisonsOpen" class="divide-y divide-slate-100 border-t border-slate-100 bg-slate-50/60">
                <li v-for="c in comparisonRows" :key="c.key" class="px-4 py-3 text-sm sm:px-5">
                    <p class="font-medium text-slate-900">{{ c.title }}</p>
                    <p class="text-xs text-slate-500">{{ c.current_title }} × {{ c.base_title }}</p>
                    <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 tabular-nums text-slate-700">
                        <span>Atual <strong>{{ c.row.current }}</strong></span>
                        <span>Comparação <strong>{{ c.row.base }}</strong></span>
                        <span>Variação <strong>{{ c.row.diff }}</strong> ({{ c.row.pct }})</span>
                    </p>
                    <p v-if="!c.base_has_data" class="mt-1 text-xs text-amber-800">Sem lançamentos no período de comparação.</p>
                    <p v-else-if="c.base_partial" class="mt-1 text-xs text-amber-800">Base parcial: há valores em {{ c.base_months_with_data }} dos meses comparados.</p>
                </li>
            </ul>
        </div>
    </div>
</template>
