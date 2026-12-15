<script setup>
import '../../../css/nr1-shell-all.css';
import ClientPreviewDialog from '@/Components/Nr1Shell/ClientPreviewDialog.vue';
import UiPageHeader from '@/Components/Ui/UiPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { EyeIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

/**
 * Painel NR-1 de um cliente de outro inquilino (a Talents vendo um cliente da PASSEG), somente leitura: só as campanhas
 * que o inquilino dono já publicou, abertas como o gestor da empresa as vê (mesmas telas da prévia, ações bloqueadas).
 */
const props = defineProps({
    company: { type: Object, required: true },
    origin: { type: Object, required: true },
    managedByLabel: { type: String, required: true },
    menu: { type: Array, default: () => [] },
    campaigns: { type: Array, default: () => [] },
    selected: { type: Number, default: null },
    companyUrl: { type: String, required: true },
});

const dialog = ref(null);
const openId = ref(null);
const current = computed(() => props.campaigns.find((campaign) => campaign.id === openId.value) ?? null);

const open = async (campaign) => {
    openId.value = campaign.id;
    await nextTick();
    dialog.value?.open();
};

onMounted(() => {
    const target = props.campaigns.find((campaign) => campaign.id === props.selected);
    if (target) open(target);
});
</script>

<template>
    <Head :title="`NR-1 · ${company.name}`" />

    <AdminLayout>
        <template #header>
            <UiPageHeader kicker="NR-1 · somente leitura" :title="company.name" :subtitle="`${managedByLabel}: resultados, parecer e plano de ação exatamente como a empresa os vê depois da publicação.`">
                <Link :href="companyUrl" class="ui-btn ui-btn--secondary">Ficha da empresa</Link>
            </UiPageHeader>
        </template>

        <div :class="`ui-origin--${origin.key}`" class="mx-auto max-w-4xl space-y-4">
            <p class="flex flex-wrap items-center gap-2 text-sm text-slate-700">
                <span class="ui-origin-badge">{{ origin.label }}</span>
                <LockClosedIcon class="h-4 w-4 text-slate-500" aria-hidden="true" />
                Criar, excluir ou publicar campanha e editar parecer ou plano de ação só no painel da {{ origin.label }}.
            </p>

            <div v-if="!campaigns.length" class="ui-card p-6 text-center">
                <p class="font-semibold text-slate-900">Nenhuma campanha publicada ainda.</p>
                <p class="mt-1 text-sm text-slate-600">Os resultados aparecem aqui quando a {{ origin.label }} publicar a primeira campanha.</p>
            </div>

            <ul v-else class="grid gap-3 sm:grid-cols-2">
                <li v-for="campaign in campaigns" :key="campaign.id" class="ui-card relative overflow-hidden p-5">
                    <span class="ui-origin-stripe absolute inset-x-0 top-0 h-1" aria-hidden="true" />
                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">{{ campaign.year ?? 'Campanha' }}</p>
                    <p class="mt-1 font-semibold text-slate-900">{{ campaign.title }}</p>
                    <button type="button" class="ui-btn ui-btn--primary ui-btn--sm mt-4" @click="open(campaign)">
                        <EyeIcon class="h-4 w-4" aria-hidden="true" />
                        Abrir painel publicado
                    </button>
                </li>
            </ul>
        </div>

        <!-- O tema do painel (tokens e estilos da prévia) é escopado em .nr1-shell. -->
        <div class="nr1-shell">
            <ClientPreviewDialog
                v-if="current"
                :key="current.id"
                ref="dialog"
                :links="current.links"
                :menu="menu"
                current="visao-geral"
                :company-name="company.name"
                :survey-title="current.title"
                :title="`Painel publicado · ${origin.label} · somente leitura`"
            />
        </div>
    </AdminLayout>
</template>
