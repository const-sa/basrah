<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import useHelpBot from './useHelpBot'
import useTour from './useTour'
import HelpBotAnswer from './HelpBotAnswer.vue'
import HelpBotBrowse from './HelpBotBrowse.vue'
import HelpBotTour from './HelpBotTour.vue'

const props = defineProps({
    area: { type: String, default: 'admin' },
})

const page = usePage()
const { state, hasConversation, loadWelcome, ask, openTopic, openPeriod, choose, startAction, resume, rate, reset, typeahead } = useHelpBot()

const lastBot = computed(() => [...state.messages].reverse().find((m) => m.from === 'bot')?.id ?? null)
const { tour, start: startTour, finished } = useTour()

const draft = ref('')
const body = ref(null)
const input = ref(null)
const hints = ref([])
const hintIndex = ref(-1)
let hintTimer = null
let hintSeq = 0

if (state.area !== props.area) {
    state.sections = null
    state.welcome = null
}
state.area = props.area
state.page = page.props.routeName ?? null

const routeName = computed(() => page.props.routeName ?? null)

watch(routeName, (value) => {
    state.page = value
    if (state.open && !hasConversation.value) loadWelcome()
})

function scrollDown() {
    nextTick(() => {
        if (body.value) body.value.scrollTop = body.value.scrollHeight
    })
}

watch(() => state.messages.length, scrollDown)
watch(() => state.loading, scrollDown)

function toggle() {
    state.open = !state.open

    if (state.open) {
        loadWelcome()
        scrollDown()
        nextTick(() => input.value?.focus())
    }
}

function submit() {
    if (hintIndex.value >= 0 && hints.value[hintIndex.value]) {
        pick(hints.value[hintIndex.value])
        return
    }

    const text = draft.value.trim()
    if (!text) return

    draft.value = ''
    closeHints()
    ask(text)
}

function pick(topic) {
    draft.value = ''
    closeHints()
    openTopic(topic)
}

function closeHints() {
    hints.value = []
    hintIndex.value = -1
    clearTimeout(hintTimer)
    hintSeq++
}

watch(draft, (value) => {
    clearTimeout(hintTimer)
    hintIndex.value = -1

    if (value.trim().length < 2 || state.action) {
        hints.value = []
        return
    }

    const seq = ++hintSeq
    hintTimer = setTimeout(async () => {
        const result = await typeahead(value)
        if (seq === hintSeq && draft.value === value) hints.value = result
    }, 220)
})

function onBlur() {
    setTimeout(closeHints, 150)
}

function onKey(event) {
    if (!hints.value.length) return

    if (event.key === 'ArrowDown') {
        event.preventDefault()
        hintIndex.value = (hintIndex.value + 1) % hints.value.length
    } else if (event.key === 'ArrowUp') {
        event.preventDefault()
        hintIndex.value = hintIndex.value <= 0 ? hints.value.length - 1 : hintIndex.value - 1
    } else if (event.key === 'Escape') {
        closeHints()
    }
}

function launchTour(answer) {
    state.open = false
    finished.value = false
    startTour(answer.tour, answer.title)
}

watch(() => finished.value, (done) => {
    if (done) {
        finished.value = false
        state.open = true
        state.messages.push({ id: Date.now(), from: 'bot', rated: null, answer: { type: 'chat', title: 'أحسنت! انتهت الجولة 🎉', points: ['إذا احتجت شرح أي عملية أخرى اكتب سؤالك.'], related: [] } })
    }
})

function newChat() {
    reset()
    loadWelcome(true)
}

function onShortcut(event) {
    if ((event.ctrlKey || event.metaKey) && event.key === '/') {
        event.preventDefault()
        toggle()
    }
}

const stopNavigate = router.on('navigate', () => {
    if (window.innerWidth < 576) state.open = false
})

onMounted(() => window.addEventListener('keydown', onShortcut))
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onShortcut)
    stopNavigate()
})

const welcome = computed(() => state.welcome)
</script>

