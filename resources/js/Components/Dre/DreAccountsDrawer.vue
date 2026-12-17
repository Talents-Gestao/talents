<script setup>
import DreDrawer from '@/Components/Dre/DreDrawer.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import UiActionMenu from '@/Components/Ui/UiActionMenu.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { router, usePage } from '@inertiajs/vue3';
import { ArrowUturnLeftIcon, ChevronRightIcon, NoSymbolIcon, PencilSquareIcon, TrashIcon } from '@heroicons/vue/24/outline';
import { computed, reactive, ref, watch } from 'vue';

/** Todas as contas do DRE num lugar só, por tópico, com as linhas de serviço em Receitas. */
const props = defineProps({
    show: { type: Boolean, default: false },
    groups: { type: Array, required: true },
    serviceLines: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'create-chart']);

const flashError = computed(() => usePage().props.flash?.error);
const openKey = ref('revenue');
const draft = reactive({ name: '', service_line_id: '', error: '' });
const lineDraft = reactive({ name: '', error: '' });
const editing = reactive({ key: null, name: '', error: '' });
const reset = () => {
    Object.assign(draft, { name: '', service_line_id: '', error: '' });
    Object.assign(lineDraft, { name: '', error: '' });
    Object.assign(editing, { key: null, name: '', error: '' });
};
watch(() => props.show, (show) => show && reset());
const openTopic = (key) => {
    openKey.value = openKey.value === key ? null : key;
    reset();
};

const opts = { preserveScroll: true, preserveState: true };
const activeLines = computed(() => props.serviceLines.filter((l) => l.is_active));
const hasAccounts = computed(() => props.groups.some((g) => g.accounts.length));

const addAccount = (group) => {
    router.post(
        route('admin.dre.contas.store'),
        { group: group.key, name: draft.name, service_line_id: group.by_service_line ? draft.service_line_id || null : null },
        {
            ...opts,
            onSuccess: () => Object.assign(draft, { name: '', service_line_id: '', error: '' }),
            onError: (errors) => {
                draft.error = errors.name ?? errors.service_line_id ?? errors.group ?? 'Não foi possível criar a conta.';
            },
        },
    );
};
const addLine = () => {
    router.post(route('admin.dre.linhas.store'), { name: lineDraft.name }, {
        ...opts,
        onSuccess: () => Object.assign(lineDraft, { name: '', error: '' }),
        onError: (errors) => {
            lineDraft.error = errors.name ?? 'Não foi possível criar a linha.';
        },
    });
};

const startEdit = (kind, item) => Object.assign(editing, { key: `${kind}-${item.id}`, name: item.name, error: '' });
const saveEdit = (kind, item) => {
    const name = kind === 'account' ? 'admin.dre.contas.update' : 'admin.dre.linhas.update';
    router.put(route(name, item.id), { name: editing.name }, {
        ...opts,
        onSuccess: () => {
            editing.key = null;
        },
        onError: (errors) => {
            editing.error = errors.name ?? 'Não foi possível renomear.';
        },
    });
};

const toggle = async (kind, item) => {
    if (item.is_active) {
        const ok = await confirmDialog({
            title: kind === 'account' ? `Desativar a conta «${item.name}»?` : `Desativar a linha «${item.name}»?`,
            message: kind === 'account'
                ? 'Ela deixa de receber lançamentos, mas os valores já lançados continuam no DRE.'
                : 'As contas de receita dela também são desativadas. O histórico continua no DRE.',
            confirmLabel: 'Desativar',
        });
        if (!ok) return;
    }
    const name = kind === 'account' ? 'admin.dre.contas.toggle' : 'admin.dre.linhas.toggle';
    router.patch(route(name, item.id), { active: !item.is_active }, opts);
};
const remove = async (account) => {
    const ok = await confirmDialog({
        title: `Apagar a conta «${account.name}»?`,
        message: 'Só é possível porque ela não tem lançamentos.',
        confirmLabel: 'Apagar',
    });
    if (ok) router.delete(route('admin.dre.contas.destroy', account.id), opts);
};

/** Ações do menu ⋮ de cada linha: as mesmas de antes, só as permitidas (Apagar só sem lançamentos). */
const actions = (kind, item) => [
    { key: 'rename', label: 'Renomear', icon: PencilSquareIcon, onSelect: () => startEdit(kind, item) },
    { key: 'toggle', label: item.is_active ? 'Desativar' : 'Reativar', icon: item.is_active ? NoSymbolIcon : ArrowUturnLeftIcon, onSelect: () => toggle(kind, item) },
    ...(kind === 'account' && !item.has_entries ? [{ key: 'delete', label: 'Apagar', icon: TrashIcon, danger: true, onSelect: () => remove(item) }] : []),
];

const field = 'rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500';
</script>

