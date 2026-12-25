<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';

defineProps<{ shops: { id: string; name: string; city: string | null }[] }>();
</script>

<template>
    <AppLayout :title="shops.length ? 'Choose a shop' : 'No shop yet'">
        <ul v-if="shops.length" class="max-w-lg divide-y divide-line rounded-2xl border border-line">
            <li v-for="shop in shops" :key="shop.id">
                <Link :href="`/shops/${shop.id}`" class="flex items-center justify-between gap-4 p-5 transition-colors hover:bg-wash">
                    <span>
                        <span class="block font-medium">{{ shop.name }}</span>
                        <span v-if="shop.city" class="text-sm text-ink-soft">{{ shop.city }}</span>
                    </span>
                    <ChevronRight class="size-5 text-ink-soft" aria-hidden="true" />
                </Link>
            </li>
        </ul>
        <p v-else class="max-w-prose text-ink-soft">
            Your account isn’t connected to a shop. If you work at one, ask its owner to check your access.
        </p>
    </AppLayout>
</template>
