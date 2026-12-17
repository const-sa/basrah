<script setup>
import { computed, onMounted, ref } from 'vue'
import useHelpBot from './useHelpBot'
import { normalize } from './useTour'

const emit = defineEmits(['topic'])

const { state, loadSections } = useHelpBot()

const filter = ref('')
const expanded = ref(null)

const sections = computed(() => {
    const query = normalize(filter.value)
    const list = state.sections ?? []

    if (!query) return list

    return list
        .map((section) => ({
            ...section,
            topics: normalize(section.title).includes(query) ? section.topics : section.topics.filter((topic) => normalize(topic.title).includes(query)),
        }))
        .filter((section) => section.topics.length)
})

function toggle(title) {
    expanded.value = expanded.value === title ? null : title
}

onMounted(loadSections)
</script>

<template>
    <div class="hb-browse">
        <input v-model="filter" type="search" class="hb-filter" placeholder="فلترة المواضيع...">

        <div v-if="state.sections === null" class="hb-browse-empty"><span class="spinner-border spinner-border-sm"></span></div>
        <div v-else-if="!sections.length" class="hb-browse-empty">لا توجد مواضيع مطابقة</div>

        <div v-for="section in sections" :key="section.title" class="hb-sec" :class="{ open: expanded === section.title || filter }">
            <button type="button" class="hb-sec-head" @click="toggle(section.title)">
                <i class="fa-solid fa-folder"></i>
                <span>{{ section.title }}</span>
                <small>{{ section.topics.length }}</small>
                <i class="fa-solid fa-angle-down hb-caret"></i>
            </button>
            <div v-if="expanded === section.title || filter" class="hb-sec-body">
                <button v-for="topic in section.topics" :key="topic.id" type="button" class="hb-sec-item" @click="emit('topic', topic)">
                    {{ topic.title }}
                </button>
            </div>
        </div>
    </div>
</template>
