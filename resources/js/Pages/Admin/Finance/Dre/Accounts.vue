<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DreTabs from '@/Components/Dre/DreTabs.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { Head, router, useForm } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps({
    groups: { type: Array, default: () => [] },
    serviceLines: { type: Array, default: () => [] },
    hasChart: { type: Boolean, default: false },
    can: { type: Object, default: () => ({ edit: false, validate: false }) },
});

const opts = { preserveScroll: true };

const createDefaultChart = () => router.post(route('admin.financeiro.dre.plano-padrao.store'), {}, opts);

/** Nova conta por grupo. */
const newAccount = reactive({});
const accountErrors = reactive({});
const addAccount = (group) => {
    const draft = newAccount[group.key] ?? {};
    router.post(
        route('admin.financeiro.dre.contas.store'),
        { group: group.key, name: draft.name ?? '', service_line_id: group.by_service_line ? draft.service_line_id || null : null },
        {
            ...opts,
            onSuccess: () => {
                newAccount[group.key] = {};
                accountErrors[group.key] = null;
            },
            onError: (errors) => {
                accountErrors[group.key] = errors.name ?? errors.service_line_id ?? errors.group ?? 'Não foi possível criar a conta.';
            },
        },
    );
};

/** Renomear (conta ou linha) inline. */
const editing = ref(null);
const editName = ref('');
const editError = ref('');
const startEdit = (kind, item) => {
    editing.value = `${kind}-${item.id}`;
    editName.value = item.name;
    editError.value = '';
};
const saveEdit = (kind, item) => {
    const routeName = kind === 'account' ? 'admin.financeiro.dre.contas.update' : 'admin.financeiro.dre.linhas.update';
    router.put(route(routeName, item.id), { name: editName.value }, {
        ...opts,
        onSuccess: () => {
            editing.value = null;
        },
        onError: (errors) => {
            editError.value = errors.name ?? 'Não foi possível renomear.';
        },
    });
};

const toggleAccount = async (account) => {
    if (account.is_active) {
        const ok = await confirmDialog({
            title: `Desativar a conta «${account.name}»?`,
            message: 'Ela sai da grade de lançamentos, mas os valores já lançados continuam no DRE.',
            confirmLabel: 'Desativar',
        });
        if (!ok) return;
    }
    router.patch(route('admin.financeiro.dre.contas.toggle', account.id), { active: !account.is_active }, opts);
};

const removeAccount = async (account) => {
    const ok = await confirmDialog({
        title: `Apagar a conta «${account.name}»?`,
        message: 'Só é possível porque ela não tem lançamentos.',
        confirmLabel: 'Apagar',
    });
    if (ok) {
        router.delete(route('admin.financeiro.dre.contas.destroy', account.id), opts);
    }
};

/** Linhas de serviço. */
const lineForm = useForm({ name: '' });
const addLine = () => lineForm.post(route('admin.financeiro.dre.linhas.store'), { ...opts, onSuccess: () => lineForm.reset() });
const toggleLine = async (line) => {
    if (line.is_active) {
        const ok = await confirmDialog({
            title: `Desativar a linha «${line.name}»?`,
            message: 'As contas de receita dela também são desativadas. O histórico continua no DRE.',
            confirmLabel: 'Desativar',
        });
        if (!ok) return;
    }
    router.patch(route('admin.financeiro.dre.linhas.toggle', line.id), { active: !line.is_active }, opts);
};

const activeLines = () => props.serviceLines.filter((l) => l.is_active);
</script>

