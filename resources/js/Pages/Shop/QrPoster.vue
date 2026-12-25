<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import type { ShopCard } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{ card: ShopCard; branch: string | null; image: string }>();
const print = () => window.print();
</script>

<template>
    <Head :title="`Poster for ${card.name}`" />
    <div class="min-h-dvh bg-wash py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-6 flex max-w-[190mm] items-center justify-between gap-4 px-5 print:hidden">
            <p class="text-ink-soft">Fits A4 or Letter. Print a test copy and scan it before putting it up.</p>
            <BaseButton @click="print">Print poster</BaseButton>
        </div>
        <main
            class="poster mx-auto flex max-w-[190mm] flex-col items-center border-t-[6mm] bg-white px-[14mm] py-[12mm] text-center print:max-w-none"
            :style="{ borderColor: card.brandColor ?? '#1d5fe0' }"
        >
            <img v-if="card.logo" :src="card.logo" alt="" class="mb-[6mm] h-[24mm] max-w-[80mm] object-contain" />
            <h1 class="text-[11mm] leading-tight font-semibold tracking-tight text-balance">{{ card.name }}</h1>
            <p v-if="branch" class="mt-[1mm] text-[5mm] text-ink-soft">{{ branch }}</p>
            <p class="mt-[8mm] text-[8mm] font-medium">Scan to print</p>
            <img :src="image" alt="QR code for customers to scan" class="my-[3mm] size-[105mm]" />
            <p class="max-w-[130mm] text-[5mm] leading-snug text-ink-soft">
                Open your phone’s camera and point it at the code. No app and no account needed.
            </p>
            <p v-if="card.phone || card.address" class="mt-[8mm] text-[4mm] text-ink-soft">
                {{ [card.address, card.phone].filter(Boolean).join(' · ') }}
            </p>
        </main>
    </div>
</template>

<style>
@media print {
    @page {
        margin: 10mm;
    }

    .poster {
        break-inside: avoid;
        print-color-adjust: exact;
    }
}
</style>
