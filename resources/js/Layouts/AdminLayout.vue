<script setup>
import SidebarBrandMark from '@/Components/SidebarBrandMark.vue';
import SidebarLayout from '@/Components/SidebarLayout.vue';
import SidebarNavGroup from '@/Components/SidebarNavGroup.vue';
import SidebarNavItem from '@/Components/SidebarNavItem.vue';
import SidebarUserCard from '@/Components/SidebarUserCard.vue';
import { isNr1Path } from '@/Components/Nr1Shell/nr1SubNav';
import { useAdminPermissions } from '@/composables/useAdminPermissions';
import { useTenant } from '@/composables/useTenant';
import { usePage } from '@inertiajs/vue3';
import WelcomeModal from '@/Components/Perception/WelcomeModal.vue';
import { computed } from 'vue';
import {
    ArrowRightOnRectangleIcon,
    BanknotesIcon,
    BuildingOffice2Icon,
    CalendarDaysIcon,
    ChatBubbleLeftRightIcon,
    Cog6ToothIcon,
    DocumentChartBarIcon,
    HomeIcon,
    MegaphoneIcon,
    MicrophoneIcon,
    PresentationChartLineIcon,
    ShieldCheckIcon,
    UserPlusIcon,
    ViewColumnsIcon,
} from '@heroicons/vue/24/outline';

const { canAdmin, canAdminAny } = useAdminPermissions();
const page = usePage();
const recordTenant = computed(() => page.props.tenant?.record ?? null);
const { orgName, basePath, path: tenantPath, isDefaultTenant, tenant, restrictedModules, hasModule, inMenu } = useTenant();
/** Item «NR-1» (perfil Talents, Nr1Shell::adminMenuUrl): ativo em qualquer /nr1/*. */
const nr1AdminUrl = computed(() => page.props.nr1Shell?.adminUrl ?? null);
const nr1Active = computed(() => isNr1Path(page.url, basePath.value));

const activeHiringProcessesCount = computed(
    () => Number(page.props.nav?.active_hiring_processes_count ?? 0) || 0,
);

const canCommercialSettings = computed(
    () =>
        canAdmin('comercial_valores_contratos') ||
        page.props.auth?.user?.can_commercial_settings,
);

const showComercial = computed(
    () =>
        canAdminAny([
            'comercial_propostas',
            'comercial_valores_contratos',
        ]) || canCommercialSettings.value,
);

/** Menu Assinaturas oculto temporariamente (rotas /admin/plans continuam ativas). */
const showAssinaturasMenu = false;

const comercialFallbackHref = computed(() => {
    if (canAdmin('comercial_propostas')) {
        return route('admin.comercial.propostas.index');
    }
    if (canCommercialSettings.value) {
        return route('admin.comercial.settings.edit', { tab: 'produtos' });
    }
    if (showAssinaturasMenu && canAdmin('plans')) {
        return route('admin.plans.index');
    }
    return route('admin.dashboard');
});

const comercialActive = computed(
    () =>
        (route().current('admin.comercial.*') &&
            !route().current('admin.comercial.processos.*')) ||
        route().current('admin.plans.*'),
);

const showClientes = computed(
    () =>
        canAdminAny([
            'landing_interest',
            'companies',
            'companies_diagnostico',
            'companies_contratos_fechados',
        ]),
);

const comingSoonModule = computed(() => {
    const raw = String(page.url ?? '');
    const path = raw.split('?')[0] ?? '';
    const match = path.match(/\/admin\/em-breve\/([^/]+)/);
    return match?.[1] ?? null;
});

/** Href estável (não depende do Ziggy ter a rota no bundle/HTML em cache). */
const comingSoonHref = (module) => tenantPath(`/admin/em-breve/${encodeURIComponent(module)}`);

const isComingSoon = (...modules) => modules.includes(comingSoonModule.value);

const clientesFallbackHref = computed(() => {
    if (canAdmin('landing_interest')) {
        return route('admin.landing-interest.index');
    }
    if (canAdmin('companies')) {
        return route('admin.companies.index');
    }
    if (canAdmin('companies_diagnostico')) {
        return route('admin.diagnostico-empresarial.index');
    }
    if (canAdmin('companies_contratos_fechados')) {
        return route('admin.contratos-fechados.index');
    }
    return route('admin.dashboard');
});