<template>
    <Head title="DRE — Plano de contas" />

    <AdminLayout>
        <template #header>
            <div>
                <p class="text-sm text-slate-500">Financeiro · DRE gerencial</p>
                <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Plano de contas</h2>
                <p class="mt-1 max-w-3xl text-sm text-slate-600">
                    Os 7 grupos são fixos. Dentro deles, as contas podem ser criadas, renomeadas e desativadas. Conta com
                    lançamentos não é apagada, só desativada.
                </p>
            </div>
            <div class="mt-4">
                <DreTabs />
            </div>
        </template>

        <FlashBanner />

        <div v-if="!hasChart" class="surface-card mb-6 px-5 py-8 text-center">
            <h3 class="text-base font-semibold text-slate-900">Nenhuma conta cadastrada</h3>
            <p class="mx-auto mt-2 max-w-xl text-sm text-slate-600">
                O plano padrão cria as linhas de serviço NR-1, Contratação e Direcionamento (cada uma com a sua conta de
                receita), «Outras receitas» e as contas de devoluções, impostos, custos, despesas, investimentos e
                pró-labore.
            </p>
            <PrimaryButton v-if="can.edit" type="button" class="mt-5" @click="createDefaultChart">
                Criar plano de contas padrão
            </PrimaryButton>
        </div>

        <!-- Linhas de serviço -->
        <section class="surface-card mb-6 overflow-hidden">
            <header class="border-b border-slate-100 px-4 py-3">
                <h3 class="text-sm font-semibold text-slate-900">Linhas de serviço</h3>
                <p class="mt-0.5 text-xs text-slate-600">Classificam a receita. Cada linha tem a sua conta em Receitas.</p>
            </header>
            <p v-if="!serviceLines.length" class="px-4 py-3 text-sm text-slate-500">Nenhuma linha de serviço.</p>
            <ul v-else class="divide-y divide-slate-100">
                <li v-for="line in serviceLines" :key="line.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                    <form
                        v-if="editing === `line-${line.id}`"
                        class="flex min-w-0 flex-1 flex-wrap items-center gap-2"
                        @submit.prevent="saveEdit('line', line)"
                    >
                        <input v-model="editName" type="text" maxlength="80" aria-label="Nome da linha de serviço" class="min-w-0 flex-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500">
                        <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                        <SecondaryButton type="button" class="!py-1.5" @click="editing = null">Cancelar</SecondaryButton>
                        <p v-if="editError" class="w-full text-xs text-rose-700">{{ editError }}</p>
                    </form>
                    <template v-else>
                        <span class="min-w-0 break-words text-sm text-slate-800">
                            {{ line.name }}
                            <span v-if="!line.is_active" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                        </span>
                        <span v-if="can.edit" class="flex gap-3 text-sm">
                            <button type="button" class="text-talents-700 hover:underline" @click="startEdit('line', line)">Renomear</button>
                            <button type="button" class="text-slate-600 hover:underline" @click="toggleLine(line)">
                                {{ line.is_active ? 'Desativar' : 'Reativar' }}
                            </button>
                        </span>
                    </template>
                </li>
            </ul>
            <form v-if="can.edit" class="flex flex-wrap items-start gap-2 border-t border-slate-100 px-4 py-3" @submit.prevent="addLine">
                <div class="min-w-0 flex-1">
                    <input v-model="lineForm.name" type="text" maxlength="80" placeholder="Nova linha de serviço" aria-label="Nova linha de serviço" class="w-full rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500">
                    <p v-if="lineForm.errors.name" class="mt-1 text-xs text-rose-700">{{ lineForm.errors.name }}</p>
                </div>
                <SecondaryButton type="submit" class="!py-1.5" :disabled="lineForm.processing">Adicionar linha</SecondaryButton>
            </form>
        </section>

        <!-- Grupos e contas -->
        <div class="grid gap-6 xl:grid-cols-2">
            <section v-for="group in groups" :key="group.key" class="surface-card overflow-hidden">
                <header class="border-b border-slate-100 bg-slate-50 px-4 py-3">
                    <h3 class="text-sm font-semibold text-slate-900">{{ group.sign > 0 ? '(+)' : '(−)' }} {{ group.label }}</h3>
                </header>
                <p v-if="!group.accounts.length" class="px-4 py-3 text-sm text-slate-500">Nenhuma conta neste grupo.</p>
                <ul v-else class="divide-y divide-slate-100">
                    <li v-for="account in group.accounts" :key="account.id" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                        <form
                            v-if="editing === `account-${account.id}`"
                            class="flex min-w-0 flex-1 flex-wrap items-center gap-2"
                            @submit.prevent="saveEdit('account', account)"
                        >
                            <input v-model="editName" type="text" maxlength="120" aria-label="Nome da conta" class="min-w-0 flex-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500">
                            <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                            <SecondaryButton type="button" class="!py-1.5" @click="editing = null">Cancelar</SecondaryButton>
                            <p v-if="editError" class="w-full text-xs text-rose-700">{{ editError }}</p>
                        </form>
                        <template v-else>
                            <span class="min-w-0 break-words text-sm text-slate-800">
                                {{ account.name }}
                                <span v-if="group.by_service_line" class="ml-1 rounded bg-talents-50 px-1.5 py-0.5 text-xs text-talents-700">
                                    {{ account.service_line ?? 'Sem linha de serviço' }}
                                </span>
                                <span v-if="!account.is_active" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                            </span>
                            <span v-if="can.edit" class="flex gap-3 text-sm">
                                <button type="button" class="text-talents-700 hover:underline" @click="startEdit('account', account)">Renomear</button>
                                <button type="button" class="text-slate-600 hover:underline" @click="toggleAccount(account)">
                                    {{ account.is_active ? 'Desativar' : 'Reativar' }}
                                </button>
                                <button v-if="!account.has_entries" type="button" class="text-rose-700 hover:underline" @click="removeAccount(account)">
                                    Apagar
                                </button>
                            </span>
                        </template>
                    </li>
                </ul>
                <form v-if="can.edit" class="flex flex-wrap items-start gap-2 border-t border-slate-100 px-4 py-3" @submit.prevent="addAccount(group)">
                    <input
                        :value="newAccount[group.key]?.name ?? ''"
                        type="text"
                        maxlength="120"
                        placeholder="Nova conta"
                        :aria-label="`Nova conta em ${group.label}`"
                        class="min-w-[10rem] flex-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500"
                        @input="newAccount[group.key] = { ...(newAccount[group.key] ?? {}), name: $event.target.value }"
                    >
                    <select
                        v-if="group.by_service_line"
                        :value="newAccount[group.key]?.service_line_id ?? ''"
                        :aria-label="`Linha de serviço da nova conta`"
                        class="min-w-0 flex-1 rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500 sm:flex-none"
                        @change="newAccount[group.key] = { ...(newAccount[group.key] ?? {}), service_line_id: $event.target.value }"
                    >
                        <option value="">Sem linha (outras receitas)</option>
                        <option v-for="line in activeLines()" :key="line.id" :value="line.id">{{ line.name }}</option>
                    </select>
                    <SecondaryButton type="submit" class="!py-1.5">Adicionar</SecondaryButton>
                    <p v-if="accountErrors[group.key]" class="w-full text-xs text-rose-700">{{ accountErrors[group.key] }}</p>
                </form>
            </section>
        </div>
    </AdminLayout>
</template>
