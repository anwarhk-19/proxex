<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import PlanUsage from '@/Components/PlanUsage.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { calendarDay, planPrice, subscriptionStatus } from '@/format';
import type { Plan, Subscription, Usage } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ action: string; subscription: Subscription | null; usage: Usage[]; plans: Plan[]; trialDays: number }>();

const dialog = ref<HTMLDialogElement>();
const busy = ref(false);
const form = useForm({ plan: '', trial_days: '' });

function open() {
    form.clearErrors();
    form.plan = props.subscription?.planId ?? props.plans[0]?.id ?? '';
    form.trial_days = String(props.trialDays);
    dialog.value?.showModal();
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => dialog.value?.close() };
    if (props.subscription) form.put(props.action, options);
    else form.post(props.action, options);
}
const during = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };
const renew = () => {
    const period = props.subscription?.interval === 'yearly' ? 'year' : 'month';
    if (window.confirm(`Add one ${period}? Do this once the shop has paid.`)) router.post(`${props.action}/renew`, {}, during);
};
const cancel = () => {
    if (window.confirm('Cancel this subscription now? The shop loses the rest of its period.')) router.delete(props.action, during);
};
</script>

<template>
    <section>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-lg font-semibold">Subscription</h2>
            <div class="flex flex-wrap gap-2">
                <template v-if="subscription">
                    <BaseButton variant="secondary" :busy="busy" @click="renew">Renew</BaseButton>
                    <BaseButton variant="secondary" @click="open">Change plan</BaseButton>
                    <BaseButton variant="danger" :busy="busy" @click="cancel">Cancel subscription</BaseButton>
                </template>
                <BaseButton v-else-if="plans.length" variant="secondary" @click="open">Start subscription</BaseButton>
            </div>
        </div>
        <div class="rounded-2xl border border-line p-5">
            <template v-if="subscription">
                <p class="font-semibold">{{ subscription.plan }}, {{ planPrice(subscription) }}</p>
                <p class="mb-5" :class="subscription.status === 'past_due' ? 'text-danger' : 'text-ink-soft'">
                    {{ subscriptionStatus[subscription.status] }}, {{ subscription.status === 'past_due' ? 'ended' : 'until' }}
                    {{ calendarDay(subscription.endsAt) }}
                </p>
            </template>
            <p v-else class="mb-5 text-ink-soft">
                No subscription, so no limits apply.{{ plans.length ? '' : ' Add a plan under Subscriptions first.' }}
            </p>
            <PlanUsage :usage="usage" />
        </div>

        <dialog
            ref="dialog"
            aria-labelledby="subscription-title"
            class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="subscription-title" class="text-xl font-semibold tracking-tight">{{ subscription ? 'Change plan' : 'Start subscription' }}</h2>
            <p v-if="subscription" class="mt-2 text-ink-soft">New limits apply at once. The new price counts from the next renewal.</p>
            <form class="mt-6 space-y-5" @submit.prevent="save">
                <SelectField v-model="form.plan" label="Plan" :error="form.errors.plan">
                    <option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }}, {{ planPrice(plan) }}</option>
                </SelectField>
                <TextField
                    v-if="!subscription"
                    v-model="form.trial_days"
                    label="Free trial (days)"
                    type="number"
                    min="0"
                    max="90"
                    required
                    hint="Use 0 to start a paid period today."
                    :error="form.errors.trial_days"
                />
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="dialog?.close()">Close</BaseButton>
                    <BaseButton type="submit" :busy="form.processing">{{ subscription ? 'Change plan' : 'Start' }}</BaseButton>
                </div>
            </form>
        </dialog>
    </section>
</template>
