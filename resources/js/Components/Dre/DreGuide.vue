<script setup>
import UiButton from '@/Components/Ui/UiButton.vue';
import { ClipboardDocumentListIcon, LockClosedIcon, PencilSquareIcon } from '@heroicons/vue/24/outline';

/** Primeiro uso do ano (nenhum lançamento): os três passos ilustrados, no lugar da faixa de destaque e dos gráficos. */
defineProps({
    year: { type: Number, required: true },
    hasChart: { type: Boolean, required: true },
    can: { type: Object, required: true },
});
const emit = defineEmits(['accounts', 'create-chart', 'launch']);
</script>

<template>
    <section aria-label="Primeiros passos" class="dre-card p-5 sm:p-6">
        <p class="dre-hero__kicker !text-[rgb(var(--ui-accent))]">Primeiros passos</p>
        <h2 class="mt-1 text-lg font-bold sm:text-xl">Comece o DRE de {{ year }} em 3 passos</h2>
        <p class="mt-1 text-sm text-[rgb(var(--ui-muted))]">Ainda não há lançamentos neste ano. Os gráficos e o resumo aparecem assim que o primeiro mês for lançado.</p>

        <ol class="mt-5 grid gap-4 md:grid-cols-3">
            <li class="dre-guide__step">
                <span class="dre-guide__icon" aria-hidden="true">
                    <ClipboardDocumentListIcon class="h-6 w-6" />
                    <span class="dre-guide__number">1</span>
                </span>
                <p class="font-bold">Confira as contas</p>
                <p class="text-sm text-[rgb(var(--ui-muted))]">{{ hasChart ? 'Veja se as contas de cada tópico servem para a empresa.' : 'Crie o plano de contas padrão para começar.' }}</p>
                <div v-if="can.edit" class="mt-auto pt-1">
                    <UiButton v-if="!hasChart" small @click="emit('create-chart')">Criar plano de contas padrão</UiButton>
                    <UiButton v-else variant="secondary" small @click="emit('accounts')">Gerenciar contas</UiButton>
                </div>
            </li>
            <li class="dre-guide__step">
                <span class="dre-guide__icon" aria-hidden="true">
                    <PencilSquareIcon class="h-6 w-6" />
                    <span class="dre-guide__number">2</span>
                </span>
                <p class="font-bold">Lance os valores</p>
                <p class="text-sm text-[rgb(var(--ui-muted))]">Um campo por conta, com os resultados calculados na hora.</p>
                <div v-if="can.edit && hasChart" class="mt-auto pt-1">
                    <UiButton small @click="emit('launch')">Lançar valores</UiButton>
                </div>
            </li>
            <li class="dre-guide__step">
                <span class="dre-guide__icon" aria-hidden="true">
                    <LockClosedIcon class="h-6 w-6" />
                    <span class="dre-guide__number">3</span>
                </span>
                <p class="font-bold">Feche o mês</p>
                <p class="text-sm text-[rgb(var(--ui-muted))]">Em Mais › Fechar mês, quando os valores estiverem conferidos.</p>
            </li>
        </ol>
    </section>
</template>
