<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { calendarDay, money, planPrice, plural, subscriptionStatus } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Plan, Subscription } from '@/types';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

type AdminPlan = Plan & { priceText: string; description: string | null; isActive: boolean; shops: number };
const props = defineProps<{
    status: string | null;
    currency: string;
    recurringRevenue: number;
    plans: AdminPlan[];
    shops: {
        data: { id: string; name: string; subscription: Subscription | null }[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();

const status = ref(props.status ?? '');
const filter = () => router.get('/admin/subscriptions', { status: status.value || undefined }, { preserveState: true, preserveScroll: true });

const dialog = ref<HTMLDialogElement>();
const editing = ref<AdminPlan | null>(null);
const form = useForm({
    name: '',
    description: '',
    billing_interval: 'monthly' as string,
    price: '',
    max_branches: '',
    max_employees: '',
    max_orders_per_month: '',
    is_active: true,
});
function open(plan: AdminPlan | null) {
    editing.value = plan;
    form.clearErrors();
    Object.assign(form, {
        name: plan?.name ?? '',
        description: plan?.description ?? '',
        billing_interval: plan?.interval ?? 'monthly',
        price: plan?.priceText ?? '',
        max_branches: String(plan?.maxBranches ?? ''),
        max_employees: String(plan?.maxEmployees ?? ''),
        max_orders_per_month: String(plan?.maxOrders ?? ''),
        is_active: plan?.isActive ?? true,
    });
    dialog.value?.showModal();
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => dialog.value?.close() };
    if (editing.value) form.put(`/admin/plans/${editing.value.id}`, options);
    else form.post('/admin/plans', options);
}
const limits = (plan: AdminPlan) =>
    [
        plan.maxBranches === null ? 'Any number of branches' : `${plan.maxBranches} ${plan.maxBranches === 1 ? 'branch' : 'branches'}`,
        plan.maxEmployees === null ? 'any number of employees' : plural(plan.maxEmployees, 'employee'),
        plan.maxOrders === null ? 'unlimited orders' : `${plural(plan.maxOrders, 'order')} a month`,
    ].join(', ');
</script>

<template>
    <AppLayout title="Subscriptions" :text="`Optional plans for shops. Paying shops are worth ${money(recurringRevenue, currency)} a month.`">
        <template #action><BaseButton @click="open(null)">Add plan</BaseButton></template>

        <section class="mb-10">
            <h2 class="mb-3 text-lg font-semibold">Plans</h2>
            <p v-if="!plans.length" class="rounded-2xl bg-wash p-6 text-ink-soft">No plans yet. Until a shop is on a plan, it has no limits.</p>
            <ul v-else class="divide-y divide-line rounded-2xl border border-line">
                <li v-for="plan in plans" :key="plan.id" class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4">
                    <div class="min-w-56 flex-1" :class="{ 'text-ink-soft': !plan.isActive }">
                        <p class="font-semibold">
                            {{ plan.name }}, {{ planPrice(plan) }}
                            <span v-if="!plan.isActive" class="ml-1.5 rounded-md bg-wash px-2 py-0.5 text-sm font-medium">Not offered</span>
                        </p>
                        <p class="text-ink-soft">{{ limits(plan) }}</p>
                    </div>
                    <span class="text-ink-soft">{{ plural(plan.shops, 'shop') }}</span>
                    <button type="button" class="min-h-11 font-medium text-brand" @click="open(plan)">Edit</button>
                </li>
            </ul>
        </section>

        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Shops</h2>
                <select v-model="status" aria-label="Subscription status" class="h-11 rounded-xl border border-line bg-white px-3" @change="filter">
                    <option value="">Any status</option>
                    <option v-for="(label, value) in subscriptionStatus" :key="value" :value="value">{{ label }}</option>
                    <option value="none">No subscription</option>
                </select>
            </div>
            <p v-if="!shops.data.length" class="rounded-2xl bg-wash p-6 text-ink-soft">
                {{ props.status ? 'No shops have this status.' : 'No shops yet.' }}
            </p>
            <ul v-else class="divide-y divide-line rounded-2xl border border-line">
                <li v-for="shop in shops.data" :key="shop.id">
                    <Link :href="`/admin/shops/${shop.id}`" class="flex flex-wrap items-center gap-x-6 gap-y-1 px-5 py-4 transition-colors hover:bg-wash">
                        <span class="min-w-48 flex-1 font-medium">{{ shop.name }}</span>
                        <template v-if="shop.subscription">
                            <span class="text-ink-soft">{{ shop.subscription.plan }}, {{ planPrice(shop.subscription) }}</span>
                            <span class="sm:w-60 sm:text-right" :class="shop.subscription.status === 'past_due' ? 'font-medium text-danger' : 'text-ink-soft'">
                                {{ subscriptionStatus[shop.subscription.status] }},
                                {{ shop.subscription.status === 'past_due' ? 'since' : 'until' }} {{ calendarDay(shop.subscription.endsAt) }}
                            </span>
                        </template>
                        <span v-else class="text-ink-soft">No subscription</span>
                    </Link>
                </li>
            </ul>
            <nav v-if="shops.prev_page_url || shops.next_page_url" class="mt-4 flex gap-6 font-medium text-brand" aria-label="Pages">
                <Link v-if="shops.prev_page_url" :href="shops.prev_page_url" class="inline-flex h-11 items-center">Previous</Link>
                <Link v-if="shops.next_page_url" :href="shops.next_page_url" class="inline-flex h-11 items-center">Next</Link>
            </nav>
        </section>

        <dialog
            ref="dialog"
            aria-labelledby="plan-title"
            class="m-auto w-[min(34rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="plan-title" class="text-xl font-semibold tracking-tight">{{ editing ? `Edit ${editing.name}` : 'Add plan' }}</h2>
            <p v-if="editing?.shops" class="mt-2 text-ink-soft">
                Shops on this plan keep the price they started with. Changed limits apply to them at once.
            </p>
            <form class="mt-6 space-y-5" @submit.prevent="save">
                <TextField v-model="form.name" label="Name" required maxlength="60" :error="form.errors.name" />
                <TextField v-model="form.description" label="Description (optional)" maxlength="255" :error="form.errors.description" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField
                        v-model="form.price"
                        :label="`Price (${editing?.currency ?? currency})`"
                        required
                        inputmode="decimal"
                        placeholder="499"
                        :error="form.errors.price"
                    />
                    <SelectField v-model="form.billing_interval" label="Billed" :error="form.errors.billing_interval">
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                    </SelectField>
                </div>
                <fieldset>
                    <legend class="mb-3 text-sm text-ink-soft">Leave a limit empty for no limit.</legend>
                    <div class="grid gap-5 sm:grid-cols-3">
                        <TextField v-model="form.max_branches" label="Branches" type="number" min="1" :error="form.errors.max_branches" />
                        <TextField v-model="form.max_employees" label="Employees" type="number" min="0" :error="form.errors.max_employees" />
                        <TextField
                            v-model="form.max_orders_per_month"
                            label="Orders a month"
                            type="number"
                            min="1"
                            :error="form.errors.max_orders_per_month"
                        />
                    </div>
                </fieldset>
                <label class="flex min-h-10 items-center gap-2.5">
                    <input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> Offer this plan to shops
                </label>
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="dialog?.close()">Close</BaseButton>
                    <BaseButton type="submit" :busy="form.processing">Save plan</BaseButton>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
