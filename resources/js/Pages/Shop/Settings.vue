<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import { plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

type Times = { after_print_minutes: number; unprinted_minutes: number };
const props = defineProps<{
    details: { name: string; phone: string | null; address: string | null; accepts_files: boolean };
    deletion: Times;
    options: Record<keyof Times, number[]>;
}>();

const details = useForm({ ...props.details });
const deletion = useForm({ ...props.deletion });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
// After saving, the page scrolls up to the confirmation. With an error it stays at the field.
const stay = { preserveScroll: 'errors' as const };

const times: { field: keyof Times; label: string }[] = [
    { field: 'after_print_minutes', label: 'After you say it is printed' },
    { field: 'unprinted_minutes', label: 'If it is never printed, counted from the upload' },
];
</script>

<template>
    <AppLayout title="Settings">
        <div class="max-w-lg space-y-12">
            <form class="space-y-5" @submit.prevent="details.put('/settings', stay)">
                <h2 class="text-lg font-semibold">Your shop</h2>
                <TextField v-model="details.name" label="Name" required :error="details.errors.name" />
                <TextField v-model="details.phone" label="Phone (optional)" type="tel" :error="details.errors.phone" />
                <TextField v-model="details.address" label="Address (optional)" :error="details.errors.address" />
                <label class="flex min-h-11 items-center gap-2.5">
                    <input v-model="details.accepts_files" type="checkbox" class="size-4 accent-brand" /> Customers can send files
                </label>
                <BaseButton type="submit" :busy="details.processing">Save shop</BaseButton>
            </form>

            <form class="space-y-5" @submit.prevent="deletion.put('/settings/deletion', stay)">
                <div>
                    <h2 class="text-lg font-semibold">When files are destroyed</h2>
                    <p class="mt-1 text-ink-soft">This always happens by itself. Customers can also delete their files at any time.</p>
                </div>
                <fieldset v-for="time in times" :key="time.field">
                    <legend class="mb-1.5 text-sm font-medium">{{ time.label }}</legend>
                    <div class="flex gap-1 rounded-xl bg-wash p-1">
                        <label
                            v-for="minutes in options[time.field]"
                            :key="minutes"
                            class="relative flex min-h-11 flex-1 cursor-pointer items-center justify-center rounded-lg px-2 font-medium transition-colors has-checked:bg-white has-checked:text-brand-deep has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-brand"
                        >
                            <input v-model="deletion[time.field]" type="radio" :name="time.field" :value="minutes" class="absolute inset-0 cursor-pointer opacity-0" />
                            {{ plural(minutes, 'minute') }}
                        </label>
                    </div>
                    <p v-if="deletion.errors[time.field]" class="mt-1.5 text-sm text-danger">{{ deletion.errors[time.field] }}</p>
                </fieldset>
                <BaseButton type="submit" :busy="deletion.processing">Save times</BaseButton>
            </form>

            <section>
                <h2 class="text-lg font-semibold">Ads</h2>
                <p class="mt-1 text-ink-soft">One small ad per page, below everything the customer needs.</p>
                <Link href="/settings/ads" class="mt-1 inline-flex h-11 items-center font-medium text-brand">Manage ads</Link>
            </section>

            <form class="space-y-5" @submit.prevent="password.put('/settings/password', { ...stay, onSuccess: () => password.reset() })">
                <h2 class="text-lg font-semibold">Password</h2>
                <TextField v-model="password.current_password" label="Current password" type="password" autocomplete="current-password" required :error="password.errors.current_password" />
                <TextField
                    v-model="password.password"
                    label="New password"
                    type="password"
                    autocomplete="new-password"
                    required
                    hint="At least 12 characters. Changing it signs out your other devices."
                    :error="password.errors.password"
                />
                <TextField v-model="password.password_confirmation" label="New password again" type="password" autocomplete="new-password" required />
                <BaseButton type="submit" :busy="password.processing">Change password</BaseButton>
            </form>
        </div>
    </AppLayout>
</template>
