<script setup lang="ts">
import OrderRow from '@/Components/OrderRow.vue';
import RetentionNote from '@/Components/RetentionNote.vue';
import { clock, money } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Retention, SharedProps, ShopOrder } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    currency: string;
    isOpen: boolean;
    counts: { new: number; pending: number; printing: number };
    today: { received: number; completed: number; cancelled: number };
    /** Null for staff who may not see reports. */
    revenue: { today: number; month: number } | null;
    next: ShopOrder[];
    retention: Retention;
}>();
const page = usePage<SharedProps>();
const base = `/shops/${page.props.shop!.id}`;

const work = computed(() => [
    ['New', props.counts.new, 'new'] as const,
    ['Pending', props.counts.pending, 'pending'] as const,
    ['Printing', props.counts.printing, 'printing'] as const,
]);
const day = computed(() => [
    ['Orders', String(props.today.received)],
    ['Printed', String(props.today.completed)],
    ['Cancelled or expired', String(props.today.cancelled)],
    ...(props.revenue ? [['Revenue', money(props.revenue.today, props.currency)]] : []),
]);
</script>

<template>
    <AppLayout title="Overview" :live="['counts', 'today', 'revenue', 'next', 'isOpen']">
        <p v-if="!isOpen" class="mb-6 rounded-2xl border border-line p-5">
            Customers can’t order right now.
            <template v-if="page.props.permissions?.includes('pricing.manage')">
                The shop needs to be active, take orders, and have at least one price.
                <Link :href="`${base}/pricing`" class="font-medium text-brand">Open Pricing</Link>
            </template>
        </p>

        <section class="mb-8">
            <h2 class="sr-only">Waiting now</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <Link
                    v-for="[label, count, list] in work"
                    :key="list"
                    :href="`${base}/orders?list=${list}`"
                    class="rounded-2xl p-5 transition-colors"
                    :class="list === 'new' && count ? 'bg-brand text-white hover:bg-brand-deep' : 'bg-wash hover:bg-brand-wash'"
                >
                    <span class="block text-4xl font-semibold tracking-tight tabular-nums">{{ count }}</span>
                    <span class="mt-1 block font-medium">{{ label }}</span>
                </Link>
            </div>
        </section>

        <section class="mb-8">
            <div class="mb-3 flex items-baseline justify-between gap-4">
                <h2 class="text-lg font-semibold">Next to print</h2>
                <Link :href="`${base}/orders`" class="font-medium text-brand">All orders</Link>
            </div>
            <p v-if="!next.length" class="rounded-2xl border border-line p-5 text-ink-soft">No orders are waiting.</p>
            <ul v-else class="divide-y divide-line rounded-2xl border border-line">
                <OrderRow v-for="order in next" :key="order.id" :order="order" :currency="currency" :sent="`Sent ${clock(order.submittedAt)}`" />
            </ul>
        </section>

        <section class="mb-8">
            <h2 class="mb-3 text-lg font-semibold">Today</h2>
            <dl class="flex flex-wrap gap-x-12 gap-y-4">
                <div v-for="[label, value] in day" :key="label">
                    <dt class="text-ink-soft">{{ label }}</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ value }}</dd>
                </div>
            </dl>
            <p v-if="revenue" class="mt-4 text-ink-soft">
                {{ money(revenue.month, currency) }} this month. Revenue is the total of printed orders, whether or not they have been paid.
            </p>
        </section>

        <RetentionNote :retention="retention">
            The platform sets these times for every shop. Shops can’t download, delete or keep customer documents.
        </RetentionNote>
    </AppLayout>
</template>
