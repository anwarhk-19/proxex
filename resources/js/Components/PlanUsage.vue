<script setup lang="ts">
import type { Usage } from '@/types';

defineProps<{ usage: Usage[] }>();
</script>

<template>
    <dl class="flex flex-wrap gap-x-12 gap-y-4">
        <div v-for="item in usage" :key="item.label">
            <dt class="text-ink-soft">{{ item.label }}</dt>
            <dd class="text-xl font-semibold tabular-nums" :class="{ 'text-danger': item.limit !== null && item.used >= item.limit }">
                {{ item.used }}<span class="ml-1.5 text-base font-normal text-ink-soft">{{ item.limit === null ? 'no limit' : `of ${item.limit}` }}</span>
            </dd>
        </div>
    </dl>
</template>
