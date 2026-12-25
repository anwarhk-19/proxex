<script setup lang="ts">
import NoticeBanner from '@/Components/NoticeBanner.vue';
import { useLive } from '@/live';
import { chime } from '@/sound';
import type { SharedProps } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { BellRing, CircleUser, CreditCard, House, LogOut, Megaphone, Printer, QrCode, ScrollText, Settings2, ShieldCheck, Store, Tag, Trash2, Users, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, type Component } from 'vue';

const props = withDefaults(
    defineProps<{
        title: string;
        text?: string;
        /** Page data to fetch again when an order changes. */
        live?: string[];
        /** How often to refresh without a live connection. */
        everySeconds?: number;
    }>(),
    { text: undefined, live: () => [], everySeconds: 10 },
);
const page = usePage<SharedProps>();

const arrived = ref<{ id: string; reference: string } | null>(null);
let hide: ReturnType<typeof setTimeout> | undefined;

if (page.props.shop) {
    useLive(
        page.props.live,
        (changes) => {
            const order = changes.findLast((change) => change.isNew);
            if (order) {
                arrived.value = order;
                clearTimeout(hide);
                hide = setTimeout(() => (arrived.value = null), 10000);
                chime();
            }
            router.reload({ only: ['newOrders', ...props.live] });
        },
        props.everySeconds,
    );
}
onBeforeUnmount(() => clearTimeout(hide));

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
            link(base, 'Overview', House, true),
            link(`${base}/orders`, 'Orders', Printer),
            ...(permissions.includes('qr_codes.manage') ? [link(`${base}/qr-codes`, 'QR codes', QrCode)] : []),
            ...(permissions.includes('printers.manage') ? [link(`${base}/printers`, 'Printers', Settings2)] : []),
            ...(permissions.includes('pricing.manage') ? [link(`${base}/pricing`, 'Pricing', Tag)] : []),
            ...(permissions.includes('employees.manage') ? [link(`${base}/employees`, 'Employees', Users)] : []),
            ...(isOwner ? [link(`${base}/profile`, 'Shop profile', Store)] : []),
            account,
        ];
    }
    if (user?.role === 'master_admin') {
        return [
            link('/admin', 'Overview', House, true),
            link('/admin/shops', 'Shops', Store),
            link('/admin/ads', 'Ads', Megaphone),
            link('/admin/subscriptions', 'Subscriptions', CreditCard),
            link('/admin/privacy', 'Privacy', ShieldCheck),
            { ...link('/admin/deletions', 'Deletions', Trash2), alerts: page.props.deletionProblems },
            link('/admin/audit-log', 'Audit log', ScrollText),
            link('/admin/settings', 'Settings', Settings2),
            account,
        ];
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
                    <span
                        v-if="link.label === 'Orders' && page.props.newOrders"
                        class="ml-auto rounded-full bg-brand px-2 py-0.5 text-xs font-semibold text-white tabular-nums"
                    >
                        {{ page.props.newOrders }}<span class="sr-only"> new</span>
                    </span>
                    <span
                        v-if="'alerts' in link && link.alerts"
                        class="ml-auto rounded-full bg-danger px-2 py-0.5 text-xs font-semibold text-white tabular-nums"
                    >
                        {{ link.alerts }}<span class="sr-only"> not deleted</span>
                    </span>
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
            <p v-if="page.props.support?.email || page.props.support?.phone" class="hidden px-6 pb-5 text-sm text-ink-soft lg:block">
                Need help?
                <a v-if="page.props.support.email" :href="`mailto:${page.props.support.email}`" class="block truncate text-brand">{{ page.props.support.email }}</a>
                <a v-if="page.props.support.phone" :href="`tel:${page.props.support.phone}`" class="block text-brand">{{ page.props.support.phone }}</a>
            </p>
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
        <div role="status" class="fixed inset-x-4 bottom-4 z-10 sm:left-auto sm:w-80 print:hidden">
            <div v-if="arrived" class="flex items-center gap-3 rounded-2xl bg-ink py-3 pr-2 pl-4 text-white shadow-lg">
                <BellRing class="size-5 shrink-0" aria-hidden="true" />
                <Link :href="`/shops/${page.props.shop!.id}/orders/${arrived.id}`" class="flex-1">
                    <span class="block font-semibold">New order</span>
                    <span class="text-sm tabular-nums">{{ arrived.reference }}</span>
                </Link>
                <button type="button" class="grid size-11 place-items-center rounded-xl hover:bg-white/10" aria-label="Dismiss" @click="arrived = null">
                    <X class="size-5" />
                </button>
            </div>
        </div>
    </div>
</template>
