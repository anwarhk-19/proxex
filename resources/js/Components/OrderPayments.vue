<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { methods, moment, money } from '@/format';
import type { OrderPayment } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { Banknote, Smartphone } from 'lucide-vue-next';
import { ref } from 'vue';

const props = defineProps<{
    url: string;
    reference: string;
    total: number;
    currency: string;
    payments: OrderPayment[];
    isPayable: boolean;
    canRecord: boolean;
    reasons: { value: string; label: string }[];
}>();

const busy = ref(false);
const problem = ref('');
function pay(method: 'cash' | 'upi') {
    const question = method === 'cash' ? 'Did you receive the cash?' : 'Do you see the money in your UPI app?';
    if (!window.confirm(`${money(props.total, props.currency)} for ${props.reference}. ${question}`)) return;
    router.post(
        `${props.url}/payments`,
        { method },
        {
            preserveScroll: true,
            onStart: () => ((busy.value = true), (problem.value = '')),
            onError: (errors) => (problem.value = Object.values(errors)[0]),
            onFinish: () => (busy.value = false),
        },
    );
}

const dialog = ref<HTMLDialogElement>();
const refunding = ref<OrderPayment | null>(null);
const form = useForm({ amount: '', refunded: 0, reason: '' });
const left = (payment: OrderPayment) => payment.amount - payment.refunded;
function open(payment: OrderPayment) {
    refunding.value = payment;
    form.clearErrors();
    form.amount = String(left(payment) / 100);
    form.refunded = payment.refunded;
    form.reason = '';
    dialog.value?.showModal();
}
const refund = () =>
    form.post(`${props.url}/payments/${refunding.value!.id}/refund`, { preserveScroll: true, onSuccess: () => dialog.value?.close() });
</script>

<template>
    <section v-if="total > 0" class="mb-6 rounded-2xl border border-line p-5 sm:p-6">
        <h2 class="font-semibold">Payment</h2>
        <p v-if="!payments.length" class="mt-1 text-ink-soft">{{ isPayable ? 'Not paid yet.' : 'This order was never paid.' }}</p>

        <ul v-if="payments.length" class="mt-3 divide-y divide-line">
            <li v-for="payment in payments" :key="payment.id" class="py-3 first:pt-0 last:pb-0">
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                    <div>
                        <p class="font-medium">
                            <span class="tabular-nums">{{ money(payment.amount, currency) }}</span> by {{ methods[payment.method] }}
                        </p>
                        <p class="text-sm text-ink-soft">{{ moment(payment.paidAt) }}{{ payment.by ? `, recorded by ${payment.by}` : '' }}</p>
                    </div>
                    <BaseButton v-if="canRecord && left(payment) > 0 && payment.method !== 'online'" variant="secondary" @click="open(payment)">
                        Refund
                    </BaseButton>
                </div>
                <p v-for="item in payment.refunds" :key="item.id" class="mt-2 text-sm text-ink-soft">
                    <strong class="font-medium text-ink tabular-nums">{{ money(item.amount, currency) }}</strong> refunded {{ moment(item.at)
                    }}{{ item.by ? ` by ${item.by}` : '' }}. {{ item.reason }}.
                </p>
            </li>
        </ul>

        <div v-if="isPayable && canRecord" class="mt-4 flex flex-wrap gap-3">
            <BaseButton variant="secondary" :busy="busy" @click="pay('cash')"><Banknote class="size-5" aria-hidden="true" /> Paid in cash</BaseButton>
            <BaseButton variant="secondary" :busy="busy" @click="pay('upi')"><Smartphone class="size-5" aria-hidden="true" /> Paid by UPI</BaseButton>
        </div>
        <p v-if="problem" class="mt-3 text-danger" role="alert">{{ problem }}</p>

        <dialog
            ref="dialog"
            aria-labelledby="refund-title"
            class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="refund-title" class="text-xl font-semibold tracking-tight">Refund {{ reference }}</h2>
            <p class="mt-2 text-ink-soft">This keeps a record only. Give the money back yourself, in cash or from your UPI app.</p>
            <form class="mt-6 space-y-5" @submit.prevent="refund">
                <TextField
                    v-model="form.amount"
                    :label="`Amount (${currency})`"
                    inputmode="decimal"
                    required
                    :hint="refunding ? `Up to ${money(left(refunding), currency)}.` : undefined"
                    :error="form.errors.amount ?? form.errors.refunded"
                />
                <SelectField v-model="form.reason" label="Reason" :error="form.errors.reason">
                    <option value="" disabled>Choose a reason</option>
                    <option v-for="reason in reasons" :key="reason.value" :value="reason.value">{{ reason.label }}</option>
                </SelectField>
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="dialog?.close()">Close</BaseButton>
                    <BaseButton type="submit" :busy="form.processing">Record refund</BaseButton>
                </div>
            </form>
        </dialog>
    </section>
</template>
