<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import DocumentViewer from '@/Components/DocumentViewer.vue';
import FileCard from '@/Components/FileCard.vue';
import NoticeBanner from '@/Components/NoticeBanner.vue';
import { clock, labels, money, plural } from '@/format';
import { refresh, send } from '@/http';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import type { Choice, CustomerOrder, OrderItem, Retention, ShopCard } from '@/types';
import { router, usePoll } from '@inertiajs/vue3';
import { ShieldCheck, Upload, X } from 'lucide-vue-next';
import { computed, nextTick, reactive, ref } from 'vue';

const props = defineProps<{
    sessionId: string;
    sessionReference: string;
    card: ShopCard;
    branch: string | null;
    message: string | null;
    isOpen: boolean;
    currency: string;
    retention: Retention;
    limits: { fileBytes: number; files: number; copies: number };
    choices: Choice[];
    draft: CustomerOrder | null;
    orders: CustomerOrder[];
}>();

const base = `/print/${props.sessionId}`;
// Keeps order status and expired files up to date while the page is open.
usePoll(15000, { only: ['draft', 'orders', 'isOpen'] });

const picker = ref<HTMLInputElement>();
const uploading = ref<{ name: string; percent: number; left: number } | null>(null);
const uploadErrors = ref<string[]>([]);

async function add(files: File[]) {
    if (uploading.value || !files.length) return;
    uploadErrors.value = [];
    const megabytes = Math.floor(props.limits.fileBytes / 1024 / 1024);

    for (const [index, file] of files.entries()) {
        if (file.size > props.limits.fileBytes) {
            uploadErrors.value.push(`${file.name}: this file is too large. The limit is ${megabytes} MB.`);
            continue;
        }
        uploading.value = { name: file.name, percent: 0, left: files.length - index - 1 };
        const form = new FormData();
        form.append('file', file);
        const errors = await send('POST', `${base}/files`, form, (percent) => {
            if (uploading.value) uploading.value.percent = percent;
        });
        if (Object.keys(errors).length) uploadErrors.value.push(`${file.name}: ${Object.values(errors)[0]}`);
        else await refresh(['draft', 'isOpen']);
    }
    uploading.value = null;
}

function pick(event: Event) {
    const input = event.target as HTMLInputElement;
    void add([...(input.files ?? [])]);
    input.value = '';
}

const viewing = ref<OrderItem | null>(null);
const viewer = ref<HTMLDialogElement>();
async function preview(item: OrderItem) {
    viewing.value = item;
    await nextTick();
    viewer.value?.showModal();
}

function remove(item: OrderItem) {
    if (window.confirm(`Delete ${item.name}? This can’t be undone.`)) router.delete(`${base}/files/${item.fileId}`, { preserveScroll: true });
}

function leave() {
    if (window.confirm('Delete all your files and leave? Orders that aren’t printed yet are cancelled.')) router.delete(base);
}

// Files whose options are still being saved, or were refused.
const unsaved = reactive(new Set<string>());
const waiting = computed(() => props.draft?.items.some((item) => unsaved.has(item.key)) ?? false);
const sending = ref(false);
const orderError = ref('');
const submit = () =>
    router.post(
        `${base}/order`,
        { total: props.draft!.total },
        {
            onStart: () => (sending.value = true),
            onError: (errors) => (orderError.value = Object.values(errors)[0]),
            onSuccess: () => {
                orderError.value = '';
                uploadErrors.value = [];
                window.scrollTo({ top: 0 });
            },
            onFinish: () => (sending.value = false),
        },
    );

const statusText = (order: CustomerOrder) =>
    ({
        uploaded: '',
        pending: 'Sent. Waiting for the shop.',
        accepted: 'Accepted by the shop.',
        printing: 'Printing now.',
        completed: 'Printed. Collect it at the counter.',
        failed: 'Printing failed. Please ask at the counter.',
        cancelled: 'Cancelled.',
        expired: 'Not printed in time, so the files were removed. Upload them again to print.',
        deleted: 'You deleted the files, so this order was cancelled.',
    })[order.status];

