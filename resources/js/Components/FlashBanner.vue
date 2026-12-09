<script setup>
/**
 * Mensagens flash no topo da tela (sucesso, alerta e erro), com ícone. Somem em ~8 s e podem ser fechadas.
 * Cada nova mensagem do servidor reaparece (a página Inertia troca as props a cada visita).
 */
import { usePage } from '@inertiajs/vue3';
import { CheckCircleIcon, ExclamationTriangleIcon, XCircleIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    timeoutMs: { type: Number, default: 8000 },
});

const page = usePage();
const KINDS = {
    success: { icon: CheckCircleIcon, box: 'border-emerald-200 bg-emerald-50 text-emerald-900', iconClass: 'text-emerald-600', role: 'status' },
    warning: { icon: ExclamationTriangleIcon, box: 'border-amber-200 bg-amber-50 text-amber-900', iconClass: 'text-amber-600', role: 'alert' },
    error: { icon: XCircleIcon, box: 'border-rose-200 bg-rose-50 text-rose-900', iconClass: 'text-rose-600', role: 'alert' },
};

const messages = computed(() => Object.keys(KINDS)
    .map((kind) => ({ kind, text: page.props.flash?.[kind] }))
    .filter((m) => m.text));

const hidden = ref(new Set());
let timer = null;

watch(messages, () => {
    hidden.value = new Set();
    clearTimeout(timer);
    if (messages.value.length) {
        timer = setTimeout(() => {
            hidden.value = new Set(messages.value.map((m) => m.kind));
        }, props.timeoutMs);
    }
}, { immediate: true });

onBeforeUnmount(() => clearTimeout(timer));

const close = (kind) => {
    hidden.value = new Set([...hidden.value, kind]);
};
</script>

<template>
    <TransitionGroup name="flash" tag="div" class="space-y-2" data-testid="flash-banner">
        <div
            v-for="m in messages.filter((x) => !hidden.has(x.kind))"
            :key="m.kind + m.text"
            class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm"
            :class="KINDS[m.kind].box"
            :role="KINDS[m.kind].role"
        >
            <component :is="KINDS[m.kind].icon" class="mt-0.5 h-5 w-5 shrink-0" :class="KINDS[m.kind].iconClass" aria-hidden="true" />
            <p class="flex-1">{{ m.text }}</p>
            <button type="button" class="-m-1 rounded p-1 opacity-70 hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-current" aria-label="Fechar mensagem" @click="close(m.kind)">
                <XMarkIcon class="h-4 w-4" aria-hidden="true" />
            </button>
        </div>
    </TransitionGroup>
</template>

<style scoped>
.flash-enter-active,
.flash-leave-active {
    transition: opacity 250ms ease, transform 250ms ease;
}
.flash-enter-from,
.flash-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
@media (prefers-reduced-motion: reduce) {
    .flash-enter-active,
    .flash-leave-active {
        transition: none;
    }
}
</style>
