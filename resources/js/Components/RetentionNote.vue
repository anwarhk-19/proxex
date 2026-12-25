<script setup lang="ts">
import type { Retention } from '@/types';
import { ShieldCheck } from 'lucide-vue-next';

defineProps<{ retention: Retention }>();
</script>

<template>
    <section class="flex gap-4 rounded-2xl bg-wash p-6">
        <ShieldCheck class="mt-0.5 size-6 shrink-0 text-brand" aria-hidden="true" />
        <div>
            <h2 class="font-semibold">Document retention</h2>
            <p class="mt-1.5 max-w-prose text-ink-soft">
                Files are due for deletion {{ retention.afterPrint }} minute{{ retention.afterPrint === 1 ? '' : 's' }} after printing is
                confirmed, or {{ retention.unprinted }} minutes after upload if they are not printed.
                <slot />
            </p>
        </div>
    </section>
</template>
