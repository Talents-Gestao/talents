<script setup>
import { nextTick, ref, watch } from 'vue';

const props = defineProps({
    topics: { type: Array, required: true },
    active: { type: String, default: null },
    orientation: { type: String, default: 'vertical' },
});
const emit = defineEmits(['go']);

const list = ref(null);

/** Chips: mantém o tópico visível à vista, rolando só a própria faixa. */
watch(() => props.active, async (key) => {
    if (props.orientation !== 'horizontal' || !list.value) return;
    await nextTick();
    const chip = list.value.querySelector(`[data-topic="${key}"]`);
    if (chip) {
        list.value.scrollTo({ left: chip.offsetLeft - list.value.clientWidth / 2 + chip.offsetWidth / 2 });
    }
});
</script>

<template>
    <nav aria-label="Tópicos do DRE">
        <ul ref="list" :class="orientation === 'horizontal' ? 'relative flex gap-2 overflow-x-auto p-0.5' : 'space-y-0.5'">
            <li v-for="topic in topics" :key="topic.key" class="shrink-0">
                <button
                    type="button"
                    :data-topic="topic.key"
                    :aria-current="active === topic.key ? 'true' : undefined"
                    class="text-left text-sm transition focus:outline-none focus:ring-2 focus:ring-talents-500"
                    :class="[
                        orientation === 'horizontal' ? 'whitespace-nowrap rounded-full px-3 py-1.5 ring-1 ring-slate-200' : 'w-full rounded-lg px-3 py-1.5',
                        active === topic.key ? 'bg-talents-600 text-white' : 'bg-white text-slate-700 hover:bg-slate-100',
                        topic.kind === 'subtotal' ? 'font-semibold' : '',
                    ]"
                    @click="emit('go', topic.key)"
                >
                    {{ topic.label }}
                </button>
            </li>
        </ul>
    </nav>
</template>
