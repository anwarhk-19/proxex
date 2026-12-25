<script setup lang="ts">
import { computed, ref } from 'vue';

/** One series over time. The exact numbers are also in a table, for reading without a mouse. */
const props = defineProps<{
    title: string;
    points: { label: string; name: string; value: number }[];
    /** How a value is written in the tooltip and the table. */
    format: (value: number) => string;
    /** How a value is written on the axis. */
    tick: (value: number) => string;
    /** The smallest step the axis may use. */
    unit?: number;
}>();

const top = computed(() => Math.max(...props.points.map((point) => point.value)));
/** Round steps, such as 0, 20, 40, 60. */
const ticks = computed(() => {
    const rough = Math.max(top.value / 4, props.unit ?? 1);
    const size = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 5, 10].map((factor) => factor * size).find((value) => value >= rough)!;
    return Array.from({ length: Math.max(Math.ceil(top.value / step), 1) + 1 }, (_, index) => index * step);
});
const max = computed(() => ticks.value[ticks.value.length - 1]);
/** About six labels, always including the latest. Phones have room for half of them. */
const every = computed(() => Math.ceil(props.points.length / 6));
const isLabelled = (index: number, step = every.value) => (props.points.length - 1 - index) % step === 0;

const current = ref<number | null>(null);
const shown = computed(() => (current.value === null ? null : props.points[current.value]));
/** Keeps the tooltip inside the chart. */
const tooltipAt = computed(() => `clamp(4.5rem, ${(((current.value ?? 0) + 0.5) / props.points.length) * 100}%, 100% - 4.5rem)`);

function move(event: KeyboardEvent) {
    const last = props.points.length - 1;
    const from = current.value ?? last;
    const to = { ArrowLeft: from - 1, ArrowRight: from + 1, Home: 0, End: last }[event.key];
    if (to === undefined) return;
    event.preventDefault();
    current.value = Math.min(Math.max(to, 0), last);
}
</script>

<template>
    <figure>
        <figcaption class="mb-4 font-semibold">{{ title }}</figcaption>
        <div class="flex gap-3">
            <div class="relative h-48 w-12 shrink-0 text-right text-xs text-ink-soft tabular-nums" aria-hidden="true">
                <span v-for="value in ticks" :key="value" class="absolute right-0 translate-y-1/2" :style="{ bottom: `${(value / max) * 100}%` }">
                    {{ tick(value) }}
                </span>
            </div>
            <div class="min-w-0 flex-1">
                <div
                    class="relative h-48"
                    tabindex="0"
                    role="group"
                    :aria-label="`${title}. Use the arrow keys to read each value.`"
                    @keydown="move"
                    @focus="current ??= points.length - 1"
                    @blur="current = null"
                    @pointerleave="current = null"
                >
                    <span
                        v-for="value in ticks"
                        :key="value"
                        class="absolute inset-x-0 h-px bg-line"
                        :style="{ bottom: `${(value / max) * 100}%` }"
                    ></span>
                    <div class="absolute inset-0 flex">
                        <div
                            v-for="(point, index) in points"
                            :key="point.name"
                            class="flex h-full flex-1 items-end justify-center px-px"
                            @pointerenter="current = index"
                            @pointerdown="current = index"
                        >
                            <span
                                class="w-full max-w-6 rounded-t-[4px] transition-colors"
                                :class="current === index ? 'bg-brand-deep' : 'bg-brand'"
                                :style="{ height: `${(point.value / max) * 100}%`, minHeight: point.value ? '2px' : '0' }"
                            ></span>
                        </div>
                    </div>
                    <div
                        v-if="shown"
                        class="pointer-events-none absolute -top-3 -translate-x-1/2 rounded-lg bg-ink px-3 py-1.5 text-center text-sm whitespace-nowrap text-white shadow-lg"
                        :style="{ left: tooltipAt }"
                    >
                        <strong class="block font-semibold tabular-nums">{{ format(shown.value) }}</strong>{{ shown.name }}
                    </div>
                    <span class="sr-only" aria-live="polite">{{ shown ? `${shown.name}: ${format(shown.value)}` : '' }}</span>
                </div>
                <div class="mt-2 flex h-4 text-xs text-ink-soft" aria-hidden="true">
                    <span v-for="(point, index) in points" :key="point.name" class="relative flex-1">
                        <span v-if="isLabelled(index)" class="absolute left-1/2 -translate-x-1/2 whitespace-nowrap" :class="{ 'max-sm:hidden': !isLabelled(index, every * 2) }">{{ point.label }}</span>
                    </span>
                </div>
            </div>
        </div>
        <details class="mt-3 text-sm">
            <summary class="w-fit cursor-pointer py-1 text-ink-soft hover:text-ink">Show as table</summary>
            <div class="mt-2 max-h-64 overflow-y-auto rounded-xl border border-line">
                <table class="w-full text-left">
                    <tbody class="divide-y divide-line">
                        <tr v-for="point in [...points].reverse()" :key="point.name">
                            <th scope="row" class="px-4 py-2 font-normal text-ink-soft">{{ point.name }}</th>
                            <td class="px-4 py-2 text-right tabular-nums">{{ format(point.value) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </figure>
</template>
