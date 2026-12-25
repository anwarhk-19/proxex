<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import ShopProfileFields from '@/Components/ShopProfileFields.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { ShopProfile } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ timezones: string[]; timezone: string }>();

const profile = ref<ShopProfile>({
    name: '',
    email: '',
    phone: '',
    address_line1: '',
    address_line2: '',
    city: '',
    state: '',
    postal_code: '',
    tax_number: '',
    timezone: props.timezone,
    brand_color: '',
});
const form = useForm({ owner_name: '', owner_email: '' });
const save = () => form.transform((owner) => ({ ...profile.value, ...owner })).post('/admin/shops');
</script>

<template>
    <AppLayout title="Add shop" text="The shop starts as pending, with one branch and its own QR code.">
        <form class="max-w-2xl space-y-10" @submit.prevent="save">
            <section>
                <h2 class="mb-1 text-lg font-semibold">Owner</h2>
                <p class="mb-5 text-ink-soft">
                    A new owner gets an email to set a password. To give an existing owner another shop, use the email they sign in with.
                </p>
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField v-model="form.owner_name" label="Owner’s name" required :error="form.errors.owner_name" />
                    <TextField v-model="form.owner_email" label="Owner’s email" type="email" required :error="form.errors.owner_email" />
                </div>
            </section>
            <section>
                <h2 class="mb-5 text-lg font-semibold">Shop</h2>
                <ShopProfileFields v-model="profile" :errors="form.errors" :timezones="timezones" />
            </section>
            <BaseButton type="submit" :busy="form.processing">Create shop</BaseButton>
        </form>
    </AppLayout>
</template>
