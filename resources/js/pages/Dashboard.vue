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
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarPlus,
    CalendarRange,
    CalendarX,
    CircleCheck,
    ClipboardList,
    Coins,
    FileSignature,
    FileText,
    Flag,
    Hammer,
    HandCoins,
    Hourglass,
    Info,
    ListChecks,
    Phone,
    PiggyBank,
    Receipt,
    ShoppingCart,
    SlidersHorizontal,
    TrendingDown,
    TrendingUp,
    Undo2,
    UserPlus,
    Users,
    Wallet,
    Wrench,
} from 'lucide-vue-next';
import { computed, ref, type Component } from 'vue';

type BookingActivity = 'halls' | 'chalets';
type Activity = BookingActivity | 'pools';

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

interface WeekRow {
    label: string;
    date: string;
    value: number;
}

interface MonthRow {
    label: string;
    value: number;
}

interface Finance {
    revenue: number;
    expense: number;
    profit: number;
}

const props = defineProps<{
    filter: { halls: { id: number; name: string }[] | null; chalets: { id: number; name: string }[] | null; pools: boolean };
    activity: Activity | null;
    unitId: number | null;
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
        weekly: WeekRow[];
        monthly: { metric: 'collected' | 'bookings'; rows: MonthRow[] };
        split: { by: 'unit' | 'event_type' | 'status'; segments: { label: string; value: number; color: string | null }[] };
    } | null;
    pools: {
        department_id: number;
        canSee: { sales: boolean; contracts: boolean; finance: boolean };
        sales: {
            today_total: number;
            today_count: number;
            month_net: number;
            month_profit: number;
            month_returns: number;
            receivable: number;
        } | null;
        contracts: { open: number; value: number; paid: number; remaining: number; awaiting_handover: number; maintenance: number } | null;
        charts: {
            monthly: MonthRow[] | null;
            weekly: WeekRow[] | null;
            contracts: { key: string; label: string; value: number }[] | null;
        };
        finance: Finance | null;
    } | null;
    today: TodayRow[];
    finance: Finance | null;
    pos: { today_total: number; today_count: number; month_total: number; month_profit: number; low_stock: number } | null;
    profitability: { name: string; revenue: number; expense: number; profit: number }[];
    hr: { employees: number; expiring_docs: number; monthly_cost: number } | null;
    alerts: { type: string; text: string; href: string }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'لوحة التحكم', href: '/admin' }];

const { can, canActivity } = usePermissions();

const money = (n: number) => new Intl.NumberFormat('ar-SA-u-nu-latn', { maximumFractionDigits: 0 }).format(n ?? 0);

/* What differs between the two booking activities: screens, wording, permission prefix. */
const BOOKING: Record<
    BookingActivity,
    {
        label: string;
        all: string;
        perm: string;
        bookings: string;
        calendar: string;
        clients: string;
        calendarLabel: string;
        clientsLabel: string;
        unitWord: string;
        weekLabel: string;
    }
> = {
    halls: {
        label: 'القاعات',
        all: 'كل القاعات',
        perm: 'hall',
        bookings: '/admin/bookings/halls',
        calendar: '/admin/calendar/halls',
        clients: '/admin/halls/clients',
        calendarLabel: 'تقويم القاعات',
        clientsLabel: 'عملاء القاعات',
        unitWord: 'القاعة',
        weekLabel: 'مناسبات هذا الأسبوع',
    },
    chalets: {
        label: 'الشاليهات',
        all: 'كل الشاليهات',
        perm: 'chalet',
        bookings: '/admin/bookings/chalets',
        calendar: '/admin/calendar/chalets',
        clients: '/admin/chalets/clients',
        calendarLabel: 'تقويم الشاليهات',
        clientsLabel: 'عملاء الشاليهات',
        unitWord: 'الشاليه',
        weekLabel: 'حجوزات هذا الأسبوع',
    },
};

const booking = computed(() => (props.activity === 'halls' || props.activity === 'chalets' ? BOOKING[props.activity] : null));

