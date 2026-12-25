<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{ url: string; image: string }>();

const busy = ref(false);
function replace() {
    if (!window.confirm('Replace this QR code? Every poster with the current code stops working at once.')) return;
    router.post('/qr-code', {}, { onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
</script>

<template>
    <AppLayout title="QR code" text="Customers scan this to send you their files.">
        <div class="flex flex-col gap-6 rounded-2xl border border-line p-6 sm:flex-row sm:items-center">
            <img :src="image" alt="Your shop’s QR code" class="size-56 shrink-0 self-center" />
            <div class="min-w-0">
                <p class="break-all text-ink-soft">{{ url }}</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="/qr-code/poster" target="_blank" class="inline-flex h-11 items-center rounded-xl bg-brand px-5 font-medium text-white transition-colors hover:bg-brand-deep">
                        Print poster
                    </a>
                    <a href="/qr-code/download" class="inline-flex h-11 items-center rounded-xl border border-line px-5 font-medium transition-colors hover:bg-wash">Download</a>
                </div>
                <BaseButton class="mt-3" variant="danger" :busy="busy" @click="replace">Replace code</BaseButton>
            </div>
        </div>
    </AppLayout>
</template>
