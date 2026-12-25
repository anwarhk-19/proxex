<script setup lang="ts">
import ColumnChart from '@/Components/ColumnChart.vue';
import { money, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

type Series = { date: string; value: number }[];
const props = defineProps<{
    currency: string;
    ordersPaused: boolean;
    deletionIsHealthy: boolean;
    shops: { total: number; active: number; pending: number; suspended: number };
    totalOrders: number;
    ordersPerDay: Series;
    printedValue: Series;
    recurringRevenue: number;
    busiest: { id: string; name: string; orders: number }[];
    pastDue: number;
}>();

const attention = computed(() =>
    [
        !props.deletionIsHealthy && { text: 'Document deletion needs attention', href: '/admin/deletions' },
        props.ordersPaused && { text: 'New orders are paused for every shop', href: '/admin/settings' },
        props.pastDue && { text: `${plural(props.pastDue, 'subscription')} with a payment due`, href: '/admin/subscriptions?status=past_due' },
        props.shops.pending && { text: `${plural(props.shops.pending, 'shop')} waiting to be activated`, href: '/admin/shops?status=pending' },
    ].filter((item) => !!item),
);

const count = new Intl.NumberFormat();
const last = (series: Series) => series[series.length - 1].value;
const figures = computed(() => [
    ['Orders today', count.format(last(props.ordersPerDay))],
    ['Orders in total', count.format(props.totalOrders)],
    ['Printed this month', money(last(props.printedValue), props.currency)],
    ['Monthly subscriptions', money(props.recurringRevenue, props.currency)],
]);
const states = computed(() => [
    ['Total shops', props.shops.total, ''],
    ['Active', props.shops.active, '?status=active'],
    ['Suspended', props.shops.suspended, '?status=suspended'],
]);

// The dates are the platform's own calendar days, so they must not shift to this browser's time zone.
const written = (date: string, options: Intl.DateTimeFormatOptions) => new Date(`${date}T00:00:00Z`).toLocaleDateString(undefined, { ...options, timeZone: 'UTC' });
const days = computed(() =>
    props.ordersPerDay.map(({ date, value }) => ({
        value,
        label: written(date, { day: 'numeric', month: 'short' }),
        name: written(date, { weekday: 'short', day: 'numeric', month: 'long' }),
    })),
);
const months = computed(() =>
    props.printedValue.map(({ date, value }) => ({
        value,
        label: written(date, { month: 'short' }),
        name: written(date, { month: 'long', year: 'numeric' }),
    })),
);
const compactMoney = (minor: number) =>
    new Intl.NumberFormat(undefined, { style: 'currency', currency: props.currency, notation: 'compact', maximumFractionDigits: 1 }).format(minor / 100);
const busiestCount = computed(() => props.busiest[0]?.orders ?? 1);
</script>

<template>
    <AppLayout title="Platform overview">
        <ul v-if="attention.length" class="mb-8 divide-y divide-line rounded-2xl border border-line">
            <li v-for="item in attention" :key="item.href">
                <Link :href="item.href" class="flex min-h-12 items-center justify-between gap-4 px-5 py-3 font-medium transition-colors hover:bg-wash">
                    {{ item.text }} <ChevronRight class="size-5 shrink-0 text-ink-soft" aria-hidden="true" />
                </Link>
            </li>
        </ul>

        <dl class="mb-10 grid grid-cols-2 gap-x-8 gap-y-6 lg:grid-cols-4">
            <div v-for="[label, value] in figures" :key="label">
                <dt class="text-ink-soft">{{ label }}</dt>
                <dd class="mt-0.5 text-3xl font-semibold tracking-tight">{{ value }}</dd>
            </div>
        </dl>

        <div class="mb-10 grid gap-6 xl:grid-cols-2">
            <ColumnChart
                class="min-w-0 rounded-2xl border border-line p-5"
                title="Orders per day, last 30 days"
                :points="days"
                :format="(value) => plural(value, 'order')"
                :tick="(value) => count.format(value)"
            />
            <ColumnChart
                class="min-w-0 rounded-2xl border border-line p-5"
                title="Value of printed orders per month"
                :points="months"
                :unit="100"
                :format="(value) => money(value, currency)"
                :tick="compactMoney"
            />
        </div>

        <div class="grid gap-x-10 gap-y-8 lg:grid-cols-2">
            <section>
                <h2 class="mb-3 font-semibold">Busiest shops this month</h2>
                <p v-if="!busiest.length" class="text-ink-soft">No orders yet this month.</p>
                <ol v-else class="space-y-3">
                    <li v-for="shop in busiest" :key="shop.id">
                        <Link :href="`/admin/shops/${shop.id}`" class="group block">
                            <span class="mb-1 flex justify-between gap-4">
                                <span class="truncate group-hover:text-brand">{{ shop.name }}</span>
                                <span class="font-medium tabular-nums">{{ count.format(shop.orders) }}</span>
                            </span>
                            <span
                                class="block h-2 rounded-r-[4px] bg-brand"
                                :style="{ width: `${(shop.orders / busiestCount) * 100}%` }"
                                aria-hidden="true"
                            ></span>
                        </Link>
                    </li>
                </ol>
            </section>
            <section>
                <h2 class="mb-3 font-semibold">Shops</h2>
                <ul class="divide-y divide-line">
                    <li v-for="[label, value, filter] in states" :key="label">
                        <Link :href="`/admin/shops${filter}`" class="flex min-h-11 items-center justify-between hover:text-brand">
                            {{ label }} <span class="font-semibold tabular-nums">{{ value }}</span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>

        <p class="mt-10 text-sm text-ink-soft">
            Amounts are in {{ currency }} only. “Printed” is what customers were charged by shops, whether or not they have paid. “Monthly subscriptions”
            is what paying shops are worth to the platform per month.
        </p>
    </AppLayout>
</template>
