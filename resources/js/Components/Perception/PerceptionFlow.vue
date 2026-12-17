<script setup>
/**
 * Fluxo das boas-vindas (PRD 7.14): overlay → vídeo (sem pular) → crossfade para o
 * questionário (uma pergunta por vez, avanço automático, «Voltar»). Usado pelo modal do empresário e pela página
 * pública dos colaboradores. Sem botão de fechar, sem ESC nem clique fora; foco preso no diálogo.
 *
 * `overlay`: «soft» (modal do empresário) deixa a página visível ao fundo (escuro translúcido + blur) e mostra o
 * vídeo num modal centralizado de até 90vw × 90vh; «solid» (página pública dos colaboradores) é preto em tela cheia.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { lockBackgroundScroll, unlockBackgroundScroll } from '@/utils/lockBackgroundScroll';
import {
    answeredFraction,
    buildSubmission,
    canSubmit,
    emphasisParts,
    journeyStepIndex,
    nextIndexAfterAnswer,
    optionKeyAction,
    PLAYBACK_RATES,
    playbackRateLabel,
    previousIndex,
    progressLabel,
    readPlaybackRate,
    readProgress,
    seekGuard,
    submitLabel,
    writePlaybackRate,
    writeProgress,
} from '@/utils/perceptionQuestionnaire';
import PerceptionJourneySteps from '@/Components/Perception/PerceptionJourneySteps.vue';

const props = defineProps({
    flow: { type: Object, required: true },
    brandName: { type: String, default: '' },
    brandLogo: { type: String, default: '' },
    /** Linha abaixo do logo (ex.: nome da empresa na página dos colaboradores). */
    subtitle: { type: String, default: '' },
    title: { type: String, default: 'Boas-vindas' },
    overlay: { type: String, default: 'solid', validator: (value) => ['soft', 'solid'].includes(value) },
    submitting: { type: Boolean, default: false },
    errorMessage: { type: String, default: '' },
    /** Jornada por link da empresa: mostra a barra de etapas e (com `progressKey`) retoma o passo ao recarregar. */
    journey: { type: Boolean, default: false },
    progressKey: { type: String, default: '' },
});

const emit = defineEmits(['submit', 'video-done']);

const uid = `perception-${Math.random().toString(36).slice(2, 9)}`;
const dialogRef = ref(null);
const videoRef = ref(null);
const backdropRef = ref(null);
const optionRefs = ref({});

const reducedMotion = ref(false);
const visible = ref(false);
/** intro (botão «Assistir») → video → questions */
const stage = ref('intro');
const videoFailed = ref(!props.flow?.video?.src);
const videoCompleted = ref(false);
const videoProgress = ref(0);
/** Proporção do vídeo (largura/altura), lida dos metadados; vertical (9:16) até carregar. */
const videoRatio = ref(9 / 16);
let maxWatched = 0;
/** Velocidade (1x padrão, lembrada no localStorage). Só muda o ritmo: a conclusão continua pelo `ended`. */
const safeStorage = () => {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
};
const playbackRate = ref(typeof window === 'undefined' ? 1 : readPlaybackRate(safeStorage()));
function applyPlaybackRate() {
    [videoRef.value, backdropRef.value].forEach((video) => {
        if (video) {
            video.defaultPlaybackRate = playbackRate.value;
            video.playbackRate = playbackRate.value;
        }
    });
}
function setPlaybackRate(rate) {
    playbackRate.value = rate;
    applyPlaybackRate();
    writePlaybackRate(safeStorage(), rate);
}
/** Mudança pelo menu nativo do player: os chips acompanham (e o fundo desfocado também). */
function onRateChange() {
    const rate = videoRef.value?.playbackRate;
    if (PLAYBACK_RATES.includes(rate) && rate !== playbackRate.value) {
        setPlaybackRate(rate);
    } else if (backdropRef.value && rate) {
        backdropRef.value.playbackRate = rate;
    }
}
const soft = computed(() => props.overlay === 'soft');
const boxStyle = computed(() => (soft.value
    ? { '--video-ratio': String(videoRatio.value) }
    : null));

/** Diagnóstico: código do MediaError e a URL tentada (códigos 1 abortado, 2 rede, 3 decodificação, 4 formato/URL). */
function logVideoFailure(origin, event) {
    const video = videoRef.value;
    const error = video?.error ?? null;
    console.error('[boas-vindas] falha no vídeo', {
        origin,
        url: video?.currentSrc || props.flow?.video?.src || null,
        code: error?.code ?? null,
        message: error?.message ?? null,
        networkState: video?.networkState ?? null,
        readyState: video?.readyState ?? null,
        eventType: event?.type ?? null,
    });
}