const describe = (item: OrderItem) =>
    [
        labels[item.options.paper_size],
        labels[item.options.color_mode],
        labels[item.options.sides],
        item.options.copies === 1 ? '1 copy' : `${item.options.copies} copies`,
        item.options.page_selection && `pages ${item.options.page_selection}`,
    ]
        .filter(Boolean)
        .join(', ');

const hasFiles = computed(() => [props.draft, ...props.orders].some((order) => order?.items.some((item) => item.fileId)));
</script>

<template>
    <CustomerLayout :card="card" :branch="branch">
        <NoticeBanner />
        <p v-if="message" class="mb-5 rounded-xl bg-wash px-4 py-3">{{ message }}</p>

        <section v-for="order in orders" :key="order.reference" class="mb-5 rounded-2xl border border-line p-5">
            <div class="flex items-baseline justify-between gap-4">
                <h2 class="text-lg font-semibold tabular-nums">{{ order.reference }}</h2>
                <p class="font-semibold tabular-nums">{{ money(order.total, currency) }}</p>
            </div>
            <p class="mt-1" role="status">{{ statusText(order) }}</p>
            <p v-if="order.deadline && ['pending', 'accepted'].includes(order.status)" class="mt-1 text-sm text-ink-soft">
                Show this number at the counter. If it isn’t printed by {{ clock(order.deadline) }}, the files are deleted.
            </p>
            <ul class="mt-4 divide-y divide-line border-t border-line">
                <li v-for="item in order.items" :key="item.key" class="flex items-center justify-between gap-3 pt-3 not-last:pb-3">
                    <div class="min-w-0">
                        <p class="break-words" :class="{ 'text-ink-soft': !item.fileId }">{{ item.name ?? 'File deleted' }}</p>
                        <p class="text-sm text-ink-soft">{{ describe(item) }}</p>
                    </div>
                    <div v-if="item.fileId" class="flex shrink-0 gap-4 font-medium">
                        <button type="button" class="min-h-11 text-brand" @click="preview(item)">Preview</button>
                        <button type="button" class="min-h-11 text-danger" @click="remove(item)">Delete</button>
                    </div>
                </li>
            </ul>
        </section>

        <p v-if="!isOpen" class="mb-5 rounded-2xl border border-line p-5">This shop isn’t taking new orders right now. Please ask at the counter.</p>
        <template v-else>
            <input
                ref="picker"
                type="file"
                multiple
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                class="sr-only"
                tabindex="-1"
                aria-label="Files to print"
                @change="pick"
            />
            <button
                type="button"
                class="flex w-full flex-col items-center rounded-2xl px-5 text-center transition-colors disabled:cursor-wait"
                :class="draft ? 'border border-line py-5 hover:bg-wash' : 'bg-brand py-10 text-white hover:bg-brand-deep'"
                :disabled="!!uploading"
                @click="picker?.click()"
                @dragover.prevent
                @drop.prevent="add([...($event.dataTransfer?.files ?? [])])"
            >
                <Upload class="size-7" :class="{ 'text-brand': draft }" aria-hidden="true" />
                <span class="mt-2.5 text-lg font-semibold">{{ draft || orders.length ? 'Add more files' : 'Choose files to print' }}</span>
                <span class="mt-0.5 text-sm" :class="draft ? 'text-ink-soft' : 'text-white/85'">
                    PDF, JPG or PNG, up to {{ Math.floor(limits.fileBytes / 1024 / 1024) }} MB each
                </span>
            </button>
        </template>

        <div v-if="uploading" class="mt-4" role="status">
            <p class="truncate text-sm">
                {{ uploading.percent < 100 ? `Uploading ${uploading.name}` : `Checking ${uploading.name}` }}
                <span v-if="uploading.left" class="text-ink-soft">({{ uploading.left }} more)</span>
            </p>
            <progress class="mt-2 h-1.5 w-full accent-brand" max="100" :value="uploading.percent" aria-label="Upload progress" />
        </div>
        <ul v-if="uploadErrors.length" class="mt-4 space-y-1 rounded-xl bg-danger-wash px-4 py-3 text-danger" role="alert">
            <li v-for="error in uploadErrors" :key="error" class="break-words">{{ error }}</li>
        </ul>

        <template v-if="draft">
            <ul class="mt-5 space-y-4">
                <FileCard
                    v-for="item in draft.items"
                    :key="item.key"
                    :item="item"
                    :base="base"
                    :choices="choices"
                    :currency="currency"
                    :max-copies="limits.copies"
                    @preview="preview(item)"
                    @remove="remove(item)"
                    @ready="$event ? unsaved.delete(item.key) : unsaved.add(item.key)"
                />
            </ul>

            <section class="mt-6 rounded-2xl bg-wash p-5">
                <h2 class="sr-only">Estimated price</h2>
                <dl class="space-y-1.5 tabular-nums">
                    <div class="flex justify-between"><dt>Printing</dt><dd>{{ money(draft.subtotal, currency) }}</dd></div>
                    <div v-if="draft.fee" class="flex justify-between"><dt>Service fee</dt><dd>{{ money(draft.fee, currency) }}</dd></div>
                    <div v-if="draft.tax" class="flex justify-between"><dt>Tax</dt><dd>{{ money(draft.tax, currency) }}</dd></div>
                    <div class="flex justify-between pt-1.5 text-lg font-semibold">
                        <dt>Estimated total</dt><dd>{{ money(draft.total, currency) }}</dd>
                    </div>
                </dl>
                <p v-if="orderError" class="mt-3 text-danger" role="alert">{{ orderError }}</p>
                <BaseButton class="mt-4 w-full" :busy="sending" :disabled="sending || waiting || !!uploading" @click="submit">Send to the shop</BaseButton>
                <p class="mt-2.5 text-center text-sm text-ink-soft">You pay at the shop.</p>
            </section>
        </template>

        <section class="mt-6 flex gap-3.5 rounded-2xl border border-line p-5">
            <ShieldCheck class="mt-0.5 size-6 shrink-0 text-brand" aria-hidden="true" />
            <div class="text-ink-soft">
                <h2 class="font-semibold text-ink">Your files stay private</h2>
                <p class="mt-1">
                    They are encrypted, and deleted {{ plural(retention.afterPrint, 'minute') }} after printing or
                    {{ retention.unprinted }} minutes after upload if they aren’t printed. The shop can view and print them but has no
                    download button. You can delete them here at any time.
                </p>
                <button v-if="hasFiles" type="button" class="mt-2 min-h-11 font-medium text-danger" @click="leave">
                    Delete everything and leave
                </button>
            </div>
        </section>
        <p class="mt-5 text-center text-sm text-ink-soft">Session {{ sessionReference }}</p>

        <dialog
            ref="viewer"
            aria-label="Preview"
            class="m-auto h-[92dvh] w-[min(56rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl text-ink backdrop:bg-ink/60"
            @close="viewing = null"
        >
            <div v-if="viewing" class="flex h-full flex-col">
                <div class="flex items-center justify-between gap-3 border-b border-line py-2 pr-2 pl-4">
                    <p class="truncate font-medium">{{ viewing.name }}</p>
                    <button type="button" class="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-wash" aria-label="Close" @click="viewer?.close()">
                        <X class="size-5" />
                    </button>
                </div>
                <DocumentViewer class="min-h-0 flex-1" :preview-url="`${base}/files/${viewing.fileId}/preview`" :format="viewing.format" />
            </div>
        </dialog>
    </CustomerLayout>
</template>
