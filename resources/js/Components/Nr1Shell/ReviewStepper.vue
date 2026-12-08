<script setup>
import { CheckIcon } from '@heroicons/vue/24/solid';
import { computed } from 'vue';
import { orgName } from '@/utils/orgName';

/**
 * Fluxo de revisão em 2 passos: Em edição → Publicado. Rodadas paradas no antigo fluxo de revisão externa (encerrado)
 * aparecem no primeiro passo, com o rótulo do estado e destaque de atenção. O estado também vai em texto (aria-current).
 */
const props = defineProps({
    status: { type: String, required: true },
});

const LEGACY = {
    in_review: 'Revisão externa encerrada',
    changes_requested: 'Alteração solicitada',
    approved: 'Aprovado na revisão externa',
};
const current = computed(() => (props.status === 'published' ? 1 : 0));
const legacy = computed(() => LEGACY[props.status] ?? null);

const steps = computed(() => [
    { key: 'draft', label: legacy.value ?? 'Em edição', hint: legacy.value ? 'Publique ou volte para edição' : `${orgName()}`, warn: Boolean(legacy.value) },
    { key: 'published', label: 'Publicado', hint: 'Disponível para a empresa' },
]);

const stateOf = (index) => (index < current.value ? 'done' : index === current.value ? 'current' : 'todo');
</script>

<template>
    <ol class="n1-stepper" aria-label="Fluxo de revisão do relatório">
        <li
            v-for="(step, index) in steps"
            :key="step.key"
            :class="[stateOf(index), { warn: step.warn && stateOf(index) === 'current' }]"
            :aria-current="stateOf(index) === 'current' ? 'step' : undefined"
        >
            <span class="n1-step-dot" aria-hidden="true">
                <CheckIcon v-if="stateOf(index) === 'done'" class="n1-step-check" />
                <template v-else>{{ index + 1 }}</template>
            </span>
            <span class="n1-step-text">
                <b>{{ step.label }}</b>
                <small>{{ step.hint }}</small>
            </span>
        </li>
    </ol>
</template>