function onVideoError(event) {
    logVideoFailure('error', event);
    videoFailed.value = true;
}

function onMetadata() {
    applyPlaybackRate();
    const video = videoRef.value;
    if (video?.videoWidth && video?.videoHeight) {
        videoRatio.value = video.videoWidth / video.videoHeight;
    }
}

const questions = computed(() => props.flow?.questions ?? []);
const scale = computed(() => props.flow?.scale ?? []);
const scaleValues = computed(() => scale.value.map((option) => option.value));
const answers = ref({});
const index = ref(0);
const focusedValue = ref(null);
let advanceTimer = null;

const current = computed(() => questions.value[index.value] ?? null);
const currentParts = computed(() => emphasisParts(current.value?.text ?? ''));
const progress = computed(() => progressLabel(index.value, questions.value.length));
const fraction = computed(() => answeredFraction(questions.value, answers.value));
const ready = computed(() => canSubmit(questions.value, answers.value));
const isLast = computed(() => index.value === questions.value.length - 1);
const headingId = `${uid}-title`;
const questionId = `${uid}-question`;

function startVideo() {
    stage.value = 'video';
    nextTick(() => {
        const video = videoRef.value;
        if (!video) {
            videoFailed.value = true;

            return;
        }
        const played = video.play();
        if (played && typeof played.catch === 'function') {
            played.catch((error) => {
                console.error('[boas-vindas] play() recusado', { name: error?.name, message: error?.message, url: video.currentSrc || props.flow?.video?.src });
                // AbortError = carga interrompida por outro play/pause; não é falha do arquivo.
                if (error?.name !== 'AbortError') {
                    videoFailed.value = true;
                }
            });
        }
        video.focus?.();
    });
}

function onTimeUpdate() {
    const video = videoRef.value;
    if (!video) {
        return;
    }
    if (!video.seeking) {
        maxWatched = Math.max(maxWatched, video.currentTime);
    }
    videoProgress.value = video.duration ? Math.min(1, video.currentTime / video.duration) : 0;
    const backdrop = backdropRef.value;
    if (backdrop && Math.abs(backdrop.currentTime - video.currentTime) > 0.35) {
        backdrop.currentTime = video.currentTime;
    }
}

/** O fundo desfocado acompanha o vídeo principal (mudo; falha dele não afeta o fluxo). */
function syncBackdrop(playing) {
    const backdrop = backdropRef.value;
    if (!backdrop) {
        return;
    }
    if (playing) {
        backdrop.currentTime = videoRef.value?.currentTime ?? 0;
        backdrop.playbackRate = playbackRate.value;
        backdrop.play()?.catch?.(() => {});
    } else {
        backdrop.pause();
    }
}

function onSeeking() {
    const video = videoRef.value;
    const back = video ? seekGuard(video.currentTime, maxWatched) : null;
    if (back !== null) {
        video.currentTime = back;
    }
}

function onEnded() {
    videoCompleted.value = true;
    videoProgress.value = 1;
    goToQuestions();
}

function goToQuestions() {
    // Só o vídeo (sem perguntas): quem usa o fluxo decide a próxima etapa.
    if (questions.value.length === 0) {
        videoRef.value?.pause?.();
        emit('video-done');

        return;
    }
    videoRef.value?.pause?.();
    stage.value = 'questions';
    nextTick(() => focusCurrentOption());
}

function select(value) {
    if (!current.value || props.submitting) {
        return;
    }
    answers.value = { ...answers.value, [current.value.dimension]: value };
    focusedValue.value = value;
    clearTimeout(advanceTimer);
    if (isLast.value) {
        return;
    }
    advanceTimer = setTimeout(() => {
        index.value = nextIndexAfterAnswer(questions.value, answers.value, index.value);
    }, reducedMotion.value ? 0 : 260);
}

function back() {
    clearTimeout(advanceTimer);
    index.value = previousIndex(index.value);
}

function forward() {
    clearTimeout(advanceTimer);
    if (current.value && answers.value[current.value.dimension] && !isLast.value) {
        index.value += 1;
    }
}

function submit() {
    if (!ready.value || props.submitting) {
        return;
    }
    emit('submit', buildSubmission(questions.value, answers.value, videoCompleted.value));
}

