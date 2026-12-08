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
import { computed, ref, watch } from 'vue';

const props = defineProps({
    mode: String,
    user: { type: Object, default: null },
    permissionModules: { type: Array, default: () => [] },
    permissionActions: { type: Array, default: () => [] },
    defaultPermissions: { type: Array, default: () => [] },
    mfa: { type: Object, default: () => ({ active: false, can_reset: false }) },
    // «Usuário (acesso por permissões)» e «Admin Talents (acesso total)», nessa ordem.
    profiles: { type: Array, default: () => [] },
});

const PROFILE_ADMIN = 'admin_talents';
const PROFILE_USER = 'usuario';

const resetMfa = () => {
    if (window.confirm('Resetar a verificação em duas etapas deste usuário? Ele será avisado por e-mail e fará nova inscrição.')) {
        router.post(route('admin.users.mfa.reset', props.user.id), {}, { preserveScroll: true });
    }
};

// Novo usuário: a sugestão vem pré-marcada (o Owner desmarca o que não quiser); edição: os grants gravados.
const initialPermissions = () => {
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
    // Padrão: Usuário (menor privilégio).
    profile: props.user?.profile ?? PROFILE_USER,
    is_active: props.user?.is_active ?? true,
    is_commercial: props.user?.is_commercial ?? false,
    commission_percent: initialPercent,
    permissions: initialPermissions(),
});

const fullAccess = computed(() => form.profile === PROFILE_ADMIN);
const profileHint = computed(() => props.profiles.find((p) => p.value === form.profile)?.hint ?? '');

watch(payCommission, (enabled) => {
    if (!enabled) {
        form.commission_percent = 0;
    }
});

const grantAll = () => {
    const next = [];
    for (const m of props.permissionModules) {
        for (const a of props.permissionActions) {
            if (a.only_modules && !a.only_modules.includes(m.value)) {
                continue;
            }
            next.push({ module: m.value, action: a.value });
        }
    }
    form.permissions = next;
};

const clearAll = () => {
    form.permissions = [];
};

const submit = () => {
    if (!payCommission.value) {
        form.commission_percent = 0;
    }
    // Admin Talents: acesso total, a matriz não é enviada (o servidor não grava linhas para o Owner).
    const payload = form.transform((data) => {
        if (data.profile !== PROFILE_ADMIN) {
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
    <Head :title="mode === 'create' ? 'Novo membro da Equipe' : 'Editar membro da Equipe'" />

    <AdminLayout>
        <template #header>
            <FormPageHeader
                :back-href="route('admin.users.index')"
                back-label="Equipe"
                :title="mode === 'create' ? 'Novo membro da Equipe' : 'Editar membro da Equipe'"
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

            <fieldset>
                <legend class="text-sm font-medium text-gray-700">Perfil</legend>
                <div class="mt-2 flex flex-wrap gap-4">
                    <label v-for="option in profiles" :key="option.value" class="flex items-center gap-2 text-sm text-slate-800">
                        <input
                            v-model="form.profile"
                            type="radio"
                            name="profile"
                            :value="option.value"
                            class="border-gray-300 text-talents-700"
                        />
                        {{ option.label }}
                    </label>
                </div>
                <p v-if="profileHint" class="mt-1 text-xs text-slate-600">{{ profileHint }}</p>
                <InputError class="mt-1" :message="form.errors.profile" />
            </fieldset>

            <div v-if="fullAccess" class="rounded-xl border border-talents-200 bg-talents-50 px-4 py-3 text-sm text-talents-950">
                <p class="font-semibold">Acesso total</p>
                <p class="mt-1 text-talents-900/90">
                    Admin {{ $org }} vê e faz tudo no sistema, em todas as empresas, inclusive módulos novos, e é o único que
                    acessa a Equipe e concede ou revoga permissões. As ações sensíveis do NR-1 continuam pedindo a
                    verificação em duas etapas. O que o Administrador da empresa e o Usuário da empresa veem é definido em
                    Clientes → empresa → Usuários.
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
                    Só o Admin {{ $org }} reseta (nunca a própria conta); o reset é registrado e o usuário é avisado por e-mail.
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
