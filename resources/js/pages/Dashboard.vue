<script setup lang="ts">
import BarChart from '@/components/charts/BarChart.vue';
import DonutChart from '@/components/charts/DonutChart.vue';
import TrendArea from '@/components/charts/TrendArea.vue';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeftRight,
    Banknote,
    Building2,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarPlus,
    CalendarRange,
    CalendarX,
    CircleCheck,
    Coins,
    Flag,
    HandCoins,
    Hourglass,
    Info,
    ListChecks,
    Phone,
    PiggyBank,
    Receipt,
    TrendingDown,
    TrendingUp,
    UserPlus,
    Users,
    Wallet,
} from 'lucide-vue-next';
import { computed, ref, type Component } from 'vue';

interface TodayRow {
    id: number;
    reference: string;
    unit: string | null;
    scope: string;
    client: string | null;
    mobile: string | null;
    period: string;
    status: string;
    color: string;
    remaining: number;
}

const props = defineProps<{
    halls: { id: number; name: string }[];
    hallId: number | null;
    dates: { today: string; yesterday: string; tomorrow: string };
    canSee: { bookings: boolean; totals: boolean; pos: boolean; accounting: boolean; hr: boolean };
    counts: {
        today: number;
        tomorrow: number;
        deposit_paid: number;
        paid_in_full: number;
        postponed: number;
        cancelled: number;
        finished: number;
        upcoming: number;
    } | null;
    amounts: {
        total: number;
        paid: number;
        remaining: number;
        finished: number;
        upcoming: number;
        kept_from_cancelled: number;
    } | null;
    charts: {
        weekly: { label: string; date: string; value: number }[];
        monthly: { metric: 'collected' | 'bookings'; rows: { label: string; value: number }[] };
        split: { by: 'hall' | 'event_type'; segments: { label: string; value: number; color: string | null }[] };
    } | null;
    today: TodayRow[];
    finance: { revenue: number; expense: number; profit: number } | null;
    pos: { today_total: number; today_count: number; month_total: number; month_profit: number; low_stock: number } | null;
    profitability: { name: string; revenue: number; expense: number; profit: number }[];
    hr: { employees: number; expiring_docs: number; monthly_cost: number } | null;
    alerts: { type: string; text: string; href: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'لوحة التحكم', href: '/admin' }];

const { can, canActivity } = usePermissions();

const money = (n: number) => new Intl.NumberFormat('ar-SA-u-nu-latn', { maximumFractionDigits: 0 }).format(n ?? 0);

// ── Hall filter ──────────────────────────────────────────
const selectedHall = ref<number | null>(props.hallId);

const pickHall = () =>
    router.get('/admin', selectedHall.value ? { unit_id: selectedHall.value } : {}, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });

const hallName = computed(() => props.halls.find((h) => h.id === props.hallId)?.name ?? 'كل القاعات');

/* Links carry the picked hall so the list opens on the same numbers. */
const withHall = (path: string, params: Record<string, string> = {}) => {
    const q = new URLSearchParams(params);
    if (props.hallId) q.set('unit_id', String(props.hallId));
    const s = q.toString();
    return s ? `${path}?${s}` : path;
};

const bookingsUrl = (params: Record<string, string> = {}) => withHall('/admin/bookings/halls', params);

// ── Quick links ──────────────────────────────────────────
interface Shortcut {
    label: string;
    href: string;
    icon: Component;
    tile: string;
    glow: string;
}

const shortcuts = computed<Shortcut[]>(
    () =>
        [
            canActivity('clients', 'view', 'halls') && {
                label: 'عملاء القاعات',
                href: '/admin/halls/clients',
                icon: UserPlus,
                tile: 'from-blue-500 to-indigo-600',
                glow: 'bg-blue-100',
            },
            can('hall_bookings.create') && {
                label: 'حجز جديد',
                href: '/admin/bookings/halls/create',
                icon: CalendarPlus,
                tile: 'from-emerald-500 to-green-600',
                glow: 'bg-emerald-100',
            },
            can('hall_bookings.view') && {
                label: 'الحجوزات',
                href: bookingsUrl(),
                icon: ListChecks,
                tile: 'from-sky-500 to-cyan-600',
                glow: 'bg-sky-100',
            },
            can('hall_calendar.view') && {
                label: 'تقويم القاعات',
                href: withHall('/admin/calendar/halls'),
                icon: CalendarRange,
                tile: 'from-orange-500 to-amber-600',
                glow: 'bg-orange-100',
            },
        ].filter(Boolean) as Shortcut[],
);

