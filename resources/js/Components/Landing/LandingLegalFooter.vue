<script setup>
import { Link } from '@inertiajs/vue3';
import { COMPANY_CNPJ } from './seo';

/** Linha legal dos rodapés da landing: política de privacidade e CNPJ. */
</script>

<template>
    <div class="mt-4 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-xs text-slate-500">
        <Link :href="route('landing.privacidade')" class="text-talents-700 hover:underline">
            Política de Privacidade
        </Link>
        <!-- TODO: CNPJ em COMPANY_CNPJ (Components/Landing/seo.js). -->
        <span v-if="COMPANY_CNPJ">CNPJ {{ COMPANY_CNPJ }}</span>
    </div>
</template>
