import { reactive, watch } from 'vue'

const STORAGE_KEY = 'help_bot_tour'
const TICK_MS = 350
const IGNORE = '.help-bot, .hb-tour'
const NAV_SCOPE = 'nav, aside, header, [data-sidebar], [data-slot="sidebar"], [class*="sidebar"]'
const CLICKABLE = 'a, button, label, [role="button"], .nav-link, .item-drop, li, th, .btn'

function restore() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null')
        if (saved && Array.isArray(saved.steps) && saved.active) return saved
    } catch {}

    return null
}

const saved = restore()

const tour = reactive({
    active: saved?.active ?? false,
    title: saved?.title ?? '',
    steps: saved?.steps ?? [],
    index: saved?.index ?? 0,
    rect: null,
    found: false,
    placement: 'bottom',
})

let timer = null
let current = null
let detach = null

watch(
    () => [tour.active, tour.index, tour.steps, tour.title],
    () => {
        try {
            if (tour.active) sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ active: true, title: tour.title, steps: tour.steps, index: tour.index }))
            else sessionStorage.removeItem(STORAGE_KEY)
        } catch {}
    },
)

export function normalize(text) {
    return String(text ?? '')
        .toLowerCase()
        .replace(/[ً-ٰٟـ]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ى/g, 'ي')
        .replace(/ة/g, 'ه')
        .replace(/ؤ/g, 'و')
        .replace(/ئ/g, 'ي')
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim()
}

function visible(element) {
    if (!element || !element.isConnected) return false

    const rect = element.getBoundingClientRect()
    if (rect.width < 2 || rect.height < 2) return false

    const style = window.getComputedStyle(element)

    return style.visibility !== 'hidden' && style.display !== 'none' && Number(style.opacity) > 0.05
}

function inNav(element) {
    return !!element.closest(NAV_SCOPE)
}

function targetOf(element, scope) {
    if (scope === 'field') {
        if (element.tagName === 'INPUT' || element.tagName === 'TEXTAREA' || element.tagName === 'SELECT') return element.parentElement ?? element
        const group = element.closest('.form-group, .mb-3, .mb-2, [class*="col-"], .field, .input-group')
        return group && group.getBoundingClientRect().height < 220 ? group : element
    }

    return element.closest(CLICKABLE) ?? element
}

function find(step) {
    if (!step.find) return null

    const wanted = normalize(step.find)
    if (!wanted) return null

    const exact = []
    const partial = []

    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            const parent = node.parentElement
            if (!parent || parent.closest(IGNORE) || parent.closest('script, style, noscript')) return NodeFilter.FILTER_REJECT
            return node.nodeValue.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT
        },
    })

    const seen = new Set()
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        const element = node.parentElement
        const holder = element.closest(CLICKABLE) ?? element
        if (seen.has(holder)) continue

        const text = normalize(holder.innerText ?? holder.textContent)
        if (!text) continue

        if (text === wanted) {
            seen.add(holder)
            exact.push(element)
        } else if (text.includes(wanted) && text.length <= wanted.length + 25) {
            seen.add(holder)
            partial.push(element)
        }
    }

    if (step.scope === 'field') {
        document.querySelectorAll('input[placeholder], textarea[placeholder]').forEach((input) => {
            if (input.closest(IGNORE)) return
            const text = normalize(input.getAttribute('placeholder'))
            if (text === wanted) exact.push(input)
            else if (text.includes(wanted)) partial.push(input)
        })
    }

    const rank = (element) => {
        const nav = inNav(element)
        if (step.scope === 'nav') return nav ? 0 : 1
        return nav ? 1 : 0
    }

    for (const list of [exact, partial]) {
        const candidates = list.map((element) => targetOf(element, step.scope)).filter(visible)
        if (candidates.length) {
            candidates.sort((a, b) => rank(a) - rank(b))
            return candidates[0]
        }
    }

    return null
}

function measure(element) {
    const rect = element.getBoundingClientRect()
    const pad = 6

    tour.rect = { top: rect.top - pad, left: rect.left - pad, width: rect.width + pad * 2, height: rect.height + pad * 2 }
    tour.placement = rect.bottom + 170 < window.innerHeight ? 'bottom' : 'top'
}

function bind(element, step) {
    detach?.()
    detach = null

    if (!step.click) return

    const onClick = () => setTimeout(next, step.navigates ? 50 : 150)

    element.addEventListener('click', onClick, true)

    detach = () => element.removeEventListener('click', onClick, true)
}

let scrolledFor = -1

function tick() {
    if (!tour.active) return

    const step = tour.steps[tour.index]
    if (!step) return stop()

    if (step.opens && tour.steps[tour.index + 1] && find(tour.steps[tour.index + 1])) return next()

    if (current && current.isConnected && visible(current)) {
        measure(current)
        tour.found = true
        return
    }

    const element = find(step)

    if (element) {
        current = element
        bind(element, step)
        if (scrolledFor !== tour.index) {
            scrolledFor = tour.index
            const rect = element.getBoundingClientRect()
            if (rect.top < 70 || rect.bottom > window.innerHeight - 40) element.scrollIntoView({ behavior: 'smooth', block: 'center' })
        }
        measure(element)
        tour.found = true
    } else {
        current = null
        detach?.()
        detach = null
        tour.rect = null
        tour.found = false
    }
}

function loop() {
    clearInterval(timer)
    timer = setInterval(tick, TICK_MS)
    tick()
}

function reset() {
    current = null
    detach?.()
    detach = null
    tour.rect = null
    tour.found = false
}

export function start(steps, title = '') {
    if (!steps?.length) return

    tour.steps = steps
    tour.title = title
    tour.index = 0
    tour.active = true
    scrolledFor = -1
    reset()
    loop()
}

export function next() {
    if (!tour.active) return

    if (tour.index >= tour.steps.length - 1) return stop(true)

    tour.index++
    reset()
    tick()
}

export function previous() {
    if (!tour.active || tour.index === 0) return

    tour.index--
    reset()
    tick()
}

export const finished = reactive({ value: false })

export function stop(done = false) {
    tour.active = false
    clearInterval(timer)
    reset()
    finished.value = done
}

export function resume() {
    if (tour.active) loop()
}

export default function useTour() {
    return { tour, start, next, previous, stop, resume, finished }
}
