<script setup>
/**
 * Card do link dos colaboradores (PRD 7.14): copiar, WhatsApp, e-mail e QR code; desativar e gerar novo link.
 * No portal (company_admin) e na tela da empresa no admin.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { shareLinks } from '@/utils/perceptionQuestionnaire';

const props = defineProps({
    invite: { type: Object, required: true },
    companyName: { type: String, default: '' },
    qrUrl: { type: String, default: null },
    releaseUrl: { type: String, default: null },
    deactivateUrl: { type: String, default: null },
    regenerateUrl: { type: String, default: null },
    title: { type: String, default: 'Convide sua equipe' },
    /** Texto do estado «não liberado» (o portal pede o questionário; o admin só informa). */
    pendingText: {
        type: String,
        default: 'Conclua o questionário de boas-vindas para liberar o link da sua equipe. Ele aparece ao entrar no sistema.',
    },
});

const copied = ref(false);
const showQr = ref(false);
const busy = ref(false);
const share = computed(() => (props.invite.url ? shareLinks(props.invite.url, props.companyName) : null));

async function copy() {
    if (!props.invite.url) {
        return;
    }
    try {
        await navigator.clipboard.writeText(props.invite.url);
    } catch {
        const input = document.createElement('input');
        input.value = props.invite.url;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
    }
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 2000);
}

function post(url, confirmText) {
    if (!url || (confirmText && !window.confirm(confirmText))) {
        return;
    }
    busy.value = true;
    router.post(url, {}, { preserveScroll: true, onFinish: () => { busy.value = false; } });
}
</script>

<template>
    <section class="surface-card p-6" data-testid="team-invite-card">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Um link anônimo para a equipe assistir ao vídeo e responder o questionário de percepção.
                </p>
            </div>
            <span
                v-if="invite.released"
                class="shrink-0 rounded-full px-3 py-1 text-xs font-semibold"
                :class="invite.active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-slate-600 ring-1 ring-slate-200'"
            >
                {{ invite.active ? 'Ativo' : 'Desativado' }}
            </span>
        </div>

        <p
            v-if="invite.questionnaire_ready === false"
            class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200"
            data-testid="team-invite-preparing"
        >
            O questionário da equipe está em preparação; quem abrir o link verá uma página de espera.
        </p>

        <!-- Antes da liberação -->
        <div v-if="!invite.released" class="mt-5 rounded-xl bg-talents-50 px-4 py-4 text-sm text-talents-900" data-testid="team-invite-pending">
            <p>{{ pendingText }}</p>
            <button
                v-if="releaseUrl"
                type="button"
                class="mt-3 inline-flex min-h-[40px] items-center rounded-full bg-talents-600 px-5 text-sm font-semibold text-white hover:bg-talents-700 disabled:opacity-50"
                :disabled="busy"
                @click="post(releaseUrl)"
            >
                Liberar link
            </button>
        </div>

        <!-- Link ativo -->
        <div v-else-if="invite.active && invite.url" class="mt-5 space-y-4">
            <div class="flex flex-col gap-2 sm:flex-row">
                <label class="sr-only" for="team-invite-url">Link dos colaboradores</label>
                <input
                    id="team-invite-url"
                    :value="invite.url"
                    readonly
                    class="min-h-[44px] w-full rounded-lg border-slate-300 bg-slate-50 text-sm text-slate-700"
                    data-testid="team-invite-url"
                    @focus="$event.target.select()"
                />
                <button
                    type="button"
                    class="min-h-[44px] shrink-0 rounded-lg bg-talents-600 px-5 text-sm font-semibold text-white hover:bg-talents-700"
                    @click="copy"
                >
                    {{ copied ? 'Copiado!' : 'Copiar link' }}
                </button>
            </div>
            <div class="flex flex-wrap gap-2">
                <a
                    :href="share.whatsapp"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-[40px] items-center rounded-full bg-emerald-600 px-4 text-sm font-semibold text-white hover:bg-emerald-700"
                >WhatsApp</a>
                <a
                    :href="share.email"
                    class="inline-flex min-h-[40px] items-center rounded-full bg-white px-4 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50"
                >E-mail</a>
                <button
                    v-if="qrUrl"
                    type="button"
                    class="inline-flex min-h-[40px] items-center rounded-full bg-white px-4 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50"
                    :aria-expanded="showQr"
                    @click="showQr = !showQr"
                >{{ showQr ? 'Ocultar QR code' : 'QR code' }}</button>
            </div>
            <div v-if="showQr && qrUrl" class="flex flex-col items-start gap-2">
                <img :src="qrUrl" alt="QR code do link dos colaboradores" class="h-48 w-48 rounded-lg bg-white p-2 ring-1 ring-slate-200" />
                <a :href="qrUrl" download="qr-colaboradores.svg" class="text-sm font-medium text-talents-700 hover:underline">Baixar QR code</a>
            </div>
        </div>

        <!-- Desativado -->
        <p v-else class="mt-5 text-sm text-slate-600">O link está desativado: ninguém responde por ele. Gere um novo link para voltar a convidar.</p>

        <div v-if="invite.released" class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
            <p class="text-sm text-slate-600">
                <strong class="font-semibold tabular-nums text-slate-900">{{ invite.responses_count }}</strong>
                {{ invite.responses_count === 1 ? 'resposta recebida' : 'respostas recebidas' }}
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    v-if="deactivateUrl && invite.active"
                    type="button"
                    class="min-h-[40px] rounded-full px-4 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50"
                    :disabled="busy"
                    @click="post(deactivateUrl, 'Desativar o link? Quem tentar abrir verá «página não encontrada».')"
                >Desativar</button>
                <button
                    v-if="regenerateUrl"
                    type="button"
                    class="min-h-[40px] rounded-full px-4 text-sm font-semibold text-talents-700 ring-1 ring-talents-200 hover:bg-talents-50 disabled:opacity-50"
                    :disabled="busy"
                    @click="post(regenerateUrl, 'Gerar um novo link? O link atual deixa de funcionar.')"
                >Gerar novo link</button>
            </div>
        </div>
    </section>
</template>
