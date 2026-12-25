<script setup lang="ts">
import { orderStatus } from '@/format';
import type { CustomerOrder } from '@/types';

const props = defineProps<{ status: CustomerOrder['status'] }>();

const style = () => {
    if (['pending', 'accepted', 'printing'].includes(props.status)) return 'bg-brand-wash text-brand-deep';
    if (props.status === 'failed') return 'bg-danger-wash text-danger';
    return 'bg-wash text-ink-soft';
};
</script>

<template>
    <span class="rounded-md px-2 py-0.5 text-sm font-medium whitespace-nowrap" :class="style()">{{ orderStatus[status] }}</span>
</template>
