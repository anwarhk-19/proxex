<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    settings: {
        support_email: string | null;
        support_phone: string | null;
        timezone: string;
        currency: string;
        orders_paused: boolean;
        subscription_required: boolean;
        trial_days: number;
        grace_days: number;
    };
    timezones: string[];
    currencies: string[];
}>();
const form = useForm({ ...props.settings, trial_days: String(props.settings.trial_days), grace_days: String(props.settings.grace_days) });

function save() {
    if (form.orders_paused && !props.settings.orders_paused && !window.confirm('Pause new orders for every shop?')) return;
    if (
        form.subscription_required &&
        !props.settings.subscription_required &&
        !window.confirm('Require a subscription? Shops without one stop taking new orders at once.')
    )
        return;
    form.put('/admin/settings', { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Settings" text="These apply to the whole platform.">
        <form class="max-w-2xl space-y-10" @submit.prevent="save">
            <section>
                <h2 class="text-lg font-semibold">Support</h2>
                <p class="mt-1 mb-4 text-ink-soft">Shown to shop owners and staff. Customers don’t see it.</p>
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField v-model="form.support_email" label="Email" type="email" :error="form.errors.support_email" />
                    <TextField v-model="form.support_phone" label="Phone" type="tel" :error="form.errors.support_phone" />
                </div>
            </section>

            <section>
                <h2 class="mb-4 text-lg font-semibold">Region</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <SelectField v-model="form.timezone" label="Time zone" hint="For platform reports, and suggested for new shops." :error="form.errors.timezone">
                        <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone.replaceAll('_', ' ') }}</option>
                    </SelectField>
                    <SelectField
                        v-model="form.currency"
                        label="Currency"
                        hint="For platform reports, new shops and new plans. Existing ones keep theirs."
                        :error="form.errors.currency"
                    >
                        <option v-for="currency in currencies" :key="currency" :value="currency">{{ currency }}</option>
                    </SelectField>
                </div>
            </section>

            <section>
                <h2 class="mb-4 text-lg font-semibold">Subscriptions</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField
                        v-model="form.trial_days"
                        label="Free trial (days)"
                        type="number"
                        min="0"
                        max="90"
                        required
                        hint="Suggested when you start a subscription."
                        :error="form.errors.trial_days"
                    />
                    <TextField
                        v-model="form.grace_days"
                        label="Extra days after the end date"
                        type="number"
                        min="0"
                        max="60"
                        required
                        hint="Time to pay before the subscription expires."
                        :error="form.errors.grace_days"
                    />
                </div>
                <label class="mt-5 flex gap-3">
                    <input v-model="form.subscription_required" type="checkbox" class="mt-1 size-4 shrink-0 accent-brand" />
                    <span>
                        Require a subscription to take orders
                        <span class="block text-ink-soft">When off, shops without one work with no limits.</span>
                    </span>
                </label>
            </section>

            <section>
                <h2 class="mb-4 text-lg font-semibold">New orders</h2>
                <label class="flex gap-3">
                    <input v-model="form.orders_paused" type="checkbox" class="mt-1 size-4 shrink-0 accent-brand" />
                    <span>
                        Pause new orders for every shop
                        <span class="block text-ink-soft">
                            For maintenance. Shops can still print what they have, customers can still delete their files, and automatic deletion goes on.
                        </span>
                    </span>
                </label>
            </section>

            <BaseButton type="submit" :busy="form.processing">Save settings</BaseButton>
        </form>
    </AppLayout>
</template>