function focusCurrentOption() {
    const selected = current.value ? answers.value[current.value.dimension] : null;
    focusedValue.value = selected ?? scaleValues.value[0] ?? null;
    nextTick(() => optionRefs.value[focusedValue.value]?.focus?.());
}

function onOptionKeydown(event) {
    const action = optionKeyAction(event.key, focusedValue.value, scaleValues.value);
    if (!action) {
        return;
    }
    event.preventDefault();
    if (action.type === 'focus') {
        focusedValue.value = action.value;
        optionRefs.value[action.value]?.focus?.();

        return;
    }
    if (event.key === 'Enter' && ready.value && isLast.value && answers.value[current.value.dimension] === action.value) {
        submit();

        return;
    }
    select(action.value);
}

watch(index, () => nextTick(() => focusCurrentOption()));

/** Retomada (só na jornada por link): guarda no navegador o passo das perguntas; recarregar volta para onde parou. */
watch([stage, answers, index], () => {
    if (props.progressKey && stage.value === 'questions') {
        writeProgress(window.localStorage, props.progressKey, answers.value, index.value);
    }
}, { deep: true });

function resumeProgress() {
    if (!props.progressKey) {
        return;
    }
    const saved = readProgress(window.localStorage, props.progressKey);
    if (!saved) {
        return;
    }
    const valid = new Set(questions.value.map((q) => q.dimension));
    answers.value = Object.fromEntries(Object.entries(saved.answers).filter(([dimension]) => valid.has(dimension)));
    index.value = Math.min(saved.index, Math.max(0, questions.value.length - 1));
    stage.value = 'questions';
    videoCompleted.value = true;
}

/** Foco preso no diálogo e ESC ignorado. */
function onDialogKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();

        return;
    }
    if (event.key !== 'Tab' || !dialogRef.value) {
        return;
    }
    const focusable = [...dialogRef.value.querySelectorAll(
        'button:not([disabled]), [href], input:not([disabled]), video, [tabindex]:not([tabindex="-1"])',
    )].filter((el) => el.offsetParent !== null || el === document.activeElement);
    if (!focusable.length) {
        event.preventDefault();

        return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && (document.activeElement === first || !dialogRef.value.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (document.activeElement === last || !dialogRef.value.contains(document.activeElement))) {
        event.preventDefault();
        first.focus();
    }
}

function onFocusIn(event) {
    if (dialogRef.value && !dialogRef.value.contains(event.target)) {
        dialogRef.value.querySelector('button:not([disabled])')?.focus();
    }
}

onMounted(() => {
    reducedMotion.value = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    resumeProgress();
    lockBackgroundScroll();
    document.addEventListener('focusin', onFocusIn);
    requestAnimationFrame(() => {
        visible.value = true;
        dialogRef.value?.querySelector('button:not([disabled])')?.focus();
    });
});

onBeforeUnmount(() => {
    clearTimeout(advanceTimer);
    unlockBackgroundScroll();
    document.removeEventListener('focusin', onFocusIn);
});
</script>

