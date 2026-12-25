<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import { moment, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { Lock } from 'lucide-vue-next';

const props = defineProps<{
    afterPrint: number;
    unprinted: number;
    afterPrintOptions: number[];
    unprintedOptions: number[];
    changed: { by: string; at: string } | null;
}>();
const form = useForm({ after_print_minutes: props.afterPrint, unprinted_minutes: props.unprinted });
const save = () => form.put('/admin/privacy', { preserveScroll: true, onSuccess: () => form.defaults() });

const choices = [
    {
        field: 'after_print_minutes',
        label: 'After printing',
        text: 'Counted from the moment staff confirm that printing is complete.',
        options: props.afterPrintOptions,
    },
    {
        field: 'unprinted_minutes',
        label: 'If a file is never printed',
        text: 'Counted from the upload. The customer sees this time on their page.',
        options: props.unprintedOptions,
    },
] as const;

const fixed = [
    ['Customers can delete their files at any time', 'Always on'],
    ['Shops can download documents', 'Always off'],
    ['Shops can delete documents', 'Always off'],
    ['Shops can change these times', 'Always off'],
];
</script>

<template>
    <AppLayout title="Privacy" text="How long customer documents exist. These rules apply to every shop.">
        <form class="max-w-2xl" @submit.prevent="save">
            <fieldset v-for="choice in choices" :key="choice.field" class="mb-7">
                <legend class="font-semibold">{{ choice.label }}</legend>
                <p class="mt-1 mb-3 text-ink-soft">{{ choice.text }}</p>
                <div class="flex gap-1 rounded-xl bg-wash p-1">
                    <label
                        v-for="minutes in choice.options"
                        :key="minutes"
                        class="relative flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-lg px-2 font-medium transition-colors has-checked:bg-white has-checked:text-brand-deep has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-brand"
                    >
                        <input
                            v-model="form[choice.field]"
                            type="radio"
                            :name="choice.field"
                            :value="minutes"
                            class="absolute inset-0 cursor-pointer opacity-0"
                        />
                        {{ plural(minutes, 'minute') }}
                    </label>
                </div>
                <p v-if="form.errors[choice.field]" class="mt-1.5 text-sm text-danger">{{ form.errors[choice.field] }}</p>
            </fieldset>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                <BaseButton type="submit" :busy="form.processing" :disabled="!form.isDirty">Save changes</BaseButton>
                <p v-if="changed" class="text-sm text-ink-soft">Last changed by {{ changed.by }}, {{ moment(changed.at) }}.</p>
            </div>
            <p class="mt-4 text-ink-soft">
                A change applies to files uploaded, and printing confirmed, from then on. Files that already have a deletion time keep it.
            </p>
        </form>

        <section class="mt-10 max-w-2xl">
            <h2 class="font-semibold">Fixed rules</h2>
            <p class="mt-1 mb-3 text-ink-soft">Nobody can change these, including you.</p>
            <dl class="divide-y divide-line rounded-2xl border border-line">
                <div v-for="[rule, state] in fixed" :key="rule" class="flex items-center justify-between gap-4 px-5 py-3.5">
                    <dt>{{ rule }}</dt>
                    <dd class="flex shrink-0 items-center gap-2 text-ink-soft"><Lock class="size-4" aria-hidden="true" /> {{ state }}</dd>
                </div>
            </dl>
        </section>
    </AppLayout>
</template>
