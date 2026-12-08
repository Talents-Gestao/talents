<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, inject } from 'vue';

const props = defineProps({
    href: {
        type: String,
        required: true,
    },
    /** Destino fora do Inertia (ex.: a home estática): navegação completa com <a>. */
    fullReload: {
        type: Boolean,
        default: false,
    },
    collapsed: {
        type: Boolean,
        default: false,
    },
    isolatedIcon: {
        type: Boolean,
        default: false,
    },
    iconSrc: {
        type: String,
        default: '/images/logo.png',
    },
    brandTitle: {
        type: String,
        default: 'Talents',
    },
    brandSubtitle: {
        type: String,
        default: 'GESTÃO DE PESSOAS',
    },
    accentColor: {
        type: String,
        default: '',
    },
    /** Logo horizontal da empresa (portal white-label): até 160×40 px, sem o nome ao lado; recolhida, o logo reduzido. */
    wideLogo: {
        type: Boolean,
        default: false,
    },
});

const closeMobileSidebar = inject('closeMobileSidebar', null);

const onNavigate = () => {
    if (typeof closeMobileSidebar === 'function') {
        closeMobileSidebar();
    }
};

const linkTag = computed(() => (props.fullReload ? 'a' : Link));
</script>

<template>
    <component
        :is="linkTag"
        v-if="wideLogo"
        :href="href"
        class="group flex h-12 w-full min-w-0 cursor-pointer items-center overflow-hidden rounded-xl px-1 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-500/40"
        :title="brandTitle"
        :aria-label="`Ir para a home de ${brandTitle}`"
        @click="onNavigate"
    >
        <img
            :src="iconSrc"
            :alt="brandTitle"
            class="block h-10 object-contain object-left transition-[max-width] duration-200"
            :class="collapsed ? 'max-w-[2.7rem]' : 'max-w-[160px]'"
        />
    </component>
    <component
        :is="linkTag"
        v-else
        :href="href"
        class="group flex h-10 w-full min-w-0 cursor-pointer items-center overflow-hidden rounded-xl transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-500/40"
        :title="collapsed ? brandTitle : undefined"
        :aria-label="`Ir para a home de ${brandTitle}`"
        @click="onNavigate"
    >
        <span
            :class="isolatedIcon ? 'flex h-10 w-[2.7rem] items-center justify-center' : 'relative h-10 w-[2.7rem] overflow-hidden'"
            class="shrink-0"
            aria-hidden="true"
        >
            <img
                v-if="iconSrc"
                :src="iconSrc"
                alt=""
                :class="isolatedIcon ? 'block h-10 w-10 object-contain' : 'block h-10 w-[6.375rem]'"
            />
            <!-- Inquilino sem logo cadastrada: a inicial do nome no lugar do ícone. -->
            <span
                v-else
                class="flex h-10 w-10 items-center justify-center rounded-xl bg-talents-700 text-base font-bold text-white"
                :style="accentColor ? { backgroundColor: accentColor } : undefined"
            >
                {{ brandTitle.charAt(0).toUpperCase() }}
            </span>
        </span>

        <Transition name="fade">
            <span
                v-if="!collapsed"
                class="ml-3 min-w-0 whitespace-nowrap leading-none"
            >
                <span
                    class="block truncate text-base font-semibold tracking-tight text-talents-800"
                    :style="accentColor ? { color: accentColor } : undefined"
                >
                    {{ brandTitle }}
                </span>
                <span
                    v-if="brandSubtitle"
                    class="mt-0.5 block truncate text-[10px] font-semibold uppercase tracking-[0.16em] text-slate-400"
                >
                    {{ brandSubtitle }}
                </span>
            </span>
        </Transition>
    </component>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 100ms ease-in-out;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
