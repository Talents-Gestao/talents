<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import TeamInviteCard from '@/Components/Perception/TeamInviteCard.vue';
import { useAdminPermissions } from '@/composables/useAdminPermissions';
import { ownerLinkNote } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    company: { type: Object, required: true },
    link: { type: Object, required: true },
    ownerLink: { type: Object, required: true },
    ownerResponsesCount: { type: Number, default: 0 },
    results: { type: Object, required: true },
});

const { canAdmin } = useAdminPermissions();
const canEdit = canAdmin('companies', 'edit');

const formatDate = (iso) => (iso ? new Date(iso).toLocaleDateString('pt-BR') : '');
const barWidth = (average) => `${Math.max(0, Math.min(1, (average - 1) / 3)) * 100}%`;
const formatAverage = (value) => Number(value).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head :title="`Boas-vindas — ${company.name}`" />

    <AdminLayout>
        <template #header>
            <div>
                <Link :href="route('admin.companies.show', company.id)" class="text-sm font-medium text-talents-700 hover:underline">← {{ company.name }}</Link>
                <h2 class="mt-1 text-xl font-semibold leading-tight text-gray-900">Boas-vindas e link dos colaboradores</h2>
                <p class="mt-1 text-sm text-gray-500">Vídeo e questionário de percepção: respostas do empresário e da equipe.</p>
            </div>
        </template>

        <div class="grid max-w-5xl gap-6 lg:grid-cols-2">
            <div class="space-y-4">
                <TeamInviteCard
                    :invite="link"
                    :company-name="company.name"
                    title="Link dos colaboradores"
                    pending-text="O link é liberado quando um Administrador da empresa conclui o questionário de boas-vindas."
                    :qr-url="link.active ? route('admin.companies.perception.qr', company.id) : null"
                    :deactivate-url="canEdit ? route('admin.companies.perception.deactivate', company.id) : null"
                    :regenerate-url="canEdit ? route('admin.companies.perception.regenerate', company.id) : null"
                />
                <TeamInviteCard
                    :invite="ownerLink"
                    :company-name="company.name"
                    :qr-url="ownerLink.qr_url"
                    title="Link do empresário"
                    description="Um link para o empresário assistir ao vídeo, responder as 7 perguntas e seguir para a pesquisa NR-1."
                    id-prefix="owner-invite"
                    input-label="Link do empresário"
                    qr-alt="QR code do link do empresário"
                    qr-filename="qr-empresario.svg"
                    :share-message="`Olá! Este é o link para responder às perguntas e à pesquisa da ${company.name}:`"
                    share-subject="Pesquisa da empresa"
                    count-singular="conclusão das 7 perguntas"
                    count-plural="conclusões das 7 perguntas"
                    release-label="Gerar link"
                    pending-text="Gere o link para o empresário responder pelo celular ou computador, sem precisar entrar no sistema."
                    :note="ownerLinkNote(ownerLink.campaign)"
                    :release-url="canEdit ? route('admin.companies.perception.owner.release', company.id) : null"
                    :deactivate-url="canEdit ? route('admin.companies.perception.owner.deactivate', company.id) : null"
                    :regenerate-url="canEdit ? route('admin.companies.perception.owner.regenerate', company.id) : null"
                />
                <dl class="surface-card grid grid-cols-2 gap-4 p-6 text-sm">
                    <div>
                        <dt class="text-slate-500">Questionários do empresário</dt>
                        <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ ownerResponsesCount }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Meses respondidos (link e modal, uma vez por mês)</dt>
                        <dd class="mt-1 text-2xl font-semibold tabular-nums text-slate-900" data-testid="owner-months-answered">{{ ownerLink.months_answered }}</dd>
                    </div>
                    <div v-if="link.released">
                        <dt class="text-slate-500">Liberado em</dt>
                        <dd class="mt-1 font-medium text-slate-900">{{ formatDate(link.released_at) }}<span v-if="link.released_by"> por {{ link.released_by }}</span></dd>
                    </div>
                </dl>
            </div>

            <section class="surface-card p-6" data-testid="perception-results">
                <h3 class="text-lg font-semibold text-slate-900">Percepção da equipe</h3>
                <p class="mt-1 text-sm text-slate-600">
                    Média por dimensão, de 1 (Nunca) a 4 (Sempre). Aparece a partir de {{ results.minimum }} respostas.
                </p>

                <p
                    v-if="!results.sufficient"
                    class="mt-6 rounded-xl bg-slate-50 px-4 py-6 text-center text-sm font-medium text-slate-600"
                    data-testid="perception-insufficient"
                >
                    Respostas insuficientes
                    <span class="mt-1 block text-xs font-normal text-slate-500">{{ results.responses }} de {{ results.minimum }} necessárias para preservar o anonimato.</span>
                </p>

                <ul v-else class="mt-6 space-y-4">
                    <li v-for="row in results.dimensions" :key="row.dimension">
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="font-medium text-slate-800">{{ row.label }}</span>
                            <span class="tabular-nums text-slate-600">{{ formatAverage(row.average) }}</span>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-talents-600" :style="{ width: barWidth(row.average) }" />
                        </div>
                    </li>
                    <li class="pt-2 text-xs text-slate-500">{{ results.responses }} respostas.</li>
                </ul>
            </section>
        </div>
    </AdminLayout>
</template>
