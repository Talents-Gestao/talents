<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Nr1VideoGate from '@/Components/Nr1/Nr1VideoGate.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { buildSteps, firstStepOfSection, unansweredIn as unansweredInStep } from '@/utils/nr1Journey';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

const props = defineProps({
    survey: Object,
    entryToken: String,
    journey: { type: Object, default: null },
    videos: { type: Object, default: () => ({ intro: null, closing: null }) },
    audience: { type: String, default: null },
    audienceLabel: { type: String, default: null },
    invitation: { type: String, default: null },
    likertLabels: Object,
    agreementLabels: Object,
    ageRanges: Object,
    tenureRanges: Object,
    collectDemographics: { type: Boolean, default: true },
    clientDraft: { type: Boolean, default: false },
});

const sections = props.survey.template.sections.filter((s) => s.questions?.length);
// Empresário pelo link da empresa (público «Gestão»): sem setor, para ficar fora das médias por setor.
const hasDepartments = props.audience !== 'gestao' && Boolean(props.survey.company?.departments?.length);

// Campanha V11 («Minha jornada»): uma afirmação por etapa. Campanhas antigas: uma dimensão por etapa.
const perQuestion = props.journey !== null;
const steps = buildSteps(sections, perQuestion);

const introVideo = computed(() => props.videos?.intro ?? props.journey?.videos?.intro ?? null);
const closingVideo = computed(() => props.videos?.closing ?? props.journey?.videos?.closing ?? null);
const hasClosingVideo = computed(() => Boolean(closingVideo.value?.required && closingVideo.value?.url));

// 0 = início, 1..N = perguntas, reviewStep = revisão, closingStep = vídeo final (se exigido).
const reviewStep = steps.length + 1;
const closingStep = computed(() => (hasClosingVideo.value ? reviewStep + 1 : null));
const lastStep = computed(() => closingStep.value ?? reviewStep);

const step = ref(0);
const confirmed = ref(false);
const stepError = ref('');
const heading = ref(null);
const introDone = ref(!introVideo.value?.required);
const closingDone = ref(!closingVideo.value?.required);

const introStorageKey = computed(() => (introVideo.value ? `nr1-video-${props.entryToken}-intro` : ''));
const closingStorageKey = computed(() => (closingVideo.value ? `nr1-video-${props.entryToken}-closing` : ''));

const labelsForQuestion = (q) => {
    if (q.response_scale === 'agreement' && props.agreementLabels) {
        return props.agreementLabels;
    }
    return props.likertLabels;
};

const buildAnswers = () => {
    const o = {};
    for (const s of sections) {
        for (const q of s.questions) {
            o[q.id] = null;
        }
    }
    return o;
};

