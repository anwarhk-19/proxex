<script setup lang="ts">
import AdSlot from '@/Components/AdSlot.vue';
import type { Ad } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ ad: Ad | null }>();
</script>

<template>
    <Head title="You’re finished here" />
    <main class="mx-auto max-w-md px-5 py-16">
        <h1 class="text-3xl font-semibold tracking-tight">You’re finished here</h1>
        <p class="mt-3 text-ink-soft">Your files are closed to everyone and this device has no more access to them. To print again, scan the shop’s QR code.</p>
        <AdSlot :ad="ad" />
    </main>
</template>
