<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import ShopProfileFields from '@/Components/ShopProfileFields.vue';
import type { ShopProfile } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ profile: ShopProfile; timezones: string[]; action: string }>();
const values = ref<ShopProfile>({ ...props.profile });
const form = useForm({});
const save = () => form.transform(() => ({ ...values.value })).put(props.action, { preserveScroll: true });
</script>

<template>
    <form class="space-y-6" @submit.prevent="save">
        <ShopProfileFields v-model="values" :errors="form.errors" :timezones="timezones" />
        <BaseButton type="submit" :busy="form.processing">Save changes</BaseButton>
    </form>
</template>
