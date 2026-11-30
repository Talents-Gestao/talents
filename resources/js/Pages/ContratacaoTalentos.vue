<script setup>
import LandingInterestSourceField from '@/Components/Landing/LandingInterestSourceField.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import LandingLegalFooter from '@/Components/Landing/LandingLegalFooter.vue';
import SeoHead from '@/Components/Landing/SeoHead.vue';
import { breadcrumbJsonLd, serviceJsonLd } from '@/Components/Landing/seo';

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
});

const title = 'Talents — Contratação de Talentos';
const description =
    'Estruturamos o processo seletivo para conectar as pessoas certas às posições estratégicas, com agilidade, precisão e experiência humana.';

const page = usePage();
const jsonLd = computed(() => [
    breadcrumbJsonLd(page.props.seo?.siteUrl, [{ name: 'Contratação de Talentos', path: '/contratacao-de-talentos' }]),
    serviceJsonLd(page.props.seo?.siteUrl, { name: 'Contratação de Talentos', description, path: '/contratacao-de-talentos' }),
]);

const showContactModal = ref(false);

const form = useForm({
    name: '',
    email: '',
    phone: '',
    company: '',
    message: '',
    source: 'site',
});

const submitInterest = () => {
    form.post(route('landing.interest'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('name', 'email', 'phone', 'company', 'message');
            form.source = 'site';
            showContactModal.value = false;
        },
    });
};

const onKeydown = (e) => {
    if (e.key === 'Escape') {
        showContactModal.value = false;
    }
};