const clientesActive = computed(
    () =>
        route().current('admin.companies.*') ||
        route().current('admin.ponto.*') ||
        route().current('admin.landing-interest.*') ||
        route().current('admin.diagnostico-empresarial.*') ||
        route().current('admin.contratos-fechados.*') ||
        route().current('admin.client-evaluations.*'),
);

const showContratacao = computed(() =>
    canAdminAny([
        'solides_banco_talentos',
        'solides_acompanhamento',
        'contratacao_vagas',
        'contratacao_candidatos',
        'contratacao_pos',
        'entrevistas_ia',
        'entrevistas_roteiros',
    ]),
);

const contratacaoFallbackHref = computed(() => {
    if (canAdmin('solides_banco_talentos')) {
        return route('admin.solides.curriculos.index');
    }
    if (canAdmin('solides_acompanhamento')) {
        return route('admin.acompanhamento.index');
    }
    if (canAdmin('contratacao_vagas')) {
        return route('admin.contratacao.vagas.index');
    }
    if (canAdmin('contratacao_candidatos')) {
        return route('admin.contratacao.candidatos.index');
    }
    if (canAdmin('contratacao_pos')) {
        return route('admin.contratacao.pos.index');
    }
    if (canAdmin('entrevistas_ia')) {
        return route('admin.entrevistas.index');
    }
    if (canAdmin('entrevistas_roteiros')) {
        return route('admin.entrevistas.roteiros.index');
    }
    return route('admin.dashboard');
});

const contratacaoActive = computed(
    () =>
        route().current('admin.solides.*') ||
        route().current('admin.acompanhamento.*') ||
        route().current('admin.contratacao.vagas.*') ||
        route().current('admin.contratacao.candidatos.*') ||
        route().current('admin.contratacao.pos.*') ||
        route().current('admin.entrevistas.*'),
);

/** Temporariamente oculto no menu lateral (rotas /admin/reunioes* mantidas). */
const showReunioes = computed(() => false);

const showVozDoTime = computed(
    () => canAdminAny(['survey_templates', 'desligamento', 'denuncias', 'sugestoes', 'companies']),
);

const vozDoTimeFallbackHref = computed(() => {
    if (canAdmin('survey_templates') || canAdmin('desligamento')) {
        return route('admin.survey-templates.index');
    }
    if (canAdmin('denuncias')) {
        return route('admin.complaints.index');
    }
    if (canAdmin('sugestoes')) {
        return route('admin.suggestions.index');
    }
    if (canAdmin('companies')) {
        return tenantPath('/admin/mapa-proposito');
    }
    return route('admin.dashboard');
});

const mapaPropositoActive = computed(() => {
    const url = String(page.url ?? '').split('?')[0] ?? '';
    return url === '/admin/mapa-proposito' || url.includes('/mapa-proposito');
});

const vozDoTimeActive = computed(
    () =>
        route().current('admin.survey-templates.*') ||
        route().current('admin.nr1-videos.*') ||
        route().current('admin.desligamento.*') ||
        route().current('admin.complaints.*') ||
        route().current('admin.suggestions.*') ||
        mapaPropositoActive.value,
);

const financeiroModules = [
    'financeiro_resumo',
    'financeiro_vendas',
    'financeiro_comissoes',
    'financeiro_contas_bancarias',
    'financeiro_contas_a_pagar',
    'financeiro_contas_a_receber',
    'financeiro_formas_pagamento',
];

const showFinanceiro = computed(() => canAdminAny(financeiroModules));

