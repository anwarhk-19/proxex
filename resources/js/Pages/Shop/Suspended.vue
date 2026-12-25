<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{ shop: { id: string; name: string } }>();
</script>

<template>
    <AppLayout title="This shop is suspended">
        <p class="max-w-prose text-ink-soft">
            {{ shop.name }} can’t receive or print orders right now. The shop’s owner can contact the platform to have it restored.
        </p>
    </AppLayout>
</template>
