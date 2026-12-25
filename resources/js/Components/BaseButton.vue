<script setup lang="ts">
withDefaults(defineProps<{ variant?: 'primary' | 'secondary' | 'danger'; type?: 'button' | 'submit'; busy?: boolean }>(), {
    variant: 'primary',
    type: 'button',
    busy: false,
});

const styles = {
    primary: 'bg-brand text-white hover:bg-brand-deep',
    secondary: 'border border-line bg-white hover:bg-wash',
    danger: 'border border-line bg-white text-danger hover:bg-danger-wash',
};
</script>

<template>
    <button
        :type="type"
        :disabled="busy"
        class="inline-flex h-11 items-center justify-center gap-2 rounded-xl px-5 font-medium whitespace-nowrap transition-colors disabled:cursor-wait disabled:opacity-60"
        :class="styles[variant]"
    >
        <slot />
    </button>
</template>