const financeiroFallbackHref = computed(() => {
    if (canAdmin('financeiro_resumo')) {
        return route('admin.financeiro.dashboard');
    }
    if (canAdmin('financeiro_vendas')) {
        return route('admin.financeiro.vendas.index');
    }
    if (canAdmin('financeiro_comissoes')) {
        return route('admin.financeiro.comissoes.index');
    }
    if (canAdmin('financeiro_contas_bancarias')) {
        return route('admin.financeiro.contas-bancarias.index');
    }
    if (canAdmin('financeiro_contas_a_pagar')) {
        return route('admin.financeiro.contas-a-pagar.index');
    }
    if (canAdmin('financeiro_contas_a_receber')) {
        return route('admin.financeiro.contas-a-receber.index');
    }
    if (canAdmin('financeiro_formas_pagamento')) {
        return route('admin.financeiro.formas-pagamento.index');
    }
    return route('admin.dashboard');
});

const financeiroActive = computed(() => route().current('admin.financeiro.*'));
const showConfiguracao = computed(
    () => canAdminAny(['settings', 'equipe', 'empresa_talents', 'comercial_processos']),
);

const configuracaoFallbackHref = computed(() => {
    if (canAdmin('settings')) {
        return route('admin.settings.edit');
    }
    if (canAdmin('equipe')) {
        return route('admin.users.index');
    }
    if (canAdmin('empresa_talents')) {
        return route('admin.empresa-talents.edit');
    }
    if (canAdmin('comercial_processos')) {
        return route('admin.comercial.processos.index');
    }
    return route('admin.dashboard');
});

const configuracaoActive = computed(
    () =>
        route().current('admin.settings.edit') ||
        route().current('admin.ai-settings.edit') ||
        route().current('admin.frases-do-dia.*') ||
        route().current('admin.users.*') ||
        route().current('admin.empresa-talents.*') ||
        route().current('admin.comercial.processos.*'),
);

const comercialSettingsProdutosHref = computed(() =>
    route('admin.comercial.settings.edit', { tab: 'produtos' }),
);

const isComercialSettingsTab = (tab) => {
    if (!route().current('admin.comercial.settings.*')) {
        return false;
    }
    const raw = String(page.url ?? '');
    const query = raw.includes('?') ? raw.slice(raw.indexOf('?') + 1) : '';
    const current = new URLSearchParams(query).get('tab') || 'produtos';

    return current === tab;
};
</script>

