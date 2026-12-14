<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DreTabs from '@/Components/Dre/DreTabs.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { parseDreAmount } from '@/utils/dreAmount';
import { Head, Link, router } from '@inertiajs/vue3';
import { LockClosedIcon, LockOpenIcon } from '@heroicons/vue/24/outline';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    grid: { type: Object, required: true },
    years: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({ edit: false, validate: false }) },
});

const keyOf = (accountId, month) => `${accountId}-${month}`;

/** Valores digitados por célula (texto pt-BR) e o original vindo do servidor. */
const values = reactive({});
const original = reactive({});
const serverErrors = ref({});
const saving = ref(false);

const load = () => {
    Object.keys(values).forEach((k) => delete values[k]);
    Object.keys(original).forEach((k) => delete original[k]);
    for (const group of props.grid.groups) {
        for (const account of group.accounts) {
            for (let month = 1; month <= 12; month += 1) {
                const input = account.months[month]?.input ?? '';
                values[keyOf(account.id, month)] = input;
                original[keyOf(account.id, month)] = input;
            }
        }
    }
    serverErrors.value = {};
};
watch(() => props.grid, load, { immediate: true });

const monthsByNumber = computed(() => Object.fromEntries(props.grid.months.map((m) => [m.month, m])));
const isClosed = (month) => monthsByNumber.value[month]?.closed === true;
const cellDisabled = (account, month) => !props.can.edit || !account.is_active || isClosed(month);

const dirtyKeys = computed(() => Object.keys(values).filter((k) => values[k] !== original[k]));
const localError = (key) => {
    const parsed = parseDreAmount(values[key]);
    return parsed.ok ? null : parsed.message;
};
const errorFor = (key) => localError(key) ?? serverErrors.value[key] ?? null;
const hasLocalErrors = computed(() => dirtyKeys.value.some((k) => localError(k)));

const save = () => {
    if (!dirtyKeys.value.length || hasLocalErrors.value || saving.value) {
        return;
    }
    const sent = dirtyKeys.value.map((key) => {
        const [accountId, month] = key.split('-').map(Number);
        return { key, account_id: accountId, month, value: values[key] };
    });
    saving.value = true;
    router.put(
        route('admin.financeiro.dre.lancamentos.update'),
        { year: props.grid.year, entries: sent.map(({ key, ...entry }) => entry) },
        {
            preserveScroll: true,
            onError: (errors) => {
                const mapped = {};
                for (const [field, message] of Object.entries(errors)) {
                    const match = /^entries\.(\d+)\.value$/.exec(field);
                    if (match && sent[Number(match[1])]) {
                        mapped[sent[Number(match[1])].key] = message;
                    }
                }
                serverErrors.value = mapped;
            },
            onFinish: () => {
                saving.value = false;
            },
        },
    );
};

const discard = () => load();

const changeYear = (event) => {
    router.get(route('admin.financeiro.dre.lancamentos.index'), { ano: event.target.value }, { preserveScroll: false });
};

const createDefaultChart = () => {
    router.post(route('admin.financeiro.dre.plano-padrao.store'), {}, { preserveScroll: true });
};

/** Celular: um mês por vez; começa no último mês com valor (ou no mês atual, num ano sem valores). */
const lastMonthWithValues = () => {
    for (let month = 12; month >= 1; month -= 1) {
        if (props.grid.groups.some((g) => g.accounts.some((a) => (a.months[month]?.cents ?? 0) > 0))) {
            return month;
        }
    }
    return new Date().getMonth() + 1;
};
const mobileMonth = ref(lastMonthWithValues());

/** Fechar e reabrir mês. */
const closeMonth = async (month) => {
    const label = `${monthsByNumber.value[month].label} de ${props.grid.year}`;
    if (dirtyKeys.value.length) {
        await confirmDialog({ title: 'Há valores não salvos', message: 'Salve ou descarte as alterações antes de fechar o mês.', confirmLabel: 'Entendi', variant: 'primary' });
        return;
    }
    const ok = await confirmDialog({
        title: `Fechar ${label}?`,
        message: 'Os lançamentos do mês ficam travados. Para alterar depois, será preciso reabrir o mês informando o motivo.',
        confirmLabel: 'Fechar mês',
        variant: 'primary',
    });
    if (ok) {
        router.post(route('admin.financeiro.dre.meses.fechar', { year: props.grid.year, month }), {}, { preserveScroll: true });
    }
};

