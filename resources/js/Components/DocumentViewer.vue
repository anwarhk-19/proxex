<script setup lang="ts">
/**
 * Draws a document on canvases. There is no download or save control, and the
 * usual right-click and selection shortcuts are off. That only discourages
 * copying: nothing on a web page can prevent a screenshot.
 */
import { openPdf, readDocument } from '@/documents';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ previewUrl: string; format: 'pdf' | 'jpg' | 'png' }>();

const pages = ref<HTMLElement>();
const state = ref<'loading' | 'ready' | 'failed'>('loading');
let cleanUp: (() => void)[] = [];
let stopped = false;

async function open() {
    const blob = await readDocument(props.previewUrl);
    if (stopped) return;
    if (props.format === 'pdf') await drawPdf(blob);
    else await drawImage(blob);
}

function addCanvas(width: number, height: number, label: string) {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', label);
    canvas.className = 'mx-auto block h-auto max-w-full bg-white shadow-sm';
    pages.value!.append(canvas);
    return canvas;
}

async function drawImage(blob: Blob) {
    const image = await createImageBitmap(blob);
    if (stopped) return image.close();
    const scale = Math.min(1, 1600 / Math.max(image.width, image.height));
    const canvas = addCanvas(Math.round(image.width * scale), Math.round(image.height * scale), 'Your image');
    canvas.getContext('2d')!.drawImage(image, 0, 0, canvas.width, canvas.height);
    image.close();
}

async function drawPdf(blob: Blob) {
    const { pdf, close } = await openPdf(blob);
    if (stopped) return close();
    cleanUp.push(close);

    // Pages are drawn as they come near the screen, so a long document stays light on a phone.
    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                observer.unobserve(entry.target);
                void drawPage(entry.target as HTMLCanvasElement);
            }
        },
        { root: pages.value!.parentElement, rootMargin: '800px' },
    );
    cleanUp.push(() => observer.disconnect());

    const first = (await pdf.getPage(1)).getViewport({ scale: 1 });
    const width = Math.min(1600, Math.round(pages.value!.clientWidth * Math.min(2, window.devicePixelRatio)));

    async function drawPage(canvas: HTMLCanvasElement) {
        try {
            const page = await pdf.getPage(Number(canvas.dataset.page));
            const viewport = page.getViewport({ scale: width / page.getViewport({ scale: 1 }).width });
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            await page.render({ canvas, viewport }).promise;
        } catch {
            if (!stopped) state.value = 'failed';
        }
    }

    for (let number = 1; number <= pdf.numPages; number++) {
        const canvas = addCanvas(width, Math.round((width * first.height) / first.width), `Page ${number} of ${pdf.numPages}`);
        canvas.dataset.page = String(number);
        observer.observe(canvas);
    }
}

onMounted(async () => {
    try {
        await open();
        if (state.value === 'loading') state.value = 'ready';
    } catch {
        state.value = 'failed';
    }
});

onBeforeUnmount(() => {
    stopped = true;
    cleanUp.forEach((stop) => stop());
    cleanUp = [];
    pages.value?.replaceChildren();
});
</script>

<template>
    <div class="overflow-y-auto overscroll-contain bg-wash p-4 select-none" :data-state="state" @contextmenu.prevent @dragstart.prevent>
        <p v-if="state !== 'ready'" class="py-10 text-center text-ink-soft" role="status">
            {{ state === 'loading' ? 'Opening…' : 'This file can’t be shown. It may have been deleted or reached its time limit.' }}
        </p>
        <div ref="pages" class="space-y-4"></div>
    </div>
</template>