<template>
    <Teleport to="body">
        <div
            ref="dialogRef"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="headingId"
            class="perception-overlay fixed inset-0 z-[200] flex flex-col text-white"
            :class="[{ 'is-visible': visible }, soft ? 'perception-overlay--soft' : 'bg-black']"
            data-testid="perception-flow"
            @keydown="onDialogKeydown"
        >
            <h1 :id="headingId" class="sr-only">{{ title }}{{ brandName ? ` — ${brandName}` : '' }}</h1>

            <PerceptionJourneySteps v-if="journey" class="absolute inset-x-0 top-0 z-20" :current="journeyStepIndex(stage)" />

            <!-- Vídeo -->
            <section
                class="perception-stage absolute flex items-center justify-center"
                :class="[{ 'is-leaving': stage === 'questions' }, soft ? 'perception-stage--box overflow-hidden rounded-2xl bg-black shadow-2xl' : 'inset-0']"
                :style="boxStyle"
                :aria-hidden="stage === 'questions'"
            >
                <!-- Laterais: o próprio vídeo ampliado, desfocado e escurecido (vídeo vertical no desktop). Sem ele com movimento reduzido. -->
                <video
                    v-if="flow.video?.src && !videoFailed && !reducedMotion && !soft"
                    ref="backdropRef"
                    class="perception-backdrop pointer-events-none absolute inset-0 h-full w-full object-cover"
                    :poster="flow.video.poster || undefined"
                    :src="flow.video.src"
                    muted
                    playsinline
                    preload="metadata"
                    disablepictureinpicture
                    tabindex="-1"
                    aria-hidden="true"
                />
                <video
                    v-if="flow.video?.src && !videoFailed"
                    ref="videoRef"
                    class="perception-video relative h-full w-full object-contain"
                    :poster="flow.video.poster || undefined"
                    controls
                    playsinline
                    preload="metadata"
                    disablepictureinpicture
                    controlslist="nodownload noremoteplayback"
                    tabindex="-1"
                    @timeupdate="onTimeUpdate"
                    @seeking="onSeeking"
                    @play="syncBackdrop(true)"
                    @pause="syncBackdrop(false)"
                    @ended="onEnded"
                    @ratechange="onRateChange"
                    @loadedmetadata="onMetadata"
                    @error="onVideoError"
                    @contextmenu.prevent
                >
                    <source :src="flow.video.src" type="video/mp4" @error="onVideoError" />
                    <track v-if="flow.video.captions" kind="captions" srclang="pt-BR" label="Português" :src="flow.video.captions" default />
                </video>
                <div v-else-if="flow.video?.poster" class="absolute inset-0 bg-black">
                    <img :src="flow.video.poster" alt="" class="h-full w-full object-contain opacity-40" />
                </div>

                <!-- Velocidade: chips no canto superior direito (fora do rosto), só com o vídeo tocando -->
                <div
                    v-if="stage === 'video' && flow.video?.src && !videoFailed"
                    class="perception-speed absolute right-3 z-10 flex items-center gap-1 rounded-full bg-black/60 p-1 text-white backdrop-blur-sm"
                    :class="journey && !soft ? 'top-16' : 'top-3'"
                    role="group"
                    aria-label="Velocidade"
                    data-testid="perception-speed"
                >
                    <span class="px-2 text-xs font-semibold text-white/80" aria-hidden="true">Velocidade</span>
                    <button
                        v-for="rate in PLAYBACK_RATES"
                        :key="rate"
                        type="button"
                        class="min-h-[32px] min-w-[44px] rounded-full px-2.5 text-xs font-semibold tabular-nums transition focus:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:transition-none"
                        :class="playbackRate === rate ? 'bg-primary text-primary-on' : 'text-white hover:bg-neutral-700'"
                        :aria-pressed="playbackRate === rate ? 'true' : 'false'"
                        @click="setPlaybackRate(rate)"
                    >
                        {{ playbackRateLabel(rate) }}
                    </button>
                </div>

                <!-- Início: precisa de um clique para tocar com som -->
                <div
                    v-if="stage === 'intro' && !videoFailed"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-8 bg-black/55 px-6 text-center"
                >
                    <!-- Logo em branco só nesta tela (não há versão negativa nos arquivos): brightness(0) invert(1). Sem logo, o nome em texto. -->
                    <img
                        v-if="brandLogo"
                        :src="brandLogo"
                        :alt="brandName"
                        class="perception-intro-logo h-14 w-auto max-w-[280px] object-contain md:h-20 md:max-w-[360px]"
                        data-testid="perception-intro-logo"
                    />
                    <p v-else-if="brandName" class="text-4xl font-semibold tracking-tight text-white" data-testid="perception-intro-name">{{ brandName }}</p>
                    <p class="max-w-xl text-2xl font-semibold leading-snug sm:text-3xl">
                        Antes de começar, assista a uma mensagem rápida.
                    </p>
                    <button
                        type="button"
                        class="perception-play inline-flex min-h-[52px] items-center gap-3 rounded-full bg-white px-8 text-base font-semibold text-black shadow-lg transition hover:scale-[1.03] focus:outline-none focus-visible:ring-4 focus-visible:ring-white/60"
                        data-testid="perception-watch"
                        @click="startVideo"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.6-6.86a1 1 0 0 0 0-1.7L9.52 4.3A1 1 0 0 0 8 5.14Z" /></svg>
                        Assistir
                    </button>
                </div>

                <!-- Falha do vídeo: segue para o questionário -->
                <div
                    v-if="videoFailed && stage !== 'questions'"
                    class="absolute inset-0 flex flex-col items-center justify-center gap-5 px-6 text-center"
                    role="status"
                >
                    <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="h-12 w-auto max-w-[220px] object-contain" />
                    <p class="max-w-md text-lg text-white/85">Não foi possível carregar o vídeo agora.</p>
                    <button
                        type="button"
                        class="inline-flex min-h-[48px] items-center rounded-full bg-white px-7 text-base font-semibold text-black transition hover:scale-[1.03] focus:outline-none focus-visible:ring-4 focus-visible:ring-white/60"
                        data-testid="perception-skip-failed"
                        @click="goToQuestions"
                    >
                        {{ questions.length ? 'Continuar para o questionário' : 'Continuar para a pesquisa' }}
                    </button>
                </div>

                <!-- Progresso discreto do vídeo -->
                <div
                    v-if="stage === 'video' && !videoFailed"
                    class="absolute inset-x-0 bottom-0 h-1 bg-white/15"
                    role="progressbar"
                    aria-label="Progresso do vídeo"
                    :aria-valuenow="Math.round(videoProgress * 100)"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div class="h-full bg-white/80 transition-[width] duration-300 ease-linear" :style="{ width: `${videoProgress * 100}%` }" />
                </div>
            </section>

            <!-- Questionário -->
            <section
                v-if="stage === 'questions'"
                class="perception-questions absolute inset-0 overflow-y-auto"
                :class="[soft ? '' : 'bg-gradient-to-b from-neutral-950 via-black to-neutral-950', journey ? 'pt-14' : '']"
            >
                <div class="flex min-h-full items-stretch justify-center sm:items-center sm:px-6 sm:py-10">
                    <div class="perception-card flex w-full max-w-[720px] flex-col bg-white text-slate-900 shadow-2xl sm:rounded-[28px]">
                        <header class="px-6 pb-2 pt-8 sm:px-10 sm:pt-10">
                            <div class="flex items-center justify-between gap-4">
                                <img v-if="brandLogo" :src="brandLogo" :alt="brandName" class="h-9 w-auto max-w-[160px] object-contain" />
                                <span v-else class="text-sm font-semibold text-talents-700">{{ brandName }}</span>
                                <span class="text-sm font-medium tabular-nums text-slate-500" aria-live="polite">{{ progress }}</span>
                            </div>
                            <p v-if="subtitle" class="mt-4 text-sm font-medium text-slate-500">{{ subtitle }}</p>
                            <p class="mt-3 text-lg font-semibold leading-snug text-slate-900 sm:text-xl">{{ flow.intro }}</p>
                            <div
                                class="mt-6 h-1.5 overflow-hidden rounded-full bg-slate-100"
                                role="progressbar"
                                aria-label="Perguntas respondidas"
                                :aria-valuenow="Math.round(fraction * 100)"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                <div class="h-full rounded-full bg-talents-600 transition-[width] duration-500 ease-out" :style="{ width: `${fraction * 100}%` }" />
                            </div>
                        </header>

                        <div class="flex-1 px-6 py-8 sm:px-10">
                            <Transition name="perception-q" mode="out-in">
                                <div v-if="current" :key="current.dimension">
                                    <p :id="questionId" class="text-xl font-medium leading-relaxed text-slate-800 sm:text-2xl">
                                        <template v-for="(part, i) in currentParts" :key="i">
                                            <strong v-if="part.strong" class="font-bold text-talents-700">{{ part.text }}</strong>
                                            <template v-else>{{ part.text }}</template>
                                        </template>
                                    </p>

                                    <div
                                        class="mt-8 grid grid-cols-1 gap-3 sm:grid-cols-4"
                                        role="radiogroup"
                                        :aria-labelledby="questionId"
                                    >
                                        <button
                                            v-for="option in scale"
                                            :key="option.value"
                                            :ref="(el) => { if (el) optionRefs[option.value] = el; }"
                                            type="button"
                                            role="radio"
                                            :aria-checked="answers[current.dimension] === option.value"
                                            :tabindex="focusedValue === option.value ? 0 : -1"
                                            class="perception-option group relative flex min-h-[56px] items-center justify-between gap-3 rounded-2xl border-2 px-5 text-left text-base font-semibold transition sm:flex-col sm:justify-center sm:px-3 sm:py-4 sm:text-center"
                                            :class="answers[current.dimension] === option.value
                                                ? 'border-talents-600 bg-talents-600 text-white shadow-md'
                                                : 'border-slate-200 bg-white text-slate-700 hover:border-talents-300 hover:bg-talents-50'"
                                            :data-testid="`perception-option-${option.value}`"
                                            @click="select(option.value)"
                                            @keydown="onOptionKeydown"
                                            @focus="focusedValue = option.value"
                                        >
                                            <span>{{ option.label }}</span>
                                            <span
                                                class="text-xs font-medium tabular-nums"
                                                :class="answers[current.dimension] === option.value ? 'text-white/80' : 'text-slate-400'"
                                                aria-hidden="true"
                                            >{{ option.value }}</span>
                                        </button>
                                    </div>
                                    <p class="mt-4 hidden text-xs text-slate-400 sm:block">Use 1 a 4 ou as setas e Enter.</p>
                                </div>
                            </Transition>
                        </div>

                        <footer class="flex flex-col-reverse gap-3 border-t border-slate-100 px-6 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-10">
                            <button
                                type="button"
                                class="min-h-[44px] rounded-full px-5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-500 disabled:invisible"
                                :disabled="index === 0 || submitting"
                                @click="back"
                            >
                                Voltar
                            </button>
                            <div class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center">
                                <p v-if="errorMessage" class="text-sm text-red-600" role="alert">{{ errorMessage }}</p>
                                <button
                                    v-if="!isLast"
                                    type="button"
                                    class="min-h-[44px] rounded-full px-5 text-sm font-semibold text-talents-700 transition hover:bg-talents-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-talents-500 disabled:opacity-40"
                                    :disabled="!current || !answers[current.dimension]"
                                    @click="forward"
                                >
                                    Avançar
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    class="min-h-[48px] rounded-full bg-talents-600 px-8 text-base font-semibold text-white shadow-sm transition hover:bg-talents-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-talents-300 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500 disabled:shadow-none"
                                    :disabled="!ready || submitting"
                                    data-testid="perception-submit"
                                    @click="submit"
                                >
                                    {{ submitLabel(submitting, errorMessage) }}
                                </button>
                            </div>
                        </footer>
                    </div>
                </div>
            </section>
        </div>
    </Teleport>
