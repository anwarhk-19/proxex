<script setup lang="ts">
import RetentionNote from '@/Components/RetentionNote.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Retention } from '@/types';

const props = defineProps<{ shops: { total: number; active: number; suspended: number }; retention: Retention }>();
const figures = [
    { label: 'Total shops', value: props.shops.total },
    { label: 'Active', value: props.shops.active },
    { label: 'Suspended', value: props.shops.suspended },
];
</script>

<template>
    <AppLayout title="Platform overview">
        <dl class="mb-6 grid gap-px overflow-hidden rounded-2xl border border-line bg-line sm:grid-cols-3">
            <div v-for="figure in figures" :key="figure.label" class="bg-white p-6">
                <dt class="text-ink-soft">{{ figure.label }}</dt>
                <dd class="mt-1 text-3xl font-semibold tabular-nums">{{ figure.value }}</dd>
            </div>
        </dl>
        <RetentionNote :retention="retention">This applies to every shop.</RetentionNote>
    </AppLayout>
</template>
