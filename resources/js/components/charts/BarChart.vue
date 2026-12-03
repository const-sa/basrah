<script setup lang="ts">
/** Vertical bars for one measure over a few categories (e.g. days of the week). */
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        values: number[];
        labels: string[];
        color: string;
        highlight?: number | null;
        height?: number;
        format?: (n: number) => string;
    }>(),
    { highlight: null, height: 200 },
);

const fmt = (n: number) => (props.format ? props.format(n) : String(n));

const W = 620;
const PAD = { t: 18, b: 24, s: 8 };

const H = computed(() => props.height);
const max = computed(() => Math.max(1, ...props.values));
const slot = computed(() => (W - PAD.s * 2) / Math.max(1, props.values.length));
const barW = computed(() => Math.min(56, slot.value * 0.55));
const plot = computed(() => H.value - PAD.t - PAD.b);

// RTL: the first category sits on the right, as the page reads.
const cx = (i: number) => W - PAD.s - slot.value * (i + 0.5);
const barH = (v: number) => (v / max.value) * plot.value;

const grid = computed(() => [0, 0.5, 1].map((f) => PAD.t + f * plot.value));
const hover = ref<number | null>(null);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${H}`" class="w-full" role="img" @mouseleave="hover = null">
        <line v-for="(g, i) in grid" :key="i" :x1="0" :x2="W" :y1="g" :y2="g" stroke="#E2E8F0" stroke-width="1" />

        <g v-for="(v, i) in values" :key="i" @mouseenter="hover = i">
            <rect :x="cx(i) - slot / 2" y="0" :width="slot" :height="H" fill="transparent" />
            <rect
                :x="cx(i) - barW / 2"
                :y="H - PAD.b - Math.max(barH(v), v ? 3 : 0)"
                :width="barW"
                :height="Math.max(barH(v), v ? 3 : 0)"
                rx="7"
                :fill="color"
                :fill-opacity="highlight === i || hover === i ? 1 : 0.55"
            />
            <text
                v-if="v || hover === i"
                :x="cx(i)"
                :y="H - PAD.b - barH(v) - 6"
                text-anchor="middle"
                fill="#334155"
                font-size="12"
                font-weight="800"
            >
                {{ fmt(v) }}
            </text>
            <text
                :x="cx(i)"
                :y="H - 6"
                text-anchor="middle"
                :fill="highlight === i ? color : '#94A3B8'"
                font-size="11"
                :font-weight="highlight === i ? 800 : 600"
            >
                {{ labels[i] }}
            </text>
        </g>
    </svg>
</template>
