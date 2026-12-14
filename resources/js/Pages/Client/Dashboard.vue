<script setup>
import EmptyState from '@/Components/Dashboard/EmptyState.vue';
import HealthBadge from '@/Components/Dashboard/HealthBadge.vue';
import ProgressBar from '@/Components/Dashboard/ProgressBar.vue';
import SectionHeader from '@/Components/Dashboard/SectionHeader.vue';
import StatCard from '@/Components/Dashboard/StatCard.vue';
import ComplaintsPublicLinkPanel from '@/Components/Complaints/ComplaintsPublicLinkPanel.vue';
import StrategicCalendarWidget from '@/Components/StrategicCalendarWidget.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { useBrandSecondary } from '@/composables/useBrandSecondary';
import { useDashboardGreeting } from '@/composables/useDashboardGreeting';
import { usePermissions } from '@/composables/usePermissions';
import { formatDateNumeric, formatRelativeDate } from '@/utils/dateOnly';
import { Head, Link, usePage } from '@inertiajs/vue3';
import TeamInviteCard from '@/Components/Perception/TeamInviteCard.vue';
import { ownerLinkNote } from '@/utils/perceptionQuestionnaire';
import { computed } from 'vue';

const page = usePage();
// Cor secundária da marca: contadores e destaques dos cartões escuros; sem ela, tudo como antes.
const hasBrandSecondary = useBrandSecondary();
/** Com o shell NR-1 ligado, os atalhos de pesquisas levam ao «NR-1» (rotas antigas seguem valendo por URL). */
const nr1ShellUrl = computed(() => page.props.nr1Shell?.url ?? null);
const surveysHref = computed(() => nr1ShellUrl.value ?? route('client.surveys.index'));
const { can } = usePermissions();
const greeting = useDashboardGreeting();

const props = defineProps({
    teamInvite: { type: Object, default: null },
    ownerInvite: { type: Object, default: null },
    activeSurveys: Number,
    lastSurvey: Object,
    bandLabels: { type: Object, required: true },
    overallRisk: Object,
    lastCampaign: {
        type: Object,
        default: () => ({ completion_rate: null, section_results: [] }),
    },
    pendingComplaintsCount: { type: Number, default: 0 },
    activeHiringProcessesCount: { type: Number, default: 0 },
    openActionPlanCount: { type: Number, default: 0 },
    openActionPlanItems: { type: Array, default: () => [] },
    pendingTasks: { type: Array, default: () => [] },
    upcomingCalendar: { type: Array, default: null },
    calendarKindLabels: { type: Object, default: () => ({}) },
    actionPlanHref: { type: String, default: null },
    complaintsPublicUrl: { type: String, default: null },
    suggestionsPublicUrl: { type: String, default: null },
    dashboardCalendar: { type: Object, default: null },
});

const companyName = computed(() => page.props.company?.name ?? '');

const todayLabel = computed(() =>
    new Date().toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }),
);

const formatRelative = (iso) => formatRelativeDate(iso);
const formatDateTitle = (iso) => {
    if (!iso) return undefined;
    const relative = formatRelativeDate(iso);
    const absolute = formatDateNumeric(iso);
    if (!absolute || relative === absolute) return absolute;
    return `${relative} (${absolute})`;
};

const kindLabel = (kind) => {
    const k = typeof kind === 'object' && kind?.value !== undefined ? kind.value : kind;
    return props.calendarKindLabels?.[k] ?? k;
};

const userInitials = computed(() => {
    const full = greeting.value.full || '';
    const parts = full.split(/\s+/).filter(Boolean);
    if (parts.length >= 2) {
        return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
    }
    return (parts[0]?.slice(0, 2) || 'ME').toUpperCase();
});

const nextCalendarItem = computed(() => {
    const u = props.upcomingCalendar;
    if (!u?.length) return null;
    return u[0];
});

const isCompanyAdmin = computed(() => page.props.auth?.user?.role === 'company_admin');

const attentionTotal = computed(() => {
    let n = 0;
    if (can('denuncias', 'view')) n += props.pendingComplaintsCount || 0;
    if (can('tarefas', 'view')) n += props.pendingTasks?.length || 0;
    if (isCompanyAdmin.value && can('acompanhamento', 'view')) {
        n += props.activeHiringProcessesCount || 0;
    }
    return n;
});

