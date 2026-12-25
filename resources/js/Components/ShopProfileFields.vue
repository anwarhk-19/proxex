<script setup lang="ts">
import TextField from '@/Components/TextField.vue';
import type { ShopProfile } from '@/types';

defineProps<{ errors: Partial<Record<string, string>>; timezones: string[] }>();
const form = defineModel<ShopProfile>({ required: true });
</script>

<template>
    <div class="grid gap-5 sm:grid-cols-2">
        <TextField v-model="form.name" class="sm:col-span-2" label="Shop name" required :error="errors.name" />
        <TextField v-model="form.phone" label="Phone" type="tel" :error="errors.phone" />
        <TextField v-model="form.email" label="Shop email" type="email" :error="errors.email" />
        <TextField v-model="form.address_line1" label="Address" :error="errors.address_line1" />
        <TextField v-model="form.address_line2" label="Address, second line" :error="errors.address_line2" />
        <TextField v-model="form.city" label="City" :error="errors.city" />
        <TextField v-model="form.state" label="State" :error="errors.state" />
        <TextField v-model="form.postal_code" label="PIN or postal code" :error="errors.postal_code" />
        <TextField v-model="form.tax_number" label="GSTIN or tax number" :error="errors.tax_number" />
        <div>
            <label for="shop-timezone" class="mb-1.5 block text-sm font-medium">Time zone</label>
            <select id="shop-timezone" v-model="form.timezone" class="h-11 w-full rounded-xl border border-line bg-white px-3">
                <option v-for="zone in timezones" :key="zone">{{ zone }}</option>
            </select>
            <p v-if="errors.timezone" class="mt-1.5 text-sm text-danger">{{ errors.timezone }}</p>
        </div>
        <TextField
            v-model="form.brand_color"
            label="Brand colour"
            placeholder="#1d5fe0"
            hint="Used on your poster and customer page."
            :error="errors.brand_color"
        />
    </div>
</template>
