<script setup lang="ts">
import { paymentState } from '@/format';
import type { CustomerOrder } from '@/types';

defineProps<{ state: CustomerOrder['payment'] }>();
</script>

<template>
    <span class="text-sm font-medium" :class="state === 'unpaid' ? 'text-danger' : state === 'paid' ? 'text-brand-deep' : 'text-ink-soft'">{{
        paymentState[state]
    }}</span>
</template>
