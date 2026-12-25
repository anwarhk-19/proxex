<script setup lang="ts">
import { labels } from '@/format';
import { useId } from 'vue';

defineProps<{ label: string; options: string[] }>();
const model = defineModel<string>({ required: true });
const name = useId();
</script>

<template>
    <fieldset>
        <legend class="mb-1.5 text-sm font-medium">{{ label }}</legend>
        <div class="flex gap-1 rounded-xl bg-wash p-1">
            <label
                v-for="option in options"
                :key="option"
                class="relative flex min-h-10 flex-1 cursor-pointer items-center justify-center rounded-lg px-2 text-center text-sm font-medium transition-colors has-checked:bg-white has-checked:text-brand-deep has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-brand"
            >
                <input v-model="model" type="radio" :name="name" :value="option" class="absolute inset-0 cursor-pointer opacity-0" />
                {{ labels[option] }}
            </label>
        </div>
    </fieldset>
</template>