<template>
    <div class="help-bot not-print" :class="{ 'is-open': state.open }" dir="rtl">
        <transition name="hb-pop">
            <section v-if="state.open" class="hb-panel" :class="{ wide: state.wide }" role="dialog" aria-label="مساعد النظام">
                <header class="hb-head">
                    <span class="hb-avatar"><i class="fa-solid fa-headset"></i><span class="hb-online"></span></span>
                    <div class="hb-head-text">
                        <strong>مساعد النظام</strong>
                        <small>يشرح لك ويريك مكان كل شيء</small>
                    </div>
                    <button type="button" class="hb-icon hb-wide-toggle" :title="state.wide ? 'تصغير النافذة' : 'عرض موسّع'" @click="state.wide = !state.wide">
                        <i class="fa-solid" :class="state.wide ? 'fa-down-left-and-up-right-to-center' : 'fa-up-right-and-down-left-from-center'"></i>
                    </button>
                    <button v-if="hasConversation" type="button" class="hb-icon" title="محادثة جديدة" @click="newChat">
                        <i class="fa-solid fa-rotate-right"></i>
                    </button>
                    <button type="button" class="hb-icon" title="إغلاق (Ctrl + /)" @click="toggle">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>

                <nav class="hb-tabs">
                    <button type="button" :class="{ active: state.view === 'chat' }" @click="state.view = 'chat'">
                        <i class="fa-solid fa-comments"></i> المحادثة
                    </button>
                    <button type="button" :class="{ active: state.view === 'browse' }" @click="state.view = 'browse'">
                        <i class="fa-solid fa-layer-group"></i> المواضيع
                    </button>
                </nav>

                <div v-show="state.view === 'browse'" class="hb-body">
                    <HelpBotBrowse v-if="state.view === 'browse'" @topic="openTopic" />
                </div>

                <div v-show="state.view === 'chat'" ref="body" class="hb-body">
                    <div class="hb-msg hb-bot">
                        <div class="hb-bubble">
                            <p class="mb-2">{{ welcome?.greeting ?? '...' }}</p>

                            <div v-if="welcome?.page" class="hb-here">
                                <div class="hb-here-title">
                                    <i class="fa-solid fa-location-dot"></i> أنت الآن في: <strong>{{ welcome.page.title }}</strong>
                                </div>
                                <div class="hb-chips">
                                    <button type="button" class="hb-chip solid" @click="ask('وش اقدر اسوي هنا')">
                                        <i class="fa-solid fa-circle-info"></i> ماذا أفعل هنا؟
                                    </button>
                                    <button v-for="item in welcome.page.topics.slice(0, 5)" :key="item.id" type="button" class="hb-chip" @click="openTopic(item)">
                                        {{ item.title }}
                                    </button>
                                </div>
                            </div>

                            <div v-if="welcome?.stats?.length" class="mt-2">
                                <span class="hb-muted"><i class="fa-solid fa-chart-simple"></i> أرقام سريعة:</span>
                                <div class="hb-chips">
                                    <button v-for="item in welcome.stats" :key="item.id" type="button" class="hb-chip stat" @click="openTopic(item)">
                                        {{ item.title }}
                                    </button>
                                </div>
                            </div>

                            <div v-if="welcome?.starters?.length" class="mt-2">
                                <span class="hb-muted">أكثر ما يُسأل عنه:</span>
                                <div class="hb-chips">
                                    <button v-for="item in welcome.starters" :key="item.id" type="button" class="hb-chip" @click="openTopic(item)">
                                        {{ item.title }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-for="message in state.messages" :key="message.id" class="hb-msg" :class="message.from === 'user' ? 'hb-user' : 'hb-bot'">
                        <div v-if="message.from === 'user'" class="hb-bubble">{{ message.text }}</div>
                        <div v-else class="hb-bubble">
                            <HelpBotAnswer :message="message" :active="message.id === lastBot && !state.loading" @topic="openTopic" @tour="launchTour"
                                @rate="rate(message, $event)" @period="openPeriod(message.answer, $event)"
                                @choose="choose" @start="startAction" @resume="resume" />
                        </div>
                    </div>

                    <div v-if="state.loading" class="hb-msg hb-bot">
                        <div class="hb-bubble hb-typing"><span></span><span></span><span></span></div>
                    </div>
                </div>

                <form class="hb-foot" @submit.prevent="submit">
                    <div v-if="hints.length" class="hb-hints">
                        <button v-for="(hint, i) in hints" :key="hint.id" type="button" :class="{ active: i === hintIndex }" @mousedown.prevent="pick(hint)">
                            <i class="fa-solid fa-magnifying-glass"></i> {{ hint.title }}
                        </button>
                    </div>
                    <input ref="input" v-model="draft" type="text" maxlength="500" class="hb-input" autocomplete="off"
                        :placeholder="state.action ? 'اكتب الإجابة هنا، أو «إلغاء» للإيقاف...' : 'اكتب سؤالك أو اطلب: أضف عميل / كم حجز اليوم...'" :disabled="state.loading" @keydown="onKey" @blur="onBlur">
                    <button type="submit" class="hb-send" :disabled="state.loading || !draft.trim()" title="إرسال">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>
                </form>
            </section>
        </transition>

        <button v-show="!tour.active" type="button" class="hb-fab" :title="state.open ? 'إغلاق المساعد' : 'مساعد النظام (Ctrl + /)'" @click="toggle">
            <i class="fa-solid" :class="state.open ? 'fa-xmark' : 'fa-headset'"></i>
        </button>

        <HelpBotTour />
    </div>
</template>

<style>
.help-bot {
    --hb-primary: #03a0bc;
    --hb-primary-soft: #e5f6f9;
    --hb-bg: #ffffff;
    --hb-surface: #f5f8fb;
    --hb-text: #1e293b;
    --hb-muted: #64748b;
    --hb-border: #e2e8f0;
    --hb-user: #03a0bc;
    --hb-warn: #b45309;
    position: fixed;
    bottom: 20px;
    inset-inline-start: 20px;
    z-index: 1045;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
    font-size: 14px;
}

html[data-theme="dark"] .help-bot {
    --hb-primary: #22b8d4;
    --hb-primary-soft: #12343c;
    --hb-bg: #1b2430;
    --hb-surface: #232e3c;
    --hb-text: #e2e8f0;
    --hb-muted: #94a3b8;
    --hb-border: #334155;
    --hb-user: #0e7f95;
    --hb-warn: #fbbf24;
}

.help-bot .hb-fab {
    width: 56px;
    height: 56px;
    border: 0;
    border-radius: 50%;
    background: linear-gradient(135deg, #03a0bc, #0e7490);
    color: #fff;
    font-size: 22px;
    box-shadow: 0 8px 24px rgba(3, 160, 188, .35);
    transition: transform .15s;
}

.help-bot .hb-fab:hover {
    transform: scale(1.06);
}

.help-bot .hb-panel {
    width: 400px;
    max-width: calc(100vw - 32px);
    height: 600px;
    max-height: calc(100vh - 110px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--hb-border);
    border-radius: 18px;
    background: var(--hb-bg);
    color: var(--hb-text);
    box-shadow: 0 18px 48px rgba(15, 23, 42, .22);
}

.help-bot .hb-panel.wide {
    width: 760px;
    height: 680px;
}

.help-bot .hb-panel {
    transition: width .2s ease, height .2s ease;
}

@media (max-width: 900px) {
    .help-bot .hb-wide-toggle {
        display: none;
    }

    .help-bot .hb-panel.wide {
        width: 400px;
        height: 600px;
    }
}

.help-bot .hb-period.count {
    background: #ede9fe;
    color: #6d28d9;
}

.help-bot .hb-table-wrap {
    max-height: 340px;
    overflow: auto;
    border: 1px solid var(--hb-border);
    border-radius: 10px;
}

.help-bot .hb-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.5px;
}

.help-bot .hb-table th {
    position: sticky;
    top: 0;
    padding: 7px 8px;
    background: var(--hb-surface);
    color: var(--hb-muted);
    font-weight: 600;
    text-align: start;
    white-space: nowrap;
}

.help-bot .hb-table td {
    padding: 6px 8px;
    border-top: 1px solid var(--hb-border);
    white-space: nowrap;
}

.help-bot .hb-table tbody tr:nth-child(even) td {
    background: rgba(127, 127, 127, .04);
}

.help-bot .hb-table tr.link {
    cursor: pointer;
}

.help-bot .hb-table tr.link:hover td {
    background: var(--hb-primary-soft);
    color: var(--hb-primary);
}

.help-bot .hb-empty {
    padding: 16px;
    border: 1px dashed var(--hb-border);
    border-radius: 10px;
    color: var(--hb-muted);
    text-align: center;
}

.help-bot .hb-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    background: linear-gradient(135deg, #03a0bc, #0e7490);
    color: #fff;
}

.help-bot .hb-head-text {
    display: flex;
    flex: 1;
    flex-direction: column;
    line-height: 1.3;
}

.help-bot .hb-head-text small {
    opacity: .85;
    font-size: 11.5px;
}

.help-bot .hb-avatar {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .2);
}

