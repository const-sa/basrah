import { computed, reactive, watch } from 'vue'
import axios from 'axios'

const BASE_URL = '/admin/help-bot/api'
const STORAGE_KEY = 'help_bot_chat'
const MAX_MESSAGES = 60

function restore() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null')
        if (saved && Array.isArray(saved.messages)) return saved
    } catch {}

    return { messages: [], context: null, action: null }
}

const saved = restore()

const state = reactive({
    open: false,
    wide: false,
    view: 'chat',
    loading: false,
    messages: saved.messages,
    context: saved.context,
    action: saved.action ?? null,
    welcome: null,
    welcomePage: null,
    sections: null,
    area: 'admin',
    page: null,
})

let counter = Date.now()

watch(
    () => [state.messages, state.context, state.action],
    () => {
        try {
            sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ messages: state.messages.slice(-MAX_MESSAGES), context: state.context, action: state.action }))
        } catch {}
    },
    { deep: true },
)

function push(message) {
    state.messages.push({ id: ++counter, time: Date.now(), ...message })
}

async function loadWelcome(force = false) {
    if (!force && state.welcome && state.welcomePage === state.page) return

    try {
        const { data } = await axios.get(`${BASE_URL}/welcome`, { params: { area: state.area, page: state.page } })
        state.welcome = data
        state.welcomePage = state.page
    } catch {
        state.welcome ??= { greeting: 'أهلاً، أنا مساعد النظام. اسألني عن أي عملية داخل البرنامج.', page: null, starters: [] }
    }
}

async function loadSections() {
    if (state.sections) return

    try {
        const { data } = await axios.get(`${BASE_URL}/browse`, { params: { area: state.area } })
        state.sections = data
    } catch {
        state.sections = []
    }
}

async function request(payload, label) {
    if (state.loading) return

    state.view = 'chat'
    push({ from: 'user', text: label })
    state.loading = true

    const started = Date.now()

    try {
        const { data } = await axios.post(`${BASE_URL}/ask`, { ...payload, area: state.area, page: state.page, context: state.context })
        const wait = 450 - (Date.now() - started)
        if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait))

        push({ from: 'bot', answer: data, rated: null })
        state.action = data.type === 'action' ? (data.action ?? null) : null
        if (['answer', 'data', 'table'].includes(data.type) && data.doc_id) state.context = data.doc_id
        if (data.type === 'table' && data.columns?.length > 4 && window.innerWidth > 900) state.wide = true
    } catch {
        push({ from: 'bot', answer: { type: 'error', title: 'تعذر الحصول على إجابة', points: ['تحقق من الاتصال وحاول مرة أخرى.'], related: [] }, rated: null })
    } finally {
        state.loading = false
    }
}

function ask(question) {
    const text = String(question ?? '').trim().slice(0, 500)
    if (text) return request(state.action ? { question: text, action: state.action } : { question: text }, text)
}

function choose(choice) {
    return request({ question: choice.label, value: String(choice.value), action: state.action }, choice.label)
}

function startAction(item) {
    return request({ question: item.label, start: item.start }, item.label)
}

function resume(item) {
    return request({ question: item.label, value: '__resume', action: item.action }, item.label)
}

function openTopic(topic) {
    return request({ doc: topic.id, question: topic.title }, topic.title)
}

function openPeriod(answer, period) {
    return request({ doc: answer.doc_id, question: answer.title, period: period.key }, `${answer.title} — ${period.label}`)
}

async function rate(message, helpful) {
    if (message.rated !== null || !message.answer.log_id) return

    message.rated = helpful
    try {
        await axios.post(`${BASE_URL}/feedback/${message.answer.log_id}`, { helpful })
    } catch {
        message.rated = null
    }
}

function reset() {
    state.messages = []
    state.context = null
    state.action = null
    state.view = 'chat'
}

async function typeahead(query) {
    try {
        const { data } = await axios.get(`${BASE_URL}/typeahead`, { params: { q: query, area: state.area } })
        return data
    } catch {
        return []
    }
}

export default function useHelpBot() {
    return {
        state,
        hasConversation: computed(() => state.messages.length > 0),
        loadWelcome,
        loadSections,
        ask,
        openTopic,
        openPeriod,
        choose,
        startAction,
        resume,
        rate,
        reset,
        typeahead,
    }
}
