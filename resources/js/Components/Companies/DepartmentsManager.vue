<script setup>
/**
 * «Gerenciar setores» da empresa (Nova empresa e Editar empresa no admin, Talents e /passeg).
 * - Sem `companyId` (Nova empresa): lista local de nomes em v-model, salva junto com a empresa.
 * - Com `companyId` (Editar empresa): cada ação grava na hora (admin.companies.departments.*). Remover só apaga setor
 *   sem respostas ou registros vinculados; com vínculo, o servidor desativa (regra em CompanyDepartments).
 */
import Modal from '@/Components/Modal.vue';
import UiBadge from '@/Components/Ui/UiBadge.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import UiInput from '@/Components/Ui/UiInput.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';

const props = defineProps({
    companyId: { type: Number, default: null },
    /** Editar empresa: setores gravados ({ id, name, is_active }). */
    departments: { type: Array, default: () => [] },
    /** Abre o modal ao carregar (atalho «Cadastrar setores» da criação de pesquisa). */
    openOnMount: { type: Boolean, default: false },
});

/** Nova empresa: nomes digitados. */
const names = defineModel({ type: Array, default: () => [] });

const remote = computed(() => props.companyId !== null);
const open = ref(props.openOnMount);
const newName = ref('');
const localError = ref('');
const editing = ref(null);
const editName = ref('');
const busy = ref(false);
const addInput = ref(null);

const rows = computed(() =>
    remote.value
        ? props.departments.map((d) => ({ key: d.id, id: d.id, name: d.name, active: d.is_active }))
        : names.value.map((name, index) => ({ key: `n${index}`, index, name, active: true })),
);
const activeCount = computed(() => rows.value.filter((row) => row.active).length);
const countLabel = computed(() => (activeCount.value === 1 ? '1 setor' : `${activeCount.value} setores`));

const addForm = useForm({ name: '' });
const renameForm = useForm({ name: '' });
const error = computed(() => localError.value || addForm.errors.name || renameForm.errors.name || '');

const duplicate = (name, exceptKey = null) =>
    rows.value.some((row) => row.key !== exceptKey && row.name.trim().toLocaleLowerCase('pt-BR') === name.trim().toLocaleLowerCase('pt-BR'));

const options = { preserveScroll: true, preserveState: true, only: ['departments', 'flash'] };

function show() {
    open.value = true;
    nextTick(() => addInput.value?.$el?.focus());
}

function close() {
    open.value = false;
    editing.value = null;
    localError.value = '';
    addForm.clearErrors();
    renameForm.clearErrors();
}

function add() {
    const name = newName.value.trim();
    localError.value = '';
    if (!name) {
        localError.value = 'Informe o nome do setor.';
        return;
    }
    if (duplicate(name)) {
        localError.value = 'Já existe um setor com esse nome nesta empresa.';
        return;
    }
    if (!remote.value) {
        names.value = [...names.value, name];
        newName.value = '';
        return;
    }
    addForm.name = name;
    addForm.post(route('admin.companies.departments.store', props.companyId), { ...options, onSuccess: () => (newName.value = '') });
}

function startRename(row) {
    editing.value = row.key;
    editName.value = row.name;
    localError.value = '';
}

function saveRename(row) {
    const name = editName.value.trim();
    localError.value = '';
    if (!name) {
        localError.value = 'Informe o nome do setor.';
        return;
    }
    if (duplicate(name, row.key)) {
        localError.value = 'Já existe um setor com esse nome nesta empresa.';
        return;
    }
    if (!remote.value) {
        names.value = names.value.map((value, index) => (index === row.index ? name : value));
        editing.value = null;
        return;
    }
    renameForm.name = name;
    renameForm.patch(route('admin.companies.departments.update', [props.companyId, row.id]), { ...options, onSuccess: () => (editing.value = null) });
}

function setActive(row, active) {
    busy.value = true;
    router.patch(route('admin.companies.departments.update', [props.companyId, row.id]), { name: row.name, is_active: active }, { ...options, onFinish: () => (busy.value = false) });
}

function remove(row) {
    if (!remote.value) {
        names.value = names.value.filter((_, index) => index !== row.index);
        return;
    }
    if (!window.confirm(`Remover o setor «${row.name}»? Se houver respostas vinculadas, ele será desativado.`)) {
        return;
    }
    busy.value = true;
    router.delete(route('admin.companies.departments.destroy', [props.companyId, row.id]), { ...options, onFinish: () => (busy.value = false) });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <UiButton variant="secondary" small @click="show">Gerenciar setores</UiButton>
        <span class="text-sm text-slate-600" data-testid="departments-count">{{ countLabel }}</span>
    </div>

    <Modal :show="open" max-width="lg" @close="close">
        <div class="p-6">
            <h2 class="text-lg font-semibold text-slate-900">Setores da empresa</h2>
            <p class="mt-1 text-sm text-slate-600">
                {{ remote ? 'As alterações são salvas na hora.' : 'Os setores são salvos junto com a empresa.' }}
                A pesquisa NR-1 exige ao menos um setor ativo.
            </p>

            <form class="mt-4 flex gap-2" @submit.prevent="add">
                <label for="new-department" class="sr-only">Nome do setor</label>
                <UiInput id="new-department" ref="addInput" v-model="newName" class="flex-1" maxlength="255" placeholder="Nome do setor" />
                <UiButton type="submit" :disabled="addForm.processing">Adicionar</UiButton>
            </form>
            <p v-if="error" class="mt-2 text-sm text-red-700" role="alert">{{ error }}</p>

            <ul v-if="rows.length" class="mt-4 max-h-80 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200">
                <li v-for="row in rows" :key="row.key" class="flex flex-wrap items-center gap-2 px-3 py-2">
                    <form v-if="editing === row.key" class="flex flex-1 gap-2" @submit.prevent="saveRename(row)">
                        <label :for="`dep-${row.key}`" class="sr-only">Novo nome do setor</label>
                        <UiInput :id="`dep-${row.key}`" v-model="editName" class="flex-1" maxlength="255" />
                        <UiButton type="submit" small :disabled="renameForm.processing">Salvar</UiButton>
                        <UiButton variant="ghost" small @click="editing = null">Cancelar</UiButton>
                    </form>
                    <template v-else>
                        <span class="min-w-0 flex-1 truncate text-sm" :class="row.active ? 'text-slate-900' : 'text-slate-500'">{{ row.name }}</span>
                        <UiBadge v-if="!row.active" tone="neutral">Inativo</UiBadge>
                        <UiButton variant="ghost" small :disabled="busy" @click="startRename(row)">Renomear</UiButton>
                        <UiButton v-if="row.active" variant="ghost" small :disabled="busy" @click="remove(row)">Remover</UiButton>
                        <UiButton v-else variant="ghost" small :disabled="busy" @click="setActive(row, true)">Reativar</UiButton>
                    </template>
                </li>
            </ul>
            <p v-else class="mt-4 text-sm text-slate-500">Nenhum setor cadastrado.</p>

            <div class="mt-6 flex justify-end">
                <UiButton variant="secondary" @click="close">Fechar</UiButton>
            </div>
        </div>
    </Modal>
</template>
