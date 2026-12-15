<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { shouldCloseOnBackdropClick } from '@/utils/backdropCloseGesture';
import { lockBackgroundScroll, unlockBackgroundScroll } from '@/utils/lockBackgroundScroll';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    maxWidth: {
        type: String,
        default: '2xl',
    },
    closeable: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close']);
const dialog = ref();
const showSlot = ref(props.show);
const backdropPointerDown = ref(false);
const holdsScrollLock = ref(false);

const acquireScrollLock = () => {
    if (holdsScrollLock.value) {
        return;
    }
    lockBackgroundScroll();
    holdsScrollLock.value = true;
};

const releaseScrollLock = () => {
    if (!holdsScrollLock.value) {
        return;
    }
    unlockBackgroundScroll();
    holdsScrollLock.value = false;
};

watch(
    () => props.show,
    (show) => {
        if (show) {
            acquireScrollLock();
            showSlot.value = true;
            backdropPointerDown.value = false;

            nextTick(() => {
                dialog.value?.showModal();
            });
        } else {
            releaseScrollLock();
            backdropPointerDown.value = false;

            // Só fecha se continuar fechado: aberto de novo dentro dos 200 ms, o fechamento atrasado o derrubaria.
            setTimeout(() => {
                if (props.show) {
                    return;
                }
                dialog.value?.close();
                showSlot.value = false;
            }, 200);
        }
    },
    { immediate: true },
);

const close = () => {
    if (props.closeable) {
        emit('close');
    }
};

const onBackdropPointerDown = () => {
    backdropPointerDown.value = true;
};

const onPanelPointerDown = () => {
    backdropPointerDown.value = false;
};

const onBackdropClick = () => {
    const startedOnBackdrop = backdropPointerDown.value;
    backdropPointerDown.value = false;

    if (shouldCloseOnBackdropClick(startedOnBackdrop, true)) {
        close();
    }
};

const onDialogCancel = (e) => {
    e.preventDefault();
    close();
};

const closeOnEscape = (e) => {
    if (e.key === 'Escape') {
        e.preventDefault();

        if (props.show) {
            close();
        }
    }
};

onMounted(() => {
    document.addEventListener('keydown', closeOnEscape);
    dialog.value?.addEventListener('cancel', onDialogCancel);
});

onUnmounted(() => {
    document.removeEventListener('keydown', closeOnEscape);
    dialog.value?.removeEventListener('cancel', onDialogCancel);
    releaseScrollLock();
});

const maxWidthClass = computed(() => {
    return {
        sm: 'sm:max-w-sm',
        md: 'sm:max-w-md',
        lg: 'sm:max-w-lg',
        xl: 'sm:max-w-xl',
        '2xl': 'sm:max-w-2xl',
        '3xl': 'sm:max-w-3xl',
        '4xl': 'sm:max-w-4xl',
        '5xl': 'sm:max-w-5xl',
        '6xl': 'sm:max-w-6xl',
        '7xl': 'sm:max-w-7xl',
    }[props.maxWidth];
});
</script>

<template>
    <dialog
        class="z-50 m-0 h-full max-h-full w-full max-w-full overflow-hidden bg-transparent p-0 backdrop:bg-transparent"
        ref="dialog"
    >
        <div
            class="fixed inset-0 z-50 flex items-center justify-center overflow-hidden overscroll-none px-4 py-6 sm:px-0"
        >
            <Transition
                enter-active-class="ease-out duration-300"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="ease-in duration-200"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-show="show"
                    class="fixed inset-0 transform transition-all"
                    @mousedown="onBackdropPointerDown"
                    @click="onBackdropClick"
                >
                    <div
                        class="absolute inset-0 bg-[rgb(var(--ui-deep)/0.55)] backdrop-blur-[2px]"
                    />
                </div>
            </Transition>

            <Transition
                enter-active-class="ease-out duration-300"
                enter-from-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                enter-to-class="opacity-100 translate-y-0 sm:scale-100"
                leave-active-class="ease-in duration-200"
                leave-from-class="opacity-100 translate-y-0 sm:scale-100"
                leave-to-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
            >
                <div
                    v-show="show"
                    class="relative max-h-full w-full transform overflow-hidden rounded-3xl bg-white shadow-lg transition-all sm:mx-auto"
                    :class="maxWidthClass"
                    @mousedown="onPanelPointerDown"
                >
                    <slot v-if="showSlot" />
                </div>
            </Transition>
        </div>
    </dialog>
</template>