// ── Filter ───────────────────────────────────────────────
/* One select over every activity: "halls", "halls:5", "chalets", "chalets:9", "pools". */
const keyOf = (activity: Activity | null, unitId: number | null) => (activity ? (unitId ? `${activity}:${unitId}` : activity) : '');

const selected = ref(keyOf(props.activity, props.unitId));

const optionCount = computed(
    () =>
        (props.filter.halls ? props.filter.halls.length + 1 : 0) +
        (props.filter.chalets ? props.filter.chalets.length + 1 : 0) +
        (props.filter.pools ? 1 : 0),
);

const pick = () => {
    const [activity, unit] = selected.value.split(':');
    const params: Record<string, string> = { activity };
    if (unit) params.unit_id = unit;

    router.get('/admin', params, { preserveScroll: true, preserveState: true, replace: true });
};

const viewName = computed(() => {
    if (props.activity === 'pools') return 'المسابح';
    if (!booking.value) return '';
    const units = props.activity === 'halls' ? props.filter.halls : props.filter.chalets;
    return units?.find((u) => u.id === props.unitId)?.name ?? booking.value.all;
});

/* Links carry the picked unit so the list opens on the same numbers. */
const withUnit = (path: string, params: Record<string, string> = {}) => {
    const q = new URLSearchParams(params);
    if (props.unitId) q.set('unit_id', String(props.unitId));
    const s = q.toString();
    return s ? `${path}?${s}` : path;
};

const bookingsUrl = (params: Record<string, string> = {}) => withUnit(booking.value?.bookings ?? '/admin', params);

// ── Quick links ──────────────────────────────────────────
interface Shortcut {
    label: string;
    href: string;
    icon: Component;
    tile: string;
    glow: string;
}

const salesUrl = (params: Record<string, string> = {}) =>
    `/admin/sales?${new URLSearchParams({ department_id: String(props.pools?.department_id ?? ''), ...params })}`;

const contractsUrl = (params: Record<string, string> = {}) => {
    const base = can('pool_contracts.view') ? '/admin/pools/contracts' : '/admin/contracts';
    const q = new URLSearchParams(params).toString();
    return q ? `${base}?${q}` : base;
};