</template>

<style scoped>
.perception-overlay {
    opacity: 0;
    transition: opacity 300ms ease-out;
}
.perception-overlay.is-visible {
    opacity: 1;
}
/* Modal do empresário: a página continua visível ao fundo (roxo bem escuro, 55%, desfoque leve). */
.perception-overlay--soft {
    background: rgb(var(--brand-120620) / 0.55);
    -webkit-backdrop-filter: blur(4px);
    backdrop-filter: blur(4px);
}
.perception-intro-logo {
    filter: brightness(0) invert(1);
}
/* Player vertical: no desktop até ~80vh de altura e largura proporcional; no celular, a largura toda. */
.perception-stage--box {
    left: 50%;
    top: 50%;
    aspect-ratio: var(--video-ratio, 0.5625);
    width: min(90vw, calc(80vh * var(--video-ratio, 0.5625)));
    translate: -50% -50%;
}
@media (max-width: 767px) {
    .perception-stage--box {
        width: min(100vw, calc(100dvh * var(--video-ratio, 0.5625)));
        border-radius: 0;
    }
}
@media (min-width: 768px) {
    .perception-stage:not(.perception-stage--box) .perception-video {
        width: auto;
        height: min(80vh, 100%);
        max-width: 100%;
    }
}
.perception-stage {
    transition: opacity 600ms ease;
}
/* Vídeo vertical no desktop: o vídeo inteiro no centro e as laterais com ele mesmo desfocado e escurecido. */
.perception-backdrop {
    filter: blur(40px) brightness(0.4);
    transform: scale(1.15);
}
/* Celular em retrato: o vídeo na largura toda, inteiro, sem fundo desfocado. */
@media (orientation: portrait) and (max-width: 767px) {
    .perception-backdrop {
        display: none;
    }
}
.perception-stage.is-leaving {
    opacity: 0;
    pointer-events: none;
}
.perception-questions {
    animation: perception-enter 600ms cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes perception-enter {
    from {
        opacity: 0;
        transform: scale(0.98);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}
.perception-option:focus-visible {
    outline: 3px solid var(--primary);
    outline-offset: 3px;
}
.perception-q-enter-active,
.perception-q-leave-active {
    transition: opacity 180ms ease, transform 180ms ease;
}
.perception-q-enter-from {
    opacity: 0;
    transform: translateX(12px);
}
.perception-q-leave-to {
    opacity: 0;
    transform: translateX(-12px);
}
@media (prefers-reduced-motion: reduce) {
    .perception-overlay,
    .perception-stage,
    .perception-option,
    .perception-q-enter-active,
    .perception-q-leave-active {
        transition: none !important;
    }
    .perception-questions {
        animation: none;
    }
    .perception-backdrop {
        display: none;
    }
    .perception-play {
        transform: none !important;
    }
}
</style>
