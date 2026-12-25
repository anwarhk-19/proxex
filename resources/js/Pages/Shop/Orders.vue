<script setup lang="ts">
import OrderStatus from '@/Components/OrderStatus.vue';
import { clock, moment, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { soundIsOn } from '@/sound';
import type { ShopOrder } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{ orders: ShopOrder[]; list: 'waiting' | 'done'; pages: { previous: string | null; next: string | null } }>();

const about = (order: ShopOrder) => {
    const pages = order.items.reduce((sum, item) => sum + item.pageCount, 0);
    return `${plural(order.items.length, 'file')}, ${plural(pages, 'page')}`;
};
</script>

<template>
    <AppLayout title="Orders" :live="['orders', 'pages']">
        <nav aria-label="Order lists" class="mb-5 flex gap-1 border-b border-line">
            <Link
                v-for="[value, label] in [['waiting', 'To print'], ['done', 'Done']]"
                :key="value"
                :href="value === 'done' ? '/orders?list=done' : '/orders'"
                :aria-current="value === list ? 'page' : undefined"
                class="flex h-11 items-center border-b-2 px-4 font-medium transition-colors"
                :class="value === list ? 'border-brand text-brand-deep' : 'border-transparent text-ink-soft hover:text-ink'"
            >
                {{ label }}
            </Link>
        </nav>

        <p v-if="!orders.length" class="rounded-2xl border border-line p-6 text-ink-soft">
            {{ list === 'done' ? 'Nothing here yet.' : 'Nothing to print. New files appear here as soon as a customer sends them.' }}
        </p>
        <ul v-else class="divide-y divide-line rounded-2xl border border-line">
            <li v-for="order in orders" :key="order.id">
                <Link :href="`/orders/${order.id}`" class="flex flex-wrap items-center gap-x-5 gap-y-1 px-5 py-4 transition-colors hover:bg-wash">
                    <span class="w-32 text-lg font-semibold tabular-nums">{{ order.reference }}</span>
                    <span class="min-w-40 flex-1 text-ink-soft">{{ about(order) }}, sent {{ moment(order.submittedAt) }}</span>
                    <span v-if="list === 'waiting' && order.deadline" class="text-ink-soft">Deleted at {{ clock(order.deadline) }}</span>
                    <OrderStatus :status="order.status" />
                </Link>
            </li>
        </ul>

        <nav v-if="pages.previous || pages.next" aria-label="Pages" class="mt-4 flex justify-between gap-4">
            <Link v-if="pages.previous" :href="pages.previous" class="inline-flex h-11 items-center font-medium text-brand">Previous</Link>
            <Link v-if="pages.next" :href="pages.next" class="ml-auto inline-flex h-11 items-center font-medium text-brand">Next</Link>
        </nav>

        <label class="mt-6 flex min-h-11 w-fit items-center gap-2.5 text-ink-soft">
            <input v-model="soundIsOn" type="checkbox" class="size-4 accent-brand" />
            Play a sound for new orders on this computer
        </label>
    </AppLayout>
</template>