const shortcuts = computed<Shortcut[]>(() => {
    const b = booking.value;
    const list: (Shortcut | false)[] = [];

    if (b && (props.activity === 'halls' || props.activity === 'chalets')) {
        list.push(
            canActivity('clients', 'view', props.activity) && {
                label: b.clientsLabel,
                href: b.clients,
                icon: UserPlus,
                tile: 'from-blue-500 to-indigo-600',
                glow: 'bg-blue-100',
            },
            can(`${b.perm}_bookings.create`) && {
                label: 'حجز جديد',
                href: `${b.bookings}/create`,
                icon: CalendarPlus,
                tile: 'from-emerald-500 to-green-600',
                glow: 'bg-emerald-100',
            },
            { label: 'الحجوزات', href: bookingsUrl(), icon: ListChecks, tile: 'from-sky-500 to-cyan-600', glow: 'bg-sky-100' },
            can(`${b.perm}_calendar.view`) && {
                label: b.calendarLabel,
                href: withUnit(b.calendar),
                icon: CalendarRange,
                tile: 'from-orange-500 to-amber-600',
                glow: 'bg-orange-100',
            },
        );
    }

    if (props.activity === 'pools') {
        list.push(
            can('pos.view') && {
                label: 'شاشة الفواتير',
                href: '/admin/pos',
                icon: ShoppingCart,
                tile: 'from-teal-500 to-cyan-600',
                glow: 'bg-teal-100',
            },
            can('sales.view') && { label: 'المبيعات', href: salesUrl(), icon: Receipt, tile: 'from-blue-500 to-indigo-600', glow: 'bg-blue-100' },
            canActivity('contracts', 'view', 'pools') && {
                label: 'عقود المسابح',
                href: contractsUrl(),
                icon: FileSignature,
                tile: 'from-violet-500 to-purple-600',
                glow: 'bg-violet-100',
            },
            can('quotations.view') && {
                label: 'عروض الأسعار',
                href: '/admin/quotations',
                icon: FileText,
                tile: 'from-orange-500 to-amber-600',
                glow: 'bg-orange-100',
            },
        );
    }

    return list.filter(Boolean) as Shortcut[];
});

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

    const s = props.pools?.sales;
    const k = props.pools?.contracts;
    const monthStart = props.dates.today.slice(0, 8) + '01';
    const day = { from: props.dates.today, to: props.dates.today };

    if (s) {
        out.push(
            { label: 'مبيعات اليوم', value: money(s.today_total), icon: ShoppingCart, gradient: 'from-teal-500 to-cyan-700', href: salesUrl(day) },
            { label: 'فواتير اليوم', value: s.today_count, icon: Receipt, gradient: 'from-sky-500 to-blue-700', href: salesUrl(day) },
            {
                label: 'صافي مبيعات الشهر',
                value: money(s.month_net),
                icon: Banknote,
                gradient: 'from-blue-500 to-indigo-700',
                href: salesUrl({ from: monthStart }),
            },
            {
                label: 'مجمل ربح الشهر',
                value: money(s.month_profit),
                icon: TrendingUp,
                gradient: 'from-emerald-500 to-emerald-700',
                href: salesUrl({ from: monthStart }),
            },
            {
                label: 'مرتجعات الشهر',
                value: money(s.month_returns),
                icon: Undo2,
                gradient: 'from-rose-500 to-red-700',
                href: salesUrl({ from: monthStart, type: 'return' }),
            },
            {
                label: 'مستحق على عملاء الفواتير',
                value: money(s.receivable),
                icon: Coins,
                gradient: 'from-orange-500 to-orange-700',
                href: salesUrl(),
            },
        );
    }

    if (k) {
        out.push(
            { label: 'عقود قائمة', value: k.open, icon: FileSignature, gradient: 'from-violet-500 to-purple-700', href: contractsUrl() },
            {
                label: 'قيمة العقود القائمة',
                value: money(k.value),
                icon: ClipboardList,
                gradient: 'from-indigo-500 to-violet-700',
                href: contractsUrl(),
            },
            { label: 'المحصل من العقود', value: money(k.paid), icon: Wallet, gradient: 'from-green-500 to-green-700', href: contractsUrl() },
            {
                label: 'المتبقي على العقود',
                value: money(k.remaining),
                icon: HandCoins,
                gradient: 'from-amber-400 to-orange-600',
                href: contractsUrl(),
            },
            {
                label: 'تركيبات بانتظار التسليم',
                value: k.awaiting_handover,
                icon: Hammer,
                gradient: 'from-slate-500 to-slate-700',
                href: contractsUrl(),
            },
            { label: 'عقود صيانة شهرية', value: k.maintenance, icon: Wrench, gradient: 'from-cyan-500 to-sky-700', href: contractsUrl() },
        );
    }

    return out;
});

// ── Charts ───────────────────────────────────────────────
const PALETTE = ['#6366F1', '#10B981', '#F59E0B', '#EC4899', '#0EA5E9', '#8B5CF6', '#EF4444', '#14B8A6'];

// Event types and statuses store a Tailwind colour name; map it to the same shade.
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

const colorOf = (c: string | null | undefined, i: number) => (c?.startsWith('#') ? c : (NAMED[c ?? ''] ?? PALETTE[i % PALETTE.length]));

const CONTRACT_COLORS: Record<string, string> = { draft: 'slate', sent: 'sky', signed: 'emerald', cancelled: 'red' };

