<script setup>
/** Vitrine do design system: rota só em local e testing (routes/web.php). */
import UiAlert from '@/Components/Ui/UiAlert.vue';
import UiBadge from '@/Components/Ui/UiBadge.vue';
import UiBreadcrumbs from '@/Components/Ui/UiBreadcrumbs.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import UiCard from '@/Components/Ui/UiCard.vue';
import UiCheckbox from '@/Components/Ui/UiCheckbox.vue';
import UiEmptyState from '@/Components/Ui/UiEmptyState.vue';
import UiField from '@/Components/Ui/UiField.vue';
import UiInput from '@/Components/Ui/UiInput.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import UiSelect from '@/Components/Ui/UiSelect.vue';
import UiSkeleton from '@/Components/Ui/UiSkeleton.vue';
import UiTable from '@/Components/Ui/UiTable.vue';
import UiTabs from '@/Components/Ui/UiTabs.vue';
import UiTextarea from '@/Components/Ui/UiTextarea.vue';
import UiToggle from '@/Components/Ui/UiToggle.vue';
import UiUpload from '@/Components/Ui/UiUpload.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { PencilIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';

const tenant = computed(() => usePage().props.tenant?.name ?? '');
const tab = ref('dados');
const text = ref('Texto');
const checked = ref(true);
const radio = ref('a');
const toggle = ref(true);
const variants = [['primary', 'Primário'], ['secondary', 'Secundário'], ['ghost', 'Ghost'], ['danger', 'Destrutivo']];
const tones = [['neutral', 'Neutro'], ['success', 'Ativa'], ['warning', 'Pendente'], ['danger', 'Vencida'], ['info', 'Em análise']];
const colors = ['primary', 'accent', 'highlight', 'deep', 'tint', 'bg', 'ok', 'warn', 'danger', 'info'];
</script>

<template>
    <Head title="Vitrine" />

    <main class="min-h-screen space-y-5 p-4 sm:p-8" style="background: rgb(var(--ui-bg)); color: rgb(var(--ui-ink)); font-family: var(--ui-font)">
        <UiPageHeader kicker="Design system" title="Vitrine dos componentes" :subtitle="tenant">
            <UiButton variant="light">Ação do cabeçalho</UiButton>
        </UiPageHeader>
        <UiBreadcrumbs :items="[{ label: 'Empresas', href: '#' }, { label: 'Editar' }]" />

        <UiCard title="Cores e tipografia">
            <div class="flex flex-wrap gap-3">
                <div v-for="name in colors" :key="name" class="text-center text-[11px]">
                    <div class="h-11 w-16 rounded-[10px] border" :style="{ background: `rgb(var(--ui-${name}))` }" />
                    {{ name }}
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-end gap-6">
                <span class="text-2xl font-bold">Título de página</span>
                <span class="ui-section-title">Título de seção</span>
                <span class="text-sm">Corpo 14px</span>
                <span class="text-xs">Legenda 12px</span>
                <span class="text-3xl font-extrabold tabular-nums" style="color: rgb(var(--ui-primary))">1.284</span>
            </div>
        </UiCard>

        <UiCard title="Botões">
            <div v-for="[variant, label] in variants" :key="variant" class="mb-3 flex flex-wrap gap-3">
                <UiButton :variant="variant">{{ label }}</UiButton>
                <UiButton :variant="variant" small>Pequeno</UiButton>
                <UiButton :variant="variant" disabled>Desabilitado</UiButton>
            </div>
            <UiButton variant="icon" aria-label="Editar"><PencilIcon class="h-4 w-4" /></UiButton>
        </UiCard>

        <UiCard title="Campos">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <UiField id="v-normal" label="Normal"><UiInput id="v-normal" v-model="text" /></UiField>
                <UiField id="v-erro" label="Erro" error="Campo obrigatório.">
                    <UiInput id="v-erro" model-value="" aria-invalid="true" />
                </UiField>
                <UiField id="v-off" label="Desabilitado"><UiInput id="v-off" model-value="Texto" disabled /></UiField>
                <UiField id="v-data" label="Data"><UiInput id="v-data" type="date" model-value="2026-12-14" /></UiField>
                <UiField id="v-select" label="Select">
                    <UiSelect id="v-select" model-value=""><option value="">Selecione</option></UiSelect>
                </UiField>
                <UiField id="v-area" label="Textarea" hint="Com dica."><UiTextarea id="v-area" model-value="" /></UiField>
                <UiUpload label="Arraste ou escolha um arquivo" />
            </div>
            <div class="mt-4 flex flex-wrap gap-6">
                <UiCheckbox v-model="checked" label="Checkbox" />
                <UiCheckbox v-model="radio" radio value="a" label="Radio A" />
                <UiCheckbox v-model="radio" radio value="b" label="Radio B" />
                <UiToggle v-model="toggle" label="Toggle" />
            </div>
        </UiCard>

        <UiCard title="Abas, status e avisos">
            <UiTabs v-model="tab" :items="[{ id: 'dados', label: 'Dados' }, { id: 'usuarios', label: 'Usuários' }]" />
            <div class="my-4 flex flex-wrap gap-2">
                <UiBadge v-for="[tone, label] in tones" :key="tone" :tone="tone">{{ label }}</UiBadge>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <UiAlert tone="success">Alterações salvas.</UiAlert>
                <UiAlert tone="warning">Cadastro aguardando.</UiAlert>
                <UiAlert tone="danger">Não foi possível salvar.</UiAlert>
                <UiAlert tone="info">Novo relatório disponível.</UiAlert>
            </div>
        </UiCard>

        <UiCard title="Tabela" flush>
            <UiTable>
                <template #head><tr><th>Nome</th><th>Situação</th></tr></template>
                <tr><td>Companhia do Livro</td><td><UiBadge tone="success">Concluído</UiBadge></td></tr>
                <tr><td>Empresa Demo</td><td><UiBadge tone="warning">Aguarda cadastro</UiBadge></td></tr>
            </UiTable>
        </UiCard>

        <div class="grid gap-5 sm:grid-cols-2">
            <UiCard><UiEmptyState title="Nenhum registro" description="Ajuste os filtros ou crie o primeiro." /></UiCard>
            <UiCard title="Carregando"><UiSkeleton /></UiCard>
        </div>
    </main>
</template>
