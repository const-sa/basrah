<script setup lang="ts">
import SmallBox from '@/components/lte/SmallBox.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { BookOpen, CircleHelp, GraduationCap, MessageCircle, RefreshCw, SmilePlus, Target, ThumbsDown, ThumbsUp, Trash2, EyeOff, Link2, Send } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface QuestionRow {
    id: number;
    question: string;
    count: number;
    answer_title: string | null;
    doc_id: string | null;
    status: string;
    helpful: boolean | null;
    user: string | null;
    date: string | null;
}

interface AliasRow {
    id: number;
    question: string;
    doc_id: string;
    doc_title: string;
    creator: string | null;
    date: string | null;
}

interface Topic {
    id: string;
    title: string;
    section: string | null;
}

interface PreviewAnswer {
    title: string;
    points?: string[];
    options?: { title: string }[];
    score?: number | null;
}

const props = defineProps<{
    filter: string;
    search: string;
    stats: Record<string, number | null>;
    questions: { data: QuestionRow[]; meta: { current_page: number; last_page: number; total: number } };
    aliases: AliasRow[];
}>();

const BASE_URL = '/admin/help-bot';
const SEARCH_DELAY_MS = 350;
const TOPIC_DELAY_MS = 300;

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'لوحة التحكم', href: '/admin' },
    { title: 'مساعد النظام', href: BASE_URL },
];

const tabs = [
    { key: 'pending', label: 'بدون إجابة' },
    { key: 'unhelpful', label: 'تقييم سلبي' },
    { key: 'answered', label: 'تمت الإجابة' },
    { key: 'resolved', label: 'تم تعليمها' },
    { key: 'ignored', label: 'متجاهلة' },
    { key: 'all', label: 'الكل' },
];

const statusLabels: Record<string, { text: string; classes: string }> = {
    pending: { text: 'بدون إجابة', classes: 'bg-amber-100 text-amber-800' },
    answered: { text: 'تمت الإجابة', classes: 'bg-emerald-100 text-emerald-800' },
    resolved: { text: 'تم تعليمها', classes: 'bg-blue-100 text-blue-800' },
    ignored: { text: 'متجاهلة', classes: 'bg-slate-100 text-slate-600' },
};

const rows = computed(() => props.questions.data ?? []);
const meta = computed(() => props.questions.meta);

const searchText = ref(props.search);
let searchTimer: ReturnType<typeof setTimeout> | undefined;

const visit = (params: Record<string, string | number>) =>
    router.get(BASE_URL, { filter: props.filter, q: searchText.value, ...params }, { preserveState: true, preserveScroll: true, replace: true });

watch(searchText, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit({ page: 1 }), SEARCH_DELAY_MS);
});

const teaching = ref<QuestionRow | null>(null);
const topicQuery = ref('');
const topicResults = ref<Topic[]>([]);
const topicLoading = ref(false);
let topicTimer: ReturnType<typeof setTimeout> | undefined;

const searchTopics = async () => {
    const value = topicQuery.value.trim();

    if (!value) {
        topicResults.value = [];
        return;
    }

    topicLoading.value = true;
    try {
        const { data } = await axios.get<Topic[]>(`${BASE_URL}/topics`, { params: { q: value } });
        topicResults.value = data;
    } finally {
        topicLoading.value = false;
    }
};

watch(topicQuery, () => {
    clearTimeout(topicTimer);
    topicTimer = setTimeout(searchTopics, TOPIC_DELAY_MS);
});

const openTeach = (row: QuestionRow) => {
    teaching.value = row;
    topicQuery.value = row.question;
    searchTopics();
};

const teach = (topic: Topic) => {
    const row = teaching.value;
    teaching.value = null;

    router.post(`${BASE_URL}/aliases`, { question: row?.question, doc_id: topic.id }, { preserveScroll: true });
};

const ignore = (row: QuestionRow) => router.post(`${BASE_URL}/questions/${row.id}/ignore`, {}, { preserveScroll: true });
const removeAlias = (alias: AliasRow) => router.delete(`${BASE_URL}/aliases/${alias.id}`, { preserveScroll: true });
const rebuild = () => router.post(`${BASE_URL}/rebuild`, {}, { preserveScroll: true });

const preview = ref<{ question: string; answer: PreviewAnswer | null; loading: boolean }>({ question: '', answer: null, loading: false });

