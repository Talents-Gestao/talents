<script setup>
import SidebarBrandMark from '@/Components/SidebarBrandMark.vue';
import SidebarLayout from '@/Components/SidebarLayout.vue';
import SidebarNavItem from '@/Components/SidebarNavItem.vue';
import SidebarNavSection from '@/Components/SidebarNavSection.vue';
import SidebarUserCard from '@/Components/SidebarUserCard.vue';
import DailyQuoteCard from '@/Components/Dashboard/DailyQuoteCard.vue';
import { isNr1Path } from '@/Components/Nr1Shell/nr1SubNav';
import { usePermissions } from '@/composables/usePermissions';
import { useTenant } from '@/composables/useTenant';
import {
    ArrowRightOnRectangleIcon,
    BriefcaseIcon,
    BuildingOfficeIcon,
    CalendarDaysIcon,
    ViewColumnsIcon,
    ClipboardDocumentListIcon,
    FingerPrintIcon,
    HomeIcon,
    MapIcon,
    MegaphoneIcon,
    ChatBubbleLeftRightIcon,
    LightBulbIcon,
    FlagIcon,
    ShieldExclamationIcon,
    StarIcon,
    SunIcon,
    UsersIcon,
} from '@heroicons/vue/24/outline';
import { usePage } from '@inertiajs/vue3';
import WelcomeModal from '@/Components/Perception/WelcomeModal.vue';
import { computed, onBeforeUnmount, watch } from 'vue';
import { brandThemeStyle } from '@/utils/brandTheme';

const page = usePage();
/** «Pesquisas NR1» é a entrada do painel NR-1 (dentro deste layout); ativo em qualquer /nr1/*. */
const nr1ShellUrl = computed(() => page.props.nr1Shell?.url ?? null);
const { can } = usePermissions();

const showVozDoTime = computed(
    () => can('pesquisas', 'view') || can('denuncias', 'view') || can('sugestoes', 'view') || can('desligamento', 'view'),
);

const dailyQuote = computed(() => page.props.dailyQuote ?? null);

const isCompanyAdmin = computed(() => page.props.auth?.user?.role === 'company_admin');

const activeHiringProcessesCount = computed(() => {
    if (!isCompanyAdmin.value) {
        return 0;
    }
    return Number(page.props.nav?.active_hiring_processes_count ?? 0) || 0;
});

const showDailyQuote = computed(
    () => !!dailyQuote.value && route().current('client.dashboard'),
);

const portalBrand = computed(() => {
    const portal = page.props.portal;

    return portal?.name ? portal : null;
});

const portalShellStyle = computed(() => {
    const color = portalBrand.value?.primary_color;
    const vars = brandThemeStyle(color, portalBrand.value?.secondary_color);

    return vars ? { ...(color ? { '--portal-primary': color } : {}), ...vars } : undefined;
});

/**
 * Tema da marca também no <html>: cobre modais teleportados para o <body> e a navegação Inertia logo após o login
 * (o <style> do servidor só vem no carregamento completo). Sai ao desmontar o layout.
 */
let appliedVars = [];
const clearRootTheme = () => {
    if (typeof document === 'undefined') {
        return;
    }
    appliedVars.forEach((name) => document.documentElement.style.removeProperty(name));
    appliedVars = [];
    delete document.documentElement.dataset.brandSecondary;
    document.getElementById('brand-theme-nr1')?.remove();
};
watch(
    () => [portalBrand.value?.primary_color ?? null, portalBrand.value?.secondary_color ?? null],
    ([color, secondary]) => {
        clearRootTheme();
        const vars = brandThemeStyle(color, secondary);
        if (!vars || typeof document === 'undefined') {
            return;
        }
        Object.entries(vars).forEach(([name, value]) => document.documentElement.style.setProperty(name, value));
        appliedVars = Object.keys(vars);
        // Foco dos campos e hover de links na secundária (app.css, html[data-brand-secondary]).
        if ('--brand-secondary' in vars) {
            document.documentElement.dataset.brandSecondary = '';
        }
        // O painel NR-1 redefine a escala em .nr1-shell .nr1-theme (nr1-theme.css): a marca prevalece ali também.
        const style = document.createElement('style');
        style.id = 'brand-theme-nr1';
        style.textContent = `html .nr1-shell .nr1-theme{${Object.entries(vars).map(([n, v]) => `${n}:${v}`).join(';')}}`;
        document.head.appendChild(style);
    },
    { immediate: true },
);
onBeforeUnmount(clearRootTheme);

/** Href estável — evita crash se o Ziggy da sessão ainda não tiver a rota nova. */
const { orgName, basePath, path: tenantPath, currentPath, isDefaultTenant, tenant } = useTenant();
const mapaPropositoHref = computed(() => tenantPath('/client/mapa-proposito'));
const mapaPropositoActive = computed(() => currentPath.value.startsWith('/client/mapa-proposito'));
</script>

