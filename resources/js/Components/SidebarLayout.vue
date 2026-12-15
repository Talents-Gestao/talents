<script setup>
import AppTopBar from '@/Components/AppTopBar.vue';
import NewsFeedDrawer from '@/Components/NewsFeedDrawer.vue';
import NoticeArrivalToast from '@/Components/NoticeArrivalToast.vue';
import NoticeBellDropdown from '@/Components/NoticeBellDropdown.vue';
import { Bars3Icon, ChevronDownIcon, ChevronUpIcon, MapPinIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    provide,
    ref,
    useSlots,
    watch,
} from 'vue';

const LABELS_SHOW_DELAY_MS = 80;
const WIDTH_COLLAPSE_START_MS = 120;
const SIDEBAR_PINNED_KEY = 'talents.sidebar.pinned';

defineProps({
    shellClass: {
        type: String,
        default: 'app-shell',
    },
    showTopBar: {
        type: Boolean,
        default: true,
    },
    topBarTitle: {
        type: String,
        default: '',
    },
    topBarShowActions: {
        type: Boolean,
        default: true,
    },
    shellStyle: {
        type: Object,
        default: null,
    },
});

const slots = useSlots();

const readPinnedPreference = () => {
    try {
        return window.localStorage.getItem(SIDEBAR_PINNED_KEY) === '1';
    } catch {
        return false;
    }
};

const pinned = ref(false);
const asideHovered = ref(false);
const labelsVisible = ref(false);
const mobileOpen = ref(false);

const navEl = ref(null);
const canScrollMore = ref(false);
const canScrollUp = ref(false);

let showLabelsTimer = null;
let hideWidthTimer = null;
let navResizeObserver = null;
let navMutationObserver = null;

const clearSidebarTimers = () => {
    if (showLabelsTimer) {
        clearTimeout(showLabelsTimer);
        showLabelsTimer = null;
    }
    if (hideWidthTimer) {
        clearTimeout(hideWidthTimer);
        hideWidthTimer = null;
    }
};

const applyPinnedState = (isPinned) => {
    clearSidebarTimers();
    if (isPinned) {
        asideHovered.value = true;
        labelsVisible.value = true;
        return;
    }
    if (mobileOpen.value) {
        return;
    }
    labelsVisible.value = false;
    asideHovered.value = false;
};

const togglePinned = () => {
    pinned.value = !pinned.value;
    try {
        window.localStorage.setItem(SIDEBAR_PINNED_KEY, pinned.value ? '1' : '0');
    } catch {
        // Preferência local é opcional.
    }
    applyPinnedState(pinned.value);
    nextTick(updateScrollHints);
};

const updateScrollHints = () => {
    const el = navEl.value;
    if (!el) {
        canScrollMore.value = false;
        canScrollUp.value = false;
        return;
    }

    const overflow = el.scrollHeight - el.clientHeight > 2;
    const atTop = el.scrollTop <= 2;
    const atBottom = el.scrollTop + el.clientHeight >= el.scrollHeight - 2;
    canScrollUp.value = overflow && !atTop;
    canScrollMore.value = overflow && !atBottom;
};

const scrollNavBy = (direction) => {
    const el = navEl.value;
    if (!el) {
        return;
    }
    const delta = Math.max(120, Math.round(el.clientHeight * 0.55));
    el.scrollBy({ top: direction === 'up' ? -delta : delta, behavior: 'smooth' });
};

const onAsideEnter = () => {
    if (pinned.value) {
        return;
    }
    clearSidebarTimers();
    asideHovered.value = true;
    showLabelsTimer = setTimeout(() => {
        labelsVisible.value = true;
        nextTick(updateScrollHints);
    }, LABELS_SHOW_DELAY_MS);
};

const onAsideLeave = () => {
    if (pinned.value || mobileOpen.value) {
        return;
    }
    clearSidebarTimers();
    labelsVisible.value = false;
    hideWidthTimer = setTimeout(() => {
        asideHovered.value = false;
        nextTick(updateScrollHints);
    }, WIDTH_COLLAPSE_START_MS);
};

onMounted(() => {
    pinned.value = readPinnedPreference();
    if (pinned.value) {
        applyPinnedState(true);
    }

    const el = navEl.value;
    if (!el) {
        return;
    }

    if (typeof ResizeObserver !== 'undefined') {
        navResizeObserver = new ResizeObserver(() => updateScrollHints());
        navResizeObserver.observe(el);
    }

    if (typeof MutationObserver !== 'undefined') {
        navMutationObserver = new MutationObserver(() => updateScrollHints());
        navMutationObserver.observe(el, { childList: true, subtree: true });
    }

    nextTick(updateScrollHints);
});

onBeforeUnmount(() => {
    clearSidebarTimers();
    navResizeObserver?.disconnect();
    navMutationObserver?.disconnect();
});

