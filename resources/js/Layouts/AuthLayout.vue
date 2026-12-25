<script setup lang="ts">
import NoticeBanner from '@/Components/NoticeBanner.vue';
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

defineProps<{ title: string; text?: string }>();
const page = usePage<SharedProps>();
</script>

<template>
    <main class="flex min-h-dvh flex-col items-center bg-wash px-5 py-12 sm:justify-center">
        <Link href="/" class="mb-8 flex items-center gap-2.5 text-lg font-semibold tracking-tight">
            <img src="/favicon.svg" alt="" class="size-7" />
            {{ page.props.appName }}
        </Link>
        <div class="w-full max-w-md rounded-2xl border border-line bg-white p-6 sm:p-8">
            <h1 class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
            <p v-if="text" class="mt-2 text-ink-soft">{{ text }}</p>
            <div class="mt-6">
                <NoticeBanner />
                <slot />
            </div>
        </div>
    </main>
</template>
