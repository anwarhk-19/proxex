<script setup lang="ts">
import OrderStatus from '@/Components/OrderStatus.vue';
import PaymentState from '@/Components/PaymentState.vue';
import { clock, money, plural } from '@/format';
import type { SharedProps, ShopOrder } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ order: ShopOrder; currency: string; sent: string }>();
const page = usePage<SharedProps>();
const about = computed(() => {
    const files = plural(props.order.items.length, 'file');
    const sheets = plural(
        props.order.items.reduce((sum, item) => sum + item.pageCount, 0),
        'page',
    );
    const deadline = props.order.deadline ? `, deleted at ${clock(props.order.deadline)}` : '';
    return `${files}, ${sheets}${deadline}${props.order.branch ? `, ${props.order.branch}` : ''}`;
});
</script>

<template>
    <li>
        <Link
            :href="`/shops/${page.props.shop!.id}/orders/${order.id}`"
            class="flex flex-wrap items-center gap-x-5 gap-y-1 px-5 py-4 transition-colors hover:bg-wash"
        >
            <span class="w-32 font-semibold tabular-nums">{{ order.reference }}</span>
            <span class="w-24"><OrderStatus :status="order.status" /></span>
            <span class="min-w-48 flex-1 text-ink-soft">{{ about }}</span>
            <span class="text-ink-soft">{{ sent }}</span>
            <span class="w-28 text-right">
                <span class="block font-semibold tabular-nums">{{ money(order.total, currency) }}</span>
                <!-- An order that ended without a payment owes nothing. -->
                <PaymentState v-if="order.isPayable || order.payment !== 'unpaid'" :state="order.payment" />
            </span>
        </Link>
    </li>
</template>
