import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

/** Fetches parts of the page again every few seconds, so it follows what happens elsewhere. */
export function useRefresh(only: string[], seconds: number) {
    let timer: ReturnType<typeof setInterval> | undefined;
    onMounted(() => (timer = setInterval(() => router.reload({ only }), seconds * 1000)));
    onBeforeUnmount(() => clearInterval(timer));
}