.help-bot .hb-online {
    position: absolute;
    bottom: 1px;
    inset-inline-end: 1px;
    width: 10px;
    height: 10px;
    border: 2px solid #0e7490;
    border-radius: 50%;
    background: #4ade80;
}

.help-bot .hb-icon {
    padding: 4px 6px;
    border: 0;
    border-radius: 6px;
    background: none;
    color: inherit;
}

.help-bot .hb-icon:hover {
    background: rgba(127, 127, 127, .15);
}

.help-bot .hb-tabs {
    display: flex;
    border-bottom: 1px solid var(--hb-border);
    background: var(--hb-bg);
}

.help-bot .hb-tabs button {
    flex: 1;
    padding: 8px;
    border: 0;
    border-bottom: 2px solid transparent;
    background: none;
    color: var(--hb-muted);
    font-size: 13px;
    font-weight: 600;
}

.help-bot .hb-tabs button.active {
    border-bottom-color: var(--hb-primary);
    color: var(--hb-primary);
}

.help-bot .hb-body {
    flex: 1;
    overflow-y: auto;
    padding: 14px;
    background: var(--hb-surface);
}

.help-bot .hb-msg {
    display: flex;
    margin-bottom: 12px;
    animation: hb-in .2s ease;
}

@keyframes hb-in {
    from { opacity: 0; transform: translateY(6px); }
    to { opacity: 1; transform: none; }
}

