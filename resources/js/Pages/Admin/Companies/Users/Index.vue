<script setup>
import TableEmptyRow from '@/Components/TableEmptyRow.vue';
import FlashBanner from '@/Components/FlashBanner.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';
import { orgName } from '@/utils/orgName';

const props = defineProps({
    company: Object,
    linkedTenantName: { type: String, default: null },
    /** Só na empresa vinculada a um sistema (PASSEG): { name, address, plan, owner_user_id }. */
    tenantAccess: { type: Object, default: null },
    users: Array,
});

const resendingId = ref(null);
const busy = ref(false);

const stateLabel = { linked: 'Vinculado', pending: 'Convite pendente', unsynced: 'Não sincronizado' };
const stateClass = { linked: 'text-emerald-700', pending: 'text-amber-700', unsynced: 'text-slate-500' };

const run = (routeName, params) => {
    busy.value = true;
    router.post(route(routeName, params), {}, {
        preserveScroll: true,
        onFinish: () => {
            busy.value = false;
        },
    });
};

const syncTenant = async () => {
    const plan = props.tenantAccess?.plan ?? [];
    const name = props.tenantAccess?.name;
    if (!plan.length) {
        await confirmDialog({
            title: 'Nada para sincronizar',
            message: `Todos os acessos ativos desta empresa já têm login no sistema ${name}.`,
            confirmLabel: 'Entendi',
        });

        return;
    }
    const lines = plan.map((p) => {
        if (p.action === 'conflict') {
            return `• ${p.name} (${p.email}): não será criado, ${p.message}`;
        }

        return `• ${p.name} (${p.email}): criar login${p.owner ? ' como Owner' : ' como membro da equipe, sem permissões'} e enviar convite`;
    });
    const ok = await confirmDialog(
        `Sincronizar com o sistema ${name}?\n\nO que vai acontecer:\n${lines.join('\n')}\n\nQuem já tem login não é alterado.`,
    );
    if (ok) {
        run('admin.companies.tenant-access.sync', props.company.id);
    }
};

const makeTenantOwner = async (user) => {
    const name = props.tenantAccess?.name;
    if (await confirmDialog(`Definir ${user.name} como Owner do sistema ${name}?\n\nO Owner atual passa a membro da equipe, sem permissões, e a troca fica registrada.`)) {
        run('admin.companies.tenant-access.owner', [props.company.id, user.id]);
    }
};

const resendTenantInvitation = async (user) => {
    if (await confirmDialog(`Reenviar o convite do sistema ${props.tenantAccess?.name} para ${user.email}?`)) {
        run('admin.companies.tenant-access.invitation', [props.company.id, user.id]);
    }
};

const roleLabel = (role) => {
    const map = {
        company_admin: 'Administrador da empresa',
        company_user: 'Usuário da empresa',
        super_admin: `Administrador ${orgName()}`,
    };
    const key = String(role || '').toLowerCase();

    return map[key] ?? role ?? '—';
};

const remove = async (userId) => {
    if (await confirmDialog('Remover este acesso? A pessoa deixa de entrar no sistema por esta empresa.')) {
        router.delete(route('admin.companies.users.destroy', [props.company.id, userId]));
    }
};

const resendInvitation = async (user) => {
    if (resendingId.value) {
        return;
    }
    const message = user.pending_registration
        ? `Reenviar o link de cadastro para ${user.email}?`
        : `Enviar link para redefinir a senha para ${user.email}?`;
    if (!(await confirmDialog(message))) {
        return;
    }
    resendingId.value = user.id;
    router.post(route('admin.companies.users.resend-invitation', [props.company.id, user.id]), {}, {
        preserveScroll: true,
        onFinish: () => {
            resendingId.value = null;
        },
    });
};
</script>

