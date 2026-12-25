<script setup lang="ts">
import AdSlot from '@/Components/AdSlot.vue';
import BaseButton from '@/Components/BaseButton.vue';
import FileCard from '@/Components/FileCard.vue';
import NoticeBanner from '@/Components/NoticeBanner.vue';
import PreviewDialog from '@/Components/PreviewDialog.vue';
import { clock, describe, money, paymentState, plural } from '@/format';
import { refresh, send } from '@/http';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import { useLive } from '@/live';
import type { Ad, Choice, CustomerOrder, Live, OrderItem, Retention, ShopCard } from '@/types';
import { router } from '@inertiajs/vue3';
import { ShieldCheck, Upload } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';

const props = defineProps<{
    sessionId: string;
    sessionReference: string;
    card: ShopCard;
    branch: string | null;
    message: string | null;
    isOpen: boolean;
    currency: string;
    live: Live | null;
    retention: Retention;
    limits: { fileBytes: number; files: number; copies: number };
    choices: Choice[];
    ad: Ad | null;
    draft: CustomerOrder | null;
    orders: CustomerOrder[];
}>();

const base = `/print/${props.sessionId}`;
// Keeps order status and expired files up to date while the page is open.
useLive(props.live, () => router.reload({ only: ['draft', 'orders', 'isOpen'] }), 15);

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
        cancelled: 'The shop cancelled this order. Your files are still deleted on time, or you can delete them now.',
        expired: 'Not printed in time, so the files were removed. Upload them again to print.',
        deleted: 'You deleted the files, so this order was cancelled.',
    })[order.status];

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
            <p v-if="order.payment === 'unpaid' && order.isPayable" class="mt-1 text-ink-soft">Not paid yet. You pay at the counter.</p>
            <p v-else-if="!['unpaid', 'free'].includes(order.payment)" class="mt-1 text-ink-soft">{{ paymentState[order.payment] }}.</p>
            <p v-if="order.deadline && ['pending', 'accepted'].includes(order.status)" class="mt-1 text-sm text-ink-soft">
                Show this number at the counter. If it isn’t printed by {{ clock(order.deadline) }}, the files are deleted.
            </p>
            <ul class="mt-4 divide-y divide-line border-t border-line">
                <li v-for="item in order.items" :key="item.key" class="flex items-center justify-between gap-3 pt-3 not-last:pb-3">
                    <div class="min-w-0">
                        <p class="break-words" :class="{ 'text-ink-soft': !item.fileId }">{{ item.name ?? (item.isErased ? 'File deleted' : 'File being deleted') }}</p>
                        <p class="text-sm text-ink-soft">{{ describe(item) }}</p>
                    </div>
                    <div v-if="item.fileId" class="flex shrink-0 gap-4 font-medium">
                        <button type="button" class="min-h-11 text-brand" @click="viewing = item">Preview</button>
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
                    @preview="viewing = item"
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
        <AdSlot :ad="ad" />
        <p class="mt-5 text-center text-sm text-ink-soft">Session {{ sessionReference }}</p>

        <PreviewDialog v-if="viewing?.fileId" :key="viewing.fileId" :item="viewing" :open-url="`${base}/files/${viewing.fileId}/preview`" @close="viewing = null" />
    </CustomerLayout>
</template>
