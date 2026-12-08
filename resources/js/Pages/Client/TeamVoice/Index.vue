<script setup>
import ComplaintsPublicLinkPanel from '@/Components/Complaints/ComplaintsPublicLinkPanel.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useTenant } from '@/composables/useTenant';
import {
    ClipboardDocumentListIcon,
    LightBulbIcon,
    MapIcon,
    MegaphoneIcon,
    ShieldExclamationIcon,
} from '@heroicons/vue/24/outline';

defineProps({
    surveysCount: { type: Number, default: 0 },
    purposeMapCount: { type: Number, default: 0 },
    complaintsCount: { type: Number, default: 0 },
    openComplaintsCount: { type: Number, default: 0 },
    suggestionsCount: { type: Number, default: 0 },
    newSuggestionsCount: { type: Number, default: 0 },
    canSurveys: { type: Boolean, default: false },
    canComplaints: { type: Boolean, default: false },
    canSuggestions: { type: Boolean, default: false },
    complaintsPublicUrl: { type: String, default: null },
    suggestionsPublicUrl: { type: String, default: null },
});

/** Com o shell NR-1 ligado, o cartão de pesquisas leva ao «NR-1». */
const page = usePage();
const { path: tenantPath } = useTenant();
const surveysHref = computed(() => page.props.nr1Shell?.url ?? route('client.surveys.index'));
</script>

<template>
    <Head title="Voz do Time" />

    <ClientLayout>
        <template #header>
            <div class="flex flex-col gap-1">
                <h2 class="text-xl font-semibold leading-tight text-slate-900">Voz do Time</h2>
                <p class="text-sm text-slate-500">
                    Escuta estruturada: pesquisas, mapa de propósito, denúncias e sugestões.
                </p>
            </div>
        </template>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-if="canSurveys"
                :href="surveysHref"
                class="surface-card group flex flex-col gap-3 p-5 transition hover:border-talents-200 hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="rounded-xl bg-sky-50 p-2.5 text-sky-700 ring-1 ring-sky-100">
                        <ClipboardDocumentListIcon class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <span class="text-2xl font-bold tabular-nums text-slate-900">{{ surveysCount }}</span>
                </div>
                <div>
                    <h3 class="font-semibold text-slate-900 group-hover:text-talents-700">Pesquisas NR1</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Mapeamento de riscos psicossociais, resultados e planos de ação.
                    </p>
                </div>
            </Link>

            <Link
                v-if="canSurveys"
                :href="tenantPath('/client/mapa-proposito')"
                class="surface-card group flex flex-col gap-3 p-5 transition hover:border-talents-200 hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="rounded-xl bg-talents-50 p-2.5 text-talents-800 ring-1 ring-talents-100">
                        <MapIcon class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <span class="text-2xl font-bold tabular-nums text-slate-900">{{ purposeMapCount }}</span>
                </div>
                <div>
                    <h3 class="font-semibold text-slate-900 group-hover:text-talents-700">Mapa de Propósito</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Motivações, sonhos e dores resolvidas — por setor, em texto livre.
                    </p>
                </div>
            </Link>

            <Link
                v-if="canSuggestions"
                :href="route('client.suggestions.index')"
                class="surface-card group flex flex-col gap-3 p-5 transition hover:border-talents-200 hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="rounded-xl bg-amber-50 p-2.5 text-amber-700 ring-1 ring-amber-100">
                        <LightBulbIcon class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <div class="text-right">
                        <span class="text-2xl font-bold tabular-nums text-slate-900">{{ suggestionsCount }}</span>
                        <p v-if="newSuggestionsCount" class="text-xs font-medium text-amber-700">
                            {{ newSuggestionsCount === 1 ? '1 nova' : `${newSuggestionsCount} novas` }}
                        </p>
                    </div>
                </div>
                <div>
                    <h3 class="font-semibold text-slate-900 group-hover:text-talents-700">Sugestões e dúvidas</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Canal anônimo para sugestões, dúvidas e feedback, com link para o time.
                    </p>
                </div>
            </Link>

            <Link
                v-if="canComplaints"
                :href="route('client.complaints.index')"
                class="surface-card group flex flex-col gap-3 p-5 transition hover:border-talents-200 hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="rounded-xl bg-rose-50 p-2.5 text-rose-700 ring-1 ring-rose-100">
                        <ShieldExclamationIcon class="h-6 w-6" aria-hidden="true" />
                    </div>
                    <div class="text-right">
                        <span class="text-2xl font-bold tabular-nums text-slate-900">{{ complaintsCount }}</span>
                        <p v-if="openComplaintsCount" class="text-xs font-medium text-amber-700">
                            {{ openComplaintsCount }} em aberto
                        </p>
                    </div>
                </div>
                <div>
                    <h3 class="font-semibold text-slate-900 group-hover:text-talents-700">Canal de denúncias</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Gestão de relatos, protocolos e acompanhamento conforme Lei 14.457/2022.
                    </p>
                </div>
            </Link>
        </div>

        <ComplaintsPublicLinkPanel
            v-if="canSuggestions && suggestionsPublicUrl"
            :url="suggestionsPublicUrl"
            variant="card"
            title="Link do canal de sugestões e dúvidas"
        >
            <template #description>
                Os colaboradores acessam <span class="font-medium text-slate-800">sem login</span>,
                pelo link abaixo. Partilhe este URL (e-mail, intranet ou QR).
            </template>
            <template #footnote>
                Canal anônimo de sugestões e dúvidas. A leitura das mensagens no painel continua exigindo permissão.
            </template>
        </ComplaintsPublicLinkPanel>

        <ComplaintsPublicLinkPanel
            v-if="canComplaints && complaintsPublicUrl"
            :url="complaintsPublicUrl"
            variant="card"
        />

        <div
            v-if="!canSurveys && !canComplaints && !canSuggestions"
            class="surface-card mt-4 flex items-center gap-3 p-6 text-sm text-slate-500"
        >
            <MegaphoneIcon class="h-8 w-8 shrink-0 text-slate-300" aria-hidden="true" />
            <p>Nenhum módulo de escuta disponível na sua assinatura. Contacte a equipe {{ $org }}.</p>
        </div>
    </ClientLayout>
</template>
