<script setup lang="ts">
import AdSlot from '@/Components/AdSlot.vue';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import type { Ad, ShopCard } from '@/types';

defineProps<{ card: ShopCard; branch: string | null; ad: Ad | null }>();
</script>

<template>
    <CustomerLayout :card="card" :branch="branch">
        <p class="rounded-2xl border border-line p-5">This shop isn’t taking orders here right now. Please ask at the counter.</p>
        <p v-if="card.address" class="mt-5 text-ink-soft">{{ card.address }}</p>
        <a v-if="card.phone" :href="`tel:${card.phone}`" class="mt-1 inline-flex h-11 items-center font-medium text-brand">
            {{ card.phone }}
        </a>
        <AdSlot :ad="ad" />
    </CustomerLayout>
</template>
