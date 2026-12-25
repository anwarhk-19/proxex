<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '' });
</script>

<template>
    <Head title="Reset your password" />
    <AuthLayout title="Reset your password" text="Enter your email address and we’ll send you a link to choose a new password.">
        <form class="space-y-5" @submit.prevent="form.post('/forgot-password')">
            <TextField
                v-model="form.email"
                label="Email"
                type="email"
                autocomplete="username"
                required
                autofocus
                :error="form.errors.email"
            />
            <BaseButton type="submit" class="w-full" :busy="form.processing">Send reset link</BaseButton>
        </form>
        <Link href="/login" class="mt-5 block text-center text-sm font-medium text-brand hover:text-brand-deep">Back to sign in</Link>
    </AuthLayout>
</template>
