<script setup>
import Modal from '@/Components/Modal.vue';
import { MagnifyingGlassIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, nextTick, ref, watch } from 'vue';
import { campaignsLabel, filterCompanies, initials, monogramColors, nextOption } from './nr1CompanyPicker';

/**
 * «Criar nova pesquisa»: escolhe a empresa e abre o formulário de campanha dela. O foco fica na busca; a lista é um
 * listbox navegado por setas, Enter escolhe e Esc fecha (o <dialog> modal prende o foco).
 */
const props = defineProps({
    show: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

// A lista vem de um JSON próprio, sem recarregar as props da página (que tem cartões adiados em andamento).
const companies = ref(undefined);
const term = ref('');
const active = ref(0);
const failed = ref(false);
const searchInput = ref(null);
const list = ref(null);

const monogram = monogramColors(null);
const results = computed(() => filterCompanies(companies.value ?? [], { term: term.value }));
const current = computed(() => results.value[active.value] ?? null);
const optionId = (company) => `nr1-new-campaign-${company.id}`;

const load = async () => {
    failed.value = false;
    companies.value = undefined;
    try {
        const { data } = await axios.get(route('nr1.campaign-companies'));
        companies.value = data.companies;
    } catch {
        failed.value = true;
    }
};

watch(
    () => props.show,
    (show) => {
        if (!show) return;
        term.value = '';
        active.value = 0;
        load();
    },
);
// O campo só existe depois que o diálogo abre.
watch(searchInput, (input) => input && setTimeout(() => input.focus(), 50));
watch(term, () => {
    active.value = 0;
});

const choose = (company) => {
    if (company?.href) {
        router.visit(company.href);
    }
};

const onKeydown = async (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        choose(current.value);
        return;
    }
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    active.value = nextOption(event.key, active.value, results.value.length);
    await nextTick();
    list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
};
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <div role="document" class="flex max-h-[80vh] flex-col" aria-labelledby="nr1-new-campaign-title" data-testid="nr1-new-campaign-modal">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 pb-4 pt-5">
                <div>
                    <h2 id="nr1-new-campaign-title" class="text-lg font-semibold text-slate-900">Criar nova pesquisa</h2>
                    <p class="mt-0.5 text-sm text-slate-600">Escolha a empresa. Aparecem as ativas com o módulo NR-1.</p>
                </div>
                <button type="button" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-ring" aria-label="Fechar" @click="emit('close')">
                    <XMarkIcon class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div v-if="companies?.length" class="relative px-5 pt-4">
                <label for="nr1-new-campaign-search" class="sr-only">Buscar empresa pelo nome</label>
                <MagnifyingGlassIcon class="pointer-events-none absolute left-9 top-[1.85rem] h-5 w-5 text-slate-400" aria-hidden="true" />
                <input
                    id="nr1-new-campaign-search"
                    ref="searchInput"
                    v-model="term"
                    type="text"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="true"
                    aria-controls="nr1-new-campaign-list"
                    :aria-activedescendant="current ? optionId(current) : undefined"
                    autocomplete="off"
                    placeholder="Buscar empresa pelo nome"
                    class="h-11 w-full rounded-xl border border-slate-200 bg-white pl-11 pr-3 text-[15px] text-slate-900 focus:border-primary-border focus:outline-none focus:ring-2 focus:ring-primary-ring"
                    @keydown="onKeydown"
                />
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
                <p v-if="companies === undefined && !failed" class="px-2 py-6 text-center text-sm text-slate-600" role="status">Carregando empresas…</p>

                <div v-else-if="failed" class="px-2 py-6 text-center" role="alert">
                    <p class="text-sm text-slate-700">Não foi possível carregar as empresas.</p>
                    <button type="button" class="mt-3 rounded-xl bg-primary px-4 py-2 text-sm font-semibold text-primary-on hover:bg-primary-hover" @click="load">Tentar de novo</button>
                </div>

                <div v-else-if="!companies.length" class="px-2 py-8 text-center" data-testid="nr1-new-campaign-empty">
                    <p class="font-semibold text-slate-900">Nenhuma empresa com NR-1 ativo</p>
                    <p class="mt-1 text-sm text-slate-600">Ative a empresa e marque o módulo NR-1 na ficha dela.</p>
                    <Link :href="route('admin.companies.index')" class="mt-4 inline-block rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-ring">Ir para Clientes</Link>
                </div>

                <p v-else-if="!results.length" class="px-2 py-6 text-center text-sm text-slate-600" role="status">Nenhuma empresa encontrada para «{{ term.trim() }}».</p>

                <ul v-show="results.length" id="nr1-new-campaign-list" ref="list" role="listbox" aria-label="Empresas" class="space-y-1">
                    <li
                        v-for="(company, index) in results"
                        :id="optionId(company)"
                        :key="company.id"
                        role="option"
                        :aria-selected="index === active"
                        :aria-disabled="!company.href"
                        class="flex items-start gap-3 rounded-xl border px-3 py-2.5"
                        :class="[
                            company.origin ? `ui-origin--${company.origin.key}` : '',
                            index === active ? 'border-primary-border bg-brand-f3eaf9' : 'border-transparent',
                            company.href ? 'cursor-pointer' : 'cursor-not-allowed',
                        ]"
                        @mousemove="active = index"
                        @click="choose(company)"
                    >
                        <span
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-sm font-bold"
                            :class="[company.origin ? 'ui-origin-avatar' : '', company.href || company.managedBy ? '' : 'opacity-50']"
                            :style="company.origin ? null : monogram"
                            aria-hidden="true"
                        >
                            {{ initials(company.name) }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold" :class="company.href ? 'text-slate-900' : 'text-slate-500'">{{ company.name }}</span>
                            <span class="block text-xs text-slate-600">{{ company.campaigns ? campaignsLabel(company.campaigns) : 'Sem campanha' }}</span>
                            <span v-if="company.activeCampaign" class="mt-1 inline-block rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-200">Já tem campanha ativa</span>
                            <span v-if="company.managedBy" class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                <span class="ui-origin-badge">PASSEG</span>
                                {{ company.managedBy }}.
                            </span>
                            <span v-else-if="company.origin?.key === 'passeg'" class="mt-1 block">
                                <span class="ui-origin-badge">PASSEG</span>
                            </span>
                            <span v-if="company.noDepartments" class="mt-1 block text-xs text-amber-800">
                                <strong>Cadastre ao menos um setor.</strong>
                            </span>
                            <span v-else-if="!company.href && !company.managedBy" class="mt-1 block text-xs text-amber-800">
                                <strong>Sem modelo vinculado.</strong> Vincule um na ficha da empresa, em «Mapeamentos disponíveis».
                            </span>
                        </span>
                    </li>
                </ul>
            </div>

            <p v-if="current && current.noDepartments" class="border-t border-slate-100 px-5 py-3 text-sm">
                <Link :href="current.departmentsUrl" class="font-semibold text-primary-text underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-ring">Cadastrar setores de {{ current.name }}</Link>
            </p>
            <p v-else-if="current && !current.href" class="border-t border-slate-100 px-5 py-3 text-sm">
                <Link :href="current.companyUrl" class="font-semibold text-primary-text underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-ring">Abrir a ficha de {{ current.name }}</Link>
            </p>
        </div>
    </Modal>
</template>