watch(mobileOpen, (open) => {
    clearSidebarTimers();
    if (open) {
        asideHovered.value = true;
        labelsVisible.value = true;
        nextTick(updateScrollHints);
        return;
    }
    if (pinned.value) {
        applyPinnedState(true);
        nextTick(updateScrollHints);
        return;
    }
    labelsVisible.value = false;
    asideHovered.value = false;
    nextTick(updateScrollHints);
});

const collapsed = computed(() => {
    if (mobileOpen.value || pinned.value) {
        return false;
    }
    return !labelsVisible.value;
});

watch(collapsed, (isCollapsed) => {
    // Garante que todos os grupos fecham ao recolher (labels some / barra encolhe).
    if (isCollapsed) {
        openNavGroupId.value = null;
    }
    nextTick(updateScrollHints);
});

const asideWide = computed(() => pinned.value || asideHovered.value || mobileOpen.value);
const compact = computed(() => !asideWide.value && !mobileOpen.value);

const closeMobileSidebar = () => {
    mobileOpen.value = false;
};

provide('closeMobileSidebar', closeMobileSidebar);
provide('sidebarCompact', compact);

/** Acordeão: no máximo um SidebarNavGroup aberto de cada vez. */
const openNavGroupId = ref(null);
provide('sidebarNavAccordion', {
    openGroupId: openNavGroupId,
    setOpenGroup(id) {
        openNavGroupId.value = id;
    },
    clearOpenGroup(id) {
        if (openNavGroupId.value === id) {
            openNavGroupId.value = null;
        }
    },
});

watch(openNavGroupId, () => {
    // Aguarda animação de max-height do submenu (~200ms).
    window.setTimeout(() => updateScrollHints(), 220);
});

const asideWidthClass = computed(() => (asideWide.value ? 'lg:w-64' : 'lg:w-16'));

const asideTransformClass = computed(() =>
    mobileOpen.value ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
);

const sidebarTransitionClass =
    'transition-[width,transform] duration-[240ms] ease-in-out';

const mainTransitionClass =
    'transition-[margin-left] duration-[240ms] ease-in-out';

const mainMarginClass = computed(() =>
    asideWide.value
        ? 'lg:ml-[calc(1rem+16rem+1rem)]'
        : 'lg:ml-[calc(1rem+4rem+1rem)]',
);

const hasAside = computed(() => Boolean(slots.aside));

const pinButtonTitle = computed(() =>
    pinned.value ? 'Desafixar menu' : 'Fixar menu',
);
</script>

