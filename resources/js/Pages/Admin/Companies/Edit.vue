<script setup>
import DepartmentsManager from '@/Components/Companies/DepartmentsManager.vue';
import ModuleCheckboxes from '@/Components/Companies/ModuleCheckboxes.vue';
import { useCompanyModules } from '@/composables/useCompanyModules';
import FormPageHeader from '@/Components/FormPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { COLLECTIVE_BARGAINING_MONTHS } from '@/utils/collectiveBargainingMonths';
import { formatCnpj, maskCnpj } from '@/utils/formatCnpj';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    company: Object,
    plans: { type: Array, default: () => [] },
    activePlanId: { default: null },
    moduleOptions: { type: Array, default: () => [] },
    modules: { type: Object, default: () => ({}) },
    planModules: { type: Object, default: () => ({}) },
    /** Marcação visual interna da Talents (só quem é da equipe vê e altera). */
    canMarkPasseg: { type: Boolean, default: false },
    departments: { type: Array, default: () => [] },
    openDepartments: { type: Boolean, default: false },
    passegClient: { type: Boolean, default: false },
});

const form = useForm({
    name: props.company.name,
    contact_email: props.company.contact_email ?? '',
    instagram: props.company.instagram ?? '',
    legal_name: props.company.legal_name ?? '',
    cnpj: maskCnpj(props.company.cnpj ?? ''),
    segment: props.company.segment ?? '',
    activity_branch: props.company.activity_branch ?? '',
    collective_bargaining_month: props.company.collective_bargaining_month ?? null,
    address_street: props.company.address_street ?? '',
    address_neighborhood: props.company.address_neighborhood ?? '',
    address_city: props.company.address_city ?? '',
    address_state: props.company.address_state ?? '',
    address_zip: props.company.address_zip ?? '',
    tax_regime: props.company.tax_regime ?? '',
    employee_count_estimate: props.company.employee_count_estimate,
    is_active: props.company.is_active,
    is_passeg_client: Boolean(props.passegClient),
    modules: { ...props.modules },
    plan_id: props.activePlanId ?? null,
    portal_slug: props.company.portal_slug ?? '',
    portal_enabled: Boolean(props.company.portal_enabled),
});

const { notice, toggle } = useCompanyModules(form, {
    options: props.moduleOptions,
    saved: { ...props.modules },
    savedPlanId: props.activePlanId ?? null,
    planModules: props.planModules,
});

const onCnpjInput = (event) => {
    form.cnpj = maskCnpj(event.target.value);
};

const submit = () => {
    form
        .transform((data) => {
            const body = { ...data, _method: 'put' };
            // Marcação interna da Talents: quem não é da equipe nem a envia.
            if (!props.canMarkPasseg) delete body.is_passeg_client;

            return body;
        })
        .post(route('admin.companies.update', props.company.id), {
            forceFormData: true,
        });
};
</script>

