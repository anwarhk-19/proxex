<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{ token: string; email: string; invitation: boolean }>();
const title = props.invitation ? 'Set up your account' : 'Choose a new password';
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });

const submit = () =>
    form.post(props.invitation ? '/invitation' : '/reset-password', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
</script>

<template>
    <Head :title="title" />
    <AuthLayout :title="title">
        <form class="space-y-5" @submit.prevent="submit">
            <TextField v-model="form.email" label="Email" type="email" autocomplete="username" readonly :error="form.errors.email" />
            <TextField
                v-model="form.password"
                label="New password"
                type="password"
                autocomplete="new-password"
                required
                autofocus
                hint="At least 12 characters."
                :error="form.errors.password"
            />
            <TextField
                v-model="form.password_confirmation"
                label="New password again"
                type="password"
                autocomplete="new-password"
                required
            />
            <BaseButton type="submit" class="w-full" :busy="form.processing">Save password</BaseButton>
        </form>
    </AuthLayout>
</template>
