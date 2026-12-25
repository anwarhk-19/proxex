<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

const appName = usePage<{ appName: string }>().props.appName;
</script>

<template>
    <div class="flex min-h-dvh flex-col">
        <header class="border-b border-line">
            <div class="mx-auto flex h-16 max-w-5xl items-center px-5">
                <Link href="/" class="flex items-center gap-2.5 text-lg font-semibold tracking-tight">
                    <img src="/favicon.svg" alt="" class="size-7" />
                    {{ appName }}
                </Link>
            </div>
        </header>
        <main class="mx-auto w-full max-w-5xl flex-1 px-5 py-12 sm:py-20">
            <slot />
        </main>
    </div>
</template>
