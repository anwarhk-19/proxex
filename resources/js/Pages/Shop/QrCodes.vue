<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Place {
    branch: string | null;
    name: string;
    code: { id: string; url: string; image: string; scans: number; lastScannedAt: string | null } | null;
}

defineProps<{ isActive: boolean; places: Place[] }>();

const base = `/shops/${usePage<SharedProps>().props.shop!.id}/qr-codes`;
const busy = ref(false);
const during = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const linkStyle = 'inline-flex h-11 items-center rounded-xl border border-line px-4 font-medium transition-colors hover:bg-wash';

function create(place: Place) {
    if (place.code && !window.confirm('Replace this QR code? Every poster with the current code stops working at once.')) return;
    router.post(base, { branch: place.branch }, during);
}

function turnOff(place: Place) {
    if (window.confirm('Turn off this QR code? Posters with it stop working, and it can’t be turned on again.')) {
        router.delete(`${base}/${place.code!.id}`, during);
    }
}

const scanned = (place: Place) =>
    place.code?.lastScannedAt
        ? `Opened ${place.code.scans} time${place.code.scans === 1 ? '' : 's'}, last on ${new Date(place.code.lastScannedAt).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })}`
        : 'Not scanned yet';
</script>

<template>
    <AppLayout title="QR codes" text="Customers scan a code to reach your shop. A code stays the same until you replace it.">
        <p v-if="!isActive" class="mb-6 rounded-xl bg-wash px-4 py-3">
            Your shop isn’t active yet. You can print posters now, but customers can’t order until the platform activates it.
        </p>
        <ul class="space-y-4">
            <li v-for="place in places" :key="place.branch ?? 'shop'" class="rounded-2xl border border-line p-6">
                <div v-if="place.code" class="flex flex-col gap-6 sm:flex-row sm:items-center">
                    <img :src="place.code.image" :alt="`QR code for ${place.name}`" class="size-44 shrink-0 self-start" />
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold">{{ place.name }}</h2>
                        <p class="mt-1 text-sm break-all text-ink-soft">{{ place.code.url }}</p>
                        <p class="mt-1 text-sm text-ink-soft">{{ scanned(place) }}</p>
                        <div class="mt-5 flex flex-wrap gap-2">
                            <a :href="`${base}/${place.code.id}/poster`" target="_blank" :class="linkStyle">Print poster</a>
                            <a :href="`${base}/${place.code.id}/download/png`" :class="linkStyle">Download PNG</a>
                            <a :href="`${base}/${place.code.id}/download/svg`" :class="linkStyle">Download SVG</a>
                            <BaseButton variant="secondary" :busy="busy" @click="create(place)">Replace</BaseButton>
                            <BaseButton variant="danger" :busy="busy" @click="turnOff(place)">Turn off</BaseButton>
                        </div>
                    </div>
                </div>
                <div v-else class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">{{ place.name }}</h2>
                        <p class="text-ink-soft">
                            {{ place.branch ? 'Orders from this code would go to this branch.' : 'The shop has no active code.' }}
                        </p>
                    </div>
                    <BaseButton variant="secondary" :busy="busy" @click="create(place)">Create QR code</BaseButton>
                </div>
            </li>
        </ul>
    </AppLayout>
</template>