<template>
    <Head title="Editar empresa" />

    <AdminLayout>
        <template #header>
            <FormPageHeader :back-href="route('admin.companies.index')" title="Editar empresa" />
        </template>

        <form class="surface-card max-w-4xl space-y-4 p-6 text-slate-900" @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="name" value="Nome" />
                    <TextInput id="name" v-model="form.name" class="mt-1 block w-full" required />
                </div>
                <div>
                    <InputLabel for="contact_email" value="E-mail do administrador da empresa" />
                    <p class="mt-0.5 text-xs text-gray-500">
                        Também é o e-mail de contato da empresa. Com o cadastro pendente, alterar aqui muda o e-mail de login; depois de concluído, o login não muda.
                    </p>
                    <TextInput id="contact_email" v-model="form.contact_email" type="email" class="mt-1 block w-full" autocomplete="email" />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="instagram" value="Instagram" />
                    <TextInput
                        id="instagram"
                        v-model="form.instagram"
                        class="mt-1 block w-full"
                        placeholder="@empresa ou link"
                        autocomplete="off"
                    />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="legal_name" value="Razão social" />
                    <TextInput id="legal_name" v-model="form.legal_name" class="mt-1 block w-full" />
                </div>
                <div>
                    <InputLabel for="cnpj" value="CNPJ" />
                    <TextInput
                        id="cnpj"
                        v-model="form.cnpj"
                        class="mt-1 block w-full"
                        placeholder="00.000.000/0001-00"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="18"
                        @input="onCnpjInput"
                        @blur="form.cnpj = formatCnpj(form.cnpj)"
                    />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="address_street" value="Logradouro (rua, nº, complemento)" />
                    <TextInput id="address_street" v-model="form.address_street" class="mt-1 block w-full" />
                </div>
                <div>
                    <InputLabel for="address_neighborhood" value="Bairro" />
                    <TextInput id="address_neighborhood" v-model="form.address_neighborhood" class="mt-1 block w-full" />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="address_city" value="Município" />
                    <TextInput id="address_city" v-model="form.address_city" class="mt-1 block w-full" />
                </div>
                <div>
                    <InputLabel for="address_state" value="Estado (UF)" />
                    <TextInput
                        id="address_state"
                        v-model="form.address_state"
                        class="mt-1 block w-full max-w-[8rem] uppercase"
                        maxlength="2"
                        placeholder="SP"
                    />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="address_zip" value="CEP" />
                    <TextInput id="address_zip" v-model="form.address_zip" class="mt-1 block w-full max-w-[10rem]" placeholder="00000-000" />
                </div>
                <div>
                    <InputLabel for="segment" value="Segmento" />
                    <TextInput id="segment" v-model="form.segment" class="mt-1 block w-full" />
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="activity_branch" value="Ramo de atividade" />
                    <p class="mt-0.5 text-xs text-gray-500">
                        Usado para campanhas de contribuição associativa (sindical).
                    </p>
                    <TextInput id="activity_branch" v-model="form.activity_branch" class="mt-1 block w-full" />
                </div>
                <div>
                    <InputLabel for="collective_bargaining_month" value="Mês do dissídio" />
                    <select
                        id="collective_bargaining_month"
                        v-model="form.collective_bargaining_month"
                        class="mt-1 block w-full rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                    >
                        <option :value="null">— Selecione —</option>
                        <option v-for="month in COLLECTIVE_BARGAINING_MONTHS" :key="month.value" :value="month.value">
                            {{ month.label }}
                        </option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:items-start">
                <div>
                    <InputLabel for="tax_regime" value="Regime de tributação" />
                    <TextInput id="tax_regime" v-model="form.tax_regime" class="mt-1 block w-full" />
                </div>
                <div>
                    <InputLabel for="employee_count_estimate" value="Qtd. colaboradores" />
                    <TextInput id="employee_count_estimate" type="number" v-model="form.employee_count_estimate" class="mt-1 block w-full" />
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 px-4 py-3">
                <p class="text-sm font-medium text-slate-900">Setores</p>
                <p class="mb-2 text-xs text-slate-600">Usados na pesquisa NR-1 e no portal da empresa. A pesquisa exige ao menos um setor ativo.</p>
                <DepartmentsManager :company-id="company.id" :departments="departments" :open-on-mount="openDepartments" />
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.is_active" type="checkbox" class="rounded border-gray-300 text-talents-600 focus:ring-talents-500" />
                Ativa
            </label>
            <div v-if="canMarkPasseg" class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3">
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input v-model="form.is_passeg_client" type="checkbox" class="rounded border-gray-300 text-talents-600 focus:ring-talents-500" />
                    Cliente PASSEG
                </label>
                <p class="mt-1 text-xs text-gray-600">
                    Só organização visual da equipe da Talents: a empresa aparece em verde, com o selo «PASSEG», nas telas do admin da Talents. Não muda acesso, módulos, e-mails nem o que o cliente vê.
                </p>
            </div>
            <div>
                <InputLabel for="plan_id" value="Assinatura ativa" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Define a assinatura ativa da empresa. Deixe em branco para cancelar assinaturas ativas.
                </p>
                <select
                    id="plan_id"
                    v-model="form.plan_id"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option :value="null">— Sem assinatura —</option>
                    <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
            </div>
            <ModuleCheckboxes :options="moduleOptions" :model-value="form.modules" :notice="notice" @toggle="toggle" />
            <InputError :message="form.errors.modules" />
            <div class="space-y-4 border-t border-slate-200 pt-4">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Portal de entrada</h3>
                    <p class="mt-1 text-xs text-gray-500">
                        Login exclusivo desta empresa, no mesmo domínio, com a identidade visual da Talents.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <input
                        id="portal_enabled"
                        v-model="form.portal_enabled"
                        type="checkbox"
                        class="rounded border-gray-300 text-talents-600 focus:ring-talents-500"
                    />
                    <InputLabel for="portal_enabled" value="Portal ativo" class="!mb-0" />
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <InputLabel for="portal_slug" value="Identificador" />
                        <TextInput
                            id="portal_slug"
                            v-model="form.portal_slug"
                            class="mt-1 block w-full"
                            placeholder="minha-empresa"
                            autocomplete="off"
                        />
                        <p v-if="form.portal_slug" class="mt-1 text-xs text-gray-500">
                            Endereço: /entrar/{{ String(form.portal_slug).trim().toLowerCase() }}
                        </p>
                        <InputError class="mt-2" :message="form.errors.portal_slug" />
                    </div>
                </div>
            </div>
            <PrimaryButton :disabled="form.processing">Atualizar</PrimaryButton>
        </form>
    </AdminLayout>
</template>
