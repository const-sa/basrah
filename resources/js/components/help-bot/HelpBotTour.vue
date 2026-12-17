<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import useTour from './useTour'

const { tour, next, previous, stop, resume } = useTour()

const step = computed(() => tour.steps[tour.index] ?? null)
const isLast = computed(() => tour.index >= tour.steps.length - 1)

const spotStyle = computed(() => tour.rect && {
    top: tour.rect.top + 'px',
    left: tour.rect.left + 'px',
    width: tour.rect.width + 'px',
    height: tour.rect.height + 'px',
})

const cardStyle = computed(() => {
    if (!tour.rect) return {}

    const width = Math.min(320, window.innerWidth - 24)
    const center = tour.rect.left + tour.rect.width / 2
    const left = Math.max(12, Math.min(window.innerWidth - width - 12, center - width / 2))

    return tour.placement === 'bottom'
        ? { top: tour.rect.top + tour.rect.height + 12 + 'px', left: left + 'px', width: width + 'px' }
        : { top: Math.max(12, tour.rect.top - 12) + 'px', left: left + 'px', width: width + 'px', transform: 'translateY(-100%)' }
})

function onKey(event) {
    if (!tour.active) return
    if (event.key === 'Escape') stop()
}

onMounted(() => {
    resume()
    window.addEventListener('keydown', onKey)
})

onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
    <teleport to="body">
        <div v-if="tour.active && step" class="hb-tour not-print" dir="rtl">
            <div v-if="tour.found && tour.rect" class="hb-tour-spot" :style="spotStyle"></div>
            <div v-else class="hb-tour-dim"></div>

            <div class="hb-tour-card" :class="{ floating: !tour.found || !tour.rect }" :style="tour.found ? cardStyle : {}">
                <div class="hb-tour-top">
                    <span class="hb-tour-badge">{{ tour.index + 1 }} / {{ tour.steps.length }}</span>
                    <span class="hb-tour-title">{{ tour.title }}</span>
                    <button type="button" class="hb-tour-x" title="إنهاء الجولة" @click="stop()">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <p class="hb-tour-say">
                    <i class="fa-solid" :class="step.click ? 'fa-hand-pointer' : (step.scope === 'field' ? 'fa-keyboard' : 'fa-lightbulb')"></i>
                    {{ step.say }}
                </p>

                <p v-if="!tour.found && step.find" class="hb-tour-miss">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    أبحث عن «{{ step.find }}» في الشاشة... إذا كانت القائمة مغلقة افتحها، أو اضغط «التالي» للمتابعة.
                </p>

                <div class="hb-tour-progress">
                    <span :style="{ width: ((tour.index + 1) / tour.steps.length) * 100 + '%' }"></span>
                </div>

                <div class="hb-tour-actions">
                    <button type="button" class="hb-tour-btn ghost" :disabled="tour.index === 0" @click="previous">
                        <i class="fa-solid fa-arrow-right"></i> السابق
                    </button>
                    <button type="button" class="hb-tour-btn" @click="next">
                        {{ isLast ? 'إنهاء' : (step.click && tour.found ? 'تخطي' : 'التالي') }}
                        <i v-if="!isLast" class="fa-solid fa-arrow-left"></i>
                        <i v-else class="fa-solid fa-check"></i>
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<style scoped>
.hb-tour {
    position: fixed;
    inset: 0;
    z-index: 2050;
    pointer-events: none;
    font-size: 14px;
}

.hb-tour-spot {
    position: fixed;
    border: 2px solid #22d3ee;
    border-radius: 10px;
    box-shadow: 0 0 0 9999px rgba(15, 23, 42, .5), 0 0 0 6px rgba(34, 211, 238, .35);
    transition: top .25s ease, left .25s ease, width .25s ease, height .25s ease;
    animation: hb-pulse 1.6s infinite;
}

.hb-tour-dim {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, .25);
}

@keyframes hb-pulse {
    0%, 100% { box-shadow: 0 0 0 9999px rgba(15, 23, 42, .5), 0 0 0 4px rgba(34, 211, 238, .45); }
    50% { box-shadow: 0 0 0 9999px rgba(15, 23, 42, .5), 0 0 0 10px rgba(34, 211, 238, .15); }
}

.hb-tour-card {
    position: fixed;
    padding: 12px 14px;
    border-radius: 14px;
    background: #fff;
    color: #1e293b;
    box-shadow: 0 18px 40px rgba(15, 23, 42, .3);
    pointer-events: auto;
    transition: top .25s ease, left .25s ease;
}

.hb-tour-card.floating {
    bottom: 96px;
    left: 50%;
    width: min(360px, calc(100vw - 24px));
    transform: translateX(-50%);
}

:global(html[data-theme="dark"]) .hb-tour-card {
    background: #1b2430;
    color: #e2e8f0;
}

.hb-tour-top {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-bottom: 6px;
}

.hb-tour-badge {
    padding: 1px 8px;
    border-radius: 10px;
    background: #03a0bc;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
}

.hb-tour-title {
    flex: 1;
    overflow: hidden;
    color: #64748b;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.hb-tour-x {
    border: 0;
    background: none;
    color: #94a3b8;
}

.hb-tour-say {
    display: flex;
    gap: 8px;
    margin: 0 0 8px;
    font-weight: 700;
    line-height: 1.6;
}

.hb-tour-say i {
    margin-top: 4px;
    color: #03a0bc;
}

.hb-tour-miss {
    margin: 0 0 8px;
    padding: 6px 8px;
    border-radius: 8px;
    background: #fff7ed;
    color: #9a3412;
    font-size: 12.5px;
}

.hb-tour-progress {
    height: 4px;
    margin-bottom: 10px;
    overflow: hidden;
    border-radius: 4px;
    background: #e2e8f0;
}

.hb-tour-progress span {
    display: block;
    height: 100%;
    background: #03a0bc;
    transition: width .25s;
}

.hb-tour-actions {
    display: flex;
    gap: 8px;
    justify-content: space-between;
}

.hb-tour-btn {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    padding: 5px 14px;
    border: 0;
    border-radius: 8px;
    background: #03a0bc;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
}

.hb-tour-btn.ghost {
    background: transparent;
    color: #64748b;
}

.hb-tour-btn:disabled {
    opacity: .4;
}
</style>
