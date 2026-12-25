<script setup lang="ts">
import { send } from '@/http';
import type { Ad, SharedProps } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** The one ad of a page: Google's where its code is allowed, otherwise the given one. Its space is fixed, so nothing jumps. */
const props = defineProps<{ ad: Ad | null }>();
// Kept for the life of the page, so a refresh never swaps it or counts it twice.
const ad = props.ad;
const google = usePage<SharedProps>().props.google;

const box = ref<HTMLElement>();
let observer: IntersectionObserver | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    if (google) {
        const queue = window as unknown as { adsbygoogle?: object[] };
        (queue.adsbygoogle ??= []).push({});
    } else if (ad && box.value) {
        // A view is half of the ad on screen for one second.
        observer = new IntersectionObserver(
            ([entry]) => {
                clearTimeout(timer);
                if (!entry.isIntersecting) return;
                timer = setTimeout(() => {
                    observer?.disconnect();
                    void send('POST', `/ads/${ad.id}/view`, {});
                }, 1000);
            },
            { threshold: 0.5 },
        );
        observer.observe(box.value);
    }
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    observer?.disconnect();
});
</script>

<template>
    <aside v-if="google || ad" aria-label="Advertisement" class="mt-8 flex flex-col items-center">
        <div ref="box" class="max-w-full">
            <p class="mb-1 text-xs text-ink-soft">Ad</p>
            <ins
                v-if="google"
                class="adsbygoogle"
                style="display: inline-block; width: 320px; height: 100px"
                :data-ad-client="google.publisher"
                :data-ad-slot="google.slot"
            ></ins>
            <a v-else-if="ad?.image" :href="`/ads/${ad.id}/open`" target="_blank" rel="noopener sponsored nofollow">
                <img :src="ad.image" :alt="ad.alt ?? ''" :width="ad.width" :height="ad.height" class="h-auto max-h-40 w-auto max-w-full rounded-xl" />
            </a>
            <iframe
                v-else-if="ad"
                :src="`/ads/${ad.id}/frame`"
                title="Advertisement"
                :width="ad.width"
                :height="ad.height"
                sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"
                referrerpolicy="no-referrer"
                loading="lazy"
                class="block max-w-full border-0"
            ></iframe>
        </div>
    </aside>
</template>
