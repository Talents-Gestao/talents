<script setup>
import ListEmptyState from '@/Components/ListEmptyState.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';

const props = defineProps({ departments: Object, editingId: { type: Number, default: null } });

const editForm = useForm({ name: '' });
const editingId = ref(null);

const startEdit = (item) => {
    editingId.value = item.id;
    editForm.name = item.name;
    editForm.clearErrors();
};

const cancelEdit = () => {
    editingId.value = null;
};

const saveEdit = () => {
    editForm.put(route('client.departments.update', editingId.value), {
        preserveScroll: true,
        onSuccess: () => cancelEdit(),
    });
};

onMounted(() => {
    const item = props.departments.data.find((row) => row.id === props.editingId);
    if (item) startEdit(item);
});

const form = useForm({ name: '' });

const submit = () => {
    form.post(route('client.departments.store'), {
        onSuccess: () => form.reset('name'),
    });
};

const importForm = useForm({ file: null });

const importCsv = () => {
    importForm.post(route('client.import.departments'), {
        forceFormData: true,
        onSuccess: () => importForm.reset('file'),
    });
};

const remove = async (id) => {
    if (await confirmDialog('Excluir este setor?')) {
        router.delete(route('client.departments.destroy', id));
    }
};
</script>

<template>
    <Head title="Setores" />

    <ClientLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-talents-900">Setores</h2>
        </template>

        <form class="mb-6 flex max-w-xl gap-2" @submit.prevent="submit">
            <input
                v-model="form.name"
                class="flex-1 rounded-md border border-gray-300 px-3 py-2 text-sm"
                placeholder="Nome do setor"
                required
            />
            <button type="submit" class="ui-btn ui-btn--primary" :disabled="form.processing">
                Adicionar
            </button>
        </form>

        <div class="mb-6 max-w-xl rounded-lg border border-dashed border-talents-300 bg-talents-50 p-4">
            <p class="text-sm font-medium text-talents-900">Importar CSV (uma coluna com o nome do setor)</p>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <input type="file" accept=".csv,.txt" class="text-sm" @input="importForm.file = $event.target.files[0]" />
                <button
                    type="button"
                    class="rounded-md border border-talents-400 px-3 py-1 text-sm text-talents-900"
                    :disabled="!importForm.file || importForm.processing"
                    @click="importCsv"
                >
                    Importar
                </button>
            </div>
        </div>

        <div class="surface-card overflow-hidden">
            <ul class="divide-y divide-slate-200">
                <li v-for="d in departments.data" :key="d.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <form v-if="editingId === d.id" class="flex flex-1 items-center gap-2" @submit.prevent="saveEdit">
                        <input
                            v-model="editForm.name"
                            class="flex-1 rounded-md border border-gray-300 px-3 py-1.5 text-sm"
                            aria-label="Novo nome"
                            required
                        />
                        <button type="submit" class="ui-btn ui-btn--primary ui-btn--sm" :disabled="editForm.processing">
                            Salvar
                        </button>
                        <button type="button" class="text-sm text-slate-600 hover:underline" @click="cancelEdit">Cancelar</button>
                        <span v-if="editForm.errors.name" class="text-xs text-red-600">{{ editForm.errors.name }}</span>
                    </form>
                    <template v-else>
                        <span :class="d.is_active === false ? 'text-slate-500' : ''">{{ d.name }}<span v-if="d.is_active === false" class="ml-2 text-xs font-semibold text-slate-500">(inativo)</span></span>
                        <span class="flex items-center gap-3">
                            <button type="button" class="text-talents-700 hover:underline" @click="startEdit(d)">Renomear</button>
                            <button type="button" class="text-red-600 hover:underline" @click="remove(d.id)">Excluir</button>
                        </span>
                    </template>
                </li>
            </ul>
            <ListEmptyState v-if="!departments.data.length" message="Nenhum setor encontrado." />
            <PaginationBar :paginator="departments" />
        </div>
    </ClientLayout>
</template>