// ── Stat cards ───────────────────────────────────────────
interface StatCard {
    label: string;
    value: string | number;
    icon: Component;
    gradient: string;
    href: string;
}

const statCards = computed<StatCard[]>(() => {
    const c = props.counts;
    const a = props.amounts;
    const out: StatCard[] = [];

    if (c) {
        out.push(
            {
                label: 'حجوزات مسددة كاملًا',
                value: c.paid_in_full,
                icon: CircleCheck,
                gradient: 'from-emerald-500 to-emerald-700',
                href: bookingsUrl({ status: 'paid_in_full' }),
            },
            {
                label: 'حجوزات مدفوع عربونها',
                value: c.deposit_paid,
                icon: Hourglass,
                gradient: 'from-amber-400 to-orange-600',
                href: bookingsUrl({ status: 'deposit_paid' }),
            },
            {
                label: 'حجوزات مؤجلة',
                value: c.postponed,
                icon: CalendarClock,
                gradient: 'from-violet-500 to-purple-700',
                href: bookingsUrl({ status: 'postponed' }),
            },
            {
                label: 'حجوزات ملغاة',
                value: c.cancelled,
                icon: CalendarX,
                gradient: 'from-rose-500 to-red-700',
                href: bookingsUrl({ status: 'cancelled' }),
            },
            {
                label: 'حجوزات منتهية',
                value: c.finished,
                icon: Flag,
                gradient: 'from-slate-500 to-slate-700',
                href: bookingsUrl({ to: props.dates.yesterday }),
            },
            {
                label: 'حجوزات غير منتهية',
                value: c.upcoming,
                icon: CalendarDays,
                gradient: 'from-cyan-500 to-sky-700',
                href: bookingsUrl({ from: props.dates.today }),
            },
        );
    }

    if (a) {
        out.push(
            { label: 'إجمالي مبالغ الحجوزات', value: money(a.total), icon: Banknote, gradient: 'from-blue-500 to-indigo-700', href: bookingsUrl() },
            { label: 'المسدد (بعد خصم المسترجع)', value: money(a.paid), icon: Wallet, gradient: 'from-green-500 to-green-700', href: bookingsUrl() },
            { label: 'المتبقي على العملاء', value: money(a.remaining), icon: Coins, gradient: 'from-orange-500 to-orange-700', href: bookingsUrl() },
            {
                label: 'مبالغ الحجوزات المنتهية',
                value: money(a.finished),
                icon: HandCoins,
                gradient: 'from-indigo-500 to-violet-700',
                href: bookingsUrl({ to: props.dates.yesterday }),
            },
            {
                label: 'مبالغ الحجوزات غير المنتهية',
                value: money(a.upcoming),
                icon: PiggyBank,
                gradient: 'from-lime-500 to-green-700',
                href: bookingsUrl({ from: props.dates.today }),
            },
            {
                label: 'مبالغ محصلة من حجوزات ملغاة',
                value: money(a.kept_from_cancelled),
                icon: ArrowLeftRight,
                gradient: 'from-pink-500 to-rose-700',
                href: bookingsUrl({ status: 'cancelled' }),
            },
        );
    }

    return out;
});

// ── Charts ───────────────────────────────────────────────
const PALETTE = ['#6366F1', '#10B981', '#F59E0B', '#EC4899', '#0EA5E9', '#8B5CF6', '#EF4444', '#14B8A6'];

// Event types store a Tailwind colour name; map it to the same shade.
const NAMED: Record<string, string> = {
    emerald: '#10B981',
    green: '#22C55E',
    teal: '#14B8A6',
    cyan: '#06B6D4',
    sky: '#0EA5E9',
    blue: '#3B82F6',
    indigo: '#6366F1',
    violet: '#8B5CF6',
    purple: '#A855F7',
    pink: '#EC4899',
    rose: '#F43F5E',
    red: '#EF4444',
    orange: '#F97316',
    amber: '#F59E0B',
    yellow: '#EAB308',
    lime: '#84CC16',
    slate: '#64748B',
    gray: '#6B7280',
};