const attentionHref = computed(() => {
    if (isCompanyAdmin.value && can('acompanhamento', 'view') && (props.activeHiringProcessesCount || 0) > 0) {
        return route('client.acompanhamento.index');
    }
    if (can('denuncias', 'view') && (props.pendingComplaintsCount || 0) > 0) {
        return route('client.complaints.index');
    }
    return route('client.tarefas.index');
});
</script>

<template>
    <Head title="Painel" />

    <ClientLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3">
                    <div
                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-talents-600 to-talents-700 text-sm font-bold text-white shadow-md"
                        aria-hidden="true"
                    >
                        {{ userInitials }}
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs capitalize text-slate-500">{{ todayLabel }}</p>
                        <p class="text-sm text-slate-600">
                            {{ greeting.prefix }}, <span class="font-semibold text-slate-900">{{ greeting.first }}</span>
                        </p>
                        <h2 class="mt-0.5 truncate text-xl font-semibold tracking-tight text-slate-900 sm:text-2xl">Painel NR-1</h2>
                        <p v-if="companyName" class="truncate text-sm text-slate-600">{{ companyName }}</p>
                    </div>
                </div>
                <Link
                    v-if="attentionTotal > 0"
                    :href="attentionHref"
                    class="dashboard-header-cta"
                >
                    <span
                        class="dashboard-header-cta-badge"
                        :class="hasBrandSecondary ? 'bg-secondary text-secondary-on ring-white' : ''"
                    >
                        {{ attentionTotal }}
                    </span>
                    Pendências
                </Link>
            </div>
        </template>

        <div
            v-if="isCompanyAdmin && can('acompanhamento', 'view') && activeHiringProcessesCount > 0"
            class="mb-4 rounded-xl border border-talents-200 bg-talents-50 px-4 py-3 text-sm text-talents-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p>
                    <span class="font-semibold">
                        {{
                            activeHiringProcessesCount === 1
                                ? 'Há 1 vaga ativa no acompanhamento.'
                                : `Há ${activeHiringProcessesCount} vagas ativas no acompanhamento.`
                        }}
                    </span>
                    Acompanhe o andamento das fases de contratação.
                </p>
                <Link
                    :href="route('client.acompanhamento.index')"
                    class="inline-flex shrink-0 rounded-xl bg-talents-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-talents-700"
                >
                    Ver acompanhamento
                </Link>
            </div>
        </div>

        <template #aside>
            <div class="space-y-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Atalhos</p>
                <div class="surface-glass space-y-3 p-4 text-sm text-slate-700">
                    <Link
                        v-if="can('pesquisas', 'view')"
                        :href="surveysHref"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Pesquisas NR1
                    </Link>
                    <Link
                        v-if="can('planos_acao', 'view') && actionPlanHref"
                        :href="actionPlanHref"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Plano de ação
                    </Link>
                    <Link
                        v-if="can('denuncias', 'view')"
                        :href="route('client.complaints.index')"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Denúncias
                    </Link>
                    <Link
                        v-if="can('acompanhamento', 'view')"
                        :href="route('client.acompanhamento.index')"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Acompanhamento
                        <span
                            v-if="isCompanyAdmin && activeHiringProcessesCount > 0"
                            class="ml-1 inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-secondary px-1.5 py-0.5 text-[10px] font-bold text-secondary-on"
                        >
                            {{ activeHiringProcessesCount > 99 ? '99+' : activeHiringProcessesCount }}
                        </span>
                    </Link>
                    <Link
                        v-if="can('tarefas', 'view')"
                        :href="route('client.tarefas.index')"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Tarefas
                    </Link>
                    <Link
                        v-if="can('calendario_estrategico', 'view')"
                        :href="route('client.strategic-calendar.index')"
                        class="block font-medium text-talents-800 hover:underline"
                    >
                        Calendário estratégico
                    </Link>
                    <Link :href="route('profile.edit')" class="block font-medium text-talents-800 hover:underline"> Perfil </Link>
                </div>
            </div>
        </template>

        <TeamInviteCard
            v-if="teamInvite"
            class="mb-6 mt-2"
            :invite="teamInvite"
            :company-name="teamInvite.company_name"
            :qr-url="teamInvite.qr_url"
            :release-url="teamInvite.can_release ? route('client.team-invite.release') : null"
            :deactivate-url="route('client.team-invite.deactivate')"
            :regenerate-url="route('client.team-invite.regenerate')"
        />

        <TeamInviteCard
            v-if="ownerInvite"
            class="mb-6"
            :invite="ownerInvite"
            :company-name="ownerInvite.company_name"
            :qr-url="ownerInvite.qr_url"
            title="Link do empresário"
            description="Um link para o empresário assistir ao vídeo, responder as 7 perguntas e seguir para a pesquisa NR-1."
            id-prefix="owner-invite"
            input-label="Link do empresário"
            qr-alt="QR code do link do empresário"
            qr-filename="qr-empresario.svg"
            :share-message="`Olá! Este é o link para responder às perguntas e à pesquisa da ${ownerInvite.company_name}:`"
            share-subject="Pesquisa da empresa"
            count-singular="conclusão das 7 perguntas"
            count-plural="conclusões das 7 perguntas"
            release-label="Gerar link"
            pending-text="Gere o link para o empresário responder pelo celular ou computador, sem precisar entrar no sistema."
            :note="ownerLinkNote(ownerInvite.campaign)"
            :release-url="route('client.owner-invite.release')"
            :deactivate-url="route('client.owner-invite.deactivate')"
            :regenerate-url="route('client.owner-invite.regenerate')"
        />

        <!-- Destaque: calendário + NR-1 -->
        <div class="mt-2 grid gap-4 lg:grid-cols-3">
            <div
                v-if="can('calendario_estrategico', 'view') && upcomingCalendar?.length && nextCalendarItem"
                class="dashboard-hero"
                :class="can('pesquisas', 'view') ? '' : 'lg:col-span-3'"
            >
                <div class="dashboard-hero-blob -left-10 bottom-0 h-32 w-32 bg-white/15" />
                <div class="relative">
                    <p
                        class="text-xs font-bold uppercase tracking-wider"
                        :class="hasBrandSecondary ? 'text-secondary' : 'text-white/90'"
                    >
                        Próximo no calendário
                    </p>
                    <h3 class="mt-2 font-serif text-xl font-bold leading-snug sm:text-2xl">{{ nextCalendarItem.title }}</h3>
                    <p class="mt-2 text-sm text-white/95" :title="formatDateTitle(nextCalendarItem.occurs_on)">
                        {{ formatRelative(nextCalendarItem.occurs_on) }}
                    </p>
                    <p class="mt-1 text-xs text-white/85">{{ kindLabel(nextCalendarItem.kind) }}</p>
                    <Link
                        :href="route('client.strategic-calendar.index')"
                        class="mt-5 inline-flex h-11 w-11 items-center justify-center rounded-full shadow-lg transition hover:scale-105"
                        :class="hasBrandSecondary ? 'bg-secondary text-secondary-on' : 'bg-white text-talents-700'"
                        aria-label="Abrir calendário"
                    >
                        <svg class="h-5 w-5 translate-x-px" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                    </Link>
                </div>
            </div>

            <div
                v-if="can('pesquisas', 'view')"
                class="dashboard-panel-dark"
                :class="can('calendario_estrategico', 'view') && upcomingCalendar?.length ? 'lg:col-span-2' : 'lg:col-span-3'"
            >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1">
                    <p
                        class="text-xs font-semibold uppercase tracking-wider"
                        :class="hasBrandSecondary ? 'text-secondary' : 'text-slate-400'"
                    >
                        Última campanha NR-1
                    </p>
                    <h3 class="mt-2 text-xl font-semibold text-white sm:text-2xl">
                        {{ lastSurvey?.title ?? 'Nenhuma campanha ainda' }}
                    </h3>
                    <div v-if="overallRisk" class="mt-4 flex flex-wrap items-center gap-3">
                        <span class="rounded-full bg-white/10 px-3 py-1 text-sm font-semibold text-white ring-1 ring-white/20">
                            Média {{ Number(overallRisk.average_score).toFixed(2) }} / 5
                        </span>
                        <HealthBadge :risk-level="overallRisk.risk_level" :band-labels="bandLabels" />
                    </div>
                    <div v-if="lastCampaign.completion_rate !== null && lastCampaign.completion_rate !== undefined" class="mt-5 max-w-md">
                        <p class="text-xs font-medium text-slate-400">Taxa de conclusão das respostas</p>
                        <ProgressBar
                            class="mt-2"
                            label="Conclusão"
                            dark
                            :value="lastCampaign.completion_rate"
                            :display-value="`${Number(lastCampaign.completion_rate).toFixed(1)}%`"
                            bar-class="bg-emerald-400"
                        />
                    </div>
                </div>
                <div class="flex shrink-0 flex-col gap-2">
                    <Link
                        v-if="lastSurvey"
                        :href="route('nr1.resultados', { campanha: lastSurvey.id })"
                        class="inline-flex items-center justify-center rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-talents-900 shadow-sm transition hover:bg-slate-100"
                    >
                        Ver resultados
                    </Link>
                    <Link
                        v-if="can('pesquisas', 'view')"
                        :href="surveysHref"
                        class="inline-flex items-center justify-center rounded-xl border border-white/30 px-4 py-2 text-sm font-semibold text-white/95 hover:bg-white/10"
                    >
                        Todas as pesquisas
                    </Link>
                </div>
            </div>
            <div v-if="!lastSurvey" class="mt-6 rounded-xl border border-white/20 bg-white/5 px-4 py-5 text-sm text-slate-200">
                <p class="font-medium text-white">Comece criando uma campanha</p>
                <p class="mt-1 text-slate-300">Assim que existir uma pesquisa, o resumo de risco aparece aqui.</p>
                <Link
                    :href="surveysHref"
                    class="mt-3 inline-flex text-sm font-semibold text-white underline decoration-white/40 hover:decoration-white"
                >
                    Ir para pesquisas
                </Link>
            </div>
            </div>
        </div>

        <!-- KPIs + seções críticas -->
        <div class="mt-8 grid gap-6 lg:grid-cols-3">
            <div class="grid gap-4 sm:grid-cols-3 lg:col-span-2 lg:grid-cols-3">
                <StatCard
                    v-if="can('pesquisas', 'view')"
                    label="Pesquisas ativas"
                    :value="activeSurveys"
                    :detail-href="surveysHref"
                    detail-label="Abrir"
                />
                <StatCard
                    v-if="can('denuncias', 'view')"
                    label="Denúncias pendentes"
                    :value="pendingComplaintsCount"
                    :detail-href="route('client.complaints.index')"
                    detail-label="Ver denúncias"
                />
            </div>

            <div v-if="can('pesquisas', 'view')" class="dashboard-panel-compact">
                <SectionHeader title="Dimensões com maior risco" subtitle="Top 3 (última campanha)" />
                <ul v-if="lastCampaign.section_results?.length" class="mt-3 space-y-3">
                    <li v-for="(row, idx) in lastCampaign.section_results" :key="idx" class="dashboard-inset-list-item">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-sm font-semibold text-slate-900">{{ row.section_name }}</p>
                            <HealthBadge :risk-level="row.risk_level" :band-labels="bandLabels" />
                        </div>
                        <p class="mt-1 text-xs text-slate-600">Média {{ Number(row.average_score).toFixed(1) }}</p>
                    </li>
                </ul>
                <EmptyState
                    v-else
                    class="mt-2 border-0 bg-transparent py-6"
                    title="Sem resultados por seção"
                    description="Disponível após a campanha ter respostas e cálculo de resultados."
                />
            </div>
        </div>

        <!-- Próximos dias + tarefas -->
        <div class="mt-8 grid gap-6 lg:grid-cols-2">
            <div v-if="upcomingCalendar && can('calendario_estrategico', 'view')" class="dashboard-panel-compact">
                <SectionHeader title="Próximos 7 dias" subtitle="Calendário estratégico">
                    <template #action>
                        <Link :href="route('client.strategic-calendar.index')" class="text-xs font-semibold text-talents-700 hover:underline">
                            Ver calendário
                        </Link>
                    </template>
                </SectionHeader>
                <ul v-if="upcomingCalendar.length" class="mt-3 space-y-3 text-sm">
                    <li v-for="item in upcomingCalendar" :key="item.id" class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                        <p class="text-xs font-medium text-slate-500" :title="formatDateTitle(item.occurs_on)">
                            {{ formatRelative(item.occurs_on) }}
                        </p>
                        <p class="mt-0.5 font-medium text-slate-900">{{ item.title }}</p>
                        <p class="mt-0.5 text-xs text-talents-700">{{ kindLabel(item.kind) }}</p>
                    </li>
                </ul>
                <EmptyState v-else class="mt-2 border-0 bg-transparent py-6" title="Sem eventos nesta semana" />
            </div>

            <div v-if="can('tarefas', 'view')" class="dashboard-panel-compact">
                <SectionHeader title="Minhas tarefas" subtitle="Atribuídas a si, em aberto">
                    <template #action>
                        <Link :href="route('client.tarefas.index')" class="text-xs font-semibold text-talents-700 hover:underline"> Quadros </Link>
                    </template>
                </SectionHeader>
                <ul v-if="pendingTasks?.length" class="mt-3 space-y-2 text-sm">
                    <li v-for="t in pendingTasks" :key="t.id" class="dashboard-inset-row">
                        <p class="font-medium text-slate-900">{{ t.title }}</p>
                        <p class="text-xs text-slate-500">
                            <span v-if="t.list_title">{{ t.list_title }}</span>
                            <span v-if="t.due_date" :title="formatDateTitle(t.due_date)">
                                · vence {{ formatRelative(t.due_date) }}
                            </span>
                        </p>
                    </li>
                </ul>
                <EmptyState v-else class="mt-2 border-0 bg-transparent py-6" title="Sem tarefas atribuídas" />
            </div>
        </div>

        <!-- Denúncias — link público para colaboradores -->
        <div v-if="suggestionsPublicUrl && can('sugestoes', 'view')" class="dashboard-panel-compact mt-8">
            <SectionHeader title="Canal de sugestões e dúvidas" subtitle="Partilhe o link com o time — formulário sem login" />
            <ComplaintsPublicLinkPanel :url="suggestionsPublicUrl" variant="panel" title="Link público para colaboradores">
                <template #description>
                    Os colaboradores acessam <span class="font-medium text-slate-800">sem login</span>,
                    pelo link abaixo. Partilhe este URL (e-mail, intranet ou QR).
                </template>
                <template #footnote>
                    Canal anônimo de sugestões e dúvidas. A leitura das mensagens no painel continua exigindo permissão.
                </template>
            </ComplaintsPublicLinkPanel>
        </div>

        <div v-if="complaintsPublicUrl && can('denuncias', 'view')" class="dashboard-panel-compact mt-8">
            <SectionHeader title="Canal de denúncias" subtitle="Partilhe o link com o time — formulário sem login" />
            <ComplaintsPublicLinkPanel :url="complaintsPublicUrl" variant="panel" />
        </div>

        <div v-if="dashboardCalendar && can('calendario_estrategico', 'view')" class="mt-10">
            <StrategicCalendarWidget
                :items="dashboardCalendar.items"
                :year="dashboardCalendar.year"
                :month="dashboardCalendar.month"
                :kind-labels="dashboardCalendar.kindLabels"
                :can-navigate-prev="dashboardCalendar.canNavigatePrev ?? true"
                :can-navigate-next="dashboardCalendar.canNavigateNext ?? true"
                :period-label="dashboardCalendar.visiblePeriod?.label ?? null"
                :navigation-range="dashboardCalendar.visiblePeriod"
                title="Calendário estratégico"
                subtitle="Suas datas e orientações do mês"
                :full-page-href="route('client.strategic-calendar.index')"
                full-page-label="Ver detalhes"
                dashboard-route="client.dashboard"
                completion-enabled
            />
        </div>
    </ClientLayout>
</template>
