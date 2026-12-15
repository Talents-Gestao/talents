<script setup>
import PaginationBar from '@/Components/PaginationBar.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import UiBadge from '@/Components/Ui/UiBadge.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import UiCard from '@/Components/Ui/UiCard.vue';
import UiEmptyState from '@/Components/Ui/UiEmptyState.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import UiTable from '@/Components/Ui/UiTable.vue';
import { formatCnpj } from '@/utils/formatCnpj';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { confirmDialog } from '@/composables/useConfirmDialog';

const props = defineProps({
    companies: Object,
    filters: Object,
    pendingRegistrationIds: { type: Array, default: () => [] },
    registrationAdminEmails: { type: Object, default: () => ({}) },
    origins: { type: Array, default: () => [] },
    managedByLabel: { type: String, default: '' },
});

// Ficha: a própria ou, para cliente de outro inquilino, a ficha somente leitura.
const showUrl = (company) => company.origin?.url ?? route('admin.companies.show', company.id);
// Cor e selo só pela marcação «Cliente PASSEG» (empresa marcada ou cadastro lido da PASSEG = PASSEG).
const originClass = (company) => `ui-origin--${company.passeg_client ? 'passeg' : 'talents'}`;

const pendingRegistrationIdSet = new Set(props.pendingRegistrationIds.map((id) => Number(id)));

const hasPendingRegistration = (companyId) => pendingRegistrationIdSet.has(Number(companyId));

const resendingId = ref(null);

const resendInvitation = async (company) => {
    if (resendingId.value || !hasPendingRegistration(company.id)) {
        return;
    }
    const email = props.registrationAdminEmails[company.id] || company.contact_email || 'o e-mail de contato';
    if (!(await confirmDialog(`Reenviar o convite de cadastro para ${email}?`))) {
        return;
    }
    resendingId.value = company.id;
    router.post(route('admin.companies.resend-invitation', company.id), {}, {
        preserveScroll: true,
        onFinish: () => {
            resendingId.value = null;
        },
    });
};

const form = useForm({
    search: props.filters?.search ?? '',
    origem: props.filters?.origem ?? 'all',
});

const submit = () => {
    form.get(route('admin.companies.index'), { preserveState: true });
};
</script>