const splitSegments = computed(() =>
    (props.charts?.split.segments ?? []).map((s, i) => ({
        label: s.label,
        value: s.value,
        color: s.color?.startsWith('#') ? s.color : (NAMED[s.color ?? ''] ?? PALETTE[i % PALETTE.length]),
    })),
);

const splitTotal = computed(() => splitSegments.value.reduce((a, s) => a + s.value, 0));

const weekly = computed(() => props.charts?.weekly ?? []);
const weeklyTotal = computed(() => weekly.value.reduce((a, d) => a + d.value, 0));
const todayIndex = computed(() => weekly.value.findIndex((d) => d.date === props.dates.today));
const busiestDay = computed(() => {
    const top = weekly.value.reduce<{ label: string; value: number } | null>((m, d) => (!m || d.value > m.value ? d : m), null);
    return top && top.value > 0 ? top.label : '—';
});

const monthly = computed(() => props.charts?.monthly);
const monthlyIsMoney = computed(() => monthly.value?.metric === 'collected');
const currentMonth = new Date().getMonth();
const monthChange = computed(() => {
    const rows = monthly.value?.rows ?? [];
    const now = rows[currentMonth]?.value ?? 0;
    const prev = currentMonth > 0 ? (rows[currentMonth - 1]?.value ?? 0) : 0;
    return prev ? Math.round(((now - prev) / prev) * 100) : null;
});

// ── Lower sections ───────────────────────────────────────
const financeBars = computed(() => {
    const f = props.finance;

    if (!f) {
        return [];
    }

    const max = Math.max(1, Math.abs(f.revenue), Math.abs(f.expense), Math.abs(f.profit));

    return [
        { label: 'إيرادات الشهر', value: f.revenue, bar: 'bg-emerald-500', text: 'text-emerald-600', icon: TrendingUp },
        { label: 'مصروفات الشهر', value: f.expense, bar: 'bg-orange-500', text: 'text-orange-600', icon: TrendingDown },
        {
            label: 'صافي الربح',
            value: f.profit,
            bar: f.profit < 0 ? 'bg-red-500' : 'bg-blue-500',
            text: f.profit < 0 ? 'text-red-600' : 'text-blue-600',
            icon: PiggyBank,
        },
    ].map((r) => ({ ...r, width: (Math.abs(r.value) / max) * 100 }));
});

const profitMax = computed(() => Math.max(1, ...props.profitability.map((p) => Math.max(p.revenue, p.expense))));

const statusBar = (c: string) =>
    ({ amber: 'bg-amber-400', emerald: 'bg-emerald-500', violet: 'bg-violet-500', red: 'bg-red-500', rose: 'bg-rose-500' })[c] ?? 'bg-slate-400';

const alertClass = (t: string) =>
    ({
        danger: 'border-red-200 bg-red-50 text-red-700',
        warning: 'border-amber-200 bg-amber-50 text-amber-800',
        info: 'border-blue-200 bg-blue-50 text-blue-700',
    })[t] ?? 'border-slate-200 bg-slate-50 text-slate-700';

const CARD = 'rounded-2xl border border-slate-200/80 bg-white shadow-sm';
</script>

