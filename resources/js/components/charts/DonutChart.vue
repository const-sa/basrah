<script setup lang="ts">
/** حلقة أجزاء من كل — تصلح حين يكون المجموع معنًى (حجوزات كل قاعة من الكل). */
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        segments: { label: string; value: number; color: string }[];
        centerValue: string | number;
        centerLabel?: string;
        size?: number;
    }>(),
    { size: 150 },
);

const R = 52;
const C = 2 * Math.PI * R;
const GAP = 3; // فاصلٌ بلون السطح يمنع التصاق قوسين متجاورين

const total = computed(() => props.segments.reduce((a, s) => a + s.value, 0));

const arcs = computed(() => {
    let acc = 0;

    return props.segments.map((s) => {
        const frac = total.value ? s.value / total.value : 0;
        const len = Math.max(0, frac * C - (frac > 0 && frac < 1 ? GAP : 0));
        const arc = { ...s, dash: `${len.toFixed(2)} ${(C - len).toFixed(2)}`, offset: (-acc * C).toFixed(2) };
        acc += frac;

        return arc;
    });
});

const share = (v: number) => (total.value ? Math.round((v / total.value) * 100) : 0);
</script>

<template>
    <div class="flex flex-col items-center gap-3">
        <svg :width="size" :height="size" viewBox="0 0 128 128" role="img" :aria-label="centerLabel">
            <circle cx="64" cy="64" :r="R" fill="none" stroke="#F1F5F9" stroke-width="13" />
            <circle
                v-for="a in arcs"
                :key="a.label"
                cx="64"
                cy="64"
                :r="R"
                fill="none"
                :stroke="a.color"
                stroke-width="13"
                :stroke-dasharray="a.dash"
                :stroke-dashoffset="a.offset"
                transform="rotate(-90 64 64)"
            />
            <text x="64" y="60" text-anchor="middle" dominant-baseline="middle" fill="#0F172A" font-size="24" font-weight="800" direction="ltr">
                {{ centerValue }}
            </text>
            <text x="64" y="82" text-anchor="middle" dominant-baseline="middle" fill="#94A3B8" font-size="11" font-weight="700">
                {{ centerLabel }}
            </text>
        </svg>

        <ul class="grid w-full gap-1.5">
            <li v-for="s in segments" :key="s.label" class="flex items-center gap-2 text-xs font-bold text-slate-600">
                <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="{ background: s.color }"></span>
                <span class="min-w-0 flex-1 truncate">{{ s.label }}</span>
                <span class="text-slate-800" dir="ltr">{{ s.value }}</span>
                <span class="w-10 text-left text-[11px] text-slate-400" dir="ltr">{{ share(s.value) }}%</span>
            </li>
        </ul>
    </div>
</template>
