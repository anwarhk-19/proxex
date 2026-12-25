<script setup lang="ts">
import type { SharedProps } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { CircleCheck } from 'lucide-vue-next';

const page = usePage<SharedProps>();
</script>

<template>
    <div role="status">
        <p v-if="page.props.notice" class="mb-6 flex items-center gap-2.5 rounded-xl bg-brand-wash px-4 py-3 text-brand-deep">
            <CircleCheck class="size-5 shrink-0" aria-hidden="true" />
            {{ page.props.notice }}
        </p>
        <!-- A plan's limit can stop a button that has no form to show the message in. -->
        <p v-if="page.props.errors?.plan" class="mb-6 rounded-xl bg-danger-wash px-4 py-3 text-danger">{{ page.props.errors.plan }}</p>
    </div>
</template>
