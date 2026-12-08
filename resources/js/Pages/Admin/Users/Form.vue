<script setup>
import FormPageHeader from '@/Components/FormPageHeader.vue';
import OptionalCommissionFields from '@/Components/Commercial/OptionalCommissionFields.vue';
import PermissionsMatrix from '@/Components/PermissionsMatrix.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
    mode: String,
    user: { type: Object, default: null },
    permissionModules: { type: Array, default: () => [] },
    permissionActions: { type: Array, default: () => [] },
    defaultPermissions: { type: Array, default: () => [] },
    mfa: { type: Object, default: () => ({ active: false, can_reset: false }) },
    // Toda conta da Equipe é Admin Talents: acesso total, sem a matriz. A matriz fica para perfis sem acesso total.
    fullAccess: { type: Boolean, default: true },
});

const resetMfa = () => {
    if (window.confirm('Resetar a verificação em duas etapas deste usuário? Ele será avisado por e-mail e fará nova inscrição.')) {
        router.post(route('admin.users.mfa.reset', props.user.id), {}, { preserveScroll: true });
    }
};

const initialPermissions = () => {
    if (props.fullAccess) {
        return [];
    }
    if (props.mode === 'edit') {
        return [...(props.user?.permissions ?? [])];
    }
    return [...(props.defaultPermissions ?? [])];
};

const initialPercent = Number(props.user?.commission_percent ?? 0) || 0;
const payCommission = ref(initialPercent > 0);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    is_active: props.user?.is_active ?? true,
    is_commercial: props.user?.is_commercial ?? false,
    commission_percent: initialPercent,
    permissions: initialPermissions(),
});

watch(payCommission, (enabled) => {
    if (!enabled) {
        form.commission_percent = 0;
    }
});

const grantAll = () => {
    if (props.fullAccess) {
        return;
    }
    const next = [];
    for (const m of props.permissionModules) {
        for (const a of props.permissionActions) {
            next.push({ module: m.value, action: a.value });
        }
    }
    form.permissions = next;
};

const clearAll = () => {
    if (props.fullAccess) {
        return;
    }
    form.permissions = [];
};

const submit = () => {
    if (!payCommission.value) {
        form.commission_percent = 0;
    }
    // Acesso total: não envia a matriz, e as permissões já gravadas ficam como estão.
    const payload = form.transform((data) => {
        if (!props.fullAccess) {
            return data;
        }
        const { permissions, ...rest } = data;
        return rest;
    });
    if (props.mode === 'create') {
        payload.post(route('admin.users.store'));
    } else {
        payload.put(route('admin.users.update', props.user.id));
    }
};
</script>

<template>
    <Head :title="mode === 'create' ? 'Novo Admin Talents' : 'Editar Admin Talents'" />

    <AdminLayout>
        <template #header>
            <FormPageHeader
                :back-href="route('admin.users.index')"
                back-label="Equipe"
                :title="mode === 'create' ? 'Novo Admin Talents' : 'Editar Admin Talents'"
            />
        </template>

        <form class="max-w-5xl space-y-6 surface-card p-6" @submit.prevent="submit">
            <div>
                <InputLabel for="name" value="Nome" />
                <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required />
                <InputError class="mt-1" :message="form.errors.name" />
            </div>
            <div>
                <InputLabel for="email" value="E-mail" />
                <TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full" required />
                <InputError class="mt-1" :message="form.errors.email" />
            </div>
            <div class="flex items-center gap-2">
                <input
                    id="is_active"
                    v-model="form.is_active"
                    type="checkbox"
                    class="rounded border-gray-300 text-talents-700"
                />
                <InputLabel for="is_active" value="Conta ativa" class="!mb-0" />
            </div>
            <InputError class="mt-1" :message="form.errors.is_active" />

            <div class="flex items-center gap-2">
                <input
                    id="is_commercial"
                    v-model="form.is_commercial"
                    type="checkbox"
                    class="rounded border-gray-300 text-talents-700"
                />
                <InputLabel for="is_commercial" value="Pode aparecer como vendedor comercial (propostas)" class="!mb-0" />
            </div>
            <InputError class="mt-1" :message="form.errors.is_commercial" />

            <OptionalCommissionFields
                v-model:pay-commission="payCommission"
                v-model:commission-percent="form.commission_percent"
                :editable-percent="true"
                :errors="form.errors"
                :disabled="form.processing"
            />

            <div v-if="fullAccess" class="rounded-xl border border-talents-200 bg-talents-50 px-4 py-3 text-sm text-talents-950">
                <p class="font-semibold">Acesso total</p>
                <p class="mt-1 text-talents-900/90">
                    Admin {{ $org }} vê e faz tudo no sistema, em todas as empresas, inclusive módulos novos. As ações
                    sensíveis do NR-1 continuam pedindo a verificação em duas etapas. O que o Administrador da empresa e o
                    Usuário veem é definido em Clientes → empresa → Usuários.
                </p>
            </div>

            <div v-else>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <InputLabel value="Permissões do painel Admin" />
                        <p class="mt-1 text-sm text-slate-600">
                            Marque o que este colaborador pode ver e fazer em cada tela. Sem o item marcado, a tela não aparece no menu.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="grantAll"
                        >
                            Marcar tudo
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="clearAll"
                        >
                            Limpar
                        </button>
                    </div>
                </div>
                <div class="mt-3">
                    <PermissionsMatrix
                        v-model="form.permissions"
                        :permission-modules="permissionModules"
                        :permission-actions="permissionActions"
                    />
                </div>
                <InputError class="mt-1" :message="form.errors.permissions" />
            </div>

            <div v-if="mode === 'edit' && mfa.can_reset" class="rounded-lg border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-900">Verificação em duas etapas</p>
                <p class="mt-1 text-xs text-gray-600">
                    {{ mfa.active ? 'Ativa neste usuário.' : 'Este usuário não tem verificação em duas etapas ativa.' }}
                    Qualquer Admin {{ $org }} pode resetar (nunca a própria conta); o reset é registrado e o usuário é avisado por e-mail.
                </p>
                <button v-if="mfa.active" type="button" class="mt-2 rounded-md border border-red-300 px-3 py-1.5 text-sm font-semibold text-red-800" @click="resetMfa">Resetar verificação em duas etapas</button>
            </div>

            <div class="flex gap-2">
                <PrimaryButton :disabled="form.processing">Salvar</PrimaryButton>
                <Link :href="route('admin.users.index')">
                    <SecondaryButton type="button">Cancelar</SecondaryButton>
                </Link>
            </div>
        </form>
    </AdminLayout>
</template>
