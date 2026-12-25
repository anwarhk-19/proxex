<script setup lang="ts">
import RetentionNote from '@/Components/RetentionNote.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Retention, SharedProps } from '@/types';
import { usePage } from '@inertiajs/vue3';

defineProps<{ retention: Retention }>();
const page = usePage<SharedProps>();
</script>

<template>
    <AppLayout title="Home" :text="`Signed in as ${page.props.user?.name}`">
        <RetentionNote :retention="retention">
            The platform sets these times for every shop. Shops can’t download, delete or keep customer documents.
        </RetentionNote>
    </AppLayout>
</template>
