<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import { moment } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

type Details = Record<string, unknown>;
const props = defineProps<{
    filters: { search: string; area: string; from: string; to: string };
    areas: string[];
    logs: {
        id: string;
        at: string;
        action: string;
        actor: string | null;
        role: string;
        shop: string | null;
        details: Details | null;
        address: string | null;
    }[];
    pages: { previous: string | null; next: string | null };
}>();

const filters = reactive({ ...props.filters });
const find = () =>
    router.get('/admin/audit-log', Object.fromEntries(Object.entries(filters).filter(([, value]) => value)), { preserveState: true });

const areaNames: Record<string, string> = { auth: 'Signing in', admin: 'Administrators', qr_code: 'QR codes', order: 'Orders', document: 'Documents opened' };
const words = (text: string) => text.replaceAll('_', ' ');
const capital = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);
const actions: Record<string, string> = {
    'auth.login': 'Signed in',
    'auth.logout': 'Signed out',
    'auth.login_failed': 'Sign-in failed',
    'auth.password_changed': 'Changed their password',
    'auth.password_reset': 'Reset their password',
    'auth.invitation_accepted': 'Accepted an invitation',
    'document.opened': 'Opened a document to print',
    'deletion.leftovers_removed': 'Removed leftover documents',
    'qr_code.issued': 'QR code created',
    'qr_code.revoked': 'QR code switched off',
};
const describe = (action: string) => actions[action] ?? capital(words(action.replace('.', ' ')));

/** Details are small lists of plain values, such as { from: …, to: … }. */
function write(value: unknown): string {
    if (Array.isArray(value)) return value.map((item) => (typeof item === 'string' ? words(item).replaceAll('.', ' ') : write(item))).join(', ') || 'none';
    if (value !== null && typeof value === 'object')
        return Object.entries(value as Details)
            .map(([key, inner]) => `${words(key)} ${write(inner)}`)
            .join(', ');
    if (typeof value === 'boolean') return value ? 'on' : 'off';
    if (value === null || value === '') return 'empty';
    // Codes such as paper_jam read as words. Names and dates stay as they are.
    return /^[a-z]+(_[a-z]+)+$/.test(String(value)) ? words(String(value)) : String(value);
}
const summary = (details: Details | null) =>
    Object.entries(details ?? {})
        .sort(([a], [b]) => Number(a === 'to') - Number(b === 'to'))
        .map(([key, value]) => (key === 'amount_minor' ? `Amount: ${(Number(value) / 100).toFixed(2)}` : `${capital(words(key))}: ${write(value)}`))
        .join('. ');
</script>

<template>
    <AppLayout title="Audit log" text="Who did what, and when. Entries can’t be edited or removed.">
        <form role="search" class="mb-5 flex flex-wrap items-end gap-3" @submit.prevent="find">
            <input
                v-model="filters.search"
                type="search"
                maxlength="100"
                aria-label="Shop or person"
                placeholder="Shop or person"
                class="h-11 min-w-48 flex-1 rounded-xl border border-line px-3.5"
            />
            <select v-model="filters.area" aria-label="Kind of action" class="h-11 rounded-xl border border-line bg-white px-3">
                <option value="">All actions</option>
                <option v-for="area in areas" :key="area" :value="area">{{ areaNames[area] ?? capital(words(area)) }}</option>
            </select>
            <label class="flex items-center gap-2 text-ink-soft">
                From <input v-model="filters.from" type="date" class="h-11 rounded-xl border border-line px-3 text-ink" />
            </label>
            <label class="flex items-center gap-2 text-ink-soft">
                To <input v-model="filters.to" type="date" class="h-11 rounded-xl border border-line px-3 text-ink" />
            </label>
            <BaseButton type="submit" variant="secondary">Search</BaseButton>
        </form>

        <p v-if="!logs.length" class="rounded-2xl bg-wash p-6 text-ink-soft">Nothing matches this search.</p>
        <div v-else class="overflow-x-auto rounded-2xl border border-line">
            <table class="w-full min-w-3xl text-left">
                <thead class="border-b border-line text-sm text-ink-soft">
                    <tr>
                        <th v-for="heading in ['When', 'Who', 'What', 'Shop']" :key="heading" scope="col" class="last:w-1/5 px-5 py-3 font-medium">{{ heading }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line align-top">
                    <tr v-for="log in logs" :key="log.id">
                        <td class="px-5 py-3 whitespace-nowrap text-ink-soft">{{ moment(log.at) }}</td>
                        <td class="px-5 py-3">
                            {{ log.actor ?? (log.role === 'system' ? 'System' : 'Unknown') }}
                            <span v-if="log.address" class="block text-sm text-ink-soft">{{ log.address }}</span>
                        </td>
                        <td class="px-5 py-3">
                            {{ describe(log.action) }}
                            <span v-if="log.details" class="block max-w-md text-sm wrap-anywhere text-ink-soft">{{ summary(log.details) }}</span>
                        </td>
                        <td class="px-5 py-3 text-ink-soft">{{ log.shop ?? '' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav v-if="pages.previous || pages.next" aria-label="Pages" class="mt-4 flex gap-6 font-medium text-brand">
            <Link v-if="pages.previous" :href="pages.previous" class="inline-flex h-11 items-center">Newer</Link>
            <Link v-if="pages.next" :href="pages.next" class="inline-flex h-11 items-center">Older</Link>
        </nav>
    </AppLayout>
</template>