<template>
    <Head :title="'Acessos — ' + company.name" />

    <AdminLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <Link :href="route('admin.companies.show', company.id)" class="text-sm font-medium text-talents-700 hover:underline">
                        ← Empresa
                    </Link>
                    <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-900">Acessos</h2>
                    <p class="text-sm text-gray-600">{{ company.name }}</p>
                    <p class="mt-1 text-sm text-gray-500">Pessoas que entram no sistema. Para quem recebe feedback, use a aba Colaboradores.</p>
                    <p
                        v-if="tenantAccess"
                        class="mt-2 inline-flex rounded-md bg-amber-50 px-2.5 py-1 text-sm font-medium text-amber-800 ring-1 ring-amber-200"
                        data-testid="linked-tenant-notice"
                    >
                        Estes acessos também entram no sistema {{ tenantAccess.name }} ({{ tenantAccess.address }}). Cada um vira um login lá, com senha própria definida pelo convite.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="tenantAccess"
                        type="button"
                        class="rounded-md border border-talents-300 bg-white px-4 py-2 text-sm font-semibold text-talents-700 hover:bg-talents-50 disabled:opacity-50"
                        :disabled="busy"
                        data-testid="tenant-sync"
                        @click="syncTenant"
                    >
                        Sincronizar com o sistema {{ tenantAccess.name }}
                    </button>
                    <Link :href="route('admin.companies.users.create', company.id)">
                        <PrimaryButton>Novo acesso</PrimaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <FlashBanner class="mb-4" />

        <div class="surface-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-2 text-left font-semibold text-slate-700">Nome</th>
                            <th class="px-4 py-2 text-left font-semibold text-slate-700">E-mail</th>
                            <th class="px-4 py-2 text-left font-semibold text-slate-700">Papel</th>
                            <th class="px-4 py-2 text-left font-semibold text-slate-700">Estado</th>
                            <th class="px-4 py-2 text-left font-semibold text-slate-700">Convite</th>
                            <th v-if="tenantAccess" class="px-4 py-2 text-left font-semibold text-slate-700">{{ tenantAccess.name }}</th>
                            <th class="px-4 py-2 text-right font-semibold text-slate-700">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr v-for="u in users" :key="u.id">
                            <td class="px-4 py-2 font-medium text-slate-900">{{ u.name }}</td>
                            <td class="px-4 py-2 text-slate-700">{{ u.email }}</td>
                            <td class="px-4 py-2 text-slate-700">{{ roleLabel(u.role) }}</td>
                            <td class="px-4 py-2">
                                <span v-if="u.pending_registration" class="text-amber-700">Aguarda cadastro</span>
                                <span v-else :class="u.is_active ? 'text-emerald-700' : 'text-red-600'">
                                    {{ u.is_active ? 'Ativo' : 'Inativo' }}
                                </span>
                            </td>
                            <td
                                class="px-4 py-2 whitespace-nowrap"
                                :class="u.invitation === 'Senha definida' ? 'text-emerald-700' : u.invitation === 'Não enviado' ? 'text-amber-700' : 'text-slate-600'"
                                data-testid="invitation-state"
                            >
                                {{ u.invitation }}
                            </td>
                            <td v-if="tenantAccess" class="px-4 py-2" data-testid="tenant-state">
                                <span :class="stateClass[u.tenant_state]">{{ stateLabel[u.tenant_state] ?? '—' }}</span>
                                <span
                                    v-if="tenantAccess.owner_user_id === u.id"
                                    class="ml-2 rounded-full bg-talents-100 px-2 py-0.5 text-xs font-semibold text-talents-800"
                                >Owner</span>
                            </td>
                            <td class="px-4 py-2 text-right space-x-3">
                                <template v-if="tenantAccess && u.tenant_state !== 'unsynced'">
                                    <button
                                        v-if="tenantAccess.owner_user_id !== u.id && u.is_active"
                                        type="button"
                                        class="font-medium text-talents-700 hover:underline disabled:opacity-50"
                                        :disabled="busy"
                                        @click="makeTenantOwner(u)"
                                    >
                                        Definir como Owner da {{ tenantAccess.name }}
                                    </button>
                                    <button
                                        type="button"
                                        class="font-medium text-talents-700 hover:underline disabled:opacity-50"
                                        :disabled="busy"
                                        @click="resendTenantInvitation(u)"
                                    >
                                        Reenviar convite {{ tenantAccess.name }}
                                    </button>
                                </template>
                                <button
                                    type="button"
                                    class="font-medium hover:underline disabled:opacity-50"
                                    :class="u.pending_registration ? 'text-amber-700' : 'text-talents-700'"
                                    :disabled="resendingId === u.id"
                                    @click="resendInvitation(u)"
                                >
                                    {{
                                        resendingId === u.id
                                            ? 'Enviando…'
                                            : u.pending_registration
                                              ? 'Reenviar convite'
                                              : 'Redefinir senha'
                                    }}
                                </button>
                                <Link
                                    :href="route('admin.companies.users.edit', [company.id, u.id])"
                                    class="font-medium text-talents-700 hover:underline"
                                >
                                    Editar
                                </Link>
                                <button type="button" class="font-medium text-red-600 hover:underline" @click="remove(u.id)">
                                    Remover
                                </button>
                            </td>
                        </tr>
                        <TableEmptyRow v-if="!users.length" :colspan="tenantAccess ? 7 : 6" message="Nenhum acesso cadastrado." />
                    </tbody>
                </table>
            </div>
        </div>
    </AdminLayout>
</template>