/* The donut: bookings per unit / event type / status, or the pools' contracts per status. */
const donut = computed(() => {
    if (props.charts) {
        const by = props.charts.split.by;
        return {
            title:
                by === 'unit'
                    ? `توزيع الحجوزات حسب ${booking.value?.unitWord ?? 'الوحدة'}`
                    : by === 'event_type'
                      ? 'توزيع الحجوزات حسب نوع المناسبة'
                      : 'توزيع الحجوزات حسب الحالة',
            caption: by === 'status' ? 'حجز' : 'حجز قائم',
            segments: props.charts.split.segments.map((s, i) => ({ label: s.label, value: s.value, color: colorOf(s.color, i) })),
        };
    }

    const contracts = props.pools?.charts.contracts;
    if (contracts) {
        return {
            title: 'عقود المسابح حسب الحالة',
            caption: 'عقد',
            segments: contracts.map((s, i) => ({ label: s.label, value: s.value, color: colorOf(CONTRACT_COLORS[s.key], i) })),
        };
    }

    return null;
});

const donutTotal = computed(() => donut.value?.segments.reduce((a, s) => a + s.value, 0) ?? 0);

/* The week's bars: bookings per day, or the pools' net sales per day. */
const week = computed(() => {
    if (props.charts) return { rows: props.charts.weekly, money: false, title: 'الحجوزات الأسبوعية', totalLabel: booking.value?.weekLabel ?? '' };
    const rows = props.pools?.charts.weekly;
    return rows ? { rows, money: true, title: 'مبيعات الأسبوع', totalLabel: 'صافي مبيعات الأسبوع' } : null;
});

const weekTotal = computed(() => week.value?.rows.reduce((a, d) => a + d.value, 0) ?? 0);
const todayIndex = computed(() => week.value?.rows.findIndex((d) => d.date === props.dates.today) ?? -1);
const busiestDay = computed(() => {
    const top = (week.value?.rows ?? []).reduce<WeekRow | null>((m, d) => (!m || d.value > m.value ? d : m), null);
    return top && top.value > 0 ? top.label : '—';
});

/* The year's line: hall money collected, booking counts, or the pools' net sales. */
const year = computed(() => {
    if (props.charts) {
        const isMoney = props.charts.monthly.metric === 'collected';
        return {
            rows: props.charts.monthly.rows,
            money: isMoney,
            title: isMoney ? 'تطور الإيرادات' : 'تطور الحجوزات',
            series: isMoney ? 'المحصَّل هذا العام' : 'حجوزات هذا العام',
            monthLabel: isMoney ? 'محصَّل هذا الشهر' : 'حجوزات هذا الشهر',
        };
    }
    const rows = props.pools?.charts.monthly;
    return rows ? { rows, money: true, title: 'تطور المبيعات', series: 'صافي مبيعات العام', monthLabel: 'مبيعات هذا الشهر' } : null;
});

const currentMonth = Number(props.dates.today.slice(5, 7)) - 1;
const monthChange = computed(() => {
    const rows = year.value?.rows ?? [];
    const now = rows[currentMonth]?.value ?? 0;
    const prev = currentMonth > 0 ? (rows[currentMonth - 1]?.value ?? 0) : 0;
    return prev ? Math.round(((now - prev) / prev) * 100) : null;
});

const hasCharts = computed(() => !!(donut.value || week.value || year.value));

// ── Lower sections ───────────────────────────────────────
const financeSource = computed(() =>
    props.pools?.finance
        ? { data: props.pools.finance, title: 'الملخص المالي للمسابح هذا الشهر' }
        : props.finance
          ? { data: props.finance, title: 'الملخص المالي للشهر' }
          : null,
);

