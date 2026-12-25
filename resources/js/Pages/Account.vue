<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';

const user = usePage<SharedProps>().props.user!;
const profile = useForm({ name: user.name });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });

const savePassword = () =>
    password.put('/account/password', { preserveScroll: true, onSuccess: () => password.reset() });
</script>

<template>
    <AppLayout title="Your account">
        <div class="max-w-md space-y-12">
            <form class="space-y-5" @submit.prevent="profile.put('/account', { preserveScroll: true })">
                <h2 class="text-lg font-semibold">Profile</h2>
                <TextField v-model="profile.name" label="Name" autocomplete="name" required :error="profile.errors.name" />
                <TextField :model-value="user.email" label="Email" readonly />
                <BaseButton type="submit" :busy="profile.processing">Save name</BaseButton>
            </form>
            <form class="space-y-5" @submit.prevent="savePassword">
                <h2 class="text-lg font-semibold">Password</h2>
                <TextField
                    v-model="password.current_password"
                    label="Current password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :error="password.errors.current_password"
                />
                <TextField
                    v-model="password.password"
                    label="New password"
                    type="password"
                    autocomplete="new-password"
                    required
                    hint="At least 12 characters. Changing it signs out your other devices."
                    :error="password.errors.password"
                />
                <TextField
                    v-model="password.password_confirmation"
                    label="New password again"
                    type="password"
                    autocomplete="new-password"
                    required
                />
                <BaseButton type="submit" :busy="password.processing">Change password</BaseButton>
            </form>
        </div>
    </AppLayout>
</template>
