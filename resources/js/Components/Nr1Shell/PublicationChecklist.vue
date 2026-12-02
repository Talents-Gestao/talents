<script setup>
import { CheckCircleIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline';
import { computed } from 'vue';

/**
 * Checklist de publicação: o que ainda bloqueia (campo, problema e onde corrigir) ou «sem pendências». Só leitura.
 * Razão social e CNPJ vêm do cadastro da empresa: com uma dessas pendências, o link leva ao cadastro da EMPRESA.
 */
const props = defineProps({
    pending: { type: Array, required: true },
    companyUrl: { type: String, default: null },
});

const COMPANY_FIELDS = ['legal_name_snapshot', 'cnpj_snapshot'];
const showCompanyLink = computed(() => Boolean(props.companyUrl) && props.pending.some((item) => COMPANY_FIELDS.includes(item.field)));
</script>

<template>
    <div class="n1-checklist" :class="pending.length ? 'blocked' : 'clear'" role="status">
        <template v-if="pending.length">
            <div class="n1-checklist-head"><ExclamationTriangleIcon class="n1-checklist-icon" aria-hidden="true" /><b>Pendências que bloqueiam o envio e a publicação</b></div>
            <ul>
                <li v-for="item in pending" :key="item.field"><b>{{ item.label }}</b>: {{ item.problem }}{{ item.where ? ` (${item.where})` : '' }}</li>
            </ul>
            <a v-if="showCompanyLink" :href="companyUrl" class="n1-linkbtn">Abrir o cadastro da empresa →</a>
        </template>
        <div v-else class="n1-checklist-head"><CheckCircleIcon class="n1-checklist-icon" aria-hidden="true" /><b>Sem pendências nos documentos gerados.</b></div>
    </div>
</template>
