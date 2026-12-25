<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import { labels } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';

interface Price {
    paper_size: string;
    color_mode: string;
    sides: string;
    price: string;
}

const props = defineProps<{
    currency: string;
    settings: {
        accepts_orders: boolean;
        service_fee: string;
        minimum_order: string;
        tax_rate: string;
        max_copies: number;
        customer_message: string | null;
    };
    prices: Price[];
}>();

const form = useForm({ ...props.settings, prices: props.prices.map((price) => ({ ...price })) });
const papers = ['a4', 'a3', 'letter'];
const columns = [
    ['bw', 'single'],
    ['bw', 'double'],
    ['color', 'single'],
    ['color', 'double'],
];
const indexOf = (paper: string, [colour, sides]: string[]) =>
    form.prices.findIndex((price) => price.paper_size === paper && price.color_mode === colour && price.sides === sides);
const errorAt = (index: number) => (form.errors as Record<string, string>)[`prices.${index}.price`];
const action = `/shops/${usePage<SharedProps>().props.shop!.id}/pricing`;
const save = () => form.put(action, { preserveScroll: true });
</script>

<template>
    <AppLayout title="Pricing" text="Customers see an estimate from these prices before they send an order.">
        <form class="space-y-10" @submit.prevent="save">
            <section>
                <h2 class="text-lg font-semibold">Price per page ({{ currency }})</h2>
                <p class="mt-1 mb-4 text-ink-soft">Leave a box empty if you don’t offer it. With no prices at all, customers can’t order.</p>
                <div class="overflow-x-auto rounded-2xl border border-line">
                    <table class="w-full min-w-xl text-left">
                        <thead class="bg-wash text-sm">
                            <tr>
                                <th scope="col" class="p-4 font-medium">Paper</th>
                                <th v-for="column in columns" :key="column.join()" scope="col" class="p-4 font-medium">
                                    {{ labels[column[0]] }}<br /><span class="font-normal text-ink-soft">{{ labels[column[1]] }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="paper in papers" :key="paper">
                                <th scope="row" class="p-4 font-medium">{{ labels[paper] }}</th>
                                <td v-for="column in columns" :key="column.join()" class="p-2.5">
                                    <input
                                        v-model="form.prices[indexOf(paper, column)].price"
                                        inputmode="decimal"
                                        :aria-label="`${labels[paper]}, ${labels[column[0]]}, ${labels[column[1]]}`"
                                        :aria-invalid="!!errorAt(indexOf(paper, column))"
                                        class="h-11 w-full rounded-xl border px-3 tabular-nums"
                                        :class="errorAt(indexOf(paper, column)) ? 'border-danger' : 'border-line'"
                                    />
                                    <p v-if="errorAt(indexOf(paper, column))" class="mt-1 text-sm text-danger">
                                        {{ errorAt(indexOf(paper, column)) }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="max-w-2xl">
                <h2 class="mb-5 text-lg font-semibold">Orders</h2>
                <label class="mb-6 flex items-center gap-2.5 font-medium">
                    <input v-model="form.accepts_orders" type="checkbox" class="size-4 accent-brand" />
                    Take orders from the QR code
                </label>
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField v-model="form.service_fee" label="Service fee per order" inputmode="decimal" required :error="form.errors.service_fee" />
                    <TextField
                        v-model="form.minimum_order"
                        label="Minimum order"
                        inputmode="decimal"
                        required
                        hint="Smaller orders are raised to this amount."
                        :error="form.errors.minimum_order"
                    />
                    <TextField v-model="form.tax_rate" label="Tax (%)" inputmode="decimal" required :error="form.errors.tax_rate" />
                    <div>
                        <label for="max-copies" class="mb-1.5 block text-sm font-medium">Most copies per file</label>
                        <input
                            id="max-copies"
                            v-model.number="form.max_copies"
                            type="number"
                            min="1"
                            max="1000"
                            required
                            class="h-11 w-full rounded-xl border border-line px-3.5"
                        />
                        <p v-if="form.errors.max_copies" class="mt-1.5 text-sm text-danger">{{ form.errors.max_copies }}</p>
                    </div>
                    <TextField
                        v-model="form.customer_message"
                        class="sm:col-span-2"
                        label="Message to customers (optional)"
                        maxlength="500"
                        hint="Shown at the top of their page, such as holiday hours."
                        :error="form.errors.customer_message"
                    />
                </div>
            </section>
            <BaseButton type="submit" :busy="form.processing">Save prices</BaseButton>
        </form>
    </AppLayout>
</template>