.help-bot .hb-user {
    justify-content: flex-start;
}

.help-bot .hb-bot {
    justify-content: flex-end;
}

.help-bot .hb-bubble {
    max-width: 92%;
    padding: 10px 12px;
    border-radius: 14px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.help-bot .hb-user .hb-bubble {
    border-start-start-radius: 4px;
    background: var(--hb-user);
    color: #fff;
}

.help-bot .hb-bot .hb-bubble {
    width: 94%;
    border: 1px solid var(--hb-border);
    border-start-end-radius: 4px;
    background: var(--hb-bg);
}

.help-bot .hb-here {
    padding: 8px 10px;
    border-radius: 10px;
    background: var(--hb-primary-soft);
}

.help-bot .hb-here-title {
    margin-bottom: 4px;
    font-size: 13px;
}

.help-bot .hb-here-title i {
    color: var(--hb-primary);
}

.help-bot .hb-intro {
    margin-bottom: 4px;
    color: var(--hb-muted);
    font-size: 12px;
}

.help-bot .hb-title {
    display: flex;
    gap: 6px;
    align-items: baseline;
    color: var(--hb-primary);
    font-weight: 700;
}

.help-bot .is-fallback .hb-title,
.help-bot .is-error .hb-title,
.help-bot .is-clarify .hb-title {
    color: var(--hb-warn);
}

.help-bot .hb-section {
    margin: 2px 0 6px;
    color: var(--hb-muted);
    font-size: 11.5px;
}

.help-bot .hb-steps {
    margin: 6px 0 0;
    padding: 0;
    counter-reset: hb-step;
    list-style: none;
}

.help-bot .hb-steps > li {
    position: relative;
    margin-bottom: 6px;
    padding-inline-start: 30px;
    counter-increment: hb-step;
}

.help-bot .hb-steps > li::before {
    position: absolute;
    top: 2px;
    inset-inline-start: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 21px;
    height: 21px;
    border-radius: 50%;
    background: var(--hb-primary-soft);
    color: var(--hb-primary);
    font-size: 11.5px;
    font-weight: 700;
    content: counter(hb-step);
}

.help-bot .hb-points {
    margin: 6px 0 0;
    padding-inline-start: 18px;
}

.help-bot .hb-fields {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin: 6px 0 2px;
    padding: 0;
    list-style: none;
}

.help-bot .hb-fields li {
    padding: 1px 8px;
    border: 1px solid var(--hb-border);
    border-radius: 12px;
    background: var(--hb-surface);
    font-size: 12px;
}

.help-bot .hb-fields li.req {
    border-color: #fecaca;
}

.help-bot .hb-req {
    margin-inline-start: 3px;
    color: #dc2626;
    font-size: 10.5px;
    font-weight: 700;
}

.help-bot .hb-note {
    margin-top: 8px;
    padding: 6px 10px;
    border-radius: 8px;
    background: #fff7ed;
    color: #9a3412;
    font-size: 13px;
}

html[data-theme="dark"] .help-bot .hb-note {
    background: #3b2a16;
    color: #fdba74;
}

.help-bot .hb-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 10px;
}

