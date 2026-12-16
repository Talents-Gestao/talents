<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import UiAlert from '@/Components/Ui/UiAlert.vue';
import { Link, useForm } from '@inertiajs/vue3';

/** Formulário de campanha NR-1, o mesmo no portal da empresa e no admin; só muda o endereço de envio. */
const props = defineProps({
    templates: { type: Array, required: true },
    // Modelo atual (instrumento V11, 39 itens): vem pré-selecionado quando está vinculado à empresa.
    defaultTemplateId: { type: Number, default: null },
    submitUrl: { type: String, required: true },
    // Campanha NR-1 exige ao menos um setor ativo (o servidor recusa também).
    hasDepartments: { type: Boolean, default: true },
    departmentsUrl: { type: String, default: null },
});

const form = useForm({
    survey_template_id: props.defaultTemplateId,
    title: '',
    starts_at: '',
    ends_at: '',
    status: 'active',
    min_group_size: 5,
});

const submit = () => {
    form.post(props.submitUrl);
};
</script>

<template>
    <form class="surface-card max-w-xl space-y-4 p-6" @submit.prevent="submit">
        <UiAlert v-if="!hasDepartments || form.errors.departments" tone="warning">
            <p>{{ form.errors.departments || 'Não é possível criar uma pesquisa sem ao menos um setor cadastrado. Cadastre os setores da empresa e tente novamente.' }}</p>
            <Link v-if="departmentsUrl" :href="departmentsUrl" class="mt-2 inline-block font-semibold underline underline-offset-2">Cadastrar setores</Link>
        </UiAlert>
        <div>
            <InputLabel for="survey_template_id" value="Mapeamento" />
            <select
                id="survey_template_id"
                v-model="form.survey_template_id"
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm"
                required
            >
                <option :value="null" disabled>Selecione</option>
                <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.title }}</option>
            </select>
        </div>
        <div>
            <InputLabel for="title" value="Título da campanha" />
            <TextInput id="title" v-model="form.title" class="mt-1 block w-full" required />
            <InputError class="mt-1" :message="form.errors.title" />
        </div>
        <div>
            <InputLabel for="starts_at" value="Início" />
            <TextInput id="starts_at" v-model="form.starts_at" type="datetime-local" class="mt-1 block w-full" />
        </div>
        <div>
            <InputLabel for="ends_at" value="Fim" />
            <TextInput id="ends_at" v-model="form.ends_at" type="datetime-local" class="mt-1 block w-full" />
            <InputError class="mt-1" :message="form.errors.ends_at" />
        </div>
        <div>
            <InputLabel for="status" value="Status" />
            <select id="status" v-model="form.status" class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm">
                <option value="active">Ativa</option>
                <option value="draft">Rascunho</option>
                <option value="closed">Encerrada</option>
            </select>
        </div>
        <div>
            <InputLabel for="min" value="Mínimo de respondentes por grupo (anonimato)" />
            <input
                id="min"
                v-model.number="form.min_group_size"
                type="number"
                min="5"
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-700"
            />
            <p class="mt-1 text-xs text-gray-500">
                Setores com menos respondentes do que este número não aparecem isolados nos resultados. O mínimo é 5 e pode ser aumentado.
            </p>
            <p v-if="form.errors.min_group_size" class="mt-1 text-xs text-red-600">{{ form.errors.min_group_size }}</p>
        </div>
        <PrimaryButton :disabled="form.processing || !hasDepartments">Criar</PrimaryButton>
    </form>
</template>
