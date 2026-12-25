<script setup lang="ts">
import type { SharedProps } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage<SharedProps>();
</script>

<template>
    <div class="flex min-h-dvh flex-col">
        <header class="border-b border-line">
            <div class="mx-auto flex h-16 max-w-5xl items-center justify-between px-5">
                <Link href="/" class="flex items-center gap-2.5 text-lg font-semibold tracking-tight">
                    <img src="/favicon.svg" alt="" class="size-7" />
                    {{ page.props.appName }}
                </Link>
                <Link :href="page.props.user ? '/dashboard' : '/login'" class="font-medium text-ink-soft transition-colors hover:text-ink">
                    {{ page.props.user ? 'Dashboard' : 'Shop sign in' }}
                </Link>
            </div>
        </header>
        <main class="mx-auto w-full max-w-5xl flex-1 px-5 py-12 sm:py-20">
            <slot />
        </main>
        <footer class="mx-auto w-full max-w-5xl px-5 pb-6 text-sm text-ink-soft"><Link href="/privacy" class="inline-flex h-11 items-center hover:text-ink">Privacy</Link></footer>
    </div>
</template>
