<script setup>
/**
 * Campo com rótulo flutuante (também reage ao preenchimento automático). No tipo senha traz o botão
 * mostrar/ocultar, o aviso de Caps Lock e avisa o palco para entrar no modo foco.
 */
import { EnvelopeIcon, EyeIcon, EyeSlashIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    error: { type: String, default: '' },
    autocomplete: { type: String, default: null },
    autofocus: { type: Boolean, default: false },
});

const model = defineModel({ type: String, required: true });
const stage = inject('authStage', null);

const input = ref(null);
const isPassword = computed(() => props.type === 'password');
const revealed = ref(false);
const focused = ref(false);
const capsLock = ref(false);

const describedBy = computed(
    () => [props.error && `${props.id}-erro`, capsLock.value && `${props.id}-caps`].filter(Boolean).join(' ') || undefined,
);

watch(focused, (on) => {
    if (isPassword.value) {
        stage?.focus(on);
    }
});

watch(revealed, () => stage?.reveal());

/** Só o tipo do evento sai daqui, nunca o que foi digitado. */
const onInput = (event) => {
    if (isPassword.value) {
        stage?.type(String(event.inputType ?? '').startsWith('delete'));
    }
};

const onFocusOut = (event) => {
    if (!event.currentTarget.contains(event.relatedTarget)) {
        focused.value = false;
        capsLock.value = false;
    }
};

const checkCapsLock = (event) => {
    if (isPassword.value && event.getModifierState) {
        capsLock.value = event.getModifierState('CapsLock');
    }
};

onMounted(() => {
    if (props.autofocus) {
        input.value.focus();
    }
});

onBeforeUnmount(() => {
    if (isPassword.value && focused.value) {
        stage?.focus(false);
    }
});
</script>

<template>
    <div class="auth-field-group">
        <div
            class="auth-field"
            :class="{ 'has-error': error, 'has-toggle': isPassword }"
            @focusin="focused = true"
            @focusout="onFocusOut"
        >
            <component :is="isPassword ? LockClosedIcon : EnvelopeIcon" class="auth-field__icon" aria-hidden="true" />
            <input
                :id="id"
                ref="input"
                v-model="model"
                :name="id"
                :type="isPassword && revealed ? 'text' : type"
                :autocomplete="autocomplete"
                :autofocus="autofocus"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="describedBy"
                placeholder=" "
                required
                @input="onInput"
                @keydown="checkCapsLock"
                @keyup="checkCapsLock"
                @click="checkCapsLock"
            />
            <label :for="id">{{ label }}</label>
            <button
                v-if="isPassword"
                type="button"
                class="auth-field__toggle"
                :aria-label="revealed ? 'Ocultar senha' : 'Mostrar senha'"
                :aria-pressed="revealed"
                @mousedown.prevent
                @click="revealed = !revealed"
            >
                <component :is="revealed ? EyeSlashIcon : EyeIcon" aria-hidden="true" />
            </button>
        </div>

        <p v-if="capsLock" :id="`${id}-caps`" class="auth-field__caps" role="status">Caps Lock está ligado.</p>
        <p v-if="error" :id="`${id}-erro`" class="auth-field__error" role="alert">{{ error }}</p>
    </div>
</template>
