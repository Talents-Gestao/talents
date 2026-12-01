<script setup>
import DimensionBadge from '@/Components/Nr1Shell/DimensionBadge.vue';
import LevelPill from '@/Components/Nr1Shell/LevelPill.vue';
import Nr1Button from '@/Components/Nr1Shell/Nr1Button.vue';
import { useNr1Toast } from '@/Components/Nr1Shell/useNr1Toast';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

/**
 * Medida no bloco «Plano de ação» do Parecer (Talents): índice, fator, faixa, setores apontados e a «Ação proposta»
 * editável, com «Salvar» por card. Sem responsável, prazo, indicador, andamento nem histórico (o que a empresa vê no
 * Plano de ação é só fator, faixa e ação). Trocar um texto já registrado exige a justificativa (auditoria do plano).
 */
const props = defineProps({
    measure: { type: Object, required: true },
});

const { push } = useNr1Toast();
const editable = computed(() => Boolean(props.measure.urls?.suggestion));
const form = useForm({ measure_description: props.measure.measure_description ?? '', reason: '' });
const changed = computed(() => form.measure_description.trim() !== (props.measure.measure_description ?? '').trim());
const needsReason = computed(() => changed.value && (props.measure.measure_description ?? '').trim() !== '');

watch(
    () => props.measure.measure_description,
    (text) => {
        form.measure_description = text ?? '';
        form.reason = '';
    },
);

const save = () => {
    form.transform((data) => ({
        measure_description: data.measure_description,
        reason: needsReason.value ? data.reason || null : null,
    })).patch(props.measure.urls.suggestion, {
        preserveScroll: true,
        onSuccess: (page) => {
            const flash = page.props.flash ?? {};
            if (flash.error) {
                push(flash.error, 'error');
            } else {
                form.reset('reason');
                push('Ação proposta salva.');
            }
        },
    });
};
</script>

<template>
    <article class="rounded-xl border border-slate-200 bg-white p-4" :aria-labelledby="`parecer-measure-${measure.id}`" data-parecer-measure>
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">
                    {{ measure.score_label ? `Índice ${measure.score_label} / 5` : 'Medida do plano' }}
                </p>
                <h4 :id="`parecer-measure-${measure.id}`" class="mt-1 flex items-center gap-2 text-sm font-semibold text-slate-900">
                    <DimensionBadge :title="measure.factor_label" :size="24" />{{ measure.factor_label }}
                </h4>
            </div>
            <LevelPill v-if="measure.risk_level && measure.band_label" :risk="measure.risk_level" :label="measure.band_label" />
        </div>

        <p v-if="measure.departments?.length" class="mt-2 text-xs text-slate-600">
            <b>Setores apontados:</b>
            <template v-for="(department, index) in measure.departments" :key="department.name">
                <span v-if="index"> · </span>{{ department.name }}<template v-if="department.band_label"> ({{ department.band_label }}<template v-if="department.score_label"> · {{ department.score_label }}</template>)</template>
            </template>
        </p>

        <form v-if="editable" class="mt-3 space-y-2" @submit.prevent="save">
            <label class="text-sm text-slate-700" :for="`parecer-action-${measure.id}`">Ação proposta</label>
            <textarea :id="`parecer-action-${measure.id}`" v-model="form.measure_description" rows="3" required class="block w-full rounded-lg border-slate-300 text-sm" />
            <div v-if="needsReason">
                <label class="text-sm text-slate-700" :for="`parecer-reason-${measure.id}`">Motivo da alteração (obrigatório ao trocar um texto já registrado)</label>
                <input :id="`parecer-reason-${measure.id}`" v-model="form.reason" type="text" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm" />
            </div>
            <p v-if="form.errors.measure_description || form.errors.reason" class="text-sm text-red-600" role="alert">
                {{ form.errors.measure_description || form.errors.reason }}
            </p>
            <div class="flex justify-end">
                <Nr1Button type="submit" variant="primary" size="sm" :loading="form.processing" :disabled="!changed">Salvar</Nr1Button>
            </div>
        </form>
        <div v-else class="mt-3">
            <p class="text-xs font-medium text-slate-500">Ação proposta</p>
            <p class="mt-1 text-sm text-slate-800">{{ measure.measure_description }}</p>
        </div>
    </article>
</template>
