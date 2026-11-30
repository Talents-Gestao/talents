<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LandingLayout from '@/Components/Landing/LandingLayout.vue';
import { CONTACT_EMAIL, breadcrumbJsonLd } from '@/Components/Landing/seo';

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
});

const title = 'Política de Privacidade | Talents';
const description =
    'Como a Talents Gestão de Pessoas coleta, usa, armazena e protege dados pessoais, em conformidade com a LGPD (Lei nº 13.709/2018).';

const page = usePage();
const jsonLd = computed(() =>
    breadcrumbJsonLd(page.props.seo?.siteUrl, [{ name: 'Política de Privacidade', path: '/politica-de-privacidade' }]),
);

// TODO: texto definitivo revisado pelo jurídico/encarregado (DPO). Os tópicos abaixo são só a estrutura.
const sections = [
    {
        title: '1. Quem somos',
        body: 'TODO: identificação do controlador (razão social, CNPJ, endereço) e do encarregado pelo tratamento de dados (DPO).',
    },
    {
        title: '2. Dados que coletamos',
        body: 'TODO: dados do formulário de contato (nome, e-mail, telefone, empresa, mensagem), dados de navegação e cookies, dados tratados na prestação de serviços às empresas clientes.',
    },
    {
        title: '3. Para que usamos os dados',
        body: 'TODO: finalidades e bases legais (art. 7º da LGPD) de cada tratamento.',
    },
    {
        title: '4. Compartilhamento',
        body: 'TODO: operadores e parceiros (hospedagem, e-mail, ferramentas de análise como o Google Analytics) e transferência internacional, se houver.',
    },
    {
        title: '5. Cookies e análise de navegação',
        body: 'TODO: cookies usados, finalidade e como o visitante pode recusá-los ou removê-los.',
    },
    {
        title: '6. Armazenamento e segurança',
        body: 'TODO: prazo de guarda e medidas de segurança adotadas.',
    },
    {
        title: '7. Seus direitos',
        body: 'TODO: direitos do titular (art. 18 da LGPD) e como exercê-los.',
    },
    {
        title: '8. Atualizações desta política',
        body: 'TODO: data da última atualização e como as mudanças são comunicadas.',
    },
];
</script>

<template>
    <LandingLayout
        :title="title"
        :description="description"
        :json-ld="jsonLd"
        :can-login="canLogin"
        :can-register="canRegister"
    >
        <section class="mx-auto max-w-3xl px-4 py-16 md:py-20">
            <p class="text-sm font-semibold uppercase tracking-widest text-talents-600">Privacidade</p>
            <h1 class="mt-4 text-4xl font-bold leading-tight text-slate-900 md:text-5xl">Política de Privacidade</h1>

            <!-- TODO: remover este aviso quando o texto definitivo for publicado. -->
            <p class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Conteúdo provisório: o texto definitivo desta política está em elaboração.
            </p>

            <p class="mt-6 text-lg leading-relaxed text-slate-600">
                A Talents Gestão de Pessoas respeita a privacidade de quem visita este site e de quem participa dos
                nossos serviços, e trata dados pessoais de acordo com a Lei Geral de Proteção de Dados (Lei nº
                13.709/2018).
            </p>

            <div class="mt-10 space-y-8">
                <article v-for="section in sections" :key="section.title">
                    <h2 class="text-xl font-bold text-slate-900">{{ section.title }}</h2>
                    <p class="mt-2 leading-relaxed text-slate-600">{{ section.body }}</p>
                </article>
            </div>

            <h2 class="mt-10 text-xl font-bold text-slate-900">Contato</h2>
            <p class="mt-2 leading-relaxed text-slate-600">
                Dúvidas ou pedidos sobre dados pessoais:
                <a :href="`mailto:${CONTACT_EMAIL}`" class="text-talents-700 hover:underline">{{ CONTACT_EMAIL }}</a>.
            </p>
        </section>
    </LandingLayout>
</template>
