<script setup>
import DreSparkline from '@/Components/Dre/DreSparkline.vue';
import { drePalette } from '@/utils/dreCharts';
import { ArrowDownRightIcon, ArrowUpRightIcon, ChevronDownIcon, MinusIcon } from '@heroicons/vue/20/solid';
import { computed, ref } from 'vue';

/**
 * Faixa de destaque do modo «Ver DRE»: o lucro líquido do período em número grande, com a margem e a variação
 * sobre a base de comparação; ao lado, receita líquida, margem bruta e peso dos impostos com a minitendência dos
 * últimos 6 meses. Os demais indicadores ficam recolhidos. Tudo pronto do servidor (DreView sobre o DreReportBuilder).
 */
const props = defineProps({
    hero: { type: Object, required: true },
    trends: { type: Object, required: true },
});

const palette = drePalette();
const moreOpen = ref(false);

const lower = (text) => text.charAt(0).toLowerCase() + text.slice(1);
const change = computed(() => props.hero.change);
const changeIcon = computed(() => ({ up: ArrowUpRightIcon, down: ArrowDownRightIcon, flat: MinusIcon })[change.value.direction] ?? MinusIcon);
const changeText = computed(() => {
    const c = change.value;
    if (!c.direction) return null;
    if (c.direction === 'flat') return `Igual a ${lower(c.base_title)}`;
    return `${c.diff}${c.pct !== '—' ? ` (${c.pct})` : ''} vs. ${lower(c.base_title)}`;
});
const KPI_HINT = { net_revenue: 'Receitas − devoluções − impostos', gross_margin: 'Lucro bruto ÷ receita líquida', tax_weight: 'Impostos ÷ receita bruta' };
</script>

<template>
    <section aria-label="Destaque do período">
        <div class="dre-hero">
            <div class="dre-hero__main">
                <p class="dre-hero__kicker">Lucro líquido · {{ hero.title }}</p>
                <p class="dre-hero__value" :class="{ 'dre-hero__value--loss': hero.net_profit.negative }">{{ hero.net_profit.value }}</p>
                <div class="relative z-[1] mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <span v-if="hero.net_profit.negative" class="dre-hero__pill dre-hero__pill--down">Prejuízo</span>
                    <span class="dre-hero__pill">Margem líquida {{ hero.net_margin.value }}</span>
                    <span
                        v-if="changeText"
                        class="dre-hero__pill"
                        :class="{ 'dre-hero__pill--up': change.direction === 'up', 'dre-hero__pill--down': change.direction === 'down' }"
                    >
                        <component :is="changeIcon" class="h-4 w-4" aria-hidden="true" />
                        <span class="sr-only">{{ change.direction === 'up' ? 'Subiu' : change.direction === 'down' ? 'Caiu' : 'Estável' }}:</span>
                        {{ changeText }}
                    </span>
                    <span v-else-if="hero.has_data" class="text-xs opacity-80">Sem lançamentos em {{ lower(change.base_title) }} para comparar</span>
                    <span v-else class="text-xs opacity-80">Sem lançamentos no período</span>
                </div>
            </div>

            <ul class="grid gap-3 sm:grid-cols-3" aria-label="Indicadores">
                <li v-for="kpi in hero.kpis" :key="kpi.key" class="dre-card dre-kpi">
                    <span class="dre-kpi__label">{{ kpi.label }}</span>
                    <span class="dre-kpi__value" :class="{ 'dre-negative': kpi.negative }">{{ kpi.value }}</span>
                    <span class="dre-kpi__hint">{{ KPI_HINT[kpi.key] }}</span>
                    <div class="mt-auto flex items-end justify-between gap-2 pt-2">
                        <span class="text-[0.6875rem] font-semibold uppercase tracking-wider text-[rgb(var(--ui-muted))]">6 meses</span>
                        <DreSparkline :points="trends[kpi.key]" :color="kpi.key === 'tax_weight' ? palette.segments.deductions : palette.total" :label="kpi.label" />
                    </div>
                </li>
            </ul>
        </div>

        <button type="button" class="dre-link mt-2" :aria-expanded="moreOpen" @click="moreOpen = !moreOpen">
            Mais indicadores
            <ChevronDownIcon class="h-4 w-4 transition-transform duration-200 motion-reduce:transition-none" :class="{ 'rotate-180': moreOpen }" aria-hidden="true" />
        </button>
        <dl v-if="moreOpen" class="dre-card mt-2 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="card in hero.more" :key="card.key">
                <dt class="dre-kpi__label">{{ card.label }}</dt>
                <dd class="text-lg font-bold" :class="{ 'dre-negative': card.negative }">{{ card.value }}</dd>
                <dd class="dre-kpi__hint">{{ card.hint }}</dd>
            </div>
        </dl>
    </section>
</template>
