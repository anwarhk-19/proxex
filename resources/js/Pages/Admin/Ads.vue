<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import SelectField from '@/Components/SelectField.vue';
import TextField from '@/Components/TextField.vue';
import { plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface AdminAd {
    id: string;
    kind: 'banner' | 'network';
    name: string;
    image: string | null;
    alt: string | null;
    link: string | null;
    code: string | null;
    size: string;
    startsOn: string;
    endsOn: string | null;
    isActive: boolean;
    isRunning: boolean;
    shops: string[];
    views: number;
    clicks: number;
}
const props = defineProps<{
    ads: AdminAd[];
    shops: { id: string; name: string }[];
    today: string;
    networks: { google_publisher: string | null; google_slot: string | null; ads_txt: string | null };
}>();

const dialog = ref<HTMLDialogElement>();
const editing = ref<AdminAd | null>(null);
const everywhere = ref(true);
const picked = ref<HTMLInputElement>();
const form = useForm({
    kind: 'banner' as string,
    name: '',
    image: null as File | null,
    alt_text: '',
    link_url: '',
    code: '',
    size: '320x100',
    starts_on: '',
    ends_on: '',
    is_active: true,
    shops: [] as string[],
});
const isBanner = computed(() => form.kind === 'banner');

function open(ad: AdminAd | null) {
    editing.value = ad;
    form.clearErrors();
    Object.assign(form, {
        kind: ad?.kind ?? 'banner',
        name: ad?.name ?? '',
        image: null,
        alt_text: ad?.alt ?? '',
        link_url: ad?.link ?? '',
        code: ad?.code ?? '',
        size: ad?.kind === 'network' ? ad.size : '320x100',
        starts_on: ad?.startsOn ?? props.today,
        ends_on: ad?.endsOn ?? '',
        is_active: ad?.isActive ?? true,
        shops: [...(ad?.shops ?? [])],
    });
    everywhere.value = !form.shops.length;
    if (picked.value) picked.value.value = '';
    dialog.value?.showModal();
}
const shopError = ref('');
function save() {
    shopError.value = everywhere.value || form.shops.length ? '' : 'Choose at least one shop.';
    if (shopError.value) return;
    const shared = ['name', 'starts_on', 'ends_on'] as const;
    form.transform((data) => ({
        ...Object.fromEntries(shared.map((key) => [key, data[key]])),
        ...(editing.value ? { _method: 'put' } : { kind: data.kind }),
        ...(isBanner.value
            ? { image: data.image, alt_text: data.alt_text, link_url: data.link_url }
            : { code: data.code, size: data.size }),
        // Sent with a file, so the values travel as text.
        is_active: data.is_active ? 1 : 0,
        shops: everywhere.value ? [] : data.shops,
    })).post(editing.value ? `/admin/ads/${editing.value.id}` : '/admin/ads', { preserveScroll: true, onSuccess: () => dialog.value?.close() });
}

const count = new Intl.NumberFormat();
const day = (date: string) => new Date(`${date}T00:00:00Z`).toLocaleDateString(undefined, { dateStyle: 'medium', timeZone: 'UTC' });
const state = (ad: AdminAd) => {
    if (ad.isRunning) return ad.endsOn ? `Running until ${day(ad.endsOn)}` : 'Running';
    if (!ad.isActive) return 'Paused';
    return ad.startsOn > props.today ? `Starts ${day(ad.startsOn)}` : 'Ended';
};
const places = (ad: AdminAd) => (ad.shops.length ? plural(ad.shops.length, 'shop') : 'All shops');

const networks = useForm({
    google_publisher: props.networks.google_publisher ?? '',
    google_slot: props.networks.google_slot ?? '',
    ads_txt: props.networks.ads_txt ?? '',
});
</script>

<template>
    <AppLayout title="Ads" text="Each page shows one small ad at most, below everything the customer needs.">
        <template #action><BaseButton @click="open(null)">Add ad</BaseButton></template>

        <p v-if="!ads.length" class="mb-10 rounded-2xl bg-wash p-6 text-ink-soft">No ads yet.</p>
        <ul v-else class="mb-10 divide-y divide-line rounded-2xl border border-line">
            <li v-for="ad in ads" :key="ad.id" class="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4">
                <img v-if="ad.image" :src="ad.image" alt="" class="h-12 w-28 rounded-lg object-contain" />
                <span v-else class="grid h-12 w-28 place-items-center rounded-lg bg-wash text-sm text-ink-soft">Network</span>
                <div class="min-w-48 flex-1" :class="{ 'text-ink-soft': !ad.isRunning }">
                    <p class="font-semibold">{{ ad.name }}</p>
                    <p class="text-ink-soft">{{ state(ad) }}, {{ places(ad).toLowerCase() }}</p>
                </div>
                <p class="text-ink-soft tabular-nums">
                    {{ count.format(ad.views) }} {{ ad.views === 1 ? 'view' : 'views' }}<template v-if="ad.kind === 'banner'"
                        >, {{ count.format(ad.clicks) }} {{ ad.clicks === 1 ? 'click' : 'clicks' }}</template
                    >
                    <span class="block text-sm">last 30 days</span>
                </p>
                <button type="button" class="min-h-11 font-medium text-brand" @click="open(ad)">Edit</button>
            </li>
        </ul>

        <form class="max-w-2xl space-y-5" @submit.prevent="networks.put('/admin/ads/networks', { preserveScroll: true })">
            <div>
                <h2 class="text-lg font-semibold">Google ads</h2>
                <p class="mt-1 text-ink-soft">
                    Shown on the home page and after a customer finishes, never on pages with documents. Google’s code can’t be sealed off from the page
                    it is on. In AdSense, keep “Auto ads” off, or Google adds more ads by itself.
                </p>
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <TextField v-model="networks.google_publisher" label="Publisher ID" placeholder="ca-pub-1234567890123456" :error="networks.errors.google_publisher" />
                <TextField v-model="networks.google_slot" label="Ad unit number" placeholder="1234567890" :error="networks.errors.google_slot" />
            </div>
            <div>
                <label for="ads-txt" class="mb-1.5 block text-sm font-medium">Lines for ads.txt from other networks (optional)</label>
                <textarea id="ads-txt" v-model="networks.ads_txt" rows="3" class="w-full rounded-xl border border-line p-3.5 font-mono text-sm"></textarea>
                <p class="mt-1 text-sm" :class="networks.errors.ads_txt ? 'text-danger' : 'text-ink-soft'">
                    {{ networks.errors.ads_txt ?? 'Google’s own line is added for you.' }}
                </p>
            </div>
            <BaseButton type="submit" :busy="networks.processing">Save networks</BaseButton>
        </form>

        <dialog ref="dialog" aria-labelledby="ad-title" class="m-auto w-[min(34rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8">
            <h2 id="ad-title" class="text-xl font-semibold tracking-tight">{{ editing ? 'Edit ad' : 'Add ad' }}</h2>
            <form class="mt-6 space-y-5" @submit.prevent="save">
                <SelectField v-if="!editing" v-model="form.kind" label="Type" :error="form.errors.kind">
                    <option value="banner">My own banner</option>
                    <option value="network">Code from an ad network</option>
                </SelectField>
                <TextField v-model="form.name" label="Name (only you see it)" required maxlength="100" :error="form.errors.name" />

                <template v-if="isBanner">
                    <div>
                        <label for="ad-image" class="mb-1.5 block text-sm font-medium">{{ editing ? 'New image (optional)' : 'Image' }}</label>
                        <input
                            id="ad-image"
                            ref="picked"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="w-full text-ink-soft file:mr-3 file:h-11 file:rounded-xl file:border file:border-solid file:border-line file:bg-white file:px-4 file:font-medium file:text-ink"
                            @change="form.image = ($event.target as HTMLInputElement).files?.[0] ?? null"
                        />
                        <p class="mt-1.5 text-sm" :class="form.errors.image ? 'text-danger' : 'text-ink-soft'">
                            {{ form.errors.image ?? 'A wide PNG, JPG or WebP, such as 960 × 300. Animations become a still picture.' }}
                        </p>
                    </div>
                    <TextField v-model="form.alt_text" label="What the image says" required maxlength="150" hint="Read aloud to people who can’t see it." :error="form.errors.alt_text" />
                    <TextField v-model="form.link_url" label="Link" type="url" required placeholder="https://" :error="form.errors.link_url" />
                </template>
                <template v-else>
                    <div>
                        <label for="ad-code" class="mb-1.5 block text-sm font-medium">Code from the network</label>
                        <textarea id="ad-code" v-model="form.code" required rows="5" spellcheck="false" class="w-full rounded-xl border border-line p-3.5 font-mono text-sm"></textarea>
                        <p class="mt-1 text-sm" :class="form.errors.code ? 'text-danger' : 'text-ink-soft'">
                            {{ form.errors.code ?? 'Runs in a sealed frame that can’t see the page or any file. Don’t use Google code here: Google doesn’t allow frames.' }}
                        </p>
                    </div>
                    <SelectField v-model="form.size" label="Size" :error="form.errors.size">
                        <option value="320x50">320 × 50</option>
                        <option value="320x100">320 × 100</option>
                        <option value="300x250">300 × 250</option>
                    </SelectField>
                </template>

                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField v-model="form.starts_on" label="First day" type="date" required :error="form.errors.starts_on" />
                    <TextField v-model="form.ends_on" label="Last day (optional)" type="date" :error="form.errors.ends_on" />
                </div>
                <fieldset>
                    <legend class="mb-1 text-sm font-medium">Where</legend>
                    <label class="flex min-h-10 items-center gap-2.5"><input v-model="everywhere" type="checkbox" class="size-4 accent-brand" /> All shops</label>
                    <div v-if="!everywhere" class="max-h-44 overflow-y-auto rounded-xl border border-line px-3.5 py-1.5">
                        <label v-for="shop in shops" :key="shop.id" class="flex min-h-10 items-center gap-2.5">
                            <input v-model="form.shops" type="checkbox" :value="shop.id" class="size-4 accent-brand" /> {{ shop.name }}
                        </label>
                    </div>
                    <p v-if="shopError" class="mt-1.5 text-sm text-danger">{{ shopError }}</p>
                </fieldset>
                <label class="flex min-h-10 items-center gap-2.5"><input v-model="form.is_active" type="checkbox" class="size-4 accent-brand" /> Show this ad</label>
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="dialog?.close()">Close</BaseButton>
                    <BaseButton type="submit" :busy="form.processing">Save ad</BaseButton>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