.help-bot .hb-action {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    padding: 5px 12px;
    border: 1px solid var(--hb-primary);
    border-radius: 9px;
    background: transparent;
    color: var(--hb-primary);
    font-size: 12.5px;
    font-weight: 600;
}

.help-bot .hb-action.primary {
    border-color: transparent;
    background: linear-gradient(135deg, #03a0bc, #0e7490);
    color: #fff;
}

.help-bot .hb-action:hover {
    filter: brightness(1.05);
    box-shadow: 0 2px 8px rgba(3, 160, 188, .25);
}

.help-bot .hb-options {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-top: 8px;
}

.help-bot .hb-option {
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 7px 10px;
    border: 1px solid var(--hb-border);
    border-radius: 10px;
    background: var(--hb-surface);
    color: var(--hb-text);
    text-align: start;
}

.help-bot .hb-option:hover {
    border-color: var(--hb-primary);
    color: var(--hb-primary);
}

.help-bot .hb-related {
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px dashed var(--hb-border);
}

.help-bot .hb-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 4px;
}

.help-bot .hb-chip {
    padding: 4px 10px;
    border: 1px solid var(--hb-primary);
    border-radius: 14px;
    background: transparent;
    color: var(--hb-primary);
    font-size: 12.5px;
    text-align: start;
}

.help-bot .hb-chip.solid,
.help-bot .hb-chip:hover {
    background: var(--hb-primary);
    color: #fff;
}

.help-bot .hb-op-line {
    margin: 0 0 6px;
}

.help-bot .hb-op-line:last-of-type {
    font-weight: 600;
}

.help-bot .hb-op-summary {
    margin: 6px 0 8px;
    overflow: hidden;
    border: 1px solid var(--hb-border);
    border-radius: 10px;
}

.help-bot .is-confirm .hb-op-summary {
    border-color: var(--hb-primary);
    box-shadow: 0 0 0 3px var(--hb-primary-soft);
}

.help-bot .is-done .hb-op-summary {
    border-color: #86efac;
}

