<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import OrderStatus from '@/Components/OrderStatus.vue';
import PreviewDialog from '@/Components/PreviewDialog.vue';
import { clock, copies, labels, money, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { PAGES_PER_PART, printItem } from '@/printing';
import type { OrderItem, SharedProps, ShopOrder } from '@/types';
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, CircleCheck, Eye, FileText, Image, Printer } from 'lucide-vue-next';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';

const props = defineProps<{
    order: ShopOrder & { sessionReference: string };
    pages: Record<string, number[]>;
    job: { operator: string | null; startedAt: string; failure: string | null } | null;
    failures: { value: string; label: string }[];
    currency: string;
}>();

const base = `/shops/${usePage<SharedProps>().props.shop!.id}/orders`;
const url = `${base}/${props.order.id}`;
// Notices quickly when the customer deletes a file or time runs out.
usePoll(5000, { only: ['order', 'pages', 'job'] });

const openUrl = (item: OrderItem) => `${url}/files/${item.fileId}/open`;
const viewingKey = ref<string | null>(null);
const viewing = computed(() => props.order.items.find((item) => item.key === viewingKey.value && item.fileId));

const canStart = computed(() => ['pending', 'accepted', 'failed'].includes(props.order.status) && props.order.deadline !== null);
const isPrinting = computed(() => props.order.status === 'printing');

/** Long documents need more than one print dialog. */
const parts = (item: OrderItem) =>
    Array.from({ length: Math.ceil(props.pages[item.key].length / PAGES_PER_PART) }, (_, index) =>
        props.pages[item.key].slice(index * PAGES_PER_PART, (index + 1) * PAGES_PER_PART),
    );
