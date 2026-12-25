<script setup lang="ts">
import OrderRow from '@/Components/OrderRow.vue';
import { moment } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { soundIsOn } from '@/sound';
import type { SharedProps, ShopOrder } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    orders: ShopOrder[];
    lists: { value: string; label: string }[];
    list: string;
    search: string;
    counts: Record<string, number>;
    pages: { total: number; previous: string | null; next: string | null };
    currency: string;
}>();
const base = `/shops/${usePage<SharedProps>().props.shop!.id}/orders`;
const term = ref(props.search);
const find = () => router.get(base, term.value.trim() ? { search: term.value.trim() } : {}, { preserveState: true });

const empty: Record<string, string> = {
    open: 'No orders are waiting. New ones appear here as soon as a customer sends them.',
    new: 'No new orders.',
    pending: 'Nothing is waiting. Accepted orders, and failed prints that can be tried again, appear here.',
    printing: 'Nothing is printing.',
    completed: 'No printed orders yet.',
    cancelled: 'No orders were cancelled, deleted by a customer or left to expire.',
};
</script>

<template>
    <AppLayout title="Orders" :live="['orders', 'counts', 'pages']">
        <template #action>
            <form role="search" class="flex w-full gap-2 sm:w-auto" @submit.prevent="find">
                <input
                    v-model="term"
                    type="search"
                    maxlength="20"
                    aria-label="Order number"
                    placeholder="Order number"
                    class="h-11 w-full rounded-xl border border-line px-3.5 sm:w-52"
                />
                <button type="submit" class="grid size-11 shrink-0 place-items-center rounded-xl border border-line hover:bg-wash" aria-label="Search">
                    <Search class="size-5" />
                </button>
            </form>
        </template>

        <nav aria-label="Order lists" class="mb-5 flex gap-1 overflow-x-auto border-b border-line">
            <Link
                v-for="option in lists"
                :key="option.value"
                :href="`${base}?list=${option.value}`"
                :aria-current="!search && option.value === list ? 'page' : undefined"
                class="flex h-11 shrink-0 items-center gap-2 border-b-2 px-3 font-medium transition-colors"
                :class="!search && option.value === list ? 'border-brand text-brand-deep' : 'border-transparent text-ink-soft hover:text-ink'"
            >
                {{ option.label }}
                <span v-if="counts[option.value]" class="rounded-full bg-wash px-2 text-sm tabular-nums">{{ counts[option.value] }}</span>
            </Link>
        </nav>

        <p v-if="search" class="mb-4 text-ink-soft">
            Orders matching {{ search }}. <Link :href="base" class="font-medium text-brand">Clear search</Link>
        </p>
        <p v-if="!orders.length" class="rounded-2xl border border-line p-6 text-ink-soft">
            {{ search ? 'No order has this number.' : empty[list] }}
        </p>
        <ul v-else class="divide-y divide-line rounded-2xl border border-line">
            <OrderRow v-for="order in orders" :key="order.id" :order="order" :currency="currency" :sent="moment(order.submittedAt)" />
        </ul>

        <nav v-if="pages.previous || pages.next" aria-label="Pages" class="mt-4 flex items-center justify-between gap-4">
            <Link v-if="pages.previous" :href="pages.previous" class="inline-flex h-11 items-center font-medium text-brand">Previous</Link>
            <span class="text-ink-soft tabular-nums">{{ pages.total }} orders</span>
            <Link v-if="pages.next" :href="pages.next" class="inline-flex h-11 items-center font-medium text-brand">Next</Link>
        </nav>

        <label class="mt-6 flex w-fit items-center gap-2.5 text-ink-soft">
            <input v-model="soundIsOn" type="checkbox" class="size-4 accent-brand" />
            Play a sound for new orders on this computer
        </label>
    </AppLayout>
</template>
