<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import OrderStatus from '@/Components/OrderStatus.vue';
import PreviewDialog from '@/Components/PreviewDialog.vue';
import { clock, copies, describe, moment, plural } from '@/format';
import { refresh, send } from '@/http';
import AppLayout from '@/Layouts/AppLayout.vue';
import { PAGES_PER_PART, printItem } from '@/printing';
import type { OrderItem, ShopOrder } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CircleCheck, Eye, FileText, Image, Printer } from 'lucide-vue-next';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';

const props = defineProps<{ order: ShopOrder; pages: Record<string, number[]> }>();

const url = `/orders/${props.order.id}`;
const openUrl = (item: OrderItem) => `${url}/files/${item.fileId}/open`;

const viewingKey = ref<string | null>(null);
const viewing = computed(() => props.order.items.find((item) => item.key === viewingKey.value && item.fileId));
const isOpen = computed(() => ['pending', 'printing'].includes(props.order.status) && props.order.deadline !== null);

/** Long documents need more than one print dialog. */
const parts = (item: OrderItem) =>
    Array.from({ length: Math.ceil(props.pages[item.key].length / PAGES_PER_PART) }, (_, index) =>
        props.pages[item.key].slice(index * PAGES_PER_PART, (index + 1) * PAGES_PER_PART),
    );
const partLabel = (item: OrderItem, index: number) => {
    const count = parts(item).length;
    const again = opened.has(`${item.key}:${index}`) ? ' again' : '';
    return count === 1 ? `Print${again}` : `Print part ${index + 1} of ${count}${again}`;
};

const work = ref<{ key: string; page: number; total: number } | null>(null);
const opened = reactive(new Set<string>());
const problem = ref('');
let stop: AbortController | undefined;

async function print(item: OrderItem, part: number) {
    if (work.value) return;
    problem.value = '';
    const pages = parts(item)[part];
    stop = new AbortController();
    work.value = { key: item.key, page: 0, total: pages.length };
    try {
        const [refused] = Object.values(await send('POST', `${url}/print`, {}));
        if (refused) {
            problem.value = refused;
            return;
        }
        await refresh(['order']);
        await printItem(item, pages, openUrl(item), stop.signal, (page) => {
            if (work.value) work.value.page = page;
        });
        opened.add(`${item.key}:${part}`);
    } catch {
        problem.value = stop.signal.aborted
            ? 'Stopped, because this file is no longer available.'
            : 'This file could not be prepared for printing. Check the connection and try again.';
    } finally {
        work.value = null;
    }
}

// If the file disappears while its pages are being drawn, stop at once.
watch(
    () => props.order.items.find((item) => item.key === work.value?.key),
    (item) => {
        if (work.value && !item?.fileId) stop?.abort();
    },
);
onBeforeUnmount(() => stop?.abort());

const sending = ref(false);
const post = (path: string) =>
    router.post(`${url}/${path}`, {}, {
        onStart: () => (sending.value = true),
        onError: (errors) => (problem.value = Object.values(errors)[0]),
        onFinish: () => (sending.value = false),
    });
const cancel = () => {
    if (window.confirm(`Cancel ${props.order.reference}? The customer is told, and you can’t open the files any more.`)) post('cancel');
};

const dialogHint = ({ options }: OrderItem) =>
    `In the print dialog, choose ${copies(options.copies)}, ${options.color_mode === 'bw' ? 'black and white' : 'colour'} and ${options.sides === 'double' ? 'two-sided' : 'one-sided'}.`;
const missingName = (item: OrderItem) => {
    if (props.order.status === 'cancelled') return 'File closed';
    return item.isErased ? 'File deleted' : 'File being deleted';
};
</script>

<template>
    <AppLayout :live="['order', 'pages']" :title="order.reference">
        <template #action>
            <Link href="/orders" class="inline-flex h-11 items-center gap-2 font-medium text-brand">
                <ArrowLeft class="size-5" aria-hidden="true" /> All orders
            </Link>
        </template>

        <div class="mb-6 flex flex-wrap items-center gap-x-3 gap-y-2" role="status">
            <OrderStatus :status="order.status" />
            <p class="text-ink-soft">
                Sent {{ moment(order.submittedAt) }}.
                <template v-if="order.status === 'cancelled'">The files are closed to you and will be deleted on time.</template>
                <template v-else-if="order.status === 'deleted'">The customer deleted the files. If you were printing them, stop.</template>
                <template v-else-if="order.deadline">Files are deleted at {{ clock(order.deadline) }}.</template>
                <template v-else-if="order.items.some((item) => !item.isErased)">Nobody can open the files any more. They are being deleted.</template>
                <template v-else>The files are deleted.</template>
            </p>
        </div>
        <p v-if="problem" class="mb-6 rounded-xl bg-danger-wash px-4 py-3 text-danger" role="alert">{{ problem }}</p>

        <ul class="space-y-4">
            <li v-for="item in order.items" :key="item.key" class="rounded-2xl border border-line p-5">
                <div class="flex flex-wrap items-center gap-4">
                    <component :is="item.format === 'pdf' ? FileText : Image" class="size-6 shrink-0 text-brand" aria-hidden="true" />
                    <div class="min-w-48 flex-1">
                        <h2 class="font-semibold break-words" :class="{ 'text-ink-soft': !item.fileId }">{{ item.name ?? missingName(item) }}</h2>
                        <p class="text-ink-soft">{{ plural(item.pageCount, 'page') }}, {{ describe(item) }}</p>
                    </div>
                    <div v-if="item.fileId" class="flex flex-wrap gap-3">
                        <BaseButton variant="secondary" @click="viewingKey = item.key"><Eye class="size-5" aria-hidden="true" /> View</BaseButton>
                        <template v-if="isOpen">
                            <BaseButton
                                v-for="(_, part) in parts(item)"
                                :key="part"
                                :variant="opened.has(`${item.key}:${part}`) ? 'secondary' : 'primary'"
                                :busy="!!work || sending"
                                @click="print(item, part)"
                            >
                                <Printer class="size-5" aria-hidden="true" /> {{ partLabel(item, part) }}
                            </BaseButton>
                        </template>
                    </div>
                    <p v-else-if="order.status === 'printing'" class="font-medium text-danger">Stop printing this file.</p>
                </div>
                <p v-if="work?.key === item.key" class="mt-3 text-ink-soft" role="status">
                    {{ work.page ? `Preparing page ${work.page} of ${work.total}…` : 'Preparing…' }}
                </p>
                <p v-else-if="isOpen && item.fileId" class="mt-3 text-sm text-ink-soft">{{ dialogHint(item) }}</p>
            </li>
        </ul>

        <section v-if="isOpen && order.status === 'printing'" class="mt-6 rounded-2xl bg-wash p-5">
            <h2 class="font-semibold">Did everything print?</h2>
            <p class="mt-1 text-ink-soft">Check the paper first. The files are then destroyed and can’t be printed again.</p>
            <BaseButton class="mt-4" :busy="sending || !!work" @click="post('printed')">
                <CircleCheck class="size-5" aria-hidden="true" /> Yes, destroy the files
            </BaseButton>
        </section>
        <button v-if="isOpen" type="button" class="mt-4 min-h-11 font-medium text-danger" :disabled="sending || !!work" @click="cancel">
            Cancel this order
        </button>

        <PreviewDialog v-if="viewing" :key="viewing.fileId!" :item="viewing" :open-url="openUrl(viewing)" @close="viewingKey = null" />
    </AppLayout>
</template>
