<script setup>
/**
 * Título de seção do painel NR-1 (padrão único): título, subtítulo opcional, ícone opcional e área de ações à direita.
 * Tamanho, peso, respiro e cores vêm dos tokens de .nr1-shell (nr1-shell.css); nada de estilo solto no uso.
 * Slots: `title` (complemento junto ao título, ex.: Nr1HelpTip), `actions` (pílulas, botões) e `subtitle`.
 */
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    icon: { type: [Object, Function], default: null },
    id: { type: String, default: null },
    level: { type: Number, default: 2 },
});
</script>

<template>
    <div class="n1-section-head">
        <div class="n1-section-head-main">
            <span v-if="icon" class="n1-section-icon" aria-hidden="true"><component :is="icon" /></span>
            <div class="n1-section-head-text">
                <component :is="`h${level}`" :id="id" class="n1-section-title">{{ title }}<slot name="title" /></component>
                <p v-if="subtitle || $slots.subtitle" class="n1-section-subtitle"><slot name="subtitle">{{ subtitle }}</slot></p>
            </div>
        </div>
        <div v-if="$slots.actions" class="n1-section-actions"><slot name="actions" /></div>
    </div>
</template>