<template>
    <SidebarLayout
        top-bar-title="Administração"
        :top-bar-show-actions="true"
    >
        <template #logo="{ collapsed }">
            <SidebarBrandMark
                v-if="isDefaultTenant"
                :href="route('landing.home')"
                full-reload
                :collapsed="collapsed"
                isolated-icon
                icon-src="/images/logo-icon.png"
            />
            <!-- Inquilino (ex.: PASSEG): marca dele, sem a logo da Talents; o início é o próprio admin. -->
            <SidebarBrandMark
                v-else
                :href="page.props.auth?.user?.admin_home_url || route('admin.dashboard')"
                :collapsed="collapsed"
                isolated-icon
                :wide-logo="Boolean(tenant.logo_url)"
                :icon-src="tenant.logo_url || ''"
                :collapsed-src="tenant.icon_url || ''"
                :brand-title="orgName"
                brand-subtitle=""
                :accent-color="tenant.primary_color || ''"
            />
        </template>

        <template #navigation="{ collapsed, compact }">
            <!-- Inquilino com módulos restritos (PASSEG): só os módulos de tenants.*.menu, lá só o NR-1 (App\Tenancy\TenantModules). -->
            <template v-if="restrictedModules">
                <SidebarNavItem
                    v-if="inMenu('nr1') && hasModule('nr1') && nr1AdminUrl"
                    :href="nr1AdminUrl"
                    :active="nr1Active || (!inMenu('companies') && route().current('admin.companies.*'))"
                    :icon="ShieldCheckIcon"
                    label="NR-1"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="inMenu('companies') && hasModule('companies') && canAdmin('companies')"
                    :href="route('admin.companies.index')"
                    :active="route().current('admin.companies.*') || route().current('admin.colaboradores.*')"
                    :icon="BuildingOffice2Icon"
                    label="Clientes"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavGroup
                    v-if="inMenu('settings') && hasModule('settings') && canAdminAny(['settings', 'equipe', 'empresa_talents'])"
                    label="Configuração"
                    :icon="Cog6ToothIcon"
                    :collapsed="collapsed"
                    :compact="compact"
                    :active="configuracaoActive"
                    :fallback-href="configuracaoFallbackHref"
                >
                    <SidebarNavItem
                        v-if="canAdmin('settings')"
                        :href="route('admin.settings.edit')"
                        :active="route().current('admin.settings.edit') || route().current('admin.ai-settings.edit')"
                        label="Geral"
                        variant="nested"
                        :collapsed="collapsed"
                        :compact="compact"
                    />
                    <SidebarNavItem
                        v-if="canAdmin('equipe')"
                        :href="route('admin.users.index')"
                        :active="route().current('admin.users.*')"
                        label="Equipe"
                        variant="nested"
                        :collapsed="collapsed"
                        :compact="compact"
                    />
                    <SidebarNavItem
                        v-if="canAdmin('empresa_talents')"
                        :href="route('admin.empresa-talents.edit')"
                        :active="route().current('admin.empresa-talents.*')"
                        :label="`Empresa ${orgName}`"
                        variant="nested"
                        :collapsed="collapsed"
                        :compact="compact"
                    />
                </SidebarNavGroup>
            </template>

            <template v-else>
            <SidebarNavItem
                v-if="canAdmin('dashboard')"
                :href="route('admin.dashboard')"
                :active="route().current('admin.dashboard')"
                :icon="HomeIcon"
                label="Home"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavGroup
                v-if="showComercial"
                label="Comercial"
                :icon="PresentationChartLineIcon"
                :collapsed="collapsed"
                :compact="compact"
                :active="comercialActive"
                :fallback-href="comercialFallbackHref"
            >
                <SidebarNavItem
                    v-if="canCommercialSettings"
                    :href="comercialSettingsProdutosHref"
                    :active="isComercialSettingsTab('produtos')"
                    label="Tabela de valores"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="showAssinaturasMenu && canAdmin('plans')"
                    :href="route('admin.plans.index')"
                    :active="route().current('admin.plans.*')"
                    label="Assinaturas"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('comercial_propostas')"
                    :href="route('admin.comercial.propostas.index')"
                    :active="route().current('admin.comercial.propostas.*')"
                    label="Gestão"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>

            <SidebarNavGroup
                v-if="showClientes"
                label="Clientes"
                :icon="BuildingOffice2Icon"
                :collapsed="collapsed"
                :compact="compact"
                :active="clientesActive"
                :fallback-href="clientesFallbackHref"
            >
                <SidebarNavItem
                    v-if="canAdmin('landing_interest')"
                    :href="route('admin.landing-interest.index')"
                    :active="route().current('admin.landing-interest.*')"
                    label="Leads"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('companies')"
                    :href="route('admin.companies.index')"
                    :active="route().current('admin.companies.*') || route().current('admin.ponto.*')"
                    label="Clientes"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('companies')"
                    :href="route('admin.client-evaluations.index')"
                    :active="route().current('admin.client-evaluations.*')"
                    label="Avaliações"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('companies_diagnostico')"
                    :href="route('admin.diagnostico-empresarial.index')"
                    :active="route().current('admin.diagnostico-empresarial.*')"
                    label="Diagnóstico empresarial"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('companies_contratos_fechados')"
                    :href="route('admin.contratos-fechados.index')"
                    :active="route().current('admin.contratos-fechados.*')"
                    label="Contratos fechados"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>

            <SidebarNavItem
                v-if="nr1AdminUrl"
                :href="nr1AdminUrl"
                :active="nr1Active"
                :icon="ShieldCheckIcon"
                label="NR-1"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavGroup
                v-if="showContratacao"
                label="Contratação"
                :icon="UserPlusIcon"
                :collapsed="collapsed"
                :compact="compact"
                :active="contratacaoActive"
                :fallback-href="contratacaoFallbackHref"
            >
                <SidebarNavItem
                    v-if="canAdmin('solides_banco_talentos')"
                    :href="route('admin.solides.curriculos.index')"
                    :active="route().current('admin.solides.*')"
                    label="Banco de talentos"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('solides_acompanhamento')"
                    :href="route('admin.acompanhamento.index')"
                    :active="route().current('admin.acompanhamento.*')"
                    label="Acompanhamento"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                    :badge="activeHiringProcessesCount > 0 ? activeHiringProcessesCount : null"
                />
                <SidebarNavItem
                    v-if="canAdmin('contratacao_vagas')"
                    :href="route('admin.contratacao.vagas.index')"
                    :active="route().current('admin.contratacao.vagas.*')"
                    label="Vagas"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('contratacao_candidatos')"
                    :href="route('admin.contratacao.candidatos.index')"
                    :active="route().current('admin.contratacao.candidatos.*')"
                    label="Candidatos"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('contratacao_pos')"
                    :href="route('admin.contratacao.pos.index')"
                    :active="route().current('admin.contratacao.pos.*')"
                    label="Pós-contratação"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('entrevistas_ia')"
                    :href="route('admin.entrevistas.index')"
                    :active="
                        route().current('admin.entrevistas.*') &&
                        !route().current('admin.entrevistas.roteiros.*')
                    "
                    label="Entrevistas IA"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('entrevistas_roteiros')"
                    :href="route('admin.entrevistas.roteiros.index')"
                    :active="route().current('admin.entrevistas.roteiros.*')"
                    label="Roteiros"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>

            <SidebarNavItem
                v-if="showReunioes"
                :href="route('admin.reunioes.index')"
                :active="route().current('admin.reunioes.*')"
                :icon="MicrophoneIcon"
                label="Reuniões"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavItem
                v-if="canAdmin('feedbacks')"
                :href="route('admin.feedbacks.index')"
                :active="route().current('admin.feedbacks.*')"
                :icon="ChatBubbleLeftRightIcon"
                label="Feedbacks"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavGroup
                v-if="showVozDoTime"
                label="Voz do Time"
                :icon="MegaphoneIcon"
                :collapsed="collapsed"
                :compact="compact"
                :active="vozDoTimeActive"
                :fallback-href="vozDoTimeFallbackHref"
            >
                <SidebarNavItem
                    v-if="canAdmin('survey_templates') || canAdmin('desligamento')"
                    :href="route('admin.survey-templates.index')"
                    :active="
                        route().current('admin.survey-templates.*') ||
                        route().current('admin.desligamento.*')
                    "
                    label="Pesquisas"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('survey_templates')"
                    :href="route('admin.nr1-videos.index')"
                    :active="route().current('admin.nr1-videos.*')"
                    label="Vídeos NR-1"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('companies')"
                    :href="tenantPath('/admin/mapa-proposito')"
                    :active="mapaPropositoActive"
                    label="Mapa de Propósito"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('denuncias')"
                    :href="route('admin.complaints.index')"
                    :active="route().current('admin.complaints.*')"
                    label="Canal de denúncias"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('sugestoes')"
                    :href="route('admin.suggestions.index')"
                    :active="route().current('admin.suggestions.*')"
                    label="Sugestões e dúvidas"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>

            <SidebarNavItem
                v-if="canAdmin('strategic_calendar')"
                :href="route('admin.strategic-calendar.index')"
                :active="route().current('admin.strategic-calendar.*')"
                :icon="CalendarDaysIcon"
                label="Calendário"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavItem
                v-if="canAdmin('tarefas')"
                :href="route('admin.tarefas.quadros.index')"
                :active="route().current('admin.tarefas.*')"
                :icon="ViewColumnsIcon"
                label="Tarefas"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavGroup
                v-if="showFinanceiro"
                label="Financeiro"
                :icon="BanknotesIcon"
                :collapsed="collapsed"
                :compact="compact"
                :active="financeiroActive"
                :fallback-href="financeiroFallbackHref"
            >
                <SidebarNavItem
                    v-if="canAdmin('financeiro_resumo')"
                    :href="route('admin.financeiro.dashboard')"
                    :active="route().current('admin.financeiro.dashboard')"
                    label="Resumo"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_vendas')"
                    :href="route('admin.financeiro.vendas.index')"
                    :active="route().current('admin.financeiro.vendas.*')"
                    label="Vendas"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_comissoes')"
                    :href="route('admin.financeiro.comissoes.index')"
                    :active="route().current('admin.financeiro.comissoes.*')"
                    label="Comissões"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_contas_bancarias')"
                    :href="route('admin.financeiro.contas-bancarias.index')"
                    :active="route().current('admin.financeiro.contas-bancarias.*')"
                    label="Contas bancárias"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_contas_a_pagar')"
                    :href="route('admin.financeiro.contas-a-pagar.index')"
                    :active="route().current('admin.financeiro.contas-a-pagar.*')"
                    label="Contas a pagar"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_contas_a_receber')"
                    :href="route('admin.financeiro.contas-a-receber.index')"
                    :active="route().current('admin.financeiro.contas-a-receber.*')"
                    label="Contas a receber"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('financeiro_formas_pagamento')"
                    :href="route('admin.financeiro.formas-pagamento.index')"
                    :active="route().current('admin.financeiro.formas-pagamento.*')"
                    label="Formas de pagamento"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>

            <SidebarNavItem
                v-if="canAdmin('financeiro_dre')"
                :href="route('admin.dre.index')"
                :active="route().current('admin.dre.*')"
                :icon="DocumentChartBarIcon"
                label="DRE"
                :collapsed="collapsed"
                :compact="compact"
            />

            <SidebarNavGroup
                v-if="showConfiguracao"
                label="Configuração"
                :icon="Cog6ToothIcon"
                :collapsed="collapsed"
                :compact="compact"
                :active="configuracaoActive"
                :fallback-href="configuracaoFallbackHref"
            >
                <SidebarNavItem
                    v-if="canAdmin('settings')"
                    :href="route('admin.settings.edit')"
                    :active="
                        route().current('admin.settings.edit') ||
                        route().current('admin.ai-settings.edit')
                    "
                    label="Geral"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('settings')"
                    :href="route('admin.frases-do-dia.index')"
                    :active="route().current('admin.frases-do-dia.*')"
                    label="Frases do dia"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('equipe')"
                    :href="route('admin.users.index')"
                    :active="route().current('admin.users.*')"
                    label="Equipe"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('empresa_talents')"
                    :href="route('admin.empresa-talents.edit')"
                    :active="route().current('admin.empresa-talents.*')"
                    :label="`Empresa ${orgName}`"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    v-if="canAdmin('comercial_processos')"
                    :href="route('admin.comercial.processos.index')"
                    :active="route().current('admin.comercial.processos.*')"
                    label="Processos"
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarNavItem
                    href="https://certificado.pasqualino.com.br/certificado-com-nome.html"
                    label="Certificados"
                    external
                    variant="nested"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </SidebarNavGroup>
            </template>
        </template>

        <template #user="{ collapsed, compact }">
            <div class="flex flex-col gap-0.5">
                <SidebarNavItem
                    :href="route('logout')"
                    method="post"
                    as="button"
                    :icon="ArrowRightOnRectangleIcon"
                    label="Sair"
                    :collapsed="collapsed"
                    :compact="compact"
                />
                <SidebarUserCard
                    :href="route('profile.edit')"
                    :active="route().current('profile.*')"
                    :label="$page.props.auth.user.name"
                    :sublabel="$page.props.auth.user.role_label"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </div>
        </template>

        <template v-if="$slots.topbar" #topbar>
            <slot name="topbar" />
        </template>

        <template v-if="$slots.header" #header>
            <slot name="header" />
        </template>

        <template v-if="$slots.aside" #aside>
            <slot name="aside" />
        </template>

        <!-- Talents operando cliente da PASSEG: a tela mostra e grava os dados da PASSEG (App\Tenancy\RecordTenantContext). -->
        <p
            v-if="recordTenant"
            class="ui-origin--passeg mb-3 flex flex-wrap items-center gap-2 text-xs text-slate-700"
            role="status"
            data-record-tenant
        >
            <span class="ui-origin-badge">{{ recordTenant.label }}</span>
            Cliente da {{ recordTenant.label }}: dados gravados no sistema da {{ recordTenant.label }}.
        </p>

        <slot />

        <!-- Boas-vindas do empresário (PRD 7.14) -->
        <WelcomeModal />
    </SidebarLayout>
</template>
