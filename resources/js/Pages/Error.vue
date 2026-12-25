<script setup lang="ts">
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ status: number }>();

const messages: Record<number, [title: string, text: string]> = {
    403: ['You don’t have access to this page', 'Sign in with an account that has permission, or go back to the start.'],
    404: ['Page not found', 'The link may be wrong or may have expired. If you scanned a QR code, try scanning it again.'],
    410: ['This file is gone', 'It was deleted or reached its time limit.'],
    413: ['This file is too large', 'Go back and choose a smaller file.'],
    419: ['This page has expired', 'Reload the page and try again.'],
    429: ['Too many requests', 'Wait a minute, then try again.'],
    503: ['Down for maintenance', 'We’ll be back shortly. Try again in a few minutes.'],
};

const message = computed(
    () => messages[props.status] ?? ['Something went wrong', 'The problem is on our side. Try again in a few minutes.'],
);
</script>

<template>
    <Head :title="message[0]" />
    <PublicLayout>
        <h1 class="text-3xl font-semibold tracking-tight">{{ message[0] }}</h1>
        <p class="mt-3 max-w-lg text-ink-soft">{{ message[1] }}</p>
        <Link
            href="/"
            class="mt-8 inline-flex h-11 items-center rounded-xl bg-brand px-5 font-medium text-white transition-colors hover:bg-brand-deep"
        >
            Go to the start page
        </Link>
    </PublicLayout>
</template>