const reopen = reactive({ show: false, month: null, reason: '', error: '', processing: false });
const openReopen = (month) => {
    Object.assign(reopen, { show: true, month, reason: '', error: '', processing: false });
};
const submitReopen = () => {
    if (reopen.reason.trim().length < 10) {
        reopen.error = 'Informe o motivo da reabertura (pelo menos 10 caracteres).';
        return;
    }
    reopen.processing = true;
    router.post(
        route('admin.financeiro.dre.meses.reabrir', { year: props.grid.year, month: reopen.month }),
        { reason: reopen.reason },
        {
            preserveScroll: true,
            onSuccess: () => {
                reopen.show = false;
            },
            onError: (errors) => {
                reopen.error = errors.reason ?? 'Não foi possível reabrir o mês.';
            },
            onFinish: () => {
                reopen.processing = false;
            },
        },
    );
};

const groupSignLabel = (group) => (group.sign > 0 ? '(+)' : '(−)');
const hasAccounts = computed(() => props.grid.groups.some((g) => g.accounts.length));
const historyOpen = ref(false);
</script>

<template>
    <Head title="DRE — Lançamentos" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm text-slate-500">Financeiro · DRE gerencial</p>
                    <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Lançamentos</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Valores do mês de competência, sempre positivos: o grupo define se soma ou subtrai.
                    </p>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <span>Ano</span>
                    <select
                        class="rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                        :value="grid.year"
                        @change="changeYear"
                    >
                        <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                    </select>
                </label>
            </div>
            <div class="mt-4">
                <DreTabs />
            </div>
        </template>

        <FlashBanner />

        <!-- Vazio: orientar como começar. -->
        <div v-if="!grid.has_chart" class="surface-card px-5 py-10 text-center">
            <h3 class="text-base font-semibold text-slate-900">Comece pelo plano de contas</h3>
            <p class="mx-auto mt-2 max-w-xl text-sm text-slate-600">
                O DRE usa contas dentro de 7 grupos fixos (Receitas, Devoluções, Impostos, Custos, Despesas
                administrativas, Investimentos e Despesas da diretoria). Crie o plano padrão e ajuste depois em
                «Plano de contas».
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <PrimaryButton v-if="can.edit" type="button" @click="createDefaultChart">
                    Criar plano de contas padrão
                </PrimaryButton>
                <Link :href="route('admin.financeiro.dre.contas.index')">
                    <SecondaryButton type="button">Ver plano de contas</SecondaryButton>
                </Link>
            </div>
        </div>

        <template v-else-if="hasAccounts">
            <!-- Barra de ações -->
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600" aria-live="polite">
                    <template v-if="dirtyKeys.length">
                        {{ dirtyKeys.length === 1 ? '1 valor alterado' : `${dirtyKeys.length} valores alterados` }}, ainda não salvo{{ dirtyKeys.length === 1 ? '' : 's' }}.
                    </template>
                    <template v-else-if="!can.edit">Você pode consultar, mas não lançar valores.</template>
                    <template v-else>Digite no formato 1.234,56. Vazio vale zero.</template>
                </p>
                <div v-if="can.edit" class="hidden gap-2 lg:flex">
                    <SecondaryButton type="button" :disabled="!dirtyKeys.length || saving" @click="discard">
                        Descartar
                    </SecondaryButton>
                    <PrimaryButton
                        type="button"
                        :disabled="!dirtyKeys.length || hasLocalErrors || saving"
                        :class="{ 'opacity-60': !dirtyKeys.length || hasLocalErrors || saving }"
                        @click="save"
                    >
                        {{ saving ? 'Salvando…' : 'Salvar alterações' }}
                    </PrimaryButton>
                </div>
            </div>

            <!-- Desktop: grade de 12 meses -->
            <div class="surface-card hidden overflow-hidden lg:block">
                <div class="overflow-x-auto">
                    <table class="min-w-full border-separate border-spacing-0 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="sticky left-0 z-10 min-w-[14rem] border-b border-slate-200 bg-slate-50 px-3 py-2 text-left font-medium text-slate-700">
                                    Conta
                                </th>
                                <th
                                    v-for="m in grid.months"
                                    :key="m.month"
                                    scope="col"
                                    class="min-w-[7.5rem] border-b border-slate-200 px-2 py-2 text-right font-medium text-slate-700"
                                >
                                    <div>{{ m.short }}</div>
                                    <button
                                        v-if="can.validate"
                                        type="button"
                                        class="mt-1 inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-xs font-normal"
                                        :class="m.closed ? 'bg-slate-200 text-slate-700 hover:bg-slate-300' : 'text-slate-500 hover:bg-slate-100'"
                                        :title="m.closed ? `Fechado em ${m.closed_at}${m.closed_by ? ' por ' + m.closed_by : ''}. Clique para reabrir.` : 'Fechar o mês'"
                                        @click="m.closed ? openReopen(m.month) : closeMonth(m.month)"
                                    >
                                        <component :is="m.closed ? LockClosedIcon : LockOpenIcon" class="h-3.5 w-3.5" aria-hidden="true" />
                                        {{ m.closed ? 'Fechado' : 'Fechar' }}
                                    </button>
                                    <div v-else-if="m.closed" class="mt-1 inline-flex items-center gap-1 text-xs font-normal text-slate-600">
                                        <LockClosedIcon class="h-3.5 w-3.5" aria-hidden="true" /> Fechado
                                    </div>
                                </th>
                                <th scope="col" class="min-w-[8.5rem] border-b border-slate-200 px-3 py-2 text-right font-medium text-slate-700">
                                    Total do ano
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="group in grid.groups" :key="group.key">
                                <tr class="bg-slate-100/70">
                                    <th scope="row" class="sticky left-0 z-10 border-b border-slate-200 bg-slate-100 px-3 py-2 text-left font-semibold text-slate-900">
                                        {{ groupSignLabel(group) }} {{ group.label }}
                                    </th>
                                    <td
                                        v-for="m in grid.months"
                                        :key="m.month"
                                        class="whitespace-nowrap border-b border-slate-200 px-2 py-2 text-right font-semibold tabular-nums text-slate-800"
                                    >
                                        {{ group.months[m.month] }}
                                    </td>
                                    <td class="whitespace-nowrap border-b border-slate-200 px-3 py-2 text-right font-semibold tabular-nums text-slate-900">
                                        {{ group.total }}
                                    </td>
                                </tr>
                                <tr v-if="!group.accounts.length">
                                    <td :colspan="14" class="border-b border-slate-100 px-3 py-2 text-sm text-slate-500">
                                        Nenhuma conta ativa neste grupo.
                                    </td>
                                </tr>
                                <tr v-for="account in group.accounts" :key="account.id">
                                    <th scope="row" class="sticky left-0 z-10 border-b border-slate-100 bg-white px-3 py-1.5 text-left font-normal text-slate-800">
                                        <span>{{ account.name }}</span>
                                        <span v-if="!account.is_active" class="ml-1 text-xs text-slate-500">(desativada)</span>
                                    </th>
                                    <td v-for="m in grid.months" :key="m.month" class="border-b border-slate-100 px-1 py-1 align-top">
                                        <input
                                            v-model="values[keyOf(account.id, m.month)]"
                                            type="text"
                                            inputmode="decimal"
                                            autocomplete="off"
                                            :aria-label="`${account.name}, ${m.label} de ${grid.year}`"
                                            :aria-invalid="errorFor(keyOf(account.id, m.month)) ? 'true' : undefined"
                                            :title="errorFor(keyOf(account.id, m.month)) ?? undefined"
                                            :disabled="cellDisabled(account, m.month)"
                                            placeholder="0,00"
                                            class="w-full rounded-md border px-2 py-1 text-right text-sm tabular-nums focus:border-talents-500 focus:ring-talents-500 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500"
                                            :class="errorFor(keyOf(account.id, m.month))
                                                ? 'border-rose-400 bg-rose-50'
                                                : values[keyOf(account.id, m.month)] !== original[keyOf(account.id, m.month)]
                                                    ? 'border-amber-300 bg-amber-50'
                                                    : 'border-slate-200'"
                                            @keydown.enter.prevent="save"
                                        >
                                        <p v-if="errorFor(keyOf(account.id, m.month))" class="mt-0.5 text-right text-xs text-rose-700">
                                            {{ errorFor(keyOf(account.id, m.month)) }}
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap border-b border-slate-100 px-3 py-1.5 text-right tabular-nums text-slate-700">
                                        {{ account.total }}
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Celular: formulário por mês -->
            <div class="space-y-4 lg:hidden">
                <div class="surface-card p-4">
                    <label class="block text-sm font-medium text-slate-700" for="dre-mobile-month">Mês</label>
                    <select
                        id="dre-mobile-month"
                        v-model.number="mobileMonth"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-talents-500 focus:ring-talents-500"
                    >
                        <option v-for="m in grid.months" :key="m.month" :value="m.month">
                            {{ m.label }} de {{ grid.year }}{{ m.closed ? ' (fechado)' : '' }}
                        </option>
                    </select>
                    <div v-if="can.validate" class="mt-3">
                        <SecondaryButton
                            type="button"
                            class="w-full justify-center"
                            @click="isClosed(mobileMonth) ? openReopen(mobileMonth) : closeMonth(mobileMonth)"
                        >
                            <component :is="isClosed(mobileMonth) ? LockOpenIcon : LockClosedIcon" class="mr-1.5 h-4 w-4" aria-hidden="true" />
                            {{ isClosed(mobileMonth) ? 'Reabrir mês' : 'Fechar mês' }}
                        </SecondaryButton>
                    </div>
                    <p v-else-if="isClosed(mobileMonth)" class="mt-2 text-sm text-slate-600">Mês fechado: lançamentos travados.</p>
                </div>

                <section v-for="group in grid.groups" :key="group.key" class="surface-card overflow-hidden">
                    <header class="flex items-center justify-between gap-3 bg-slate-50 px-4 py-2.5">
                        <h3 class="text-sm font-semibold text-slate-900">{{ groupSignLabel(group) }} {{ group.label }}</h3>
                        <span class="text-sm font-semibold tabular-nums text-slate-800">{{ group.months[mobileMonth] }}</span>
                    </header>
                    <p v-if="!group.accounts.length" class="px-4 py-3 text-sm text-slate-500">Nenhuma conta ativa neste grupo.</p>
                    <ul v-else class="divide-y divide-slate-100">
                        <li v-for="account in group.accounts" :key="account.id" class="px-4 py-2.5">
                            <label :for="`dre-m-${account.id}`" class="block text-sm text-slate-800">
                                {{ account.name }}
                                <span v-if="!account.is_active" class="text-xs text-slate-500">(desativada)</span>
                            </label>
                            <input
                                :id="`dre-m-${account.id}`"
                                v-model="values[keyOf(account.id, mobileMonth)]"
                                type="text"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0,00"
                                :disabled="cellDisabled(account, mobileMonth)"
                                :aria-invalid="errorFor(keyOf(account.id, mobileMonth)) ? 'true' : undefined"
                                class="mt-1 w-full rounded-lg border px-3 py-2 text-right text-base tabular-nums focus:border-talents-500 focus:ring-talents-500 disabled:bg-slate-50 disabled:text-slate-500"
                                :class="errorFor(keyOf(account.id, mobileMonth)) ? 'border-rose-400 bg-rose-50' : 'border-slate-300'"
                            >
                            <p v-if="errorFor(keyOf(account.id, mobileMonth))" class="mt-1 text-xs text-rose-700">
                                {{ errorFor(keyOf(account.id, mobileMonth)) }}
                            </p>
                        </li>
                    </ul>
                </section>

                <div v-if="can.edit" class="sticky bottom-3 z-10 flex gap-2">
                    <SecondaryButton type="button" class="flex-1 justify-center" :disabled="!dirtyKeys.length || saving" @click="discard">
                        Descartar
                    </SecondaryButton>
                    <PrimaryButton
                        type="button"
                        class="flex-1"
                        :disabled="!dirtyKeys.length || hasLocalErrors || saving"
                        :class="{ 'opacity-60': !dirtyKeys.length || hasLocalErrors || saving }"
                        @click="save"
                    >
                        {{ saving ? 'Salvando…' : 'Salvar' }}
                    </PrimaryButton>
                </div>
            </div>

            <!-- Histórico (auditoria) -->
            <section class="surface-card mt-6 overflow-hidden">
                <button
                    type="button"
                    class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-semibold text-slate-900"
                    :aria-expanded="historyOpen"
                    @click="historyOpen = !historyOpen"
                >
                    Histórico de alterações
                    <span class="text-xs font-normal text-slate-500">{{ historyOpen ? 'Ocultar' : 'Mostrar' }}</span>
                </button>
                <div v-if="historyOpen" class="border-t border-slate-100">
                    <p v-if="!grid.history.length" class="px-4 py-3 text-sm text-slate-500">Nenhuma alteração registrada.</p>
                    <ul v-else class="divide-y divide-slate-100">
                        <li v-for="item in grid.history" :key="item.id" class="px-4 py-2.5 text-sm">
                            <p class="break-words text-slate-800">{{ item.description }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ item.when }} · {{ item.user }}</p>
                            <p v-if="item.reason" class="mt-0.5 break-words text-xs text-slate-600">Motivo: {{ item.reason }}</p>
                        </li>
                    </ul>
                </div>
            </section>
        </template>

        <div v-else class="surface-card px-5 py-10 text-center text-sm text-slate-600">
            Todas as contas estão desativadas. Reative contas em «Plano de contas» para lançar valores.
        </div>

        <Modal :show="reopen.show" max-width="md" @close="reopen.show = false">
            <form class="p-6" @submit.prevent="submitReopen">
                <h3 class="text-lg font-semibold text-slate-900">
                    Reabrir {{ reopen.month ? monthsByNumber[reopen.month]?.label : '' }} de {{ grid.year }}
                </h3>
                <p class="mt-1 text-sm text-slate-600">O motivo fica registrado no histórico.</p>
                <label for="dre-reopen-reason" class="mt-4 block text-sm font-medium text-slate-700">Motivo</label>
                <textarea
                    id="dre-reopen-reason"
                    v-model="reopen.reason"
                    rows="3"
                    maxlength="500"
                    class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-talents-500 focus:ring-talents-500"
                />
                <p v-if="reopen.error" class="mt-1 text-sm text-rose-700">{{ reopen.error }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <SecondaryButton type="button" @click="reopen.show = false">Cancelar</SecondaryButton>
                    <PrimaryButton type="submit" :disabled="reopen.processing">Reabrir mês</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>
