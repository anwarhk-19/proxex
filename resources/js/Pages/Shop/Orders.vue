<script setup lang="ts">
import OrderStatus from '@/Components/OrderStatus.vue';
import { clock, money, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps, ShopOrder } from '@/types';
import { Link, usePage, usePoll } from '@inertiajs/vue3';

defineProps<{ orders: ShopOrder[]; currency: string }>();
const page = usePage<SharedProps>();
usePoll(10000, { only: ['orders'] });

const files = (order: ShopOrder) => order.items.filter((item) => item.fileId).length;
</script>

<template>
    <AppLayout title="Orders" text="Waiting to be printed, oldest first.">
        <p v-if="!orders.length" class="rounded-2xl border border-line p-6 text-ink-soft">
            No orders are waiting. New ones appear here a few seconds after a customer sends them.
        </p>
        <ul v-else class="divide-y divide-line rounded-2xl border border-line">
            <li v-for="order in orders" :key="order.id">
                <Link
                    :href="`/shops/${page.props.shop!.id}/orders/${order.id}`"
                    class="flex flex-wrap items-center gap-x-6 gap-y-1 px-5 py-4 transition-colors hover:bg-wash"
                >
                    <span class="w-32 font-semibold tabular-nums">{{ order.reference }}</span>
                    <OrderStatus :status="order.status" />
                    <span class="min-w-48 flex-1 text-ink-soft">
                        <template v-if="order.deadline">{{ plural(files(order), 'file') }}, deleted at {{ clock(order.deadline) }}</template>
                        <template v-else>Files deleted</template>
                        <template v-if="order.branch">, {{ order.branch }}</template>
                    </span>
                    <span class="text-ink-soft">Sent {{ clock(order.submittedAt) }}</span>
                    <span class="w-24 text-right font-semibold tabular-nums">{{ money(order.total, currency) }}</span>
                </Link>
            </li>
        </ul>
    </AppLayout>
</template>
