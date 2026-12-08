<script setup>
import Nr1Button from './Nr1Button.vue';

/**
 * Último bloco do «Parecer» (V11 e modelo anterior): o Inventário de Riscos Psicossocial, com o arquivo já emitido.
 * Sem arquivo (ainda não publicado para a empresa, ou ainda não gerado), mostra o motivo no lugar do botão.
 */
defineProps({
    title: { type: String, default: 'Inventário de Riscos Psicossocial' },
    text: { type: String, default: '' },
    url: { type: String, default: null },
    buttonLabel: { type: String, default: 'Imprimir ↓' },
    meta: { type: String, default: '' },
    pending: { type: String, default: 'Indisponível' },
});
</script>

<template>
    <section class="n1-card c12" aria-labelledby="inventory-title" data-inventory-block>
        <div class="n1-docrow">
            <span class="n1-docico" aria-hidden="true">▤</span>
            <div class="n1-docinfo">
                <h2 id="inventory-title" style="font-size: 15px; margin: 0">{{ title }}</h2>
                <p v-if="text">{{ text }}</p>
                <small v-if="meta" class="n1-tiny">{{ meta }}</small>
                <p v-if="!url" class="n1-tiny">{{ pending }}</p>
            </div>
            <Nr1Button v-if="url" size="sm" :href="url" external class="no-print">{{ buttonLabel }}</Nr1Button>
            <span v-else class="n1-pill gray">Indisponível</span>
        </div>
        <slot />
    </section>
</template>
