<script setup lang="ts">
import { computed, useAttrs, useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label: string; error?: string; hint?: string }>();
const model = defineModel<string | null>();
const id = useId();
// A class positions the whole field; every other attribute belongs to the input.
const attrs = useAttrs();
const inputAttrs = computed(() => ({ ...attrs, class: undefined }));
</script>

<template>
    <div :class="$attrs.class">
        <label :for="id" class="mb-1.5 block text-sm font-medium">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            v-bind="inputAttrs"
            :aria-invalid="!!error"
            :aria-describedby="error || hint ? `${id}-note` : undefined"
            class="h-11 w-full rounded-xl border bg-white px-3.5 transition-colors read-only:bg-wash read-only:text-ink-soft"
            :class="error ? 'border-danger' : 'border-line'"
        />
        <p v-if="error || hint" :id="`${id}-note`" class="mt-1.5 text-sm" :class="error ? 'text-danger' : 'text-ink-soft'">
            {{ error || hint }}
        </p>
    </div>
</template>
