<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Status = 'pending' | 'active' | 'suspended';
const props = defineProps<{
    filters: { search: string | null; status: Status | null };
    shops: {
        data: { id: string; name: string; city: string | null; status: Status; owner: string }[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const filter = () =>
    router.get('/admin/shops', { search: search.value || undefined, status: status.value || undefined }, { preserveState: true });
</script>

<template>
    <AppLayout title="Shops">
        <template #action>
            <Link
                href="/admin/shops/create"
                class="inline-flex h-11 items-center rounded-xl bg-brand px-5 font-medium text-white transition-colors hover:bg-brand-deep"
            >
                Add shop
            </Link>
        </template>

        <form class="mb-5 flex flex-wrap gap-2" role="search" @submit.prevent="filter">
            <input
                v-model="search"
                type="search"
                aria-label="Search by shop, city or owner"
                placeholder="Shop, city or owner"
                class="h-11 min-w-0 flex-1 rounded-xl border border-line px-3.5"
            />
            <select v-model="status" aria-label="Status" class="h-11 rounded-xl border border-line bg-white px-3" @change="filter">
                <option value="">Any status</option>
                <option value="pending">Pending</option>
                <option value="active">Active</option>
                <option value="suspended">Suspended</option>
            </select>
            <BaseButton type="submit" variant="secondary">Search</BaseButton>
        </form>

        <p v-if="!shops.data.length" class="rounded-2xl bg-wash p-6 text-ink-soft">
            {{ filters.search || filters.status ? 'No shops match this search.' : 'No shops yet. Add the first one to get started.' }}
        </p>
        <template v-else>
            <ul class="divide-y divide-line rounded-2xl border border-line">
                <li v-for="shop in shops.data" :key="shop.id">
                    <Link
                        :href="`/admin/shops/${shop.id}`"
                        class="flex items-center justify-between gap-4 p-5 transition-colors hover:bg-wash"
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-medium">{{ shop.name }}</span>
                            <span class="block truncate text-sm text-ink-soft">
                                {{ [shop.owner, shop.city].filter(Boolean).join(' · ') }}
                            </span>
                        </span>
                        <StatusBadge :status="shop.status" />
                    </Link>
                </li>
            </ul>
            <nav class="mt-5 flex items-center justify-between" aria-label="Pages">
                <span class="text-sm text-ink-soft">{{ shops.total }} shop{{ shops.total === 1 ? '' : 's' }}</span>
                <span class="flex gap-4 font-medium text-brand">
                    <Link v-if="shops.prev_page_url" :href="shops.prev_page_url">Previous</Link>
                    <Link v-if="shops.next_page_url" :href="shops.next_page_url">Next</Link>
                </span>
            </nav>
        </template>
    </AppLayout>
</template>
