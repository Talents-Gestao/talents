<script setup>
import { lockBackgroundScroll, unlockBackgroundScroll } from '@/utils/lockBackgroundScroll';
import { XMarkIcon } from '@heroicons/vue/24/outline';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

/** Gaveta lateral do DRE, sobre um <dialog> modal (as confirmações abrem por cima dela). */
const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, required: true },
});
const emit = defineEmits(['close']);

const dialog = ref(null);
let locked = false;
const release = () => {
    if (locked) unlockBackgroundScroll();
    locked = false;
};
watch(() => props.show, async (show) => {
    await nextTick();
    if (show) {
        if (!locked) lockBackgroundScroll();
        locked = true;
        if (!dialog.value?.open) dialog.value?.showModal();
    } else {
        release();
        dialog.value?.close();
    }
}, { immediate: true });
onBeforeUnmount(release);
</script>

<template>
    <dialog
        ref="dialog"
        class="m-0 ml-auto h-full max-h-full w-full max-w-md bg-white p-0 shadow-2xl backdrop:bg-slate-900/40"
        :aria-label="title"
        @cancel.prevent="emit('close')"
        @click.self="emit('close')"
    >
        <div v-if="show" class="flex h-full flex-col">
            <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
                <button type="button" class="rounded-lg p-1.5 text-slate-600 hover:bg-slate-100" aria-label="Fechar" @click="emit('close')">
                    <XMarkIcon class="h-5 w-5" aria-hidden="true" />
                </button>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-3">
                <slot />
            </div>
        </div>
    </dialog>
</template>
