<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import { labels } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

interface Printer {
    id: string;
    name: string;
    model: string | null;
    location: string | null;
    branch: string | null;
    branchName: string | null;
    supports_color: boolean;
    supports_duplex: boolean;
    paper_sizes: string[];
    is_default: boolean;
    is_active: boolean;
}

const props = defineProps<{ printers: Printer[]; branches: { id: string; name: string }[] }>();
const base = `/shops/${usePage<SharedProps>().props.shop!.id}/printers`;

/** The printer being edited, or 'new'. */
const editing = ref<string | null>(null);
const panel = ref<HTMLElement>();
const blank = {
    name: '',
    model: '' as string | null,
    location: '' as string | null,
    branch: '' as string | null,
    supports_color: false,
    supports_duplex: false,
    paper_sizes: ['a4'],
    is_default: false,
    is_active: true,
};
const form = useForm({ ...blank });

async function edit(printer: Printer | null) {
    form.clearErrors();
    for (const key of Object.keys(blank) as (keyof typeof blank)[]) {
        const value = printer ? printer[key] : key === 'is_default' ? !props.printers.length : blank[key];
        Object.assign(form, { [key]: Array.isArray(value) ? [...value] : (value ?? '') });
    }
    editing.value = printer?.id ?? 'new';
    await nextTick();
    panel.value?.querySelector('input')?.focus();
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    if (editing.value === 'new') form.post(base, options);
    else form.put(`${base}/${editing.value}`, options);
}

function remove(printer: Printer) {
    if (window.confirm(`Remove ${printer.name}?`)) router.delete(`${base}/${printer.id}`, { preserveScroll: true });
}

const describe = (printer: Printer) =>
    [
        printer.model,
        printer.location,
        printer.branchName,
        printer.paper_sizes.map((size) => labels[size]).join(', '),
        printer.supports_color ? 'colour' : 'black and white only',
        printer.supports_duplex && 'both sides',
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <AppLayout title="Printers" text="Staff pick from this list when they start printing. The browser’s print dialog still chooses the real printer.">
        <template #action>
            <BaseButton v-if="!editing" @click="edit(null)">Add printer</BaseButton>
        </template>

        <form v-if="editing" ref="panel" class="mb-8 max-w-2xl rounded-2xl bg-wash p-5 sm:p-6" @submit.prevent="save">
            <h2 class="mb-5 text-lg font-semibold">{{ editing === 'new' ? 'Add printer' : 'Edit printer' }}</h2>
            <div class="grid gap-5 sm:grid-cols-2">
                <TextField v-model="form.name" label="Name" maxlength="100" required placeholder="Front desk" :error="form.errors.name" />
                <TextField v-model="form.model" label="Model (optional)" maxlength="100" :error="form.errors.model" />
                <TextField v-model="form.location" label="Where it is (optional)" maxlength="100" :error="form.errors.location" />
                <div v-if="branches.length > 1 || form.branch">
                    <label for="branch" class="mb-1.5 block text-sm font-medium">Branch</label>
                    <select id="branch" v-model="form.branch" class="h-11 w-full rounded-xl border border-line bg-white px-3">
                        <option value="">Any branch</option>
                        <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
                    </select>
                    <p v-if="form.errors.branch" class="mt-1.5 text-sm text-danger">{{ form.errors.branch }}</p>
                </div>
            </div>
            <fieldset class="mt-5">
                <legend class="mb-1 text-sm font-medium">Paper sizes</legend>
                <div class="flex flex-wrap gap-x-6">
                    <label v-for="size in ['a4', 'a3', 'letter']" :key="size" class="flex min-h-10 items-center gap-2.5">
                        <input v-model="form.paper_sizes" type="checkbox" :value="size" class="size-4 accent-brand" /> {{ labels[size] }}
                    </label>
                </div>
                <p v-if="form.errors.paper_sizes" class="text-sm text-danger">{{ form.errors.paper_sizes }}</p>
            </fieldset>
            <div class="mt-3 flex flex-wrap gap-x-6">
                <label class="flex min-h-10 items-center gap-2.5"><input v-model="form.supports_color" type="checkbox" class="size-4 accent-brand" /> Prints colour</label>
                <label class="flex min-h-10 items-center gap-2.5"><input v-model="form.supports_duplex" type="checkbox" class="size-4 accent-brand" /> Prints both sides</label>
                <label class="flex min-h-10 items-center gap-2.5"><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> In use</label>
                <label class="flex min-h-10 items-center gap-2.5">
                    <input v-model="form.is_default" type="checkbox" :disabled="!form.is_active" class="size-4 accent-brand" /> Suggest first
                </label>
            </div>
            <div class="mt-5 flex gap-3">
                <BaseButton type="submit" :busy="form.processing">Save printer</BaseButton>
                <BaseButton variant="secondary" @click="editing = null">Cancel</BaseButton>
            </div>
        </form>

        <p v-if="!printers.length && !editing" class="rounded-2xl border border-line p-6 text-ink-soft">
            No printers yet. You can print without adding any, but orders then don’t record which printer was used.
        </p>
        <ul v-if="printers.length" class="divide-y divide-line rounded-2xl border border-line">
            <li v-for="printer in printers" :key="printer.id" class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4">
                <div class="min-w-56 flex-1">
                    <p class="font-semibold">
                        {{ printer.name }}
                        <span v-if="printer.is_default" class="ml-1.5 rounded-md bg-brand-wash px-2 py-0.5 text-sm font-medium text-brand-deep">Suggested first</span>
                        <span v-if="!printer.is_active" class="ml-1.5 rounded-md bg-wash px-2 py-0.5 text-sm font-medium text-ink-soft">Not in use</span>
                    </p>
                    <p class="text-ink-soft">{{ describe(printer) }}</p>
                </div>
                <button type="button" class="min-h-11 font-medium text-brand" @click="edit(printer)">Edit</button>
                <button type="button" class="min-h-11 font-medium text-danger" @click="remove(printer)">Remove</button>
            </li>
        </ul>
    </AppLayout>
</template>
