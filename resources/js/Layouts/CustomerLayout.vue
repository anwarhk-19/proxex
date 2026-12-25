<script setup lang="ts">
import type { ShopCard } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ card: ShopCard }>();
</script>

<template>
    <Head :title="card.name" />
    <div class="min-h-dvh border-t-4 border-brand">
        <main class="mx-auto max-w-xl px-5 pt-6 pb-10">
            <h1 class="mb-6 text-xl font-semibold tracking-tight">{{ card.name }}</h1>
            <slot />
            <footer class="mt-2 text-center text-sm text-ink-soft">
                <a href="/privacy" target="_blank" class="inline-flex h-11 items-center hover:text-ink">Privacy</a>
            </footer>
        </main>
    </div>
</template>