const financeBars = computed(() => {
    const f = financeSource.value?.data;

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
            <!-- Header: title, filter, today/tomorrow -->
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-xl font-extrabold text-slate-900">لوحة التحكم</h1>
                    <p v-if="viewName" class="mt-0.5 text-xs font-bold text-slate-500">{{ viewName }}</p>
                </div>

                <label v-if="optionCount > 1" class="relative w-full sm:w-72">
                    <SlidersHorizontal class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-y-1/2 text-indigo-500 ltr:left-3 rtl:right-3" />
                    <select
                        v-model="selected"
                        @change="pick"
                        class="w-full rounded-xl border border-slate-200 bg-white py-2.5 text-sm font-bold text-slate-700 shadow-sm focus:border-indigo-400 focus:ring-indigo-200 ltr:pl-9 rtl:pr-9"
                        aria-label="عرض"
                    >
                        <optgroup v-if="filter.halls" label="القاعات">
                            <option value="halls">كل القاعات</option>
                            <option v-for="u in filter.halls" :key="u.id" :value="`halls:${u.id}`">{{ u.name }}</option>
                        </optgroup>
                        <optgroup v-if="filter.chalets" label="الشاليهات">
                            <option value="chalets">كل الشاليهات</option>
                            <option v-for="u in filter.chalets" :key="u.id" :value="`chalets:${u.id}`">{{ u.name }}</option>
                        </optgroup>
                        <optgroup v-if="filter.pools" label="المسابح">
                            <option value="pools">المسابح</option>
                        </optgroup>
                    </select>
                </label>

                <div v-if="counts && booking" class="flex flex-wrap gap-2">
                    <Link
                        :href="withUnit(booking.calendar)"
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
            <div v-if="hasCharts" class="grid gap-3 lg:grid-cols-3">
                <!-- Share -->
                <div v-if="donut" :class="CARD" class="p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">{{ donut.title }}</h2>
                    <DonutChart v-if="donutTotal" :segments="donut.segments" :center-value="donutTotal" :center-label="donut.caption" />
                    <p v-else class="py-16 text-center text-sm font-medium text-slate-400">لا بيانات بعد</p>
                </div>

                <!-- This week -->
                <div v-if="week" :class="CARD" class="flex flex-col p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">{{ week.title }}</h2>
                    <BarChart
                        :values="week.rows.map((d) => d.value)"
                        :labels="week.rows.map((d) => d.label)"
                        color="#6366F1"
                        :highlight="todayIndex"
                        :format="week.money ? money : undefined"
                    />
                    <div class="mt-auto grid grid-cols-2 gap-2 pt-4">
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-indigo-600" dir="ltr">{{ week.money ? money(weekTotal) : weekTotal }}</div>
                            <div class="text-[11px] font-bold text-slate-500">{{ week.totalLabel }}</div>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-indigo-600">{{ busiestDay }}</div>
                            <div class="text-[11px] font-bold text-slate-500">{{ week.money ? 'أعلى يوم مبيعًا' : 'أكثر يوم حجزًا' }}</div>
                        </div>
                    </div>
                </div>

                <!-- This year by month -->
                <div v-if="year" :class="CARD" class="flex flex-col p-5">
                    <h2 class="mb-4 text-center text-sm font-extrabold text-slate-800">{{ year.title }}</h2>
                    <TrendArea
                        :values="year.rows.map((r) => r.value)"
                        :labels="year.rows.map((r) => r.label)"
                        color="#10B981"
                        :title="year.series"
                        :format="year.money ? money : undefined"
                        :height="190"
                    />
                    <div class="mt-auto grid grid-cols-2 gap-2 pt-4">
                        <div class="rounded-xl bg-slate-50 p-3 text-center">
                            <div class="text-lg font-extrabold text-emerald-600" dir="ltr">
                                {{ year.money ? money(year.rows[currentMonth]?.value ?? 0) : (year.rows[currentMonth]?.value ?? 0) }}
                            </div>
                            <div class="text-[11px] font-bold text-slate-500">{{ year.monthLabel }}</div>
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

            <!-- Month finance: company-wide, or the pools' own centres -->
            <div v-if="financeBars.length" :class="CARD" class="p-5">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-800">{{ financeSource?.title }}</h2>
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

            <div v-if="booking || pos || hr" class="grid gap-3 lg:grid-cols-[1fr_340px]">
                <!-- Today's schedule -->
                <div v-if="booking" :class="CARD" class="overflow-hidden">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
                        <div class="flex items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600">
                                <CalendarDays class="h-5 w-5" />
                            </span>
                            <h2 class="text-sm font-extrabold text-slate-800">جدول اليوم</h2>
                        </div>
                        <Link :href="withUnit(booking.calendar)" class="text-xs font-bold text-blue-600 hover:underline">{{
                            booking.calendarLabel
                        }}</Link>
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