<template>
    <div :class="shellClass" :style="shellStyle">
        <a
            href="#conteudo-principal"
            data-skip-link
            class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-xl focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-talents-800 focus:shadow-lg focus:outline-none focus:ring-2 focus:ring-talents-500"
        >
            Pular para o conteúdo
        </a>
        <div
            v-show="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-sm transition-opacity duration-300 lg:hidden"
            aria-hidden="true"
            @click="closeMobileSidebar"
        />

        <aside
            data-shell-sidebar
            :class="[
                asideWidthClass,
                asideTransformClass,
                sidebarTransitionClass,
                'fixed z-50 flex w-full flex-col overflow-hidden border border-white/80 bg-white shadow-shell ring-1 ring-slate-200/40 will-change-[width,transform] lg:bg-white/95',
                'inset-y-0 left-0 max-h-screen rounded-none lg:inset-auto lg:left-4 lg:top-4 lg:h-[calc(100vh-2rem)] lg:max-h-[calc(100vh-2rem)] lg:rounded-3xl lg:shadow-shell',
            ]"
            @mouseenter="onAsideEnter"
            @mouseleave="onAsideLeave"
        >
            <div class="flex h-full min-h-0 flex-col lg:overflow-visible">
                <div
                    class="flex min-h-[3.25rem] shrink-0 items-center gap-1 border-b border-slate-200/70 px-2 py-3 sm:px-3"
                >
                    <div class="min-w-0 flex-1">
                        <slot name="logo" :collapsed="collapsed" :compact="compact" />
                    </div>
                    <button
                        type="button"
                        class="inline-flex shrink-0 items-center justify-center rounded-full p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-talents-500/30 lg:hidden"
                        aria-label="Fechar menu"
                        @click="closeMobileSidebar"
                    >
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                    <button
                        v-if="!collapsed"
                        type="button"
                        class="hidden shrink-0 items-center justify-center rounded-lg p-1.5 transition focus:outline-none focus:ring-2 focus:ring-talents-500/40 lg:inline-flex"
                        :class="
                            pinned
                                ? 'bg-talents-50 text-talents-700 hover:bg-talents-100'
                                : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'
                        "
                        :title="pinButtonTitle"
                        :aria-label="pinButtonTitle"
                        :aria-pressed="pinned"
                        @click="togglePinned"
                    >
                        <MapPinIcon class="h-4 w-4" :class="pinned ? 'fill-talents-600/20' : ''" />
                    </button>
                </div>

                <div class="relative min-h-0 flex-1">
                    <nav
                        ref="navEl"
                        aria-label="Menu principal"
                        class="h-full overflow-y-auto overflow-x-hidden overscroll-y-contain py-4 scrollbar-none"
                        @scroll.passive="updateScrollHints"
                    >
                        <div class="flex flex-col gap-0.5 px-2">
                            <slot name="navigation" :collapsed="collapsed" :compact="compact" />
                        </div>
                    </nav>

                    <!-- Hint: há itens acima -->
                    <div
                        class="pointer-events-none absolute inset-x-0 top-0 z-10 flex flex-col items-center transition-opacity duration-200"
                        :class="canScrollUp ? 'opacity-100' : 'opacity-0'"
                        aria-hidden="true"
                    >
                        <div class="h-8 w-full bg-gradient-to-b from-white via-white/90 to-transparent" />
                        <button
                            v-if="canScrollUp"
                            type="button"
                            class="pointer-events-auto -mt-6 inline-flex h-6 w-6 items-center justify-center rounded-full border border-slate-200/90 bg-white text-talents-700 shadow-sm transition hover:bg-talents-50 hover:text-talents-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-400/50"
                            aria-label="Rolar menu para cima"
                            @click="scrollNavBy('up')"
                        >
                            <ChevronUpIcon class="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <!-- Hint: há itens abaixo -->
                    <div
                        class="pointer-events-none absolute inset-x-0 bottom-0 z-10 flex flex-col items-center justify-end transition-opacity duration-200"
                        :class="canScrollMore ? 'opacity-100' : 'opacity-0'"
                        aria-hidden="true"
                    >
                        <div class="relative flex w-full flex-col items-center">
                            <button
                                v-if="canScrollMore"
                                type="button"
                                class="pointer-events-auto absolute bottom-3 z-[1] inline-flex h-6 w-6 items-center justify-center rounded-full border border-slate-200/90 bg-white text-talents-700 shadow-sm transition hover:bg-talents-50 hover:text-talents-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-400/50"
                                aria-label="Rolar menu para baixo"
                                @click="scrollNavBy('down')"
                            >
                                <ChevronDownIcon class="h-3.5 w-3.5" />
                            </button>
                            <div class="h-10 w-full bg-gradient-to-t from-white via-white/95 to-transparent" />
                        </div>
                    </div>
                </div>

                <div class="shrink-0 overflow-hidden border-t border-slate-200/70 px-2 py-2">
                    <slot name="user" :collapsed="collapsed" :compact="compact" />
                </div>
            </div>
        </aside>

        <div data-shell-column :class="['flex min-h-screen flex-1 flex-col', mainTransitionClass, mainMarginClass]">
            <div
                class="app-shell-panel mx-3 mb-4 mt-0 flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden shadow-shell-inner sm:mx-4 lg:mx-4 lg:mb-6 lg:mt-4 lg:min-h-[calc(100vh-2rem)]"
            >
                <div
                    data-shell-mobilebar
                    class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-3 border-b border-slate-200/60 bg-white/90 px-4 backdrop-blur-md lg:hidden"
                >
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-xl p-2 text-slate-700 transition hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-talents-500/40"
                        @click="mobileOpen = true"
                    >
                        <span class="sr-only">Abrir menu</span>
                        <Bars3Icon class="h-6 w-6" />
                    </button>
                    <span class="text-sm font-semibold tracking-tight text-slate-900">Menu</span>
                    <div class="ml-auto flex items-center gap-0.5">
                        <!-- Ações da página no celular (Teleport para #app-header-actions-mobile): vazio por padrão. -->
                        <div id="app-header-actions-mobile" class="flex items-center empty:hidden" />
                        <NewsFeedDrawer />
                        <NoticeBellDropdown />
                    </div>
                </div>

                <slot v-if="$slots.topbar" name="topbar" />
                <AppTopBar
                    v-else-if="showTopBar"
                    data-shell-topbar
                    class="hidden lg:flex"
                    :title="topBarTitle"
                    :show-actions="topBarShowActions"
                />

                <header
                    v-if="$slots.header"
                    class="ui-header-zone shrink-0 border-b border-slate-200/50 bg-white/60 px-4 py-4 backdrop-blur-sm sm:px-6 sm:py-5 lg:px-8"
                >
                    <div class="ui-header-auto"><slot name="header" /></div>
                </header>

                <div data-shell-main-row class="flex min-h-0 flex-1 flex-col overflow-hidden lg:flex-row">
                    <main
                        id="conteudo-principal"
                        tabindex="-1"
                        scroll-region
                        class="app-shell-main-scroll min-h-0 flex-1 overflow-y-auto px-4 py-6 focus:outline-none sm:px-6 lg:px-8 lg:py-8"
                    >
                        <slot />
                    </main>

                    <aside
                        v-if="hasAside"
                        class="shrink-0 border-t border-slate-200/50 bg-slate-50/40 px-4 py-5 backdrop-blur-sm lg:w-80 lg:border-l lg:border-t-0 lg:px-5"
                    >
                        <slot name="aside" />
                    </aside>
                </div>
            </div>
        </div>
        <NoticeArrivalToast />
    </div>
</template>
