<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';

const props = defineProps({
    quotes: { type: Array, default: () => [] },
});

const activeCount = computed(() => props.quotes.filter((quote) => quote.is_active).length);

const remove = async (quote) => {
    if (await confirmDialog(`Remover a carta ${quote.number} («${quote.word}»)?`)) {
        router.delete(route('admin.frases-do-dia.destroy', quote.id));
    }
};
</script>

<template>
    <Head title="Configuração — Frases do dia" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-sm text-slate-500">Configuração</p>
                    <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Frases do dia</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Cartas exibidas no Painel e no portal das empresas, uma por dia, em rodízio pela ordem do número.
                        {{ activeCount }} de {{ quotes.length }} ativas.
                    </p>
                </div>
                <Link :href="route('admin.frases-do-dia.create')">
                    <PrimaryButton type="button">Nova frase</PrimaryButton>
                </Link>
            </div>
        </template>

        <div
            v-if="$page.props.flash?.success"
            class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
        >
            {{ $page.props.flash.success }}
        </div>

        <div class="surface-card overflow-hidden">
            <div v-if="!quotes.length" class="px-5 py-10 text-center text-sm text-slate-600">
                Nenhuma frase cadastrada. Sem frases ativas, o bloco «Frase do dia» não aparece.
            </div>
            <table v-else class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-slate-700">Carta</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-700">Palavra</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-700">Frase</th>
                        <th class="px-4 py-3 text-left font-medium text-slate-700">Status</th>
                        <th class="px-4 py-3 text-right font-medium text-slate-700">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="quote in quotes" :key="quote.id">
                        <td class="px-4 py-3 tabular-nums text-slate-700">{{ quote.number }}</td>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ quote.word }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ quote.phrase }}</td>
                        <td class="px-4 py-3">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="quote.is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                            >
                                {{ quote.is_active ? 'Ativa' : 'Inativa' }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <Link
                                :href="route('admin.frases-do-dia.edit', quote.id)"
                                class="font-medium text-talents-700 hover:underline"
                            >
                                Editar
                            </Link>
                            <button
                                type="button"
                                class="ml-3 font-medium text-red-600 hover:underline"
                                @click="remove(quote)"
                            >
                                Excluir
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AdminLayout>
</template>
