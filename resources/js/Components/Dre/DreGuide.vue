<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';

/** Primeiro uso do ano: os três passos, no lugar do resumo. */
defineProps({
    year: { type: Number, required: true },
    hasChart: { type: Boolean, required: true },
    can: { type: Object, required: true },
});
const emit = defineEmits(['accounts', 'create-chart', 'launch']);

const link = 'mt-2 text-sm font-medium text-talents-700 hover:underline';
</script>

<template>
    <section aria-label="Primeiros passos" class="surface-card p-4 sm:p-5">
        <h2 class="text-base font-semibold text-slate-900">Ainda não há lançamentos em {{ year }}</h2>
        <ol class="mt-3 grid gap-3 sm:grid-cols-3">
            <li class="rounded-xl border border-slate-200 p-3">
                <p class="text-sm font-semibold text-slate-900">1. Confira as contas</p>
                <p class="mt-1 text-sm text-slate-600">{{ hasChart ? 'Veja se as contas de cada tópico servem.' : 'Crie o plano de contas padrão para começar.' }}</p>
                <template v-if="can.edit">
                    <PrimaryButton v-if="!hasChart" type="button" class="mt-2 !py-1.5" @click="emit('create-chart')">Criar plano de contas padrão</PrimaryButton>
                    <button v-else type="button" :class="link" @click="emit('accounts')">Gerenciar contas</button>
                </template>
            </li>
            <li class="rounded-xl border border-slate-200 p-3">
                <p class="text-sm font-semibold text-slate-900">2. Lance os valores do mês</p>
                <p class="mt-1 text-sm text-slate-600">Um campo por conta, com os resultados na hora.</p>
                <button v-if="can.edit && hasChart" type="button" :class="link" @click="emit('launch')">Lançar valores</button>
            </li>
            <li class="rounded-xl border border-slate-200 p-3">
                <p class="text-sm font-semibold text-slate-900">3. Feche o mês</p>
                <p class="mt-1 text-sm text-slate-600">Em Mais › Fechar mês, quando os valores estiverem conferidos.</p>
            </li>
        </ol>
    </section>
</template>
