<script setup>
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    group: { type: Object, default: null },
    serviceLines: { type: Array, default: () => [] },
    focusAdd: { type: Boolean, default: false },
});
const emit = defineEmits(['close']);

const flashError = computed(() => usePage().props.flash?.error);
const draft = reactive({ name: '', service_line_id: '', error: '' });
const lineDraft = reactive({ name: '', error: '' });
const editing = reactive({ key: null, name: '', error: '' });
const nameInput = ref(null);

watch(() => props.show, async (show) => {
    if (!show) return;
    Object.assign(draft, { name: '', service_line_id: '', error: '' });
    Object.assign(lineDraft, { name: '', error: '' });
    Object.assign(editing, { key: null, name: '', error: '' });
    if (props.focusAdd) {
        await nextTick();
        setTimeout(() => nameInput.value?.focus(), 60);
    }
});

const opts = { preserveScroll: true, preserveState: true };
const activeLines = computed(() => props.serviceLines.filter((l) => l.is_active));

const addAccount = () => {
    router.post(
        route('admin.dre.contas.store'),
        { group: props.group.key, name: draft.name, service_line_id: props.group.by_service_line ? draft.service_line_id || null : null },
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

const field = 'rounded-lg border-slate-300 py-1.5 text-sm focus:border-talents-500 focus:ring-talents-500';
</script>

<template>
    <Modal :show="show" max-width="xl" @close="emit('close')">
        <div v-if="group" class="max-h-[80vh] overflow-y-auto p-5 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <h3 class="text-lg font-semibold text-slate-900">Contas de {{ group.label }}</h3>
                <SecondaryButton type="button" class="!py-1.5" @click="emit('close')">Fechar</SecondaryButton>
            </div>
            <p v-if="flashError" class="mt-2 text-sm text-rose-700" role="alert">{{ flashError }}</p>

            <form class="mt-4 flex flex-wrap items-start gap-2" @submit.prevent="addAccount">
                <input ref="nameInput" v-model="draft.name" type="text" maxlength="120" placeholder="Nome da nova conta" :aria-label="`Nova conta em ${group.label}`" :class="field" class="min-w-[10rem] flex-1">
                <select v-if="group.by_service_line" v-model="draft.service_line_id" aria-label="Linha de serviço da nova conta" :class="field" class="min-w-0 flex-1 sm:flex-none">
                    <option value="">Sem linha (outras receitas)</option>
                    <option v-for="line in activeLines" :key="line.id" :value="line.id">{{ line.name }}</option>
                </select>
                <PrimaryButton type="submit" class="!py-1.5">Adicionar conta</PrimaryButton>
                <p v-if="draft.error" class="w-full text-xs text-rose-700">{{ draft.error }}</p>
            </form>

            <ul class="mt-4 divide-y divide-slate-100">
                <li v-for="account in group.accounts" :key="account.id" class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <form v-if="editing.key === `account-${account.id}`" class="flex min-w-0 flex-1 flex-wrap gap-2" @submit.prevent="saveEdit('account', account)">
                        <input v-model="editing.name" type="text" maxlength="120" aria-label="Nome da conta" :class="field" class="min-w-0 flex-1">
                        <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                        <SecondaryButton type="button" class="!py-1.5" @click="editing.key = null">Cancelar</SecondaryButton>
                        <p v-if="editing.error" class="w-full text-xs text-rose-700">{{ editing.error }}</p>
                    </form>
                    <template v-else>
                        <span class="min-w-0 break-words text-sm text-slate-800">
                            {{ account.name }}
                            <span v-if="group.by_service_line" class="ml-1 rounded bg-talents-50 px-1.5 py-0.5 text-xs text-talents-700">{{ account.service_line ?? 'Sem linha de serviço' }}</span>
                            <span v-if="!account.is_active" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                        </span>
                        <span class="flex gap-3 text-sm">
                            <button type="button" class="text-talents-700 hover:underline" @click="startEdit('account', account)">Renomear</button>
                            <button type="button" class="text-slate-600 hover:underline" @click="toggle('account', account)">{{ account.is_active ? 'Desativar' : 'Reativar' }}</button>
                            <button v-if="!account.has_entries" type="button" class="text-rose-700 hover:underline" @click="remove(account)">Apagar</button>
                        </span>
                    </template>
                </li>
                <li v-if="!group.accounts.length" class="py-3 text-sm text-slate-500">Nenhuma conta neste tópico.</li>
            </ul>

            <section v-if="group.by_service_line" class="mt-5 border-t border-slate-200 pt-4">
                <h4 class="text-sm font-semibold text-slate-900">Linhas de serviço</h4>
                <p class="text-xs text-slate-600">Classificam a receita. Cada linha nova ganha a sua conta.</p>
                <ul class="mt-2 divide-y divide-slate-100">
                    <li v-for="line in serviceLines" :key="line.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <form v-if="editing.key === `line-${line.id}`" class="flex min-w-0 flex-1 flex-wrap gap-2" @submit.prevent="saveEdit('line', line)">
                            <input v-model="editing.name" type="text" maxlength="80" aria-label="Nome da linha de serviço" :class="field" class="min-w-0 flex-1">
                            <PrimaryButton type="submit" class="!py-1.5">Salvar</PrimaryButton>
                            <SecondaryButton type="button" class="!py-1.5" @click="editing.key = null">Cancelar</SecondaryButton>
                            <p v-if="editing.error" class="w-full text-xs text-rose-700">{{ editing.error }}</p>
                        </form>
                        <template v-else>
                            <span class="min-w-0 break-words text-sm text-slate-800">
                                {{ line.name }}
                                <span v-if="!line.is_active" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">Desativada</span>
                            </span>
                            <span class="flex gap-3 text-sm">
                                <button type="button" class="text-talents-700 hover:underline" @click="startEdit('line', line)">Renomear</button>
                                <button type="button" class="text-slate-600 hover:underline" @click="toggle('line', line)">{{ line.is_active ? 'Desativar' : 'Reativar' }}</button>
                            </span>
                        </template>
                    </li>
                </ul>
                <form class="mt-2 flex flex-wrap items-start gap-2" @submit.prevent="addLine">
                    <input v-model="lineDraft.name" type="text" maxlength="80" placeholder="Nova linha de serviço" aria-label="Nova linha de serviço" :class="field" class="min-w-0 flex-1">
                    <SecondaryButton type="submit" class="!py-1.5">Adicionar linha</SecondaryButton>
                    <p v-if="lineDraft.error" class="w-full text-xs text-rose-700">{{ lineDraft.error }}</p>
                </form>
            </section>
        </div>
    </Modal>
</template>
