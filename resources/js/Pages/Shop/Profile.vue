<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import PlanUsage from '@/Components/PlanUsage.vue';
import ShopProfileForm from '@/Components/ShopProfileForm.vue';
import { calendarDay, planPrice, subscriptionStatus } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps, ShopProfile, Subscription, Usage } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps<{ subscription: Subscription | null; usage: Usage[]; profile: ShopProfile; logo: string | null; timezones: string[] }>();

const base = `/shops/${usePage<SharedProps>().props.shop!.id}/profile`;
const picker = ref<HTMLInputElement>();
const upload = useForm<{ logo: File | null }>({ logo: null });

function send(event: Event) {
    const input = event.target as HTMLInputElement;
    upload.logo = input.files?.[0] ?? null;
    if (upload.logo) upload.post(`${base}/logo`, { preserveScroll: true, onFinish: () => (input.value = '') });
}
</script>

<template>
    <AppLayout title="Shop profile" text="Customers see your name, logo, phone and address when they scan your QR code.">
        <div class="max-w-2xl space-y-12">
            <section>
                <h2 class="mb-4 text-lg font-semibold">Logo</h2>
                <div class="flex flex-wrap items-center gap-4">
                    <img v-if="logo" :src="logo" alt="Your logo" class="size-20 rounded-2xl border border-line object-contain" />
                    <input
                        ref="picker"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="sr-only"
                        tabindex="-1"
                        aria-label="Logo file"
                        @change="send"
                    />
                    <BaseButton variant="secondary" :busy="upload.processing" @click="picker?.click()">
                        {{ logo ? 'Replace logo' : 'Upload logo' }}
                    </BaseButton>
                    <BaseButton v-if="logo" variant="danger" @click="router.delete(`${base}/logo`, { preserveScroll: true })">
                        Remove
                    </BaseButton>
                </div>
                <p class="mt-3 text-sm" :class="upload.errors.logo ? 'text-danger' : 'text-ink-soft'" role="status">
                    {{ upload.errors.logo ?? 'PNG, JPG or WebP, up to 2 MB.' }}
                </p>
            </section>
            <section>
                <h2 class="mb-5 text-lg font-semibold">Details</h2>
                <ShopProfileForm :profile="profile" :timezones="timezones" :action="base" />
            </section>
            <section v-if="subscription">
                <h2 class="mb-1 text-lg font-semibold">Your plan</h2>
                <p class="mb-5" :class="subscription.status === 'past_due' ? 'text-danger' : 'text-ink-soft'">
                    {{ subscription.plan }}, {{ planPrice(subscription) }}. {{ subscriptionStatus[subscription.status] }},
                    {{ subscription.status === 'past_due' ? 'since' : 'until' }} {{ calendarDay(subscription.endsAt) }}.
                </p>
                <PlanUsage :usage="usage" />
            </section>
        </div>
    </AppLayout>
</template>
