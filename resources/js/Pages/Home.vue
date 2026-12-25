<script setup lang="ts">
import AdSlot from '@/Components/AdSlot.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Printer, QrCode, Timer } from 'lucide-vue-next';

const points = [
    {
        icon: QrCode,
        title: 'Scan to start',
        text: 'Every print shop has its own QR code. Scanning it opens the upload page, with no account and no app.',
    },
    {
        icon: Printer,
        title: 'Printed at the counter',
        text: 'The shop can preview and print your document. It is never given a download button.',
    },
    {
        icon: Timer,
        title: 'Deleted on a timer',
        text: 'Files are stored temporarily and deleted automatically, whether or not they were printed.',
    },
];
</script>

<template>
    <Head title="Private printing by QR code" />
    <PublicLayout>
        <h1 class="max-w-2xl text-4xl leading-tight font-semibold tracking-tight text-balance sm:text-5xl">
            Print at the shop without leaving your files behind.
        </h1>
        <p class="mt-5 max-w-xl text-lg text-ink-soft">To print a document, scan the QR code displayed at the shop.</p>

        <ul class="mt-12 grid gap-4 md:grid-cols-3">
            <li v-for="point in points" :key="point.title" class="rounded-2xl bg-wash p-6">
                <component :is="point.icon" class="size-6 text-brand" aria-hidden="true" />
                <h2 class="mt-5 font-semibold">{{ point.title }}</h2>
                <p class="mt-1.5 text-ink-soft">{{ point.text }}</p>
            </li>
        </ul>
        <AdSlot :ad="null" />
    </PublicLayout>
</template>
