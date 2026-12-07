<script setup>
import CompanyLogoField from '@/Components/Admin/Companies/CompanyLogoField.vue';
import FormPageHeader from '@/Components/FormPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { COLLECTIVE_BARGAINING_MONTHS } from '@/utils/collectiveBargainingMonths';
import { formatCnpj, maskCnpj } from '@/utils/formatCnpj';
import { buildBrandSecondary, buildBrandTheme, DEFAULT_BRAND_HEX } from '@/utils/brandTheme';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    company: Object,
    plans: { type: Array, default: () => [] },
    activePlanId: { default: null },
});

const accessMode = () => {
    const v = props.company.strategic_calendar_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const tasksAccessMode = () => {
    const v = props.company.tasks_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const rhidAccessMode = () => {
    const v = props.company.rhid_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const denunciasAccessMode = () => {
    const v = props.company.denuncias_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const feriasAccessMode = () => {
    const v = props.company.ferias_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const desligamentoAccessMode = () => {
    const v = props.company.desligamento_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

const feedbacksAccessMode = () => (props.company.feedbacks_access === false ? 'disabled' : 'enabled');

const acompanhamentoAccessMode = () => {
    const v = props.company.acompanhamento_access;
    if (v === true) return 'enabled';
    if (v === false) return 'disabled';
    return 'inherit';
};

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
    strategic_calendar_access_mode: accessMode(),
    tasks_access_mode: tasksAccessMode(),
    rhid_access_mode: rhidAccessMode(),
    denuncias_access_mode: denunciasAccessMode(),
    ferias_access_mode: feriasAccessMode(),
    feedbacks_access_mode: feedbacksAccessMode(),
    desligamento_access_mode: desligamentoAccessMode(),
    acompanhamento_access_mode: acompanhamentoAccessMode(),
    plan_id: props.activePlanId ?? null,
    logo: null,
    remove_logo: false,
    portal_slug: props.company.portal_slug ?? '',
    portal_enabled: Boolean(props.company.portal_enabled),
    brand_name: props.company.brand_name ?? '',
    brand_primary_color: props.company.brand_primary_color ?? '',
    brand_secondary_color: props.company.brand_secondary_color ?? '',
});

/** Seletor de cor: só aceita #rrggbb; vazio ou inválido mostra a cor de referência. */
const pickerValue = (hex, fallback) => {
    const value = String(hex ?? '').trim();

    return /^#[0-9a-f]{6}$/i.test(value) ? value : fallback;
};

const rgb = (channels) => `rgb(${channels.join(' ')})`;

/**
 * Prévia da marca com as mesmas regras do portal (utils/brandTheme.js): botão na principal; badge, rótulo e botão
 * redondo do cartão escuro na secundária (texto automático pelo contraste). Sem secundária, a principal.
 */
const brandPreview = computed(() => {
    const primary = buildBrandTheme(form.brand_primary_color) ?? buildBrandTheme(DEFAULT_BRAND_HEX);
    const secondary = buildBrandSecondary(form.brand_secondary_color, form.brand_primary_color);

    return {
        hasSecondary: Boolean(secondary),
        button: { backgroundColor: rgb(primary.primary), color: rgb(primary.onPrimary) },
        badge: secondary
            ? { backgroundColor: rgb(secondary.base), color: rgb(secondary.onSecondary) }
            : { backgroundColor: rgb(primary.scale[600]), color: '#fff' },
        card: { backgroundImage: `linear-gradient(135deg, ${rgb(primary.scale[600])}, ${rgb(primary.scale[900])})` },
        cardLabel: { color: secondary ? rgb(secondary.base) : 'rgb(255 255 255 / 0.9)' },
        cardButton: secondary
            ? { backgroundColor: rgb(secondary.base), color: rgb(secondary.onSecondary) }
            : { backgroundColor: '#fff', color: rgb(primary.scale[700]) },
    };
});

const onCnpjInput = (event) => {
    form.cnpj = maskCnpj(event.target.value);
};

const onLogoChange = (file) => {
    form.logo = file;
    form.remove_logo = false;
};

const onLogoRemove = () => {
    form.logo = null;
    form.remove_logo = true;
};

const submit = () => {
    form
        .transform((data) => ({
            ...data,
            _method: 'put',
        }))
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
                    <InputLabel for="contact_email" value="E-mail de contato / administrador" />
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
                <CompanyLogoField
                    :existing-url="company.logo_url"
                    :error="form.errors.logo"
                    :disabled="form.processing"
                    @change="onLogoChange"
                    @remove="onLogoRemove"
                />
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
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.is_active" type="checkbox" class="rounded border-gray-300 text-talents-600 focus:ring-talents-500" />
                Ativa
            </label>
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
            <div>
                <InputLabel for="strategic_calendar_access_mode" value="Calendário estratégico" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo na assinatura). Você pode forçar habilitado ou desabilitado para esta empresa.
                </p>
                <select
                    id="strategic_calendar_access_mode"
                    v-model="form.strategic_calendar_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="tasks_access_mode" value="Tarefas (Kanban)" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «tarefas»). Pode forçar por empresa.
                </p>
                <select
                    id="tasks_access_mode"
                    v-model="form.tasks_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="rhid_access_mode" value="RHID / Ponto" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «rhid»). Pode forçar por empresa.
                </p>
                <select
                    id="rhid_access_mode"
                    v-model="form.rhid_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="denuncias_access_mode" value="Canal de denúncias" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «denuncias»). Pode forçar por empresa.
                </p>
                <select
                    id="denuncias_access_mode"
                    v-model="form.denuncias_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="ferias_access_mode" value="Férias" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «férias»). Pode forçar por empresa.
                </p>
                <select
                    id="ferias_access_mode"
                    v-model="form.ferias_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="feedbacks_access_mode" value="Feedbacks internos" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Liberado para todas as empresas. Use "Forçar desabilitado" para bloquear esta empresa.
                </p>
                <select
                    id="feedbacks_access_mode"
                    v-model="form.feedbacks_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="enabled">Habilitado (padrão)</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="desligamento_access_mode" value="Pesquisa de Desligamento" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «desligamento»). Pode forçar por empresa.
                </p>
                <select
                    id="desligamento_access_mode"
                    v-model="form.desligamento_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div>
                <InputLabel for="acompanhamento_access_mode" value="Acompanhamento" />
                <p class="mt-0.5 text-xs text-gray-500">
                    Por padrão segue a assinatura (módulo «acompanhamento»). Pode forçar por empresa.
                </p>
                <select
                    id="acompanhamento_access_mode"
                    v-model="form.acompanhamento_access_mode"
                    class="mt-1 block w-full max-w-md rounded-md border border-gray-300 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                >
                    <option value="inherit">Seguir a assinatura</option>
                    <option value="enabled">Forçar habilitado</option>
                    <option value="disabled">Forçar desabilitado</option>
                </select>
            </div>
            <div class="space-y-4 border-t border-slate-200 pt-4">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Portal de entrada</h3>
                    <p class="mt-1 text-xs text-gray-500">
                        Login exclusivo desta empresa, no mesmo domínio. O logo exibido é o da empresa.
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
                    <div>
                        <InputLabel for="brand_name" value="Nome da marca" />
                        <TextInput
                            id="brand_name"
                            v-model="form.brand_name"
                            class="mt-1 block w-full"
                            placeholder="Usa o nome da empresa se ficar vazio"
                        />
                        <InputError class="mt-2" :message="form.errors.brand_name" />
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <InputLabel for="brand_primary_color" value="Cor principal" />
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                type="color"
                                class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1"
                                :value="pickerValue(form.brand_primary_color, DEFAULT_BRAND_HEX)"
                                aria-label="Escolher a cor principal"
                                @input="form.brand_primary_color = $event.target.value.toUpperCase()"
                            />
                            <TextInput
                                id="brand_primary_color"
                                v-model="form.brand_primary_color"
                                class="block w-full"
                                placeholder="#0F766E"
                                maxlength="7"
                            />
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Botões, cabeçalho, cartões e o restante do portal.</p>
                        <InputError class="mt-2" :message="form.errors.brand_primary_color" />
                    </div>
                    <div>
                        <InputLabel for="brand_secondary_color" value="Cor secundária" />
                        <div class="mt-1 flex items-center gap-2">
                            <input
                                type="color"
                                class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1"
                                :value="pickerValue(form.brand_secondary_color, pickerValue(form.brand_primary_color, DEFAULT_BRAND_HEX))"
                                aria-label="Escolher a cor secundária"
                                @input="form.brand_secondary_color = $event.target.value.toUpperCase()"
                            />
                            <TextInput
                                id="brand_secondary_color"
                                v-model="form.brand_secondary_color"
                                class="block w-full"
                                placeholder="Opcional, ex.: #93C983"
                                maxlength="7"
                            />
                        </div>
                        <p class="mt-1 text-xs text-gray-500">
                            Opcional. Destaques: contadores, item ativo do menu, rótulos dos cartões escuros, 2ª série dos
                            gráficos, foco dos campos e hover de links. Vazio usa só a principal.
                        </p>
                        <InputError class="mt-2" :message="form.errors.brand_secondary_color" />
                    </div>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Prévia</p>
                    <div class="mt-2 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center">
                        <div class="flex flex-wrap items-center gap-3">
                            <span
                                class="inline-flex items-center rounded-xl px-4 py-2 text-sm font-semibold shadow-sm"
                                :style="brandPreview.button"
                            >
                                Botão principal
                            </span>
                            <span
                                class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full px-2 py-0.5 text-xs font-bold"
                                :style="brandPreview.badge"
                            >
                                3
                            </span>
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :style="brandPreview.badge"
                            >
                                Novo
                            </span>
                        </div>
                        <div
                            class="flex min-w-0 flex-1 items-center justify-between gap-4 rounded-2xl p-4 text-white"
                            :style="brandPreview.card"
                        >
                            <div class="min-w-0">
                                <p class="text-[10px] font-bold uppercase tracking-wider" :style="brandPreview.cardLabel">
                                    Próximo no calendário
                                </p>
                                <p class="mt-1 truncate text-sm font-semibold">Reunião de alinhamento</p>
                            </div>
                            <span
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full shadow"
                                :style="brandPreview.cardButton"
                                aria-hidden="true"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                </svg>
                            </span>
                        </div>
                    </div>
                    <p v-if="!brandPreview.hasSecondary" class="mt-1 text-xs text-gray-500">
                        Sem cor secundária: os destaques usam a principal.
                    </p>
                </div>
            </div>
            <PrimaryButton :disabled="form.processing">Atualizar</PrimaryButton>
        </form>
    </AdminLayout>
</template>
