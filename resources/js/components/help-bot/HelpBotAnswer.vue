<script setup>
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps({
    message: { type: Object, required: true },
    active: { type: Boolean, default: false },
})

const emit = defineEmits(['topic', 'tour', 'rate', 'period', 'choose', 'start', 'resume'])

const answer = computed(() => props.message.answer)
const isAnswer = computed(() => answer.value.type === 'answer')
const isData = computed(() => ['data', 'table'].includes(answer.value.type))
const icon = computed(() => ({
    answer: 'fa-circle-check',
    data: 'fa-chart-simple',
    table: 'fa-table-list',
    action: 'fa-pen-to-square',
    chat: 'fa-face-smile',
    clarify: 'fa-code-branch',
    fallback: 'fa-circle-question',
    error: 'fa-triangle-exclamation',
})[answer.value.type] ?? 'fa-circle-info')

function go(url) {
    router.visit(url)
}
</script>

<template>
    <div class="hb-answer" :class="['is-' + answer.type, answer.status ? 'is-' + answer.status : '']">
        <div v-if="answer.intro" class="hb-intro">{{ answer.intro }}</div>

        <div class="hb-title">
            <i class="fa-solid" :class="icon"></i>
            <span>{{ answer.title }}</span>
        </div>
        <div v-if="answer.section" class="hb-section"><i class="fa-solid fa-folder-open"></i> {{ answer.section }}</div>

        <div v-if="answer.type === 'data'" class="hb-data">
            <div class="hb-data-meta">
                <span class="hb-period"><i class="fa-regular fa-calendar"></i> {{ answer.period }}</span>
                <span v-for="filter in answer.filters" :key="filter" class="hb-period filter"><i class="fa-solid fa-filter"></i> {{ filter }}</span>
            </div>

            <div v-if="answer.value !== null && answer.value !== undefined" class="hb-kpi">
                <small>{{ answer.value_label }}</small>
                <strong>{{ answer.value }}</strong>
                <span v-if="answer.compare" class="hb-trend" :class="'is-' + answer.compare.trend">{{ answer.compare.text }}</span>
            </div>

            <div v-if="answer.parts?.length" class="hb-parts">
                <div v-for="part in answer.parts" :key="part.label" class="hb-part">
                    <small>{{ part.label }}</small>
                    <b>{{ part.value }}</b>
                </div>
            </div>

            <div v-if="answer.list?.length" class="hb-list">
                <div class="hb-muted mb-1">{{ answer.list_title }}</div>
                <div v-for="(row, i) in answer.list" :key="i" class="hb-list-row">
                    <span class="hb-rank">{{ i + 1 }}</span>
                    <span class="hb-list-label">{{ row.label }}</span>
                    <b>{{ row.value }}</b>
                    <small v-if="row.hint" class="hb-muted">{{ row.hint }}</small>
                </div>
            </div>
        </div>

        <div v-if="answer.type === 'action'" class="hb-op" :class="'is-' + (answer.status ?? (answer.confirm ? 'confirm' : 'ask'))">
            <p v-for="(line, i) in answer.points" :key="i" class="hb-op-line">{{ line }}</p>
            <small v-if="answer.hint" class="hb-muted d-block mb-1"><i class="fa-regular fa-lightbulb"></i> {{ answer.hint }}</small>

            <div v-if="answer.summary?.length" class="hb-op-summary">
                <div v-for="row in answer.summary" :key="row.field" class="hb-op-row">
                    <span>{{ row.label }}</span>
                    <b>{{ row.value }}</b>
                </div>
            </div>

            <div v-if="answer.choices?.length" class="hb-chips">
                <button v-for="choice in answer.choices" :key="choice.value" type="button" class="hb-chip" :disabled="!active" @click="emit('choose', choice)">
                    {{ choice.label }}
                </button>
            </div>

            <div v-if="answer.buttons?.length" class="hb-actions">
                <button v-for="button in answer.buttons" :key="button.value" type="button" class="hb-action" :class="button.style" :disabled="!active" @click="emit('choose', button)">
                    <i v-if="button.value === '__confirm'" class="fa-solid fa-check"></i>
                    <i v-else-if="button.value === '__edit'" class="fa-solid fa-pen"></i>
                    <i v-else class="fa-solid fa-xmark"></i>
                    {{ button.label }}
                </button>
            </div>

            <div v-if="answer.link || answer.next?.length" class="hb-actions">
                <button v-if="answer.link" type="button" class="hb-action primary" @click="go(answer.link.url)">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> {{ answer.link.label }}
                </button>
                <button v-for="item in answer.next" :key="item.label" type="button" class="hb-action" :disabled="!active" @click="emit('start', item)">
                    <i class="fa-solid fa-calendar-plus"></i> {{ item.label }}
                </button>
            </div>
        </div>

        <div v-if="answer.type === 'table'" class="hb-data">
            <div class="hb-data-meta">
                <span class="hb-period"><i class="fa-regular fa-calendar"></i> {{ answer.period }}</span>
                <span v-for="filter in answer.filters" :key="filter" class="hb-period filter"><i class="fa-solid fa-filter"></i> {{ filter }}</span>
                <span v-if="answer.columns?.length" class="hb-period count">
                    {{ answer.total > answer.rows.length ? `أول ${answer.rows.length} من ${answer.total}` : `${answer.total} سجل` }}
                </span>
            </div>

            <div v-if="answer.columns?.length && answer.rows.length" class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th v-for="column in answer.columns" :key="column">{{ column }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in answer.rows" :key="i" :class="{ link: row.url }" :title="row.url ? 'اضغط لفتح السجل' : ''"
                            @click="row.url && go(row.url)">
                            <td v-for="(cell, c) in row.cells" :key="c">{{ cell }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else-if="answer.columns?.length" class="hb-empty">
                <i class="fa-regular fa-folder-open"></i> لا توجد سجلات في هذه الفترة
            </div>
        </div>

        <ol v-if="isAnswer && answer.points?.length" class="hb-steps">
            <li v-for="(point, i) in answer.points" :key="i">
                <span>{{ point }}</span>
                <ul v-if="answer.fields?.length && point.includes('الحقول')" class="hb-fields">
                    <li v-for="field in answer.fields" :key="field.label" :class="{ req: field.required }">
                        {{ field.label }}
                        <span v-if="field.required" class="hb-req">إجباري</span>
                    </li>
                </ul>
            </li>
        </ol>
        <ul v-else-if="answer.points?.length" class="hb-points">
            <li v-for="(point, i) in answer.points" :key="i">{{ point }}</li>
        </ul>

        <div v-if="answer.options?.length" class="hb-options">
            <button v-for="option in answer.options" :key="option.id" type="button" class="hb-option" @click="emit('topic', option)">
                <i class="fa-solid fa-angle-left"></i> {{ option.title }}
            </button>
        </div>

        <div v-if="answer.note" class="hb-note"><i class="fa-solid fa-lock"></i> {{ answer.note }}</div>

        <div v-if="isAnswer && (answer.tour?.length || answer.link)" class="hb-actions">
            <button v-if="answer.tour?.length" type="button" class="hb-action primary" @click="emit('tour', answer)">
                <i class="fa-solid fa-wand-magic-sparkles"></i> أرني كيف
            </button>
            <button v-if="answer.link" type="button" class="hb-action" @click="go(answer.link.url)">
                <i class="fa-solid fa-arrow-up-right-from-square"></i> خذني للصفحة
            </button>
        </div>

        <div v-if="isData && answer.link" class="hb-actions">
            <button type="button" class="hb-action primary" @click="go(answer.link.url)">
                <i class="fa-solid fa-table-list"></i> {{ answer.link.label }}
            </button>
        </div>

        <div v-if="isData && answer.periods?.length" class="hb-related">
            <span class="hb-muted">{{ answer.type === 'table' ? 'نفس القائمة لفترة أخرى:' : 'نفس الرقم لفترة أخرى:' }}</span>
            <div class="hb-chips">
                <button v-for="period in answer.periods" :key="period.key" type="button" class="hb-chip" @click="emit('period', period)">
                    {{ period.label }}
                </button>
            </div>
        </div>

        <div v-if="answer.related?.length" class="hb-related">
            <span class="hb-muted">{{ isData ? 'أرقام أخرى:' : (isAnswer ? 'مواضيع ذات صلة:' : (answer.type === 'chat' ? 'ابدأ من هنا:' : 'هل تقصد:')) }}</span>
            <div class="hb-chips">
                <button v-for="item in answer.related" :key="item.id" type="button" class="hb-chip" @click="emit('topic', item)">
                    {{ item.title }}
                </button>
            </div>
        </div>

        <div v-if="answer.resume && active" class="hb-actions">
            <button type="button" class="hb-action" @click="emit('resume', answer.resume)">
                <i class="fa-solid fa-rotate-left"></i> {{ answer.resume.label }}
            </button>
        </div>

        <div v-if="answer.log_id" class="hb-rate">
            <template v-if="message.rated === null">
                <span class="hb-muted">هل أفادتك الإجابة؟</span>
                <button type="button" class="hb-icon" title="نعم" @click="emit('rate', true)"><i class="fa-regular fa-thumbs-up"></i></button>
                <button type="button" class="hb-icon" title="لا" @click="emit('rate', false)"><i class="fa-regular fa-thumbs-down"></i></button>
            </template>
            <span v-else class="hb-muted">
                <i class="fa-solid" :class="message.rated ? 'fa-heart text-danger' : 'fa-check'"></i>
                {{ message.rated ? 'شكراً لك!' : 'شكراً، سيتم تحسين هذه الإجابة.' }}
            </span>
        </div>
    </div>
</template>
