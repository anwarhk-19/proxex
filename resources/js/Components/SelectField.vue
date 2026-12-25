<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; error?: string; hint?: string }>();
const model = defineModel<string>({ required: true });
const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="mb-1.5 block text-sm font-medium">{{ label }}</label>
        <select :id="id" v-model="model" :aria-invalid="!!error" class="h-11 w-full rounded-xl border border-line bg-white px-3">
            <slot />
        </select>
        <p v-if="error || hint" class="mt-1.5 text-sm" :class="error ? 'text-danger' : 'text-ink-soft'">{{ error || hint }}</p>
    </div>
</template>
