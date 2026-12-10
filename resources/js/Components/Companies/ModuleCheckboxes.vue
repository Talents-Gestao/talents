<script setup>
/** Módulos da empresa (PRD 2.4): marcado = a empresa tem; vazio = não tem. */
defineProps({
    options: { type: Array, required: true },
    modelValue: { type: Object, required: true },
    notice: { type: String, default: null },
});

defineEmits(['toggle']);
</script>

<template>
    <fieldset data-testid="company-modules">
        <legend class="text-sm font-semibold text-slate-900">Módulos</legend>
        <p class="mt-1 text-xs text-gray-500">
            Marque o que a empresa tem. Escolher uma assinatura preenche as marcações; depois de salvo, o valor é da empresa.
        </p>
        <p
            v-if="notice"
            class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200"
            role="status"
            data-testid="company-modules-notice"
        >
            {{ notice }}
        </p>
        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
            <label
                v-for="option in options"
                :key="option.key"
                :for="`module-${option.key}`"
                class="flex items-start gap-3 rounded-xl border px-3 py-3 transition focus-within:ring-2 focus-within:ring-talents-500 focus-within:ring-offset-1"
                :class="[
                    modelValue[option.key] ? 'border-talents-300 bg-talents-50' : 'border-slate-200 bg-white hover:bg-slate-50',
                    option.required ? 'cursor-not-allowed' : 'cursor-pointer',
                ]"
            >
                <input
                    :id="`module-${option.key}`"
                    type="checkbox"
                    class="mt-0.5 h-5 w-5 rounded border-slate-300 text-talents-600 focus:ring-2 focus:ring-talents-500 disabled:cursor-not-allowed disabled:opacity-60"
                    :checked="modelValue[option.key]"
                    :disabled="option.required"
                    :aria-describedby="`module-${option.key}-help`"
                    @change="$emit('toggle', option.key, $event.target.checked)"
                />
                <span class="min-w-0">
                    <span class="block text-sm font-medium text-slate-900">{{ option.label }}</span>
                    <span :id="`module-${option.key}-help`" class="block text-xs text-slate-500">{{ option.help }}<template v-if="option.required"> Obrigatório.</template></span>
                </span>
            </label>
        </div>
    </fieldset>
</template>