.help-bot .hb-op-row {
    display: flex;
    gap: 10px;
    justify-content: space-between;
    padding: 6px 10px;
    border-bottom: 1px solid var(--hb-border);
    font-size: 13px;
}

.help-bot .hb-op-row:last-child {
    border-bottom: 0;
}

.help-bot .hb-op-row span {
    color: var(--hb-muted);
    white-space: nowrap;
}

.help-bot .hb-op-row b {
    text-align: end;
}

.help-bot .is-done .hb-title {
    color: #16a34a;
}

.help-bot .is-cancelled .hb-title {
    color: var(--hb-muted);
}

.help-bot .hb-action.ghost {
    border-color: transparent;
    color: var(--hb-muted);
}

.help-bot .hb-action:disabled,
.help-bot .hb-chip:disabled {
    cursor: default;
    opacity: .45;
    box-shadow: none;
}

.help-bot .hb-chip.stat {
    border-color: #8b5cf6;
    color: #7c3aed;
}

.help-bot .hb-chip.stat:hover {
    background: #7c3aed;
    color: #fff;
}

.help-bot .hb-data {
    margin-top: 6px;
}

.help-bot .hb-data-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 8px;
}

.help-bot .hb-period {
    padding: 2px 9px;
    border-radius: 12px;
    background: var(--hb-surface);
    color: var(--hb-muted);
    font-size: 11.5px;
}

.help-bot .hb-period.filter {
    background: var(--hb-primary-soft);
    color: var(--hb-primary);
}

.help-bot .hb-kpi {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 12px 14px;
    border-radius: 12px;
    background: linear-gradient(135deg, rgba(3, 160, 188, .12), rgba(124, 58, 237, .1));
}

.help-bot .hb-kpi small {
    color: var(--hb-muted);
}

.help-bot .hb-kpi strong {
    color: var(--hb-text);
    font-size: 26px;
    font-weight: 800;
    letter-spacing: .3px;
    direction: ltr;
    text-align: end;
}

.help-bot .hb-trend {
    font-size: 12px;
    font-weight: 600;
}

