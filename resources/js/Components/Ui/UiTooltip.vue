<script setup>
import { placeTooltip } from '@/utils/tooltipPosition';
import { InformationCircleIcon } from '@heroicons/vue/20/solid';
import { nextTick, onBeforeUnmount, reactive, ref, useId } from 'vue';

/**
 * Explicação curta num balão flutuante, ancorado num botão (por padrão o ícone ⓘ). O balão vai para o <body>
 * (não ocupa espaço na página nem é cortado por contêiner com overflow), fica acima por padrão e inverte quando não
 * cabe. Abre com o mouse (após ~150 ms) e com o foco do teclado; fecha ao sair, ao perder o foco e com Esc. No
 * toque, abre e fecha tocando no botão e fecha ao tocar fora. role="tooltip" + aria-describedby no botão.
 */
const props = defineProps({
    /** Texto do balão. */
    text: { type: String, required: true },
    /** Nome acessível do botão (ex.: «Como é calculado: Lucro líquido»). */
    label: { type: String, required: true },
    placement: { type: String, default: 'top' },
});

const id = `ui-tooltip-${useId()}`;
const button = ref(null);
const bubble = ref(null);
const open = ref(false);
const pos = reactive({ top: 0, left: 0, arrow: 0, placement: props.placement, ready: false });
let timer = null;
let lastPointer = null;

const position = () => {
    if (!open.value || !button.value || !bubble.value) return;
    const anchor = button.value.getBoundingClientRect();
    const { offsetWidth: width, offsetHeight: height } = bubble.value;
    Object.assign(pos, placeTooltip(anchor, { width, height }, { width: window.innerWidth, height: window.innerHeight }, { preferred: props.placement }), { ready: true });
};

const onKey = (event) => { if (event.key === 'Escape') hide(); };
const onOutside = (event) => {
    if (!button.value?.contains(event.target) && !bubble.value?.contains(event.target)) hide();
};
const listen = (on) => {
    const method = on ? 'addEventListener' : 'removeEventListener';
    document[method]('keydown', onKey);
    document[method]('pointerdown', onOutside);
    window[method]('scroll', position, true);
    window[method]('resize', position);
};

const show = async (delay = 150) => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        if (open.value) return;
        pos.ready = false;
        open.value = true;
        listen(true);
        await nextTick();
        position();
    }, delay);
};
const hide = () => {
    clearTimeout(timer);
    if (!open.value) return;
    open.value = false;
    listen(false);
};

const onPointerEnter = (event) => { if (event.pointerType === 'mouse') show(); };
const onPointerLeave = (event) => { if (event.pointerType === 'mouse') hide(); };
const onPointerDown = (event) => { lastPointer = event.pointerType; };
/** Foco pelo teclado abre; o foco que vem de um toque fica por conta do clique. */
const onFocus = () => { if (!lastPointer) show(); };
const onBlur = () => { lastPointer = null; hide(); };
const onClick = () => {
    if (lastPointer && lastPointer !== 'mouse') {
        open.value ? hide() : show(0);
    } else {
        show(0);
    }
};

onBeforeUnmount(() => { clearTimeout(timer); listen(false); });
</script>

<template>
    <button
        ref="button"
        type="button"
        class="ui-tooltip-trigger"
        :aria-label="label"
        :aria-describedby="id"
        @pointerenter="onPointerEnter"
        @pointerleave="onPointerLeave"
        @pointerdown="onPointerDown"
        @focus="onFocus"
        @blur="onBlur"
        @click="onClick"
    >
        <slot><InformationCircleIcon class="h-4 w-4" aria-hidden="true" /></slot>
    </button>
    <Teleport to="body">
        <Transition name="ui-tooltip">
            <div
                v-show="open"
                :id="id"
                ref="bubble"
                role="tooltip"
                class="ui-tooltip"
                :data-placement="pos.placement"
                :style="{ top: `${pos.top}px`, left: `${pos.left}px`, visibility: pos.ready ? 'visible' : 'hidden', '--arrow': `${pos.arrow}px` }"
            >
                {{ text }}
                <span class="ui-tooltip__arrow" aria-hidden="true" />
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.ui-tooltip-trigger {
    display: inline-grid;
    place-items: center;
    flex: none;
    border-radius: 999px;
    color: rgb(var(--ui-muted));
    transition: color 0.15s;
}
.ui-tooltip-trigger:hover {
    color: rgb(var(--ui-primary));
}
.ui-tooltip-trigger:focus-visible {
    outline: 3px solid rgb(var(--ui-accent) / 0.55);
    outline-offset: 2px;
}

.ui-tooltip {
    position: fixed;
    z-index: 80;
    max-width: min(280px, calc(100vw - 16px));
    padding: 0.5rem 0.75rem;
    border-radius: var(--ui-radius-sm);
    background: rgb(var(--ui-deep));
    box-shadow: var(--ui-shadow);
    font-family: var(--ui-font);
    font-size: 0.8125rem;
    font-weight: 500;
    line-height: 1.4;
    color: rgb(var(--ui-on-primary));
    text-align: left;
    text-transform: none;
    letter-spacing: normal;
    white-space: normal;
    pointer-events: auto;
}
.ui-tooltip__arrow {
    position: absolute;
    width: 10px;
    height: 10px;
    background: inherit;
    transform: rotate(45deg);
}
.ui-tooltip[data-placement='top'] .ui-tooltip__arrow {
    bottom: -5px;
    left: calc(var(--arrow) - 5px);
}
.ui-tooltip[data-placement='bottom'] .ui-tooltip__arrow {
    top: -5px;
    left: calc(var(--arrow) - 5px);
}
.ui-tooltip[data-placement='right'] .ui-tooltip__arrow {
    left: -5px;
    top: calc(var(--arrow) - 5px);
}
.ui-tooltip[data-placement='left'] .ui-tooltip__arrow {
    right: -5px;
    top: calc(var(--arrow) - 5px);
}

.ui-tooltip-enter-active,
.ui-tooltip-leave-active {
    transition: opacity 0.15s ease, transform 0.15s ease;
}
.ui-tooltip-enter-from,
.ui-tooltip-leave-to {
    opacity: 0;
    transform: scale(0.96);
}
@media (prefers-reduced-motion: reduce) {
    .ui-tooltip-trigger,
    .ui-tooltip-enter-active,
    .ui-tooltip-leave-active {
        transition: none;
    }
    .ui-tooltip-enter-from,
    .ui-tooltip-leave-to {
        transform: none;
    }
}
</style>
