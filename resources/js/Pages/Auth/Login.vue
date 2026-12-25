<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post('/login', { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Sign in" />
    <AuthLayout title="Sign in" text="For print shops and platform staff. Customers don’t need an account.">
        <form class="space-y-5" @submit.prevent="submit">
            <TextField
                v-model="form.email"
                label="Email"
                type="email"
                autocomplete="username"
                required
                autofocus
                :error="form.errors.email"
            />
            <TextField
                v-model="form.password"
                label="Password"
                type="password"
                autocomplete="current-password"
                required
                :error="form.errors.password"
            />
            <div class="flex items-center justify-between gap-4 text-sm">
                <label class="flex items-center gap-2">
                    <input v-model="form.remember" type="checkbox" class="size-4 accent-brand" />
                    Stay signed in
                </label>
                <Link href="/forgot-password" class="font-medium text-brand hover:text-brand-deep">Forgot your password?</Link>
            </div>
            <BaseButton type="submit" class="w-full" :busy="form.processing">Sign in</BaseButton>
        </form>
    </AuthLayout>
</template>