const partLabel = (item: OrderItem, index: number) => {
    const all = parts(item);
    if (all.length === 1) return 'Print';
    return `Print part ${index + 1} of ${all.length}`;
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
const failing = ref(false);
const failure = ref('');
const post = (path: string, data: Record<string, string | boolean> = {}) =>
    router.post(`${url}/${path}`, data, {
        preserveScroll: true,
        onStart: () => {
            sending.value = true;
            problem.value = '';
        },
        onSuccess: () => {
            failing.value = false;
            failure.value = '';
            opened.clear();
        },
        onError: (errors) => (problem.value = Object.values(errors)[0]),
        onFinish: () => (sending.value = false),
    });

const settings = (item: OrderItem) => [
    ['Paper', `${labels[item.options.paper_size]}, ${labels[item.options.orientation].toLowerCase()}`],
    ['Colour', labels[item.options.color_mode]],
    ['Sides', labels[item.options.sides]],
    ['Copies', String(item.options.copies)],
    ['Pages', item.options.page_selection ?? 'All'],
];
</script>

<template>
    <AppLayout :title="order.reference" :text="`Sent ${clock(order.submittedAt)}, session ${order.sessionReference}${order.branch ? `, ${order.branch}` : ''}`">
        <template #action>
            <Link :href="base" class="inline-flex h-11 items-center gap-2 font-medium text-brand">
                <ArrowLeft class="size-5" aria-hidden="true" /> All orders
            </Link>
        </template>

        <section class="mb-6 rounded-2xl bg-wash p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <OrderStatus :status="order.status" />
                        <span class="text-lg font-semibold tabular-nums">{{ money(order.total, currency) }}</span>
                    </div>
                    <p class="mt-2 text-ink-soft" role="status">
                        <template v-if="order.deadline">Files are deleted at {{ clock(order.deadline) }}.</template>
                        <template v-else>The files are deleted and can’t be opened any more.</template>
                        <template v-if="isPrinting && job"> Started by {{ job.operator }} at {{ clock(job.startedAt) }}.</template>
                        <template v-if="order.status === 'failed' && job?.failure"> Last attempt: {{ job.failure.toLowerCase() }}.</template>
                    </p>
                </div>
                <BaseButton v-if="canStart" :busy="sending" @click="post('print')">
                    <Printer class="size-5" aria-hidden="true" /> {{ order.status === 'failed' ? 'Try again' : 'Start printing' }}
                </BaseButton>
            </div>

            <div v-if="isPrinting" class="mt-5 border-t border-line pt-5">
                <template v-if="!failing">
                    <p class="mb-3 font-medium">Print every file below, check the paper, then record what happened.</p>
                    <div class="flex flex-wrap gap-3">
                        <BaseButton :busy="sending || !!work" @click="post('print/result', { printed: true })">
                            <CircleCheck class="size-5" aria-hidden="true" /> Print completed
                        </BaseButton>
                        <BaseButton variant="danger" :busy="sending || !!work" @click="failing = true">Printing failed</BaseButton>
                    </div>
                    <p class="mt-3 text-sm text-ink-soft">“Print completed” starts the deletion countdown and can’t be undone.</p>
                </template>
                <form v-else @submit.prevent="post('print/result', { printed: false, failure })">
                    <fieldset>
                        <legend class="mb-2 font-medium">What went wrong?</legend>
                        <label v-for="option in failures" :key="option.value" class="flex min-h-10 items-center gap-2.5">
                            <input v-model="failure" type="radio" name="failure" required :value="option.value" class="size-4 accent-brand" />
                            {{ option.label }}
                        </label>
                    </fieldset>
                    <div class="mt-4 flex gap-3">
                        <BaseButton type="submit" variant="danger" :busy="sending">Save as failed</BaseButton>
                        <BaseButton variant="secondary" @click="failing = false">Back</BaseButton>
                    </div>
                </form>
            </div>
            <p v-if="problem" class="mt-4 text-danger" role="alert">{{ problem }}</p>
        </section>

        <ul class="space-y-4">
            <li v-for="item in order.items" :key="item.key" class="rounded-2xl border border-line p-5 sm:p-6">
                <div class="flex flex-wrap items-start gap-4">
                    <component :is="item.format === 'pdf' ? FileText : Image" class="mt-0.5 size-6 shrink-0 text-brand" aria-hidden="true" />
                    <div class="min-w-48 flex-1">
                        <h2 class="font-semibold break-words" :class="{ 'text-ink-soft': !item.fileId }">{{ item.name ?? 'File deleted' }}</h2>
                        <p class="text-sm text-ink-soft">
                            {{ item.format.toUpperCase() }}, {{ plural(item.pageCount, 'page') }}, {{ money(item.amount, currency) }}
                        </p>
                    </div>
                    <div v-if="item.fileId" class="flex flex-wrap gap-3">
                        <BaseButton variant="secondary" @click="viewingKey = item.key"><Eye class="size-5" aria-hidden="true" /> Preview</BaseButton>
                        <template v-if="isPrinting">
                            <BaseButton
                                v-for="(_, part) in parts(item)"
                                :key="part"
                                :variant="opened.has(`${item.key}:${part}`) ? 'secondary' : 'primary'"
                                :busy="!!work || sending"
                                @click="print(item, part)"
                            >
                                <Printer class="size-5" aria-hidden="true" />
                                {{ partLabel(item, part) }}{{ opened.has(`${item.key}:${part}`) ? ' again' : '' }}
                            </BaseButton>
                        </template>
                    </div>
                    <p v-else-if="isPrinting" class="font-medium text-danger">Stop printing this file.</p>
                </div>
                <dl class="mt-5 flex flex-wrap gap-x-8 gap-y-3">
                    <div v-for="[name, value] in settings(item)" :key="name">
                        <dt class="text-sm text-ink-soft">{{ name }}</dt>
                        <dd class="font-medium">{{ value }}</dd>
                    </div>
                </dl>
                <p v-if="work?.key === item.key" class="mt-4 text-ink-soft" role="status">
                    {{ work.page ? `Preparing page ${work.page} of ${work.total}…` : 'Preparing…' }}
                </p>
                <p v-else-if="isPrinting && item.fileId" class="mt-4 text-sm text-ink-soft">
                    Paper size and pages are set for you. In the print dialog, choose {{ copies(item.options.copies) }},
                    {{ item.options.color_mode === 'bw' ? 'black and white' : 'colour' }} and
                    {{ item.options.sides === 'double' ? 'two-sided' : 'one-sided' }}.
                </p>
            </li>
        </ul>

        <PreviewDialog v-if="viewing" :key="viewing.fileId!" :item="viewing" :open-url="openUrl(viewing)" @close="viewingKey = null" />
    </AppLayout>
</template>
