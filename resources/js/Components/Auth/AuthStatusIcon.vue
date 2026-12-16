<script setup>
/** Ícone de status do cartão das telas públicas de aviso (AuthStageLayout): `notice` para aviso, `ok` para concluído. */
defineProps({
    kind: { type: String, default: 'notice' },
});
</script>

<template>
    <span class="auth-card__status" :class="{ 'auth-card__status--ok': kind === 'ok' }" aria-hidden="true">
        <svg v-if="kind === 'ok'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 6 9 17l-5-5" />
        </svg>
        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8v5M12 16.5v.01" />
        </svg>
    </span>
</template>
