<script setup>
import UiBadge from '@/Components/Ui/UiBadge.vue';
import UiCard from '@/Components/Ui/UiCard.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatCnpj } from '@/utils/formatCnpj';
import { LockClosedIcon } from '@heroicons/vue/24/outline';
import { Head, Link } from '@inertiajs/vue3';

/**
 * Ficha somente leitura de um cliente de outro inquilino (a Talents vendo um cliente da PASSEG): identificação do
 * cadastro e todas as campanhas NR-1 (estado e período). Editar, excluir, acessos, convites e módulos só no painel do inquilino dono.
 */
defineProps({
    company: { type: Object, required: true },
    campaigns: { type: Array, default: () => [] },
    origin: { type: Object, required: true },
    managedByLabel: { type: String, required: true },
    nr1Url: { type: String, default: null },
});

const formatDate = (value) => (value ? new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString('pt-BR') : null);
/** Tom do estado da campanha (ok/warn/gray do NR-1) no selo do design system. */
const statusTone = (tone) => ({ ok: 'success', warn: 'warning' })[tone] ?? 'neutral';
const campaignsLabel = (count) => (count === 1 ? '1 campanha' : `${count} campanhas`);
</script>

<template>
    <Head :title="company.name" />

    <AdminLayout>
        <template #header>
            <UiPageHeader kicker="Clientes · somente leitura" :title="company.name" :subtitle="company.legal_name || undefined">
                <Link :href="route('admin.companies.index')" class="ui-btn ui-btn--secondary">Voltar à lista</Link>
                <Link v-if="nr1Url" :href="nr1Url" class="ui-btn ui-btn--primary">Painel NR-1</Link>
            </UiPageHeader>
        </template>

        <div :class="`ui-origin--${origin.key}`" class="mx-auto max-w-4xl space-y-5">
            <p class="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700" role="note">
                <span class="ui-origin-badge">{{ origin.label }}</span>
                <LockClosedIcon class="h-4 w-4 text-slate-500" aria-hidden="true" />
                {{ managedByLabel }}.
            </p>

            <UiCard>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">CNPJ</dt>
                        <dd class="mt-1 tabular-nums text-slate-900">{{ formatCnpj(company.cnpj) || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Segmento</dt>
                        <dd class="mt-1 text-slate-900">{{ company.segment || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Cidade</dt>
                        <dd class="mt-1 text-slate-900">{{ [company.city, company.state].filter(Boolean).join(' / ') || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">Situação</dt>
                        <dd class="mt-1 flex flex-wrap gap-2">
                            <UiBadge :tone="company.is_active ? 'success' : 'neutral'">{{ company.is_active ? 'Ativa' : 'Inativa' }}</UiBadge>
                            <UiBadge :tone="company.nr1_enabled ? 'info' : 'neutral'">{{ company.nr1_enabled ? 'NR-1 habilitado' : 'NR-1 não habilitado' }}</UiBadge>
                        </dd>
                    </div>
                </dl>
            </UiCard>

            <UiCard>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-base font-semibold text-slate-900">Campanhas NR-1</h2>
                    <span class="text-sm text-slate-600" data-testid="foreign-campaigns-count">{{ campaignsLabel(campaigns.length) }}</span>
                </div>
                <p v-if="!campaigns.length" class="mt-2 text-sm text-slate-600">Nenhuma campanha criada pela {{ origin.label }} até agora.</p>
                <ul v-else class="mt-3 divide-y divide-slate-200">
                    <li v-for="campaign in campaigns" :key="campaign.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ campaign.title }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                <UiBadge v-if="campaign.status" :tone="statusTone(campaign.status.tone)">{{ campaign.status.label }}</UiBadge>
                                <UiBadge v-if="campaign.collecting" tone="info">Em coleta</UiBadge>
                                <span v-if="campaign.period">{{ campaign.period }}</span>
                            </p>
                        </div>
                        <Link :href="campaign.url" class="ui-btn ui-btn--secondary ui-btn--sm">Abrir painel (leitura)</Link>
                    </li>
                </ul>
            </UiCard>
        </div>
    </AdminLayout>
</template>
