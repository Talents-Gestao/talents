<script setup>
import ListEmptyState from '@/Components/ListEmptyState.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';

const props = defineProps({ positions: Object, editingId: { type: Number, default: null } });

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
    editForm.put(route('client.positions.update', editingId.value), {
        preserveScroll: true,
        onSuccess: () => cancelEdit(),
    });
};

onMounted(() => {
    const item = props.positions.data.find((row) => row.id === props.editingId);
    if (item) startEdit(item);
});

const form = useForm({ name: '' });

const submit = () => {
    form.post(route('client.positions.store'), {
        onSuccess: () => form.reset('name'),
    });
};

const remove = async (id) => {
    if (await confirmDialog('Excluir este cargo?')) {
        router.delete(route('client.positions.destroy', id));
    }
};
</script>

<template>
    <Head title="Cargos" />

    <ClientLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-talents-900">Cargos</h2>
        </template>

        <form class="mb-6 flex max-w-xl gap-2" @submit.prevent="submit">
            <input
                v-model="form.name"
                class="flex-1 rounded-md border border-gray-300 px-3 py-2 text-sm"
                placeholder="Nome do cargo"
                required
            />
            <button type="submit" class="rounded-md bg-talents-700 px-4 py-2 text-sm font-semibold text-white" :disabled="form.processing">
                Adicionar
            </button>
        </form>

        <div class="surface-card overflow-hidden">
            <ul class="divide-y divide-slate-200">
                <li v-for="p in positions.data" :key="p.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                    <form v-if="editingId === p.id" class="flex flex-1 items-center gap-2" @submit.prevent="saveEdit">
                        <input
                            v-model="editForm.name"
                            class="flex-1 rounded-md border border-gray-300 px-3 py-1.5 text-sm"
                            aria-label="Novo nome"
                            required
                        />
                        <button type="submit" class="rounded-md bg-talents-700 px-3 py-1.5 text-sm font-semibold text-white" :disabled="editForm.processing">
                            Salvar
                        </button>
                        <button type="button" class="text-sm text-slate-600 hover:underline" @click="cancelEdit">Cancelar</button>
                        <span v-if="editForm.errors.name" class="text-xs text-red-600">{{ editForm.errors.name }}</span>
                    </form>
                    <template v-else>
                        <span>{{ p.name }}</span>
                        <span class="flex items-center gap-3">
                            <button type="button" class="text-talents-700 hover:underline" @click="startEdit(p)">Renomear</button>
                            <button type="button" class="text-red-600 hover:underline" @click="remove(p.id)">Excluir</button>
                        </span>
                    </template>
                </li>
            </ul>
            <ListEmptyState v-if="!positions.data.length" message="Nenhum cargo encontrado." />
            <PaginationBar :paginator="positions" />
        </div>
    </ClientLayout>
</template>
