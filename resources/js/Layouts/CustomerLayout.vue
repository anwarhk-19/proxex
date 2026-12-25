<script setup lang="ts">
import type { ShopCard } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ card: ShopCard; branch: string | null }>();
</script>

<template>
    <Head :title="card.name" />
    <div class="min-h-dvh border-t-4" :style="{ borderColor: card.brandColor ?? '#1d5fe0' }">
        <main class="mx-auto max-w-xl px-5 pt-6 pb-10">
            <header class="mb-6 flex items-center gap-3.5">
                <img v-if="card.logo" :src="card.logo" alt="" class="h-12 max-w-28 object-contain" />
                <div class="min-w-0">
                    <h1 class="text-xl font-semibold tracking-tight">{{ card.name }}</h1>
                    <p v-if="branch" class="text-sm text-ink-soft">{{ branch }}</p>
                </div>
            </header>
            <slot />
            <footer class="mt-2 text-center text-sm text-ink-soft">
                <a href="/privacy" target="_blank" class="inline-flex h-11 items-center hover:text-ink">Privacy</a>
            </footer>
        </main>
    </div>
</template>
