<script setup lang="ts">
import NoticeBanner from '@/Components/NoticeBanner.vue';
import { plural } from '@/format';
import { useRefresh } from '@/refresh';
import { chime } from '@/sound';
import type { SharedProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { LogOut, Printer, QrCode, Settings } from 'lucide-vue-next';
import { computed, watch } from 'vue';

/** `live` names the page data to fetch again every few seconds. */
const props = withDefaults(defineProps<{ title: string; text?: string; live?: string[] }>(), { text: undefined, live: () => [] });
const page = usePage<SharedProps>();

useRefresh(['waiting', 'deletionProblems', ...props.live], 5);
watch(
    () => page.props.waiting ?? 0,
    (now, before) => now > before && chime(),
);

const links = computed(() =>
    [
        { href: '/orders', label: 'Orders', icon: Printer },
        { href: '/qr-code', label: 'QR code', icon: QrCode },
        { href: '/settings', label: 'Settings', icon: Settings },
    ].map((link) => ({ ...link, active: page.url.startsWith(link.href) })),
);
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh">
        <header class="border-b border-line print:hidden">
            <div class="mx-auto flex max-w-4xl flex-wrap items-center gap-x-6 px-5 pt-3 sm:py-3">
                <Link href="/orders" class="flex h-11 min-w-0 flex-1 items-center gap-2.5 font-semibold tracking-tight">
                    <img src="/favicon.svg" alt="" class="size-7" />
                    <span class="truncate">{{ page.props.shop?.name }}</span>
                </Link>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="flex h-11 cursor-pointer items-center gap-2 font-medium text-ink-soft transition-colors hover:text-ink sm:order-last"
                >
                    <LogOut class="size-5" aria-hidden="true" /> Sign out
                </Link>
                <nav aria-label="Main" class="flex w-full gap-1 pb-2 sm:mx-0 sm:w-auto sm:pb-0">
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        :aria-current="link.active ? 'page' : undefined"
                        class="flex h-11 flex-1 items-center justify-center gap-2 rounded-xl px-3 font-medium whitespace-nowrap transition-colors"
                        :class="link.active ? 'bg-brand-wash text-brand-deep' : 'text-ink-soft hover:bg-wash hover:text-ink'"
                    >
                        <component :is="link.icon" class="hidden size-5 sm:block" aria-hidden="true" />
                        {{ link.label }}
                        <span
                            v-if="link.href === '/orders' && page.props.waiting"
                            class="rounded-full bg-brand px-2 py-0.5 text-xs font-semibold text-white tabular-nums"
                        >
                            {{ page.props.waiting }}<span class="sr-only"> waiting</span>
                        </span>
                    </Link>
                </nav>
            </div>
        </header>
        <main class="mx-auto w-full max-w-4xl px-5 py-8">
            <p v-if="page.props.deletionProblems" role="alert" class="mb-6 rounded-xl bg-danger-wash px-4 py-3 text-danger">
                {{ plural(page.props.deletionProblems, 'file') }} could not be deleted on time. Nobody can open
                {{ page.props.deletionProblems === 1 ? 'it' : 'them' }}, and deletion is tried again every minute. Check that the server is working.
            </p>
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-semibold tracking-tight">{{ title }}</h1>
                    <p v-if="text" class="mt-1.5 text-ink-soft">{{ text }}</p>
                </div>
                <slot name="action" />
            </div>
            <NoticeBanner />
            <slot />
        </main>
    </div>
</template>
