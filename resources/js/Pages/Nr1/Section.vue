<script setup>
import JourneyView from '@/Components/Nr1Shell/JourneyView.vue';
import Nr1Frame from '@/Components/Nr1Shell/Nr1Frame.vue';
import Nr1SectionBody from '@/Components/Nr1Shell/Nr1SectionBody.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    shell: { type: Object, required: true },
    context: { type: Object, required: true },
    section: { type: Object, required: true },
});

/**
 * O painel vive no layout padrão do perfil: empresa no portal (ClientLayout, com a marca dela), Talents e Comercial no
 * Admin. O colaborador (link da campanha, sem login) fica numa moldura mínima, sem sidebar nem links de gestão. O miolo
 * (Nr1SectionBody) é o mesmo da prévia «Ver como o cliente».
 */
const isPublic = computed(() => props.shell.profile === 'colaborador');
const layout = computed(() => (props.shell.profile === 'empresa' ? ClientLayout : AdminLayout));
</script>

<template>
    <Head :title="`${section.label} · NR-1`" />

    <main v-if="isPublic" id="conteudo-principal" tabindex="-1" class="min-h-screen bg-[#f7f6fb] px-4 py-5 focus:outline-none sm:px-6 sm:py-6">
        <div class="mx-auto max-w-[1180px]">
            <Nr1Frame public :shell="shell" :context="context">
                <JourneyView v-if="section.journey" :journey="section.journey" :mode="section.key" />
            </Nr1Frame>
        </div>
    </main>

    <component :is="layout" v-else>
        <Nr1Frame :shell="shell" :context="context">
            <p v-if="context.awaitingPublication" class="n1-notice warn n1-stack" role="status">
                Os resultados desta campanha ficam disponíveis assim que a {{ $org }} publicar. Você será avisado.
            </p>

            <Nr1SectionBody :section="section" :context="context" :menu="shell.menu" :profile-label="shell.profileLabel" />
        </Nr1Frame>
    </component>
</template>