.help-bot .hb-trend.is-up { color: #16a34a; }
.help-bot .hb-trend.is-down { color: #dc2626; }
.help-bot .hb-trend.is-same { color: var(--hb-muted); }

.help-bot .hb-parts {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 6px;
    margin-top: 8px;
}

.help-bot .hb-part {
    display: flex;
    flex-direction: column;
    padding: 7px 10px;
    border: 1px solid var(--hb-border);
    border-radius: 10px;
}

.help-bot .hb-part small {
    color: var(--hb-muted);
    font-size: 11.5px;
}

.help-bot .hb-part b {
    font-size: 14px;
}

.help-bot .hb-list {
    margin-top: 10px;
}

.help-bot .hb-list-row {
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 5px 0;
    border-bottom: 1px dashed var(--hb-border);
    font-size: 13px;
}

.help-bot .hb-list-row:last-child {
    border-bottom: 0;
}

.help-bot .hb-rank {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: var(--hb-primary-soft);
    color: var(--hb-primary);
    font-size: 11px;
    font-weight: 700;
}

.help-bot .hb-list-label {
    flex: 1;
}

.help-bot .hb-muted {
    color: var(--hb-muted);
    font-size: 12.5px;
}

.help-bot .hb-rate {
    display: flex;
    gap: 4px;
    align-items: center;
    margin-top: 8px;
    color: var(--hb-muted);
}

.help-bot .hb-foot {
    position: relative;
    display: flex;
    gap: 8px;
    padding: 10px;
    border-top: 1px solid var(--hb-border);
    background: var(--hb-bg);
}

.help-bot .hb-hints {
    position: absolute;
    bottom: calc(100% + 4px);
    inset-inline: 10px;
    overflow: hidden;
    border: 1px solid var(--hb-border);
    border-radius: 12px;
    background: var(--hb-bg);
    box-shadow: 0 -8px 24px rgba(15, 23, 42, .12);
}

.help-bot .hb-hints button {
    display: flex;
    gap: 10px;
    align-items: center;
    width: 100%;
    padding: 8px 12px;
    border: 0;
    border-bottom: 1px solid var(--hb-border);
    background: transparent;
    color: var(--hb-text);
    font-size: 13px;
    text-align: start;
}

.help-bot .hb-hints button:last-child {
    border-bottom: 0;
}

.help-bot .hb-hints button i {
    color: var(--hb-muted);
    font-size: 11px;
}

.help-bot .hb-hints button.active,
.help-bot .hb-hints button:hover {
    background: var(--hb-primary-soft);
}

.help-bot .hb-input {
    flex: 1;
    min-width: 0;
    padding: 9px 12px;
    border: 1px solid var(--hb-border);
    border-radius: 12px;
    outline: none;
    background: var(--hb-surface);
    color: var(--hb-text);
}

.help-bot .hb-input:focus {
    border-color: var(--hb-primary);
}

.help-bot .hb-send {
    width: 44px;
    border: 0;
    border-radius: 12px;
    background: linear-gradient(135deg, #03a0bc, #0e7490);
    color: #fff;
}

.help-bot .hb-send:disabled {
    opacity: .5;
}

.help-bot .hb-typing {
    display: flex;
    gap: 4px;
    width: auto !important;
}

.help-bot .hb-typing span {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--hb-muted);
    animation: hb-blink 1s infinite ease-in-out;
}

.help-bot .hb-typing span:nth-child(2) { animation-delay: .15s; }
.help-bot .hb-typing span:nth-child(3) { animation-delay: .3s; }

@keyframes hb-blink {
    0%, 80%, 100% { opacity: .25; }
    40% { opacity: 1; }
}

.help-bot .hb-browse {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.help-bot .hb-filter {
    padding: 7px 12px;
    border: 1px solid var(--hb-border);
    border-radius: 10px;
    outline: none;
    background: var(--hb-bg);
    color: var(--hb-text);
}

.help-bot .hb-browse-empty {
    padding: 20px;
    color: var(--hb-muted);
    text-align: center;
}

.help-bot .hb-sec {
    overflow: hidden;
    border: 1px solid var(--hb-border);
    border-radius: 12px;
    background: var(--hb-bg);
}

.help-bot .hb-sec-head {
    display: flex;
    gap: 8px;
    align-items: center;
    width: 100%;
    padding: 9px 12px;
    border: 0;
    background: none;
    color: var(--hb-text);
    font-weight: 600;
    text-align: start;
}

.help-bot .hb-sec-head > i:first-child {
    color: var(--hb-primary);
}

.help-bot .hb-sec-head span {
    flex: 1;
}

.help-bot .hb-sec-head small {
    padding: 0 7px;
    border-radius: 10px;
    background: var(--hb-surface);
    color: var(--hb-muted);
}

.help-bot .hb-caret {
    color: var(--hb-muted);
    transition: transform .2s;
}

.help-bot .hb-sec.open .hb-caret {
    transform: rotate(180deg);
}

.help-bot .hb-sec-body {
    display: flex;
    flex-direction: column;
    padding: 0 8px 8px;
}

.help-bot .hb-sec-item {
    padding: 6px 10px;
    border: 0;
    border-radius: 8px;
    background: none;
    color: var(--hb-text);
    font-size: 13px;
    text-align: start;
}

.help-bot .hb-sec-item:hover {
    background: var(--hb-primary-soft);
    color: var(--hb-primary);
}

.hb-pop-enter-active,
.hb-pop-leave-active {
    transition: opacity .15s, transform .15s;
}

.hb-pop-enter-from,
.hb-pop-leave-to {
    opacity: 0;
    transform: translateY(10px);
}

@media (max-width: 480px) {
    .help-bot {
        bottom: 12px;
        inset-inline-start: 12px;
    }

    .help-bot .hb-panel {
        height: calc(100vh - 100px);
    }
}
</style>
