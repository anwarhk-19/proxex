<script setup lang="ts">
import ChoiceGroup from '@/Components/ChoiceGroup.vue';
import TextField from '@/Components/TextField.vue';
import { clock, money, plural } from '@/format';
import { refresh, send } from '@/http';
import type { Choice, OrderItem } from '@/types';
import { Eye, FileText, Image, Trash2 } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps<{ item: OrderItem; base: string; choices: Choice[]; currency: string; maxCopies: number }>();
const emit = defineEmits<{ preview: []; remove: []; ready: [ready: boolean] }>();

const options = reactive({ ...props.item.options });
const errors = ref<Record<string, string>>({});

const offered = (key: 'paper_size' | 'color_mode' | 'sides') => [...new Set(props.choices.map((choice) => choice[key]))];
const papers = computed(() => offered('paper_size'));
const colours = computed(() => offered('color_mode'));
const sides = computed(() => offered('sides'));

/** Keeps what was just chosen, and moves the rest to something the shop offers with it. */
function fit(changed: 'paper_size' | 'color_mode' | 'sides') {
    const keys = ['paper_size', 'color_mode', 'sides'] as const;
    const score = (choice: Choice) => keys.reduce((sum, key) => sum + (choice[key] === options[key] ? (key === changed ? 10 : 1) : 0), 0);
    const best = [...props.choices].sort((a, b) => score(b) - score(a))[0];
    if (best) Object.assign(options, { paper_size: best.paper_size, color_mode: best.color_mode, sides: best.sides });
}

let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;
/** The order can't be sent until the newest choice is saved and accepted. */
function save(delay = 0) {
    clearTimeout(timer);
    const attempt = ++latest;
    emit('ready', false);
    timer = setTimeout(async () => {
        const failed = await send('PUT', `${props.base}/files/${props.item.fileId}`, options);
        if (attempt !== latest) return;
        errors.value = failed;
        await refresh(['draft']);
        if (attempt === latest) emit('ready', Object.keys(failed).length === 0);
    }, delay);
}

for (const key of ['paper_size', 'color_mode', 'sides'] as const) {
    watch(
        () => options[key],
        () => {
            fit(key);
            save();
        },
    );
}
watch(() => options.orientation, () => save());

function setCopies(value: number) {
    options.copies = Math.min(props.maxCopies, Math.max(1, Math.round(value) || 1));
    save(300);
}
</script>

<template>
    <li class="rounded-2xl border border-line p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <component :is="item.format === 'pdf' ? FileText : Image" class="mt-0.5 size-6 shrink-0 text-brand" aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <p class="font-medium break-words">{{ item.name ?? 'This file has expired' }}</p>
                <p class="text-sm text-ink-soft">
                    {{ plural(item.pageCount, 'page') }}<template v-if="item.expiresAt">, deleted at {{ clock(item.expiresAt) }}</template>
                </p>
            </div>
            <p class="font-semibold tabular-nums">{{ money(item.amount, currency) }}</p>
        </div>

        <template v-if="item.fileId">
            <div class="mt-4 space-y-4">
                <ChoiceGroup v-if="colours.length > 1" v-model="options.color_mode" label="Colour" :options="colours" />
                <ChoiceGroup v-if="papers.length > 1" v-model="options.paper_size" label="Paper" :options="papers" />
                <ChoiceGroup v-if="sides.length > 1" v-model="options.sides" label="Sides" :options="sides" />
                <ChoiceGroup v-model="options.orientation" label="Orientation" :options="['portrait', 'landscape']" />
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label :for="`copies-${item.key}`" class="mb-1.5 block text-sm font-medium">Copies</label>
                        <div class="flex h-11 rounded-xl border border-line">
                            <button type="button" class="w-11 text-xl" aria-label="Fewer copies" @click="setCopies(options.copies - 1)">−</button>
                            <input
                                :id="`copies-${item.key}`"
                                :value="options.copies"
                                inputmode="numeric"
                                class="w-full min-w-0 text-center tabular-nums"
                                @change="setCopies(Number(($event.target as HTMLInputElement).value))"
                            />
                            <button type="button" class="w-11 text-xl" aria-label="More copies" @click="setCopies(options.copies + 1)">+</button>
                        </div>
                        <p v-if="errors.copies" class="mt-1.5 text-sm text-danger">{{ errors.copies }}</p>
                    </div>
                    <TextField
                        v-if="item.pageCount > 1"
                        v-model="options.page_selection"
                        label="Pages"
                        placeholder="All"
                        hint="Such as 1-3, 5"
                        :error="errors.page_selection"
                        @change="save()"
                    />
                </div>
                <p v-if="errors.options || errors.request" class="text-sm text-danger">{{ errors.options ?? errors.request }}</p>
            </div>
        </template>

        <div class="mt-4 flex gap-2">
            <button
                v-if="item.fileId"
                type="button"
                class="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl border border-line font-medium transition-colors hover:bg-wash"
                @click="emit('preview')"
            >
                <Eye class="size-5" aria-hidden="true" /> Preview
            </button>
            <button
                v-if="item.fileId"
                type="button"
                class="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-xl border border-line font-medium text-danger transition-colors hover:bg-danger-wash"
                @click="emit('remove')"
            >
                <Trash2 class="size-5" aria-hidden="true" /> Delete
            </button>
        </div>
    </li>
</template>