<template>
    <Head title="لوحة التحكم" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="min-h-full space-y-5 bg-slate-50 p-4 sm:p-6">
            <!-- Header: title, hall filter, today/tomorrow -->
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl font-extrabold text-slate-900">لوحة التحكم</h1>
                    <p class="mt-0.5 text-xs font-bold text-slate-500">برنامج إدارة القاعات — {{ hallName }}</p>
                </div>

                <label v-if="canSee.bookings && halls.length > 1" class="relative w-full sm:w-72">
                    <Building2 class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-y-1/2 text-indigo-500 ltr:left-3 rtl:right-3" />
                    <select
                        v-model="selectedHall"
                        @change="pickHall"
                        class="w-full rounded-xl border border-slate-200 bg-white py-2.5 text-sm font-bold text-slate-700 shadow-sm focus:border-indigo-400 focus:ring-indigo-200 ltr:pl-9 rtl:pr-9"
                        aria-label="القاعة"
                    >
                        <option :value="null">كل القاعات</option>
                        <option v-for="h in halls" :key="h.id" :value="h.id">{{ h.name }}</option>
                    </select>
                </label>

                <div v-if="counts" class="flex flex-wrap gap-2">
                    <Link
                        :href="withHall('/admin/calendar/halls')"
                        class="flex items-center gap-2 rounded-xl bg-gradient-to-l from-sky-400 to-blue-600 px-3 py-2 text-sm font-bold text-white shadow-md shadow-blue-200 transition hover:brightness-110"
                    >
                        <span class="grid h-7 w-7 place-items-center rounded-lg bg-white/20"><CalendarCheck class="h-4 w-4" /></span>
                        حجوزات اليوم
                        <span class="grid h-7 min-w-7 place-items-center rounded-full bg-black/15 px-2 text-xs" dir="ltr">{{ counts.today }}</span>
                    </Link>
                    <Link
                        :href="bookingsUrl({ from: dates.tomorrow, to: dates.tomorrow })"
                        class="flex items-center gap-2 rounded-xl bg-gradient-to-l from-teal-500 to-emerald-700 px-3 py-2 text-sm font-bold text-white shadow-md shadow-emerald-200 transition hover:brightness-110"
                    >
                        <span class="grid h-7 w-7 place-items-center rounded-lg bg-white/20"><CalendarPlus class="h-4 w-4" /></span>
                        حجوزات الغد
                        <span class="grid h-7 min-w-7 place-items-center rounded-full bg-black/15 px-2 text-xs" dir="ltr">{{ counts.tomorrow }}</span>
                    </Link>
                </div>
            </div>

            <!-- Alerts -->
            <div v-if="alerts.length" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <Link
                    v-for="(a, i) in alerts"
                    :key="i"
                    :href="a.href"
                    class="flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold transition hover:brightness-95"
                    :class="alertClass(a.type)"
                >
                    <component :is="a.type === 'info' ? Info : AlertTriangle" class="h-4 w-4 shrink-0" />
                    {{ a.text }}
                </Link>
            </div>

            <!-- Quick links -->
            <div v-if="shortcuts.length" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Link
                    v-for="s in shortcuts"
                    :key="s.label"
                    :href="s.href"
                    class="group relative flex items-center gap-3 overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                >
                    <span class="absolute -bottom-10 h-24 w-24 rounded-full opacity-70 ltr:-right-8 rtl:-left-8" :class="s.glow"></span>
                    <span
                        class="relative grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-gradient-to-br text-white shadow-md"
                        :class="s.tile"
                    >
                        <component :is="s.icon" class="h-6 w-6" />
                    </span>
                    <span class="relative text-sm font-extrabold text-slate-800">{{ s.label }}</span>
                </Link>
            </div>

            <!-- Stat cards -->
            <div v-if="statCards.length" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Link
                    v-for="k in statCards"
                    :key="k.label"
                    :href="k.href"
                    class="relative flex items-center justify-between gap-3 overflow-hidden rounded-2xl bg-gradient-to-br p-5 text-white shadow-md transition hover:-translate-y-0.5 hover:shadow-lg"
                    :class="k.gradient"
                >
                    <span class="absolute -bottom-12 h-32 w-32 rounded-full bg-white/10 ltr:-right-10 rtl:-left-10"></span>
                    <div class="relative min-w-0">
                        <div class="text-2xl font-extrabold leading-none" dir="ltr">{{ k.value }}</div>
                        <div class="mt-2 text-sm font-bold text-white/90">{{ k.label }}</div>
                    </div>
                    <span class="relative grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-white/20 ring-1 ring-white/30">
                        <component :is="k.icon" class="h-6 w-6" />
                    </span>
                </Link>
            </div>

            <!-- Charts -->
            <div v-if="charts" class="grid gap-3 lg:grid-cols-3">
                <!-- Share per hall / event type -->
                <div :class="CARD" class="p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">
                        {{ charts.split.by === 'hall' ? 'توزيع الحجوزات حسب القاعة' : 'توزيع الحجوزات حسب نوع المناسبة' }}
                    </h2>
                    <DonutChart v-if="splitTotal" :segments="splitSegments" :center-value="splitTotal" center-label="حجز قائم" />
                    <p v-else class="py-16 text-center text-sm font-medium text-slate-400">لا حجوزات بعد</p>
                </div>

                <!-- This week -->
                <div :class="CARD" class="flex flex-col p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">الحجوزات الأسبوعية</h2>
                    <BarChart :values="weekly.map((d) => d.value)" :labels="weekly.map((d) => d.label)" color="#6366F1" :highlight="todayIndex" />
                    <div class="mt-auto grid grid-cols-2 gap-2 pt-4">
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-indigo-600" dir="ltr">{{ weeklyTotal }}</div>
                            <div class="text-[11px] font-bold text-slate-500">مناسبات هذا الأسبوع</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-indigo-600">{{ busiestDay }}</div>
                            <div class="text-[11px] font-bold text-slate-500">أكثر يوم حجزًا</div>
                        </div>
                    </div>
                </div>

                <!-- This year by month -->
                <div v-if="monthly" :class="CARD" class="flex flex-col p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">
                        {{ monthlyIsMoney ? 'تطور الإيرادات' : 'تطور الحجوزات' }}
                    </h2>
                    <TrendArea
                        :values="monthly.rows.map((r) => r.value)"
                        :labels="monthly.rows.map((r) => r.label)"
                        color="#10B981"
                        :title="monthlyIsMoney ? 'المحصَّل هذا العام' : 'حجوزات هذا العام'"
                        :format="monthlyIsMoney ? money : undefined"
                        :height="190"
                    />
                    <div class="mt-auto grid grid-cols-2 gap-2 pt-4">
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-emerald-600" dir="ltr">
                                {{ monthlyIsMoney ? money(monthly.rows[currentMonth]?.value ?? 0) : (monthly.rows[currentMonth]?.value ?? 0) }}
                            </div>
                            <div class="text-[11px] font-bold text-slate-500">{{ monthlyIsMoney ? 'محصَّل هذا الشهر' : 'حجوزات هذا الشهر' }}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div
                                class="text-lg font-extrabold"
                                :class="monthChange === null ? 'text-slate-400' : monthChange >= 0 ? 'text-emerald-600' : 'text-red-600'"
                                dir="ltr"
                            >
                                {{ monthChange === null ? '—' : (monthChange > 0 ? '+' : '') + monthChange + '%' }}
                            </div>
                            <div class="text-[11px] font-bold text-slate-500">مقارنة بالشهر السابق</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Month finance (company-wide) -->
            <div v-if="financeBars.length" :class="CARD" class="p-5">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-800">الملخص المالي للشهر</h2>
                    <Link href="/admin/accounting/reports" class="text-xs font-bold text-blue-600 hover:underline">التقارير المالية</Link>
                </div>
                <div class="space-y-3">
                    <div v-for="r in financeBars" :key="r.label">
                        <div class="mb-1 flex items-center justify-between gap-2 text-xs font-bold">
                            <span class="flex items-center gap-1.5 text-slate-600">
                                <component :is="r.icon" class="h-4 w-4" :class="r.text" />
                                {{ r.label }}
                            </span>
                            <span :class="r.text" dir="ltr">{{ money(r.value) }}</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full" :class="r.bar" :style="{ width: r.width + '%' }"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-3 lg:grid-cols-[1fr_340px]">
                <!-- Today's schedule -->
                <div v-if="canSee.bookings" :class="CARD" class="overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
                        <div class="flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600">
                                <CalendarDays class="h-5 w-5" />
                            </span>
                            <h2 class="text-sm font-extrabold text-slate-800">جدول اليوم</h2>
                        </div>
                        <Link :href="withHall('/admin/calendar/halls')" class="text-xs font-bold text-blue-600 hover:underline">تقويم القاعات</Link>
                    </div>

                    <div v-if="today.length" class="divide-y divide-slate-100">
                        <div v-for="r in today" :key="r.id" class="flex flex-wrap items-center gap-3 px-5 py-3 transition hover:bg-slate-50">
                            <span class="h-8 w-1 shrink-0 rounded-full" :class="statusBar(r.color)"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-bold text-slate-800">{{ r.unit }}</span>
                                    <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">{{ r.scope }}</span>
                                    <span class="text-xs font-semibold text-slate-500">{{ r.period }}</span>
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                    <span class="font-bold text-slate-600">{{ r.client ?? 'بلا عميل' }}</span>
                                    <a v-if="r.mobile" :href="`tel:${r.mobile}`" class="inline-flex items-center gap-0.5 text-blue-600" dir="ltr">
                                        <Phone class="h-3 w-3" /> {{ r.mobile }}
                                    </a>
                                    <span dir="ltr">{{ r.reference }}</span>
                                </div>
                            </div>
                            <span v-if="r.remaining > 0" class="shrink-0 rounded-lg bg-orange-50 px-2 py-0.5 text-[11px] font-bold text-orange-700">
                                متبقٍ {{ money(r.remaining) }}
                            </span>
                            <span v-else class="shrink-0 rounded-lg bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700">مسدَّد</span>
                        </div>
                    </div>
                    <p v-else class="py-12 text-center text-sm font-medium text-slate-400">لا حجوزات اليوم</p>
                </div>

                <div v-if="pos || hr" class="space-y-3">
                    <!-- POS -->
                    <div v-if="pos" :class="CARD" class="p-5">
                        <div class="mb-3 flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-teal-50 text-teal-600">
                                <Receipt class="h-5 w-5" />
                            </span>
                            <h2 class="text-sm font-extrabold text-slate-800">نقطة البيع</h2>
                        </div>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <span class="text-slate-500">مبيعات اليوم</span>
                                <span class="font-bold text-slate-800" dir="ltr">{{ money(pos.today_total) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">عدد الفواتير</span>
                                <span class="font-bold text-slate-700" dir="ltr">{{ pos.today_count }}</span>
                            </div>
                            <div class="flex justify-between border-t border-slate-100 pt-2">
                                <span class="text-slate-500">مبيعات الشهر</span>
                                <span class="font-bold text-blue-600" dir="ltr">{{ money(pos.month_total) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">مجمل الربح</span>
                                <span class="font-bold text-teal-600" dir="ltr">{{ money(pos.month_profit) }}</span>
                            </div>
                        </div>
                        <Link
                            href="/admin/pos"
                            class="mt-3 block rounded-xl bg-teal-600 px-3 py-2 text-center text-xs font-bold text-white hover:bg-teal-700"
                        >
                            شاشة الفواتير
                        </Link>
                    </div>

                    <!-- HR -->
                    <div v-if="hr" :class="CARD" class="p-5">
                        <div class="mb-3 flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-orange-50 text-orange-600">
                                <Users class="h-5 w-5" />
                            </span>
                            <h2 class="text-sm font-extrabold text-slate-800">الموظفون</h2>
                        </div>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <span class="text-slate-500">على رأس العمل</span>
                                <span class="font-bold text-slate-800" dir="ltr">{{ hr.employees }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">كلفة الرواتب الشهرية</span>
                                <span class="font-bold text-blue-600" dir="ltr">{{ money(hr.monthly_cost) }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">وثائق توشك</span>
                                <span class="font-bold" :class="hr.expiring_docs ? 'text-orange-600' : 'text-emerald-600'" dir="ltr">
                                    {{ hr.expiring_docs }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Unit profitability (company-wide) -->
            <div v-if="canSee.accounting && profitability.length" :class="CARD" class="overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
                    <div class="flex items-center gap-3">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600">
                            <TrendingUp class="h-5 w-5" />
                        </span>
                        <h2 class="text-sm font-extrabold text-slate-800">ربحية الوحدات هذا الشهر</h2>
                    </div>
                    <ul class="flex items-center gap-3 text-[11px] font-bold text-slate-500">
                        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span>الإيراد</li>
                        <li class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-orange-500"></span>المصروف</li>
                    </ul>
                </div>

                <div class="divide-y divide-slate-100">
                    <div v-for="p in profitability" :key="p.name" class="px-5 py-3">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <span class="text-sm font-bold text-slate-800">{{ p.name }}</span>
                            <span class="text-sm font-extrabold" :class="p.profit >= 0 ? 'text-blue-600' : 'text-red-600'" dir="ltr">
                                {{ money(p.profit) }}
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-12 shrink-0 text-[10px] font-bold text-slate-500">الإيراد</span>
                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-emerald-500" :style="{ width: (p.revenue / profitMax) * 100 + '%' }"></div>
                            </div>
                            <span class="w-20 shrink-0 text-left text-[11px] font-bold text-slate-600" dir="ltr">{{ money(p.revenue) }}</span>
                        </div>
                        <div class="mt-1.5 flex items-center gap-2">
                            <span class="w-12 shrink-0 text-[10px] font-bold text-slate-500">المصروف</span>
                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-orange-500" :style="{ width: (p.expense / profitMax) * 100 + '%' }"></div>
                            </div>
                            <span class="w-20 shrink-0 text-left text-[11px] font-bold text-slate-600" dir="ltr">{{ money(p.expense) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