<template>
    <DreDrawer :show="show" title="Plano de contas" @close="emit('close')">
        <p v-if="flashError" class="mb-2 text-sm text-rose-700" role="alert">{{ flashError }}</p>
        <div v-if="!hasAccounts" class="mb-3 rounded-xl border border-slate-200 p-3 text-sm text-slate-700">
            <p>O plano padrão cria as linhas de serviço NR-1, Contratação e Direcionamento e as contas de cada tópico.</p>
            <PrimaryButton type="button" class="mt-2 !py-1.5" @click="emit('create-chart')">Criar plano de contas padrão</PrimaryButton>
        </div>

        <section v-for="group in groups" :key="group.key" class="border-b border-slate-100">
            <h3>
                <button type="button" class="flex w-full items-center gap-2 py-3 text-left text-sm font-semibold text-slate-900" :aria-expanded="openKey === group.key" @click="openTopic(group.key)">
                    <ChevronRightIcon class="h-4 w-4 shrink-0 text-slate-500 transition-transform motion-reduce:transition-none" :class="{ 'rotate-90': openKey === group.key }" aria-hidden="true" />
                    <span class="min-w-0 flex-1">{{ group.label }}</span>
                    <span class="text-xs font-normal text-slate-500">{{ group.accounts.length }} {{ group.accounts.length === 1 ? 'conta' : 'contas' }}</span>
                </button>
            </h3>

            <div v-if="openKey === group.key" class="pb-4 pl-6">
                <ul class="divide-y divide-slate-100">
                    <li v-for="account in group.accounts" :key="account.id" class="flex items-center justify-between gap-2 py-1.5">
                        <form v-if="editing.key === `account-${account.id}`" class="flex min-w-0 flex-1 flex-wrap gap-2" @submit.prevent="saveEdit('account', account)">
                            <input v-model="editing.name" type="text" maxlength="120" aria-label="Nome da conta" :class="field" class="min-w-0 flex-1">
                            <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                            <SecondaryButton type="button" class="!py-1.5" @click="editing.key = null">Cancelar</SecondaryButton>
                            <p v-if="editing.error" class="w-full text-xs text-rose-700">{{ editing.error }}</p>
                        </form>
                        <template v-else>
                            <span class="flex min-w-0 flex-1 items-center gap-1.5 text-sm text-slate-800">
                                <span class="truncate" :title="account.name">{{ account.name }}</span>
                                <span v-if="group.by_service_line" class="max-w-[45%] shrink-0 truncate rounded bg-talents-50 px-1.5 py-0.5 text-xs text-talents-700">{{ account.service_line ?? 'Sem linha de serviço' }}</span>
                                <span v-if="!account.is_active" class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                            </span>
                            <UiActionMenu :label="`Ações de ${account.name}`" :items="actions('account', account)" />
                        </template>
                    </li>
                    <li v-if="!group.accounts.length" class="py-2 text-sm text-slate-500">Nenhuma conta neste tópico.</li>
                </ul>

                <form class="mt-2 flex flex-wrap items-start gap-2" @submit.prevent="addAccount(group)">
                    <input v-model="draft.name" type="text" maxlength="120" placeholder="Nome da nova conta" :aria-label="`Nova conta em ${group.label}`" :class="field" class="min-w-0 flex-1">
                    <select v-if="group.by_service_line" v-model="draft.service_line_id" aria-label="Linha de serviço da nova conta" :class="field" class="w-full">
                        <option value="">Sem linha (outras receitas)</option>
                        <option v-for="line in activeLines" :key="line.id" :value="line.id">{{ line.name }}</option>
                    </select>
                    <PrimaryButton type="submit" class="!py-1.5">Adicionar conta</PrimaryButton>
                    <p v-if="draft.error" class="w-full text-xs text-rose-700">{{ draft.error }}</p>
                </form>

                <div v-if="group.by_service_line" class="mt-4 rounded-xl bg-slate-50 p-3">
                    <h4 class="text-sm font-semibold text-slate-900">Linhas de serviço</h4>
                    <p class="text-xs text-slate-600">Classificam a receita. Cada linha nova ganha a sua conta.</p>
                    <ul class="mt-2 divide-y divide-slate-200">
                        <li v-for="line in serviceLines" :key="line.id" class="flex items-center justify-between gap-2 py-1.5">
                            <form v-if="editing.key === `line-${line.id}`" class="flex min-w-0 flex-1 flex-wrap gap-2" @submit.prevent="saveEdit('line', line)">
                                <input v-model="editing.name" type="text" maxlength="80" aria-label="Nome da linha de serviço" :class="field" class="min-w-0 flex-1">
                                <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                                <SecondaryButton type="button" class="!py-1.5" @click="editing.key = null">Cancelar</SecondaryButton>
                                <p v-if="editing.error" class="w-full text-xs text-rose-700">{{ editing.error }}</p>
                            </form>
                            <template v-else>
                                <span class="flex min-w-0 flex-1 items-center gap-1.5 text-sm text-slate-800">
                                    <span class="truncate" :title="line.name">{{ line.name }}</span>
                                    <span v-if="!line.is_active" class="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                                </span>
                                <UiActionMenu :label="`Ações de ${line.name}`" :items="actions('line', line)" />
                            </template>
                        </li>
                    </ul>
                    <form class="mt-2 flex flex-wrap items-start gap-2" @submit.prevent="addLine">
                        <input v-model="lineDraft.name" type="text" maxlength="80" placeholder="Nova linha de serviço" aria-label="Nova linha de serviço" :class="field" class="min-w-0 flex-1">
                        <SecondaryButton type="submit" class="!py-1.5">Adicionar linha</SecondaryButton>
                        <p v-if="lineDraft.error" class="w-full text-xs text-rose-700">{{ lineDraft.error }}</p>
                    </form>
                </div>
            </div>
        </section>
    </DreDrawer>
</template>
