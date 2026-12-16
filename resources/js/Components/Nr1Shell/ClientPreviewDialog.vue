<script setup>
import { ComputerDesktopIcon, DevicePhoneMobileIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import EmptyState from './EmptyState.vue';
import Nr1Button from './Nr1Button.vue';
import Nr1SectionBody from './Nr1SectionBody.vue';
import ToastHost from './ToastHost.vue';
import { PREVIEW_UNPUBLISHED_MESSAGE, nextTabIndex, previewTabs } from './nr1Preview';

/**
 * «Ver como o cliente» (só Talents): modal quase em tela cheia com a seção montada pelo servidor como para o gestor da
 * empresa (rota nr1.preview, somente leitura) e renderizada pelas MESMAS telas (Nr1SectionBody em modo preview).
 * <dialog> nativo com showModal(): o resto da página fica inerte (foco preso), Esc fecha, aria-modal e título rotulado.
 */
const props = defineProps({
    links: { type: Object, required: true },
    menu: { type: Array, default: () => [] },
    current: { type: String, required: true },
    companyName: { type: String, default: '' },
    surveyTitle: { type: String, default: '' },
    // Título da barra (a Talents vendo um cliente da PASSEG usa «Painel publicado — somente leitura»).
    title: { type: String, default: 'Pré-visualização — visão do cliente' },
    // Aviso fixo do painel somente leitura de campanha de outro inquilino; substitui o aviso de «ainda não publicado».
    notice: { type: String, default: '' },
});

const dialog = ref(null);
const isOpen = ref(false);
const device = ref('desktop');
const plan = computed(() => previewTabs(props.links, props.menu, props.current));
const tabs = computed(() => plan.value.tabs);
const active = ref(plan.value.initial);
const cache = ref({});
const loading = ref(false);
const failed = ref(false);
const tabRefs = ref([]);

const data = computed(() => cache.value[active.value] ?? null);
const unpublished = computed(() => data.value !== null && data.value.published === false);

const load = async (key) => {
    if (!key || cache.value[key]) return;
    loading.value = true;
    failed.value = false;
    try {
        const url = tabs.value.find((tab) => tab.key === key)?.url;
        const response = await window.axios.get(url, { headers: { Accept: 'application/json' } });
        cache.value = { ...cache.value, [key]: response.data };
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
};

const open = async () => {
    // Sempre abre na seção atual e com dados novos.
    active.value = plan.value.initial;
    cache.value = {};
    isOpen.value = true;
    await nextTick();
    dialog.value?.showModal();
    lockPage();
    load(active.value);
};
const close = () => dialog.value?.close();
const onClose = () => {
    isOpen.value = false;
    unlockPage();
};

// Uma só barra de rolagem: o <dialog> não trava a página por trás; html e body ficam sem rolagem enquanto ele está aberto.
let pageOverflow = null;
function lockPage() {
    if (typeof document === 'undefined' || pageOverflow !== null) return;
    pageOverflow = [document.documentElement.style.overflow, document.body.style.overflow];
    document.documentElement.style.overflow = 'hidden';
    document.body.style.overflow = 'hidden';
}
function unlockPage() {
    if (typeof document === 'undefined' || pageOverflow === null) return;
    [document.documentElement.style.overflow, document.body.style.overflow] = pageOverflow;
    pageOverflow = null;
}
onBeforeUnmount(unlockPage);

// Nas abas, o rótulo curto (a sidebar continua com o nome completo da seção).
const TAB_LABELS = { resultados: 'Resultados' };
const tabLabel = (tab) => TAB_LABELS[tab.key] ?? tab.label;

const select = (key) => {
    active.value = key;
    load(key);
};
const onTabKey = (event, index) => {
    const next = nextTabIndex(index, tabs.value.length, event.key);
    if (next === index || next < 0) return;
    event.preventDefault();
    select(tabs.value[next].key);
    tabRefs.value[next]?.focus();
};

defineExpose({ open });
</script>

<template>
    <dialog ref="dialog" class="n1-preview" aria-modal="true" aria-labelledby="n1-preview-title" @close="onClose">
        <template v-if="isOpen">
            <header class="n1-preview-bar">
                <h2 id="n1-preview-title" class="n1-preview-title">
                    {{ title }}<span v-if="companyName"> · {{ companyName }}</span><span v-if="surveyTitle"> · {{ surveyTitle }}</span>
                </h2>
                <div class="n1-preview-tools">
                    <div class="n1-segmented" role="group" aria-label="Tamanho da tela">
                        <button type="button" class="n1-segmented-btn" :aria-pressed="String(device === 'desktop')" @click="device = 'desktop'">
                            <ComputerDesktopIcon class="n1-icon-sm" aria-hidden="true" />Desktop
                        </button>
                        <button type="button" class="n1-segmented-btn" :aria-pressed="String(device === 'mobile')" @click="device = 'mobile'">
                            <DevicePhoneMobileIcon class="n1-icon-sm" aria-hidden="true" />Celular
                        </button>
                    </div>
                    <Nr1Button variant="inverse" size="sm" @click="close"><XMarkIcon class="n1-icon-sm" aria-hidden="true" />Fechar</Nr1Button>
                </div>
            </header>

            <div class="n1-preview-tabs" role="tablist" aria-label="Seções do painel do cliente">
                <button
                    v-for="(tab, index) in tabs"
                    :id="`n1-preview-tab-${tab.key}`"
                    :key="tab.key"
                    :ref="(el) => (tabRefs[index] = el)"
                    type="button"
                    role="tab"
                    class="n1-tab"
                    :class="{ on: active === tab.key }"
                    :aria-selected="String(active === tab.key)"
                    aria-controls="n1-preview-panel"
                    :tabindex="active === tab.key ? 0 : -1"
                    @click="select(tab.key)"
                    @keydown="onTabKey($event, index)"
                >
                    {{ tabLabel(tab) }}
                </button>
            </div>

            <div id="n1-preview-panel" class="n1-preview-stage" role="tabpanel" :aria-labelledby="`n1-preview-tab-${active}`" :aria-busy="loading ? 'true' : 'false'">
                <div class="n1-preview-viewport" :class="{ 'is-phone': device === 'mobile' }">
                    <p v-if="notice" class="n1-notice n1-stack" role="status" data-preview-notice>{{ notice }}.</p>
                    <p v-else-if="unpublished" class="n1-notice warn n1-stack" role="status" data-preview-unpublished>{{ PREVIEW_UNPUBLISHED_MESSAGE }}</p>

                    <div v-if="loading && !data" class="n1-preview-loading" role="status">Carregando a visão do cliente…</div>
                    <EmptyState v-else-if="failed" title="Não foi possível carregar a prévia" text="Feche e abra de novo. Se persistir, recarregue a página." />
                    <EmptyState v-else-if="data?.unavailable" title="Seção indisponível para o cliente" :text="data.unavailable" />
                    <!-- Container próprio: no «Celular», o layout responde aos ~390px do quadro, como no aparelho. -->
                    <div v-else-if="data?.section" class="n1-cq">
                        <Nr1SectionBody :key="active" preview :section="data.section" :context="data.context" :menu="data.menu" />
                    </div>
                </div>
            </div>

            <ToastHost />
        </template>
    </dialog>
</template>
