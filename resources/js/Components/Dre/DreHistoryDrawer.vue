<script setup>
import DreDrawer from '@/Components/Dre/DreDrawer.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

/** Histórico de alterações do DRE, paginado e filtrado no servidor. */
defineProps({
    show: { type: Boolean, default: false },
    history: { type: Object, default: null },
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'load']);

const FILTERS = [
    { value: 'all', label: 'Tudo' },
    { value: 'values', label: 'Valores' },
    { value: 'accounts', label: 'Contas' },
    { value: 'closing', label: 'Fechamento' },
];
</script>

<template>
    <DreDrawer :show="show" title="Histórico" @close="emit('close')">
        <div class="flex flex-wrap gap-1" role="group" aria-label="Filtrar histórico">
            <button
                v-for="f in FILTERS"
                :key="f.value"
                type="button"
                class="rounded-full border px-3 py-1 text-sm font-medium"
                :class="history?.type === f.value ? 'border-talents-700 bg-talents-700 text-white' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                :aria-pressed="history?.type === f.value"
                @click="emit('load', f.value, 1)"
            >
                {{ f.label }}
            </button>
        </div>

        <p v-if="!history" class="py-4 text-sm text-slate-500" role="status">Carregando…</p>
        <template v-else>
            <p v-if="!history.items.length" class="py-4 text-sm text-slate-500">Nenhuma alteração registrada.</p>
            <ul v-else class="mt-2 divide-y divide-slate-100" :aria-busy="loading">
                <li v-for="item in history.items" :key="item.id" class="py-2.5 text-sm">
                    <p class="break-words text-slate-800">{{ item.description }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ item.when }} · {{ item.user }}</p>
                    <p v-if="item.reason" class="mt-0.5 break-words text-xs text-slate-600">Motivo: {{ item.reason }}</p>
                </li>
            </ul>
            <div v-if="history.last_page > 1" class="mt-3 flex items-center justify-between gap-2 text-sm text-slate-600">
                <SecondaryButton type="button" class="!py-1.5" :disabled="history.page <= 1 || loading" @click="emit('load', history.type, history.page - 1)">Anterior</SecondaryButton>
                <span>{{ history.page }} de {{ history.last_page }}</span>
                <SecondaryButton type="button" class="!py-1.5" :disabled="history.page >= history.last_page || loading" @click="emit('load', history.type, history.page + 1)">Próxima</SecondaryButton>
            </div>
        </template>
    </DreDrawer>
</template>
