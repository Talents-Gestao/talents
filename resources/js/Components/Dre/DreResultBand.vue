<script setup>
defineProps({
    row: { type: Object, required: true },
    period: { type: Object, required: true },
});
</script>

<template>
    <div class="rounded-2xl border border-talents-200 bg-talents-50 px-4 py-4 sm:px-5">
        <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
            <div class="min-w-0">
                <h3 class="text-base font-semibold text-slate-900">{{ row.label }}</h3>
                <p class="mt-0.5 text-xs text-slate-600">{{ row.formula }}</p>
            </div>
            <p class="text-2xl font-semibold tabular-nums" :class="row.negative ? 'text-rose-700' : 'text-slate-900'">
                {{ row.amount }}
            </p>
        </div>
        <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm text-slate-700">
            <div class="flex gap-1.5">
                <dt>{{ row.margin_label }}</dt>
                <dd class="font-semibold tabular-nums">{{ row.margin }}</dd>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <dt>Variação sobre {{ period.base_title }}</dt>
                <dd class="font-semibold tabular-nums">{{ row.ah }}</dd>
                <dd class="text-slate-500">({{ row.base_amount }})</dd>
            </div>
        </dl>
    </div>
</template>
