<script setup>
import BackLink from '@/Components/BackLink.vue';

defineProps({
    backHref: { type: String, required: true },
    backLabel: { type: String, default: 'Voltar' },
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** Em create/edit, false = voltar pela hierarquia (backHref), não pelo histórico. */
    preferHistory: { type: Boolean, default: false },
    /** Ações em linha própria, para o título não ser espremido quando a barra lateral abre. */
    stackActions: { type: Boolean, default: false },
});
</script>

<template>
    <div class="ui-banner ui-banner--compact" :class="stackActions ? 'flex-col items-stretch' : ''">
        <div class="ui-banner__text">
            <BackLink :href="backHref" :label="backLabel" :prefer-history="preferHistory" class="ui-banner__back" />
            <h2 class="ui-banner__title text-balance">{{ title }}</h2>
            <p v-if="subtitle" class="ui-banner__subtitle text-pretty">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.trailing" class="ui-banner__actions"><slot name="trailing" /></div>
    </div>
</template>