const runPreview = async () => {
    if (!preview.value.question.trim()) return;

    preview.value.loading = true;
    try {
        const { data } = await axios.post<PreviewAnswer>(`${BASE_URL}/preview`, { question: preview.value.question, area: 'admin' });
        preview.value.answer = data;
    } finally {
        preview.value.loading = false;
    }
};

const satisfaction = computed(() => (props.stats.satisfaction == null ? '-' : `${props.stats.satisfaction}%`));
</script>

<template>
    <Head title="مساعد النظام" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900">مساعد النظام</h1>
                    <p class="text-sm text-slate-500">راجع الأسئلة التي لم يفهمها المساعد وعلّمه الإجابة الصحيحة، وسيتعلمها فوراً لكل المستخدمين.</p>
                </div>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-md border border-blue-600 px-4 py-2 text-sm font-bold text-blue-700 hover:bg-blue-50" @click="rebuild">
                    <RefreshCw class="h-4 w-4" /> تحديث معرفة المساعد
                </button>
            </div>

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-6">
                <SmallBox :value="stats.total ?? 0" label="إجمالي الأسئلة" variant="info" :icon="MessageCircle" />
                <SmallBox :value="`${stats.answered_rate ?? 0}%`" label="نسبة الإجابة" variant="success" :icon="Target" />
                <SmallBox :value="stats.pending ?? 0" label="بدون إجابة" variant="warning" :icon="CircleHelp" />
                <SmallBox :value="satisfaction" label="رضا المستخدمين" variant="primary" :icon="SmilePlus" />
                <SmallBox :value="stats.aliases ?? 0" label="أسئلة تم تعليمها" variant="secondary" :icon="GraduationCap" />
                <SmallBox :value="stats.topics ?? 0" label="مواضيع المعرفة" variant="danger" :icon="BookOpen" />
            </div>

            <div class="grid gap-4 xl:grid-cols-3">
                <div class="lte-card xl:col-span-2">
                    <div class="lte-card-header flex-wrap gap-2">
                        <div class="inline-flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1">
                            <button
                                v-for="tab in tabs"
                                :key="tab.key"
                                type="button"
                                class="rounded-md px-3 py-1.5 text-xs font-extrabold transition"
                                :class="filter === tab.key ? 'bg-white text-slate-900 shadow' : 'text-slate-500 hover:text-slate-700'"
                                @click="visit({ filter: tab.key, page: 1 })"
                            >
                                {{ tab.label }}
                            </button>
                        </div>
                        <input v-model="searchText" type="search" placeholder="ابحث في الأسئلة" class="w-56 rounded-md border border-slate-300 px-3 py-2 text-sm" />
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 text-right text-xs text-slate-500">
                                <tr>
                                    <th class="px-3 py-2">السؤال</th>
                                    <th class="px-3 py-2 text-center">التكرار</th>
                                    <th class="px-3 py-2">إجابة المساعد</th>
                                    <th class="px-3 py-2">الحالة</th>
                                    <th class="px-3 py-2">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="!rows.length">
                                    <td colspan="5" class="py-6 text-center text-slate-400">لا توجد أسئلة في هذا التصنيف</td>
                                </tr>
                                <tr v-for="row in rows" :key="row.id" class="border-t border-slate-100">
                                    <td class="px-3 py-2">
                                        <div class="font-bold text-slate-800">{{ row.question }}</div>
                                        <div class="text-xs text-slate-400">{{ row.user }} · {{ row.date }}</div>
                                    </td>
                                    <td class="px-3 py-2 text-center">{{ row.count }}</td>
                                    <td class="px-3 py-2">
                                        <span v-if="row.answer_title">{{ row.answer_title }}</span>
                                        <ThumbsDown v-if="row.helpful === false" class="inline h-4 w-4 text-red-500" />
                                        <ThumbsUp v-if="row.helpful === true" class="inline h-4 w-4 text-emerald-500" />
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="rounded-full px-2 py-0.5 text-xs font-bold" :class="statusLabels[row.status]?.classes">{{ statusLabels[row.status]?.text ?? row.status }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <button type="button" class="inline-flex items-center gap-1 rounded-md bg-blue-600 px-2.5 py-1 text-xs font-bold text-white hover:bg-blue-700" @click="openTeach(row)">
                                            <Link2 class="h-3.5 w-3.5" /> علّمه
                                        </button>
                                        <button v-if="row.status !== 'ignored'" type="button" title="تجاهل" class="ms-1 rounded-md border border-slate-300 p-1.5 text-slate-500 hover:bg-slate-50" @click="ignore(row)">
                                            <EyeOff class="h-3.5 w-3.5" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="meta && meta.last_page > 1" class="flex items-center justify-center gap-2 p-3 text-sm">
                        <button type="button" class="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40" :disabled="meta.current_page <= 1" @click="visit({ page: meta.current_page - 1 })">السابق</button>
                        <span>{{ meta.current_page }} / {{ meta.last_page }}</span>
                        <button type="button" class="rounded-md border border-slate-300 px-3 py-1 disabled:opacity-40" :disabled="meta.current_page >= meta.last_page" @click="visit({ page: meta.current_page + 1 })">التالي</button>
                    </div>
                </div>

                <div class="space-y-4">
                    <div class="lte-card p-4">
                        <h3 class="mb-2 font-extrabold text-slate-800">جرّب سؤالاً</h3>
                        <form class="flex gap-2" @submit.prevent="runPreview">
                            <input v-model="preview.question" type="text" placeholder="اكتب سؤالاً لتجربة المساعد" class="min-w-0 flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm" />
                            <button type="submit" class="rounded-md bg-blue-600 px-3 text-white hover:bg-blue-700 disabled:opacity-50" :disabled="preview.loading"><Send class="h-4 w-4" /></button>
                        </form>
                        <div v-if="preview.answer" class="mt-3 rounded-md bg-slate-50 p-3 text-sm">
                            <div class="mb-1 font-bold">{{ preview.answer.title }}</div>
                            <ol v-if="preview.answer.points?.length" class="list-decimal ps-5">
                                <li v-for="(point, index) in preview.answer.points" :key="index">{{ point }}</li>
                            </ol>
                            <div v-if="preview.answer.options?.length" class="text-xs text-slate-500">الخيارات: {{ preview.answer.options.map((option) => option.title).join(' / ') }}</div>
                            <div v-if="preview.answer.score" class="text-xs text-slate-400">درجة المطابقة: {{ preview.answer.score }}</div>
                        </div>
                    </div>

                    <div class="lte-card p-4">
                        <h3 class="mb-2 font-extrabold text-slate-800">الأسئلة التي تعلّمها المساعد</h3>
                        <p v-if="!aliases.length" class="text-sm text-slate-400">لم يتم تعليم المساعد أي سؤال بعد.</p>
                        <ul class="divide-y divide-dashed divide-slate-200">
                            <li v-for="alias in aliases" :key="alias.id" class="flex items-start justify-between gap-2 py-2 text-sm">
                                <div>
                                    <div class="font-bold">«{{ alias.question }}»</div>
                                    <div class="text-xs text-slate-400">{{ alias.doc_title }} · {{ alias.creator }} · {{ alias.date }}</div>
                                </div>
                                <button type="button" title="حذف" class="text-red-500 hover:text-red-700" @click="removeAlias(alias)"><Trash2 class="h-4 w-4" /></button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="teaching" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="teaching = null">
            <div class="max-h-[80vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
                <h3 class="mb-1 font-extrabold text-slate-900">علّم المساعد: «{{ teaching.question }}»</h3>
                <p class="mb-3 text-sm text-slate-500">ابحث عن الموضوع الصحيح واختره، وسيجيب المساعد به على هذا السؤال وما يشبهه.</p>
                <input v-model="topicQuery" type="search" placeholder="ابحث عن موضوع" class="mb-3 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <p v-if="topicLoading" class="py-3 text-center text-sm text-slate-400">جاري البحث</p>
                <p v-else-if="!topicResults.length" class="py-3 text-center text-sm text-slate-400">لا توجد مواضيع مطابقة، جرّب كلمات أخرى.</p>
                <div v-else class="divide-y divide-slate-100 rounded-md border border-slate-200">
                    <button v-for="topic in topicResults" :key="topic.id" type="button" class="block w-full px-3 py-2 text-right hover:bg-slate-50" @click="teach(topic)">
                        <span class="font-bold">{{ topic.title }}</span>
                        <span v-if="topic.section" class="block text-xs text-slate-400">{{ topic.section }}</span>
                    </button>
                </div>
                <div class="mt-4 text-left">
                    <button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-bold" @click="teaching = null">إغلاق</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