<template>
    <Head title="Empresas" />

    <AdminLayout>
        <template #header>
            <UiPageHeader kicker="Clientes" title="Empresas" :subtitle="`${companies.total ?? companies.data.length} empresas cadastradas`">
                <UiButton variant="light" :href="route('admin.companies.create')">Nova empresa</UiButton>
            </UiPageHeader>
        </template>

        <form class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center" @submit.prevent="submit">
            <TextInput v-model="form.search" class="w-full max-w-md" placeholder="Buscar por nome ou CNPJ" aria-label="Buscar por nome ou CNPJ" />
            <select
                v-if="origins.length"
                v-model="form.origem"
                class="w-full rounded-xl sm:w-48"
                aria-label="Origem do cadastro"
                @change="submit"
            >
                <option value="all">Origem: Todas</option>
                <option v-for="item in origins" :key="item.key" :value="item.key">Origem: {{ item.label }}</option>
            </select>
            <PrimaryButton type="submit" class="shrink-0 justify-center">Filtrar</PrimaryButton>
            <p v-if="origins.length" class="ui-origin-legend sm:ml-auto" aria-label="Legenda de cores por origem">
                <span v-for="item in origins" :key="item.key" :class="`ui-origin--${item.key}`"><span class="ui-origin-dot" aria-hidden="true" />{{ item.label }}</span>
            </p>
        </form>

        <UiCard flush>
            <UiEmptyState v-if="!companies.data.length" title="Nenhuma empresa encontrada." description="Ajuste a busca ou cadastre uma nova empresa." />

            <template v-else>
                <!-- Tela larga: tabela. Celular: um cartão por empresa. -->
                <div class="hidden md:block">
                    <UiTable>
                        <template #head>
                            <tr>
                                <th scope="col">Nome</th>
                                <th scope="col">CNPJ</th>
                                <th scope="col">Segmento</th>
                                <th scope="col">Ativa</th>
                                <th scope="col">Cadastro</th>
                                <th scope="col" class="text-right">Ações</th>
                            </tr>
                        </template>
                        <tr v-for="c in companies.data" :key="c.id">
                            <td class="max-w-[16rem]">
                                <p class="flex items-center gap-2" :class="originClass(c)">
                                    <span v-if="origins.length" class="ui-origin-dot shrink-0" aria-hidden="true" />
                                    <span class="truncate font-semibold" :title="c.name">{{ c.name }}</span>
                                    <span v-if="c.passeg_client" class="ui-origin-badge shrink-0">PASSEG</span>
                                </p>
                                <p v-if="c.origin" class="mt-0.5 text-xs text-slate-600">{{ managedByLabel }} · somente leitura</p>
                            </td>
                            <td class="whitespace-nowrap tabular-nums">{{ formatCnpj(c.cnpj) || '—' }}</td>
                            <td class="max-w-[14rem]">
                                <p class="truncate" :title="c.segment || undefined">{{ c.segment || '—' }}</p>
                            </td>
                            <td><UiBadge :tone="c.is_active ? 'success' : 'neutral'">{{ c.is_active ? 'Sim' : 'Não' }}</UiBadge></td>
                            <td>
                                <span v-if="c.origin" class="text-xs text-slate-600">—</span>
                                <UiBadge v-else :tone="hasPendingRegistration(c.id) ? 'warning' : 'success'">
                                    {{ hasPendingRegistration(c.id) ? 'Aguarda cadastro' : 'Concluído' }}
                                </UiBadge>
                            </td>
                            <td class="text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <UiButton variant="ghost" small :href="showUrl(c)">Ver</UiButton>
                                    <UiButton
                                        v-if="hasPendingRegistration(c.id)"
                                        variant="secondary"
                                        small
                                        :disabled="resendingId === c.id"
                                        @click="resendInvitation(c)"
                                    >
                                        {{ resendingId === c.id ? 'Enviando…' : 'Reenviar convite' }}
                                    </UiButton>
                                </div>
                            </td>
                        </tr>
                    </UiTable>
                </div>

                <ul class="divide-y divide-slate-200 md:hidden">
                    <li v-for="c in companies.data" :key="c.id" class="space-y-2 p-4">
                        <p class="flex flex-wrap items-center gap-2" :class="originClass(c)">
                            <span v-if="origins.length" class="ui-origin-dot shrink-0" aria-hidden="true" />
                            <span class="font-semibold">{{ c.name }}</span>
                            <span v-if="c.passeg_client" class="ui-origin-badge">PASSEG</span>
                        </p>
                        <p v-if="c.origin" class="text-xs text-slate-600">{{ managedByLabel }} · somente leitura</p>
                        <p class="text-xs text-slate-600">{{ formatCnpj(c.cnpj) || '—' }}<template v-if="c.segment"> · {{ c.segment }}</template></p>
                        <div class="flex flex-wrap items-center gap-2">
                            <UiBadge :tone="c.is_active ? 'success' : 'neutral'">{{ c.is_active ? 'Ativa' : 'Inativa' }}</UiBadge>
                            <UiBadge v-if="!c.origin" :tone="hasPendingRegistration(c.id) ? 'warning' : 'success'">
                                {{ hasPendingRegistration(c.id) ? 'Aguarda cadastro' : 'Concluído' }}
                            </UiBadge>
                        </div>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <UiButton variant="secondary" small :href="showUrl(c)">Ver</UiButton>
                            <UiButton
                                v-if="hasPendingRegistration(c.id)"
                                variant="secondary"
                                small
                                :disabled="resendingId === c.id"
                                @click="resendInvitation(c)"
                            >
                                {{ resendingId === c.id ? 'Enviando…' : 'Reenviar convite' }}
                            </UiButton>
                        </div>
                    </li>
                </ul>
            </template>
            <PaginationBar :paginator="companies" />
        </UiCard>
    </AdminLayout>
</template>
