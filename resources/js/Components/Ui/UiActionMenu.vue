<script setup>
import { EllipsisVerticalIcon } from '@heroicons/vue/24/outline';
import { computed, nextTick, onBeforeUnmount, reactive, ref } from 'vue';

/**
 * Menu de ações de uma linha (kebab ⋮): botão de ícone e lista de ações com ícone e texto.
 * Item: { key, label, icon?, onSelect, danger?, disabled? }. Ações destrutivas (`danger`) ficam por último, em vermelho,
 * depois de um divisor; a confirmação continua com quem chama.
 *
 * Posição: `fixed`, calculada pelo botão, para não ser cortada por rolagem nem por gaveta. Não usa teleport de propósito:
 * dentro de um <dialog> modal (camada superior), um menu levado ao <body> ficaria atrás dele. Fica no mesmo lugar do DOM
 * e herda os tokens do inquilino. Fecha ao clicar fora, com Esc (sem fechar a gaveta), Tab, rolagem e ao escolher.
 * Teclado: setas, Home/End e Enter/Espaço.
 */
const props = defineProps({
    items: { type: Array, required: true },
    /** Rótulo acessível do botão, ex.: «Ações de Receita NR-1». */
    label: { type: String, required: true },
});

const open = ref(false);
const root = ref(null);
const trigger = ref(null);
const menu = ref(null);
const position = reactive({ top: 0, left: 0 });
const menuId = `ui-action-menu-${Math.random().toString(36).slice(2, 9)}`;
const WIDTH = 208;
const GAP = 4;
const MARGIN = 8;

const regular = computed(() => props.items.filter((item) => !item.danger));
const danger = computed(() => props.items.filter((item) => item.danger));

const entries = () => [...(menu.value?.querySelectorAll('[role="menuitem"]:not([disabled])') ?? [])];

function place() {
    const rect = trigger.value?.getBoundingClientRect();
    if (!rect) return;
    const height = menu.value?.offsetHeight ?? 0;
    const below = rect.bottom + GAP;
    const fitsBelow = below + height <= window.innerHeight - MARGIN;
    position.top = fitsBelow ? below : Math.max(MARGIN, rect.top - GAP - height);
    position.left = Math.min(Math.max(MARGIN, rect.right - WIDTH), window.innerWidth - WIDTH - MARGIN);
}

function onOutside(event) {
    if (root.value && !root.value.contains(event.target)) close();
}
function onViewportChange(event) {
    if (event?.type === 'scroll' && menu.value?.contains(event.target)) return;
    close();
}
function listen(on) {
    const method = on ? 'addEventListener' : 'removeEventListener';
    document[method]('pointerdown', onOutside, true);
    window[method]('scroll', onViewportChange, true);
    window[method]('resize', onViewportChange);
}

async function show() {
    open.value = true;
    listen(true);
    await nextTick();
    place();
    entries()[0]?.focus();
}
function close(returnFocus = false) {
    if (!open.value) return;
    open.value = false;
    listen(false);
    if (returnFocus) trigger.value?.focus();
}
const toggle = () => (open.value ? close() : show());

function onKeydown(event) {
    if (!open.value) {
        if (event.key === 'ArrowDown' && event.target === trigger.value) {
            event.preventDefault();
            show();
        }
        return;
    }
    if (event.key === 'Escape') {
        // Sem isto o Esc também fecharia a gaveta (<dialog>) inteira.
        event.preventDefault();
        event.stopPropagation();
        close(true);
        return;
    }
    if (event.key === 'Tab') {
        close();
        return;
    }
    const list = entries();
    if (!list.length) return;
    const index = list.indexOf(document.activeElement);
    const moves = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: list.length - 1 };
    if (!(event.key in moves)) return;
    event.preventDefault();
    list[(moves[event.key] + list.length) % list.length].focus();
}

function select(item) {
    close(true);
    item.onSelect?.();
}

onBeforeUnmount(() => listen(false));

const itemClass = (item) => [
    'flex min-h-[40px] w-full items-center gap-2.5 px-3 py-2 text-left text-sm font-medium transition focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none',
    item.danger
        ? 'text-rose-700 hover:bg-rose-50 focus-visible:bg-rose-50'
        : 'text-slate-700 hover:bg-slate-50 focus-visible:bg-talents-50 focus-visible:text-talents-800',
];
</script>

<template>
    <div ref="root" class="relative inline-flex shrink-0" @keydown="onKeydown">
        <button
            ref="trigger"
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-500 motion-reduce:transition-none"
            :class="{ 'bg-slate-100 text-slate-900': open }"
            :aria-label="label"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-controls="menuId"
            @click="toggle"
        >
            <EllipsisVerticalIcon class="h-5 w-5" aria-hidden="true" />
        </button>

        <div
            v-if="open"
            :id="menuId"
            ref="menu"
            role="menu"
            :aria-label="label"
            class="fixed z-50 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg"
            :style="{ top: `${position.top}px`, left: `${position.left}px`, width: `${WIDTH}px` }"
        >
            <button v-for="item in regular" :key="item.key" type="button" role="menuitem" tabindex="-1" :disabled="item.disabled" :class="itemClass(item)" @click="select(item)">
                <component :is="item.icon" v-if="item.icon" class="h-4 w-4 shrink-0 text-slate-500" aria-hidden="true" />
                {{ item.label }}
            </button>
            <div v-if="danger.length && regular.length" class="my-1 border-t border-slate-100" role="separator" />
            <button v-for="item in danger" :key="item.key" type="button" role="menuitem" tabindex="-1" :disabled="item.disabled" :class="itemClass(item)" @click="select(item)">
                <component :is="item.icon" v-if="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
                {{ item.label }}
            </button>
        </div>
    </div>
</template>