<template>
    <SidebarLayout
        :top-bar-title="portalBrand?.name || 'Área do cliente'"
        :shell-style="portalShellStyle"
    >
        <template #logo="{ collapsed }">
            <SidebarBrandMark
                :href="route('client.dashboard')"
                :collapsed="collapsed"
                isolated-icon
                :icon-src="portalBrand?.logo_url || (isDefaultTenant ? '/images/logo-icon.png' : tenant.logo_url || '')"
                :brand-title="portalBrand?.name || orgName"
                :brand-subtitle="portalBrand || !isDefaultTenant ? '' : 'GESTÃO DE PESSOAS'"
                :accent-color="portalBrand?.primary_color || (isDefaultTenant ? '' : tenant.primary_color || '')"
                :wide-logo="Boolean(portalBrand?.logo_url || (!isDefaultTenant && tenant.logo_url))"
                :collapsed-src="portalBrand?.logo_url || isDefaultTenant ? '' : (tenant.icon_url || '')"
            />
        </template>

        <template #navigation="{ collapsed, compact }">
            <SidebarNavItem
                :href="route('client.dashboard')"
                :active="route().current('client.dashboard')"
                :icon="HomeIcon"
                label="Painel"
                :collapsed="collapsed"
            />
            <SidebarNavSection v-if="showVozDoTime" label="Voz do Time" :collapsed="collapsed">
                <SidebarNavItem
                    :href="route('client.voz-do-time.index')"
                    :active="route().current('client.voz-do-time.*')"
                    :icon="MegaphoneIcon"
                    label="Visão geral"
                    :collapsed="collapsed"
                />
                <SidebarNavItem
                    v-if="can('pesquisas', 'view')"
                    :href="nr1ShellUrl ?? route('client.surveys.index')"
                    :active="route().current('client.surveys.*') || isNr1Path(page.url, basePath)"
                    :icon="ClipboardDocumentListIcon"
                    label="Pesquisas NR1"
                    :collapsed="collapsed"
                />
                <SidebarNavItem
                    v-if="can('pesquisas', 'view')"
                    :href="mapaPropositoHref"
                    :active="mapaPropositoActive"
                    :icon="MapIcon"
                    label="Mapa de Propósito"
                    :collapsed="collapsed"
                />
                <SidebarNavItem
                    v-if="can('denuncias', 'view')"
                    :href="route('client.complaints.index')"
                    :active="route().current('client.complaints.*')"
                    :icon="ShieldExclamationIcon"
                    label="Denúncias"
                    :collapsed="collapsed"
                />
                <SidebarNavItem
                    v-if="can('sugestoes', 'view')"
                    :href="route('client.suggestions.index')"
                    :active="route().current('client.suggestions.*')"
                    :icon="LightBulbIcon"
                    label="Sugestões e dúvidas"
                    :collapsed="collapsed"
                />
                <SidebarNavItem
                    v-if="can('desligamento', 'view')"
                    :href="route('client.desligamento.index')"
                    :active="route().current('client.desligamento.*')"
                    :icon="ClipboardDocumentListIcon"
                    label="Desligamento"
                    :collapsed="collapsed"
                />
            </SidebarNavSection>
            <SidebarNavItem
                v-if="can('acompanhamento', 'view')"
                :href="route('client.acompanhamento.index')"
                :active="route().current('client.acompanhamento.*')"
                :icon="FlagIcon"
                label="Acompanhamento"
                :collapsed="collapsed"
                :badge="activeHiringProcessesCount > 0 ? activeHiringProcessesCount : null"
            />
            <!-- Direcionamento Estratégico oculto no painel do cliente até o módulo estar pronto
            <SidebarNavItem
                v-if="can('metodologia', 'view')"
                :href="route('client.metodologia.index')"
                :active="route().current('client.metodologia.*')"
                :icon="RocketLaunchIcon"
                label="Direcionamento Estratégico"
                :collapsed="collapsed"
            />
            -->
            <SidebarNavItem
                v-if="can('feedbacks', 'view')"
                :href="route('client.feedbacks.index')"
                :active="route().current('client.feedbacks.*')"
                :icon="ChatBubbleLeftRightIcon"
                label="Feedbacks internos"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('ferias', 'view')"
                :href="route('client.ferias.index')"
                :active="route().current('client.ferias.*')"
                :icon="SunIcon"
                label="Férias"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('calendario_estrategico', 'view')"
                :href="route('client.strategic-calendar.index')"
                :active="route().current('client.strategic-calendar.*')"
                :icon="CalendarDaysIcon"
                label="Calendário estratégico"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('tarefas', 'view')"
                :href="route('client.tarefas.index')"
                :active="route().current('client.tarefas.*')"
                :icon="ViewColumnsIcon"
                label="Tarefas"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('departamentos_cargos', 'view')"
                :href="route('client.departments.index')"
                :active="route().current('client.departments.*')"
                :icon="BuildingOfficeIcon"
                label="Setores"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('departamentos_cargos', 'view')"
                :href="route('client.positions.index')"
                :active="route().current('client.positions.*')"
                :icon="BriefcaseIcon"
                label="Cargos"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="can('rhid', 'view')"
                :href="route('client.rhid.compliance.index')"
                :active="route().current('client.rhid.*')"
                :icon="FingerPrintIcon"
                label="RHID / Ponto"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="isCompanyAdmin"
                :href="route('client.avaliacoes.index')"
                :active="route().current('client.avaliacoes.*')"
                :icon="StarIcon"
                label="Avaliações"
                :collapsed="collapsed"
            />
            <SidebarNavItem
                v-if="$page.props.auth.user?.role === 'company_admin'"
                :href="route('client.usuarios.index')"
                :active="route().current('client.usuarios.*')"
                :icon="UsersIcon"
                label="Usuários"
                :collapsed="collapsed"
            />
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
                />
                <SidebarUserCard
                    :href="route('profile.edit')"
                    :active="route().current('profile.*')"
                    :label="$page.props.auth.user.name"
                    :sublabel="$page.props.auth.user.company_name ?? $page.props.auth.user.role_label"
                    :collapsed="collapsed"
                    :compact="compact"
                />
            </div>
        </template>

        <template v-if="$slots.header" #header>
            <slot name="header" />
        </template>

        <template v-if="$slots.aside" #aside>
            <slot name="aside" />
        </template>

        <DailyQuoteCard v-if="showDailyQuote" :quote="dailyQuote" class="mb-8" />
        <slot />

        <!-- Boas-vindas do empresário (PRD 7.14) -->
        <WelcomeModal />
    </SidebarLayout>
</template>
