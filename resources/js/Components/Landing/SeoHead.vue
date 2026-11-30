<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { SITE_NAME, serializeJsonLd } from './seo';

/**
 * <head> das páginas públicas: título, descrição, canônica, Open Graph, Twitter e JSON-LD.
 * Sai no HTML do servidor (SSR); a URL do site e a canônica vêm da prop `seo` do servidor
 * (App\Support\Landing\PublicPages::render), nunca de `window`.
 */
const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
    /** Sobrescreve a canônica enviada pelo servidor. */
    canonical: { type: String, default: null },
    /** Objeto ou lista de objetos schema.org. */
    jsonLd: { type: [Object, Array], default: null },
});

const page = usePage();
const siteUrl = computed(() => page.props.seo?.siteUrl ?? '');
const canonicalUrl = computed(() => props.canonical ?? page.props.seo?.canonical ?? null);
const ogImage = computed(() => `${siteUrl.value}/images/logo.png`);
const jsonLdItems = computed(() => {
    if (!props.jsonLd) {
        return [];
    }

    return (Array.isArray(props.jsonLd) ? props.jsonLd : [props.jsonLd]).map(serializeJsonLd);
});
</script>

<template>
    <Head :title="title">
        <meta head-key="description" name="description" :content="description" />
        <link v-if="canonicalUrl" head-key="canonical" rel="canonical" :href="canonicalUrl" />
        <meta head-key="og:site_name" property="og:site_name" :content="SITE_NAME" />
        <meta head-key="og:locale" property="og:locale" content="pt_BR" />
        <meta head-key="og:type" property="og:type" content="website" />
        <meta head-key="og:title" property="og:title" :content="title" />
        <meta head-key="og:description" property="og:description" :content="description" />
        <meta v-if="canonicalUrl" head-key="og:url" property="og:url" :content="canonicalUrl" />
        <meta head-key="og:image" property="og:image" :content="ogImage" />
        <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
        <meta head-key="twitter:title" name="twitter:title" :content="title" />
        <meta head-key="twitter:description" name="twitter:description" :content="description" />
        <meta head-key="twitter:image" name="twitter:image" :content="ogImage" />
        <component
            :is="'script'"
            v-for="(json, i) in jsonLdItems"
            :key="i"
            type="application/ld+json"
            :head-key="`jsonld-${i}`"
        >{{ json }}</component>
        <slot />
    </Head>
</template>