onMounted(() => window.addEventListener('keydown', onKeydown));
onUnmounted(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <SeoHead :title="title" :description="description" :json-ld="jsonLd" />

    <div class="app-shell min-h-screen scroll-smooth text-slate-900">
        <header class="landing-header">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4">
                <Link href="/" class="inline-flex items-center gap-3">
                    <img src="/images/logo.png" alt="Talents" class="h-16 w-auto md:h-20" />
                </Link>
                <nav class="flex flex-wrap items-center justify-end gap-2 sm:gap-4">
                    <Link href="/" class="landing-nav-link"> Início </Link>
                    <Link :href="route('landing.diagnostico')" class="landing-nav-link">
                        Diagnóstico Comportamental
                    </Link>
                    <Link :href="route('landing.direcionamento')" class="landing-nav-link">
                        Direcionamento Estratégico
                    </Link>
                    <Link :href="route('landing.nr1')" class="landing-nav-link"> NR-1 </Link>
                    <Link
                        v-if="canLogin && !$page.props.auth.user"
                        :href="route('login')"
                        class="btn-primary px-4 py-2"
                    >
                        Entrar
                    </Link>
                </nav>
            </div>
        </header>

        <main>
            <section class="mx-auto max-w-6xl px-4 py-16 md:py-20">
                <div class="max-w-3xl">
                    <p class="text-sm font-medium uppercase tracking-wide text-talents-600">Pilar Talents</p>
                    <h1 class="mt-5 text-4xl font-bold leading-tight text-slate-900 md:text-5xl">Contratação de Talentos</h1>
                    <p class="mt-6 text-base leading-relaxed text-slate-600 md:text-lg">
                        Estruturamos o processo seletivo para conectar as pessoas certas às posições estratégicas, com agilidade,
                        precisão e experiência humana.
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <button
                            type="button"
                            class="btn-primary"
                            @click="showContactModal = true"
                        >
                            Falar com especialista
                        </button>
                    </div>
                </div>
            </section>

            <section class="py-16">
                <div class="mx-auto max-w-6xl px-4">
                    <h2 class="text-center text-2xl font-bold text-slate-900 md:text-3xl">Por que contratar</h2>
                    <div class="mx-auto mt-10 max-w-4xl rounded-xl border border-talents-200 bg-white p-8 shadow-md">
                        <p class="text-base leading-relaxed text-slate-600">
                            Recrutar sem método aumenta turnover e custo de reposição. Com um processo orientado por perfil, contexto e
                            dados, a empresa contrata com mais segurança e acelera o resultado da nova pessoa no time.
                        </p>
                    </div>
                </div>
            </section>

            <section class="mx-auto max-w-6xl px-4 py-16">
                <h2 class="text-center text-2xl font-bold text-slate-900 md:text-3xl">Benefícios</h2>
                <div class="mt-10 grid gap-6 md:grid-cols-3">
                    <article class="surface-card p-6 shadow-md">
                        <h3 class="text-lg font-semibold text-slate-900">Processo personalizado</h3>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600">
                            Etapas aderentes à cultura, ao momento do negócio e ao perfil técnico-comportamental desejado.
                        </p>
                    </article>
                    <article class="surface-card p-6 shadow-md">
                        <h3 class="text-lg font-semibold text-slate-900">Agilidade com qualidade</h3>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600">
                            Funil organizado para reduzir tempo de contratação sem comprometer critérios de seleção.
                        </p>
                    </article>
                    <article class="surface-card p-6 shadow-md">
                        <h3 class="text-lg font-semibold text-slate-900">Melhor experiência</h3>
                        <p class="mt-3 text-sm leading-relaxed text-slate-600">
                            Comunicação estruturada com liderança e candidatos durante todas as etapas.
                        </p>
                    </article>
                </div>
            </section>

            <section class="py-16">
                <div class="mx-auto max-w-6xl px-4">
                    <h2 class="text-center text-2xl font-bold text-slate-900 md:text-3xl">Resultados</h2>
                    <div class="mt-10 grid gap-6 md:grid-cols-3">
                        <article class="surface-card p-6 text-center shadow-md">
                            <p class="text-sm font-bold uppercase tracking-wide text-talents-600">Mais aderência</p>
                            <p class="mt-2 text-sm text-slate-600">Profissionais mais alinhados ao desafio e ao contexto da vaga.</p>
                        </article>
                        <article class="surface-card p-6 text-center shadow-md">
                            <p class="text-sm font-bold uppercase tracking-wide text-talents-600">Menos retrabalho</p>
                            <p class="mt-2 text-sm text-slate-600">Redução de contratações equivocadas e custos de substituição.</p>
                        </article>
                        <article class="surface-card p-6 text-center shadow-md">
                            <p class="text-sm font-bold uppercase tracking-wide text-talents-600">Mais performance</p>
                            <p class="mt-2 text-sm text-slate-600">Integração mais rápida e geração de valor desde o início.</p>
                        </article>
                    </div>
                </div>
            </section>

            <section id="contato" class="py-16">
                <div class="mx-auto max-w-2xl px-4">
                    <h2 class="text-center text-2xl font-bold text-slate-900 md:text-3xl">Vamos conversar sobre suas vagas?</h2>
                    <p class="mx-auto mt-3 max-w-xl text-center text-slate-600">
                        Deixe seus dados e nossa equipe retorna com uma proposta alinhada ao seu cenário.
                    </p>

                    <form class="surface-card-soft mt-8 space-y-5 p-6 sm:p-8" @submit.prevent="submitInterest">
                        <div>
                            <label class="block text-sm font-medium text-slate-700" for="hire-name">Nome</label>
                            <input
                                id="hire-name"
                                v-model="form.name"
                                type="text"
                                required
                                class="field-input"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700" for="hire-email">E-mail</label>
                            <input
                                id="hire-email"
                                v-model="form.email"
                                type="email"
                                required
                                class="field-input"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700" for="hire-phone">Telefone / WhatsApp</label>
                            <input
                                id="hire-phone"
                                v-model="form.phone"
                                type="tel"
                                class="field-input"
                            />
                        </div>
                        <LandingInterestSourceField
                            id="hire-source"
                            v-model="form.source"
                            :error="form.errors.source"
                        />
                        <button
                            type="submit"
                            class="btn-primary w-full disabled:opacity-60"
                            :disabled="form.processing"
                        >
                            {{ form.processing ? 'Enviando…' : 'Enviar interesse' }}
                        </button>
                    </form>
                </div>
            </section>
        </main>

        <footer class="border-t border-white/30 py-8 text-center text-xs text-slate-500 backdrop-blur-sm">
            <Link href="/" class="text-talents-700 hover:underline">Voltar à página inicial</Link>
            <span class="mx-2 text-slate-300">·</span>
            Talents &mdash; Gestão de Pessoas
            <LandingLegalFooter />
        </footer>

        <Teleport v-if="showContactModal" to="body">
            <div
                class="fixed inset-0 z-[100] flex items-end justify-center bg-black/60 p-4 sm:items-center"
                role="dialog"
                aria-modal="true"
                @click.self="showContactModal = false"
            >
                <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl" @click.stop>
                    <form class="space-y-4 px-5 py-5" @submit.prevent="submitInterest">
                        <h3 class="text-lg font-bold text-slate-900">Fale com um especialista Talents</h3>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="Nome"
                            class="field-input w-full"
                        />
                        <input
                            v-model="form.email"
                            type="email"
                            required
                            placeholder="E-mail"
                            class="field-input w-full"
                        />
                        <input
                            v-model="form.phone"
                            type="tel"
                            placeholder="Telefone / WhatsApp"
                            class="field-input w-full"
                        />
                        <LandingInterestSourceField
                            id="hire-modal-source"
                            v-model="form.source"
                            :error="form.errors.source"
                        />
                        <button
                            type="submit"
                            class="btn-primary w-full disabled:opacity-60"
                            :disabled="form.processing"
                        >
                            {{ form.processing ? 'Enviando…' : 'Enviar' }}
                        </button>
                    </form>
                </div>
            </div>
        </Teleport>
    </div>
</template>
