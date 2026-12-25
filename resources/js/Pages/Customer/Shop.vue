<script setup lang="ts">
import type { Retention, ShopCard } from '@/types';
import { Head } from '@inertiajs/vue3';
import { ShieldCheck } from 'lucide-vue-next';

defineProps<{ card: ShopCard; branch: string | null; isOpen: boolean; retention: Retention }>();
</script>

<template>
    <Head :title="card.name" />
    <div class="min-h-dvh border-t-4" :style="{ borderColor: card.brandColor ?? '#1d5fe0' }">
        <main class="mx-auto max-w-md px-5 py-10">
            <img v-if="card.logo" :src="card.logo" alt="" class="mb-6 h-16 max-w-48 object-contain object-left" />
            <h1 class="text-3xl font-semibold tracking-tight text-balance">{{ card.name }}</h1>
            <p v-if="branch" class="mt-1 text-ink-soft">{{ branch }}</p>
            <p v-if="card.address" class="mt-3 text-ink-soft">{{ card.address }}</p>
            <a v-if="card.phone" :href="`tel:${card.phone}`" class="mt-1 inline-flex h-11 items-center font-medium text-brand">
                {{ card.phone }}
            </a>

            <p class="mt-6 rounded-2xl border border-line p-5">
                {{
                    isOpen
                        ? 'You’ve reached the right shop. Uploading from your phone isn’t available yet, so please ask at the counter.'
                        : 'This shop isn’t taking orders here right now. Please ask at the counter.'
                }}
            </p>

            <section class="mt-6 flex gap-3.5 rounded-2xl bg-wash p-5">
                <ShieldCheck class="mt-0.5 size-6 shrink-0 text-brand" aria-hidden="true" />
                <div>
                    <h2 class="font-semibold">Your files stay private</h2>
                    <p class="mt-1 text-ink-soft">
                        Files sent through this site are due for deletion {{ retention.afterPrint }} minute{{
                            retention.afterPrint === 1 ? '' : 's'
                        }}
                        after printing, or {{ retention.unprinted }} minutes after upload if they aren’t printed. The shop has no download
                        button.
                    </p>
                </div>
            </section>
        </main>
    </div>
</template>
