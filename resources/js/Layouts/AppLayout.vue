<script setup lang="ts">
import NoticeBanner from '@/Components/NoticeBanner.vue';
import type { SharedProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { CircleUser, House, LogOut, Printer, QrCode, Store, Tag, Users } from 'lucide-vue-next';
import { computed, type Component } from 'vue';

defineProps<{ title: string; text?: string }>();
const page = usePage<SharedProps>();

const place = computed(() => {
    if (page.props.shop) return page.props.shop.name;
    return page.props.user?.role === 'master_admin' ? 'Platform administration' : page.props.appName;
});

const links = computed(() => {
    const { shop, user, permissions, isOwner } = page.props;
    const link = (href: string, label: string, icon: Component, exact = false) => ({
        href,
        label,
        icon,
        active: exact ? page.url === href : page.url.startsWith(href),
    });
    const account = link('/account', 'Your account', CircleUser);

    if (shop && permissions) {
        const base = `/shops/${shop.id}`;
        return [
            link(base, 'Home', House, true),
            link(`${base}/orders`, 'Orders', Printer),
            ...(permissions.includes('qr_codes.manage') ? [link(`${base}/qr-codes`, 'QR codes', QrCode)] : []),
            ...(permissions.includes('pricing.manage') ? [link(`${base}/pricing`, 'Pricing', Tag)] : []),
            ...(permissions.includes('employees.manage') ? [link(`${base}/employees`, 'Employees', Users)] : []),
            ...(isOwner ? [link(`${base}/profile`, 'Shop profile', Store)] : []),
            account,
        ];
    }
    if (user?.role === 'master_admin') {
        return [link('/admin', 'Overview', House, true), link('/admin/shops', 'Shops', Store), account];
    }
    return [link('/dashboard', 'Home', House, true), account];
});
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
        <aside class="border-b border-line bg-wash print:hidden lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col lg:border-r lg:border-b-0">
            <div class="flex items-center gap-2.5 px-5 pt-5 pb-3 font-semibold tracking-tight lg:pb-6">
                <img src="/favicon.svg" alt="" class="size-7" />
                <span class="truncate">{{ place }}</span>
            </div>
            <nav aria-label="Main" class="flex gap-1 overflow-x-auto px-3 pb-3 lg:flex-1 lg:flex-col">
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    :aria-current="link.active ? 'page' : undefined"
                    class="flex h-11 shrink-0 items-center gap-3 rounded-xl px-3 font-medium transition-colors"
                    :class="link.active ? 'bg-brand-wash text-brand-deep' : 'text-ink-soft hover:bg-white hover:text-ink'"
                >
                    <component :is="link.icon" class="size-5" aria-hidden="true" />
                    {{ link.label }}
                </Link>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="flex h-11 shrink-0 cursor-pointer items-center gap-3 rounded-xl px-3 font-medium text-ink-soft transition-colors hover:bg-white hover:text-ink lg:mt-auto"
                >
                    <LogOut class="size-5" aria-hidden="true" />
                    Sign out
                </Link>
            </nav>
        </aside>
        <main class="w-full max-w-5xl px-5 py-8 lg:px-10 lg:py-10">
            <header class="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-semibold tracking-tight">{{ title }}</h1>
                    <p v-if="text" class="mt-1.5 text-ink-soft">{{ text }}</p>
                </div>
                <slot name="action" />
            </header>
            <NoticeBanner />
            <slot />
        </main>
    </div>
</template>
