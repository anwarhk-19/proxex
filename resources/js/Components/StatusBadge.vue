<script setup lang="ts">
defineProps<{ status: 'pending' | 'active' | 'suspended' }>();

const styles = {
    pending: ['Pending', 'bg-wash text-ink-soft'],
    active: ['Active', 'bg-brand-wash text-brand-deep'],
    suspended: ['Suspended', 'bg-danger-wash text-danger'],
} as const;
</script>

<template>
    <span class="rounded-md px-2 py-0.5 text-sm font-medium" :class="styles[status][1]">{{ styles[status][0] }}</span>
</template>