const form = useForm({
    answers: buildAnswers(),
    department_id: null,
    age_range: null,
    tenure_range: null,
    invitation: props.invitation,
    // Chave aleatória deste formulário: evita gravar de novo em duplo clique; não identifica ninguém.
    submission_key: window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`,
});

const draftKey = `nr1-draft-${props.entryToken}`;

const readDraft = () => {
    if (!props.clientDraft) return;
    try {
        const raw = window.localStorage.getItem(draftKey);
        if (!raw) return;
        const saved = JSON.parse(raw);
        for (const id of Object.keys(form.answers)) {
            if (saved.answers && saved.answers[id] >= 1 && saved.answers[id] <= 5) {
                form.answers[id] = saved.answers[id];
            }
        }
        if (saved.department_id) form.department_id = saved.department_id;
    } catch {
        // Armazenamento indisponível: o questionário funciona sem rascunho.
    }
};

const writeDraft = () => {
    if (!props.clientDraft) return;
    try {
        window.localStorage.setItem(draftKey, JSON.stringify({ answers: form.answers, department_id: form.department_id }));
    } catch {
        // sem armazenamento: segue sem rascunho
    }
};

const clearDraft = () => {
    try {
        window.localStorage.removeItem(draftKey);
    } catch {
        // nada a limpar
    }
};

onMounted(readDraft);
watch(() => [form.answers, form.department_id], writeDraft, { deep: true });

const answeredCount = computed(() => Object.values(form.answers).filter((v) => v !== null && v !== '').length);
const totalQuestions = computed(() => Object.keys(form.answers).length);
const progress = computed(() => (totalQuestions.value ? Math.round((answeredCount.value / totalQuestions.value) * 100) : 0));

const stepTitle = computed(() => {
    if (step.value === 0) return perQuestion ? 'Minha jornada' : 'Antes de começar';
    if (step.value === reviewStep) return 'Revisar e enviar';
    if (closingStep.value !== null && step.value === closingStep.value) return 'Vídeo de encerramento';
    const current = steps[step.value - 1];
    return perQuestion ? `Afirmação ${current.ordinal} de ${totalQuestions.value}` : current.sectionTitle;
});

// Anunciado aos leitores de tela a cada mudança de etapa.
const liveMessage = computed(() => `${stepTitle.value}. ${progress.value}% respondido.`);

const stepIsValid = (index) => {
    if (index === 0) {
        if (introVideo.value?.required && !introDone.value) return false;
        return !hasDepartments || (form.department_id !== null && form.department_id !== '');
    }
    if (index === reviewStep) return confirmed.value;
    if (closingStep.value !== null && index === closingStep.value) return closingDone.value;
    return unansweredInStep(steps[index - 1], form.answers).length === 0;
};

const errorFor = (index) => {
    if (index === 0) {
        if (introVideo.value?.required && !introDone.value) return 'Assista ao vídeo de abertura até o fim para continuar.';
        return 'Selecione o seu setor para continuar.';
    }
    if (index === reviewStep) return 'Confirme o envio para concluir.';
    if (closingStep.value !== null && index === closingStep.value) return 'Assista ao vídeo de encerramento até o fim para enviar.';
    return perQuestion ? 'Escolha uma opção para continuar.' : 'Responda todas as afirmações desta etapa para continuar.';
};

const goTo = async (index) => {
    step.value = index;
    stepError.value = '';
    await nextTick();
    heading.value?.focus();
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

const next = () => {
    if (!stepIsValid(step.value)) {
        stepError.value = errorFor(step.value);
        return;
    }
    goTo(step.value + 1);
};

const previous = () => goTo(Math.max(0, step.value - 1));

const submitAnswers = () => {
    form
        .transform((data) => ({
            ...data,
            department_id: data.department_id != null && data.department_id !== '' ? Number(data.department_id) : null,
        }))
        .post(route('survey.public.submit', props.entryToken), {
            onSuccess: clearDraft,
        });
};

const submit = () => {
    if (form.processing) return;
    for (let i = 0; i < reviewStep; i++) {
        if (!stepIsValid(i)) {
            goTo(i).then(() => {
                stepError.value = errorFor(i);
            });
            return;
        }
    }
    if (!confirmed.value) {
        stepError.value = 'Confirme o envio para concluir.';
        return;
    }
    if (hasClosingVideo.value) {
        if (step.value !== closingStep.value) {
            goTo(closingStep.value);
            return;
        }
        if (!closingDone.value) {
            stepError.value = errorFor(closingStep.value);
            return;
        }
    }

    submitAnswers();
};
</script>

<template>
    <Head :title="survey.title" />

    <div class="app-shell min-h-screen text-slate-900">
        <header class="sticky top-0 z-10 border-b border-white/40 bg-white/80 px-4 py-4 shadow-sm backdrop-blur-md">
            <div class="mx-auto flex max-w-3xl items-center gap-3">
                <ApplicationLogo class="h-9 w-auto max-w-[200px] shrink-0 sm:h-12" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-semibold uppercase tracking-widest text-talents-600">Pesquisa anônima · NR-1</p>
                    <p class="truncate text-base font-semibold text-slate-900 sm:text-lg" :title="survey.title">{{ survey.title }}</p>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-4 py-6">
            <div
                class="h-2 w-full overflow-hidden rounded-full bg-slate-200/80"
                role="progressbar"
                aria-label="Progresso do questionário"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuenow="progress"
                :aria-valuetext="progress + '% respondido'"
            >
                <div class="h-full bg-highlight transition-all" :style="{ width: progress + '%' }" />
            </div>
            <p class="mt-2 text-xs text-slate-500">
                {{ progress }}% respondido · Etapa {{ step + 1 }} de {{ lastStep + 1 }}
            </p>
            <p class="sr-only" role="status" aria-live="polite">{{ liveMessage }}</p>

            <form class="mt-6" @submit.prevent="submit">
                <section class="surface-card p-5 sm:p-6" :aria-labelledby="'step-title'">
                    <h1 id="step-title" ref="heading" tabindex="-1" class="text-lg font-semibold text-talents-700 focus:outline-none">
                        {{ stepTitle }}
                    </h1>

                    <!-- Início -->
                    <div v-if="step === 0" class="mt-4 space-y-5">
                        <p v-if="audienceLabel" class="inline-flex rounded-full bg-talents-50 px-3 py-1 text-xs font-semibold text-talents-800">
                            Você está respondendo pelo grupo: {{ audienceLabel }}
                        </p>

                        <div v-if="introVideo?.url" class="rounded-lg border border-talents-100 bg-white p-4">
                            <Nr1VideoGate
                                :src="introVideo.url"
                                :title="introVideo.title || 'Vídeo de abertura'"
                                :storage-key="introStorageKey"
                                @completed="introDone = true"
                            />
                        </div>

                        <div v-if="journey" class="rounded-lg border border-talents-100 bg-talents-50/60 p-4" aria-labelledby="journey-orientation">
                            <h2 id="journey-orientation" class="text-sm font-semibold text-talents-800">{{ journey.orientation.title }}</h2>
                            <p v-for="(paragraph, index) in journey.orientation.paragraphs" :key="index" class="mt-1 text-sm text-slate-700">{{ paragraph }}</p>
                        </div>

                        <div v-if="journey && journey.trainings.length" aria-labelledby="journey-trainings">
                            <h2 id="journey-trainings" class="text-sm font-semibold text-slate-900">Treinamentos para o seu grupo</h2>
                            <ul class="mt-2 space-y-3">
                                <li v-for="training in journey.trainings" :key="training.id" class="rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700">
                                    <p class="font-semibold text-slate-900">{{ training.label }}</p>
                                    <p v-if="training.scope" class="mt-1">{{ training.scope }}</p>
                                    <p v-if="training.period" class="mt-1 text-xs text-slate-500">Período: {{ training.period }}</p>
                                    <p v-if="training.location" class="mt-1 text-xs text-slate-500">Local: {{ training.location }}<span v-if="training.event_at"> · {{ training.event_at }}</span></p>
                                    <p v-if="training.facilitator" class="mt-1 text-xs text-slate-500">Facilitador: {{ training.facilitator }}</p>
                                    <p v-if="training.link_url || training.material_url" class="mt-2 flex flex-wrap gap-3">
                                        <a v-if="training.link_url" :href="training.link_url" target="_blank" rel="noopener noreferrer" class="font-semibold text-talents-700 underline">Acessar o treinamento</a>
                                        <a v-if="training.material_url" :href="training.material_url" class="font-semibold text-talents-700 underline">Baixar {{ training.material_name }}</a>
                                    </p>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Objetivo</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Esta pesquisa busca entender como é o dia a dia de trabalho, para apoiar ações de prevenção e melhoria da
                                organização do trabalho. Não existem respostas certas ou erradas.
                            </p>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Sigilo</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Suas respostas são confidenciais e só aparecem agrupadas. Não coletamos nome, e-mail nem outra identificação pessoal.
                            </p>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Como responder</h2>
                            <p class="mt-1 text-sm text-slate-600">
                                São {{ totalQuestions }} afirmações, {{ perQuestion ? 'uma por vez' : 'em ' + sections.length + ' etapas' }}. Escolha a opção que melhor descreve a
                                sua experiência, de <strong>Nunca</strong> a <strong>Sempre</strong>. Use os botões
                                <strong>Anterior</strong> e <strong>Próxima</strong> para navegar; no fim você confirma o envio.
                            </p>
                        </div>
                        <div v-if="!journey" class="rounded-lg border border-talents-100 bg-talents-50/60 p-4">
                            <h2 class="text-sm font-semibold text-talents-800">Orientação NR-1</h2>
                            <p class="mt-1 text-sm text-slate-700">
                                A NR-1 prevê a gestão dos fatores psicossociais relacionados ao trabalho. Esta pesquisa faz parte desse
                                cuidado e não avalia pessoas: ela olha para as condições de trabalho do grupo.
                            </p>
                        </div>

                        <div v-if="hasDepartments || collectDemographics" class="grid gap-4 sm:grid-cols-2">
                            <div v-if="hasDepartments">
                                <label for="department" class="text-xs text-slate-600">Setor <span class="text-red-600">*</span></label>
                                <select
                                    id="department"
                                    v-model="form.department_id"
                                    class="mt-1 w-full rounded-lg border-slate-200 bg-white px-3 py-2 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                                    required
                                >
                                    <option :value="null" disabled>Selecione</option>
                                    <option v-for="d in survey.company.departments" :key="d.id" :value="Number(d.id)">{{ d.name }}</option>
                                </select>
                                <p v-if="form.errors.department_id" class="mt-1 text-xs text-red-700">{{ form.errors.department_id }}</p>
                            </div>
                            <div v-if="collectDemographics">
                                <label for="age" class="text-xs text-slate-600">Faixa etária (opcional)</label>
                                <select
                                    id="age"
                                    v-model="form.age_range"
                                    class="mt-1 w-full rounded-lg border-slate-200 bg-white px-3 py-2 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                                >
                                    <option :value="null">Prefiro não informar</option>
                                    <option v-for="(label, key) in ageRanges" :key="key" :value="key">{{ label }}</option>
                                </select>
                            </div>
                            <div v-if="collectDemographics">
                                <label for="tenure" class="text-xs text-slate-600">Tempo na empresa (opcional)</label>
                                <select
                                    id="tenure"
                                    v-model="form.tenure_range"
                                    class="mt-1 w-full rounded-lg border-slate-200 bg-white px-3 py-2 text-sm shadow-sm focus:border-talents-500 focus:ring-talents-500"
                                >
                                    <option :value="null">Prefiro não informar</option>
                                    <option v-for="(label, key) in tenureRanges" :key="key" :value="key">{{ label }}</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Uma dimensão por etapa -->
                    <div v-for="(current, index) in steps" v-show="step === index + 1" :key="current.key" class="mt-2">
                        <p v-if="perQuestion" class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ current.sectionTitle }}</p>
                        <p v-else-if="current.description" class="mt-2 text-sm text-slate-600">{{ current.description }}</p>

                        <div class="mt-6">
                            <template v-for="(q, qi) in current.questions" :key="q.id">
                                <!-- Separador entre perguntas (fora do fieldset: a borda do fieldset cruzava a legenda). -->
                                <hr v-if="qi > 0" class="my-6 border-0 border-t border-slate-200" aria-hidden="true" />
                                <fieldset class="m-0 min-w-0 border-0 p-0">
                                    <legend class="p-0 text-sm font-medium text-slate-900">{{ q.body }}</legend>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ q.response_scale === 'agreement' ? 'Escala de concordância (1 a 5)' : 'Escala de frequência (1 a 5)' }}
                                    </p>
                                    <!-- Celular: lista vertical. A partir de sm: uma linha de colunas iguais; quebra se o quadro estreitar. -->
                                    <div class="nr1-scale mt-3 grid grid-cols-1 gap-2">
                                        <label
                                            v-for="val in [1, 2, 3, 4, 5]"
                                            :key="val"
                                            class="flex min-h-[44px] min-w-0 cursor-pointer items-center gap-3 rounded-xl border px-3 py-2 text-sm transition focus-within:border-talents-600 focus-within:ring-2 focus-within:ring-talents-300 hover:border-talents-400 sm:flex-col sm:justify-center sm:gap-1.5 sm:px-2 sm:text-center sm:text-xs"
                                            :class="form.answers[q.id] === val ? 'border-talents-600 bg-talents-50 font-semibold text-talents-800' : 'border-slate-200 bg-slate-50/80 text-slate-800'"
                                        >
                                            <input
                                                v-model="form.answers[q.id]"
                                                type="radio"
                                                :name="'q-' + q.id"
                                                class="shrink-0 text-talents-600 focus:ring-talents-500"
                                                :value="val"
                                            />
                                            <span class="min-w-0 break-words leading-snug">{{ labelsForQuestion(q)[val] }}</span>
                                        </label>
                                    </div>
                                </fieldset>
                            </template>
                        </div>
                    </div>

                    <!-- Revisão -->
                    <div v-if="step === reviewStep" class="mt-4 space-y-4">
                        <p class="text-sm text-slate-600">
                            Você respondeu {{ answeredCount }} de {{ totalQuestions }} afirmações. Depois do envio não é possível alterar as respostas.
                        </p>
                        <ul class="space-y-1 text-sm text-slate-700">
                            <li v-for="section in sections" :key="section.id" class="flex items-center justify-between gap-3">
                                <span>{{ section.title }}</span>
                                <button type="button" class="text-xs font-semibold text-talents-700 underline" @click="goTo(firstStepOfSection(steps, section.id) + 1)">Rever</button>
                            </li>
                        </ul>
                        <label class="flex items-start gap-2 text-sm text-slate-800">
                            <input v-model="confirmed" type="checkbox" class="mt-0.5 rounded border-slate-300 text-talents-600 focus:ring-talents-500" />
                            <span>Confirmo que revisei e quero enviar as minhas respostas.</span>
                        </label>
                    </div>

                    <!-- Vídeo de encerramento (obrigatório antes do POST) -->
                    <div v-if="closingStep !== null && step === closingStep" class="mt-4 space-y-4">
                        <Nr1VideoGate
                            :src="closingVideo.url"
                            :title="closingVideo.title || 'Vídeo de encerramento'"
                            :storage-key="closingStorageKey"
                            @completed="closingDone = true"
                        />
                    </div>

                    <p v-if="stepError" class="mt-4 text-sm font-medium text-red-700" role="alert">{{ stepError }}</p>
                </section>

                <div class="mt-6 flex items-center justify-between gap-3">
                    <button
                        v-if="step > 0"
                        type="button"
                        class="ui-btn ui-btn--secondary"
                        @click="previous"
                    >
                        Anterior
                    </button>
                    <span v-else />

                    <button
                        v-if="step < lastStep"
                        type="button"
                        class="ui-btn ui-btn--primary"
                        :disabled="step === 0 && introVideo?.required && !introDone"
                        @click="next"
                    >
                        {{ step === 0 ? 'Começar' : step === reviewStep && hasClosingVideo ? 'Continuar' : 'Próxima' }}
                    </button>
                    <button
                        v-else
                        type="submit"
                        class="ui-btn ui-btn--primary"
                        :disabled="form.processing || (hasClosingVideo && !closingDone)"
                    >
                        Enviar respostas
                    </button>
                </div>
            </form>
        </main>
    </div>
</template>

<style scoped>
/* Cinco opções em linha com largura igual; se o quadro não comporta, quebram em mais linhas sem cortar o texto. */
@media (min-width: 640px) {
    .nr1-scale {
        grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr));
    }
}
</style>
