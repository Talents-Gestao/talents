<script setup>
import FormPageHeader from '@/Components/FormPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    mode: { type: String, required: true },
    quote: { type: Object, default: null },
    nextNumber: { type: Number, default: null },
});

const form = useForm({
    number: props.quote?.number ?? props.nextNumber ?? 1,
    word: props.quote?.word ?? '',
    phrase: props.quote?.phrase ?? '',
    is_active: props.quote?.is_active ?? true,
});

const submit = () => {
    if (props.mode === 'edit') {
        form.put(route('admin.frases-do-dia.update', props.quote.id));
    } else {
        form.post(route('admin.frases-do-dia.store'));
    }
};
</script>

<template>
    <Head :title="mode === 'edit' ? 'Editar frase do dia' : 'Nova frase do dia'" />

    <AdminLayout>
        <template #header>
            <FormPageHeader
                :back-href="route('admin.frases-do-dia.index')"
                back-label="Frases do dia"
                :title="mode === 'edit' ? 'Editar frase' : 'Nova frase'"
                subtitle="Carta do Baralho da Metamorfose exibida no Painel e no portal"
            />
        </template>

        <form class="surface-card max-w-xl space-y-4 p-6" @submit.prevent="submit">
            <div>
                <InputLabel for="number" value="Número da carta" />
                <TextInput id="number" v-model="form.number" type="number" min="1" class="mt-1 block w-full" required />
                <p class="mt-1 text-xs text-slate-500">Define a ordem do rodízio.</p>
                <InputError class="mt-1" :message="form.errors.number" />
            </div>
            <div>
                <InputLabel for="word" value="Palavra" />
                <TextInput id="word" v-model="form.word" class="mt-1 block w-full" maxlength="60" required />
                <InputError class="mt-1" :message="form.errors.word" />
            </div>
            <div>
                <InputLabel for="phrase" value="Frase" />
                <textarea
                    id="phrase"
                    v-model="form.phrase"
                    rows="3"
                    maxlength="500"
                    required
                    class="mt-1 block w-full rounded-md border-slate-300 shadow-sm focus:border-talents-500 focus:ring-talents-500"
                />
                <InputError class="mt-1" :message="form.errors.phrase" />
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input v-model="form.is_active" type="checkbox" class="rounded border-slate-300 text-talents-600" />
                Ativa (entra no rodízio)
            </label>
            <PrimaryButton :disabled="form.processing">
                {{ mode === 'edit' ? 'Salvar' : 'Cadastrar' }}
            </PrimaryButton>
        </form>
    </AdminLayout>
</template>
