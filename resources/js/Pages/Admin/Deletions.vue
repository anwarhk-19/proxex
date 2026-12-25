<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import { moment, plural } from '@/format';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { CircleCheck, Search, TriangleAlert } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    search: string;
    health: { isSweeping: boolean; queueIsStalled: boolean; sweptAt: string | null; checkedAt: string | null; leftoversRemoved: number };
    stored: number;
    day: { verified: number; slowest: number };
    troubled: { id: string; shop: string; reference: string | null; dueAt: string; attempts: number; error: string | null }[];
    logs: {
        data: {
            id: string;
            shop: string;
            reference: string | null;
            trigger: string;
            status: string;
            dueAt: string;
            delay: number | null;
        }[];
        previous: string | null;
        next: string | null;
    };
}>();
const page = usePage<SharedProps>();
usePoll(15000, { only: ['health', 'stored', 'day', 'troubled', 'logs', 'deletionProblems'] });

const problems = computed(() => [
    ...(props.health.isSweeping
        ? []
        : [
              `The scheduler ${props.health.sweptAt ? `last ran ${moment(props.health.sweptAt)}` : 'has never run'}. Without it, missed deletions are not picked up and no alerts are sent. Check the cron entry on the server.`,
          ]),
    ...(props.health.queueIsStalled
        ? ['The queue worker missed deletions in the last 10 minutes, so the scheduler did them a few minutes late. Check that the worker is running.']
        : []),
    ...(props.troubled.length ? [`Documents still on the server after they should be gone: ${page.props.deletionProblems}. Nobody can open them.`] : []),
]);

const time = (seconds: number) => (seconds < 60 ? `${seconds} s` : `${Math.floor(seconds / 60)} min ${seconds % 60} s`);
const figures = computed(() => [
    ['Documents stored now', props.stored],
    ['Deleted in 24 hours', props.day.verified],
    ['Slowest, after the deadline', props.day.verified ? time(props.day.slowest) : 'None yet'],
]);

const reasons: Record<string, string> = {
    customer_request: 'Customer deleted it',
    retention_after_print: 'Printed',
    unprinted_expiry: 'Not printed in time',
    order_cancelled: 'Order cancelled',
    session_ended: 'Upload did not finish',
};
const errors: Record<string, string> = {
    still_present: 'Still on the disk after deleting',
    UnableToDeleteDirectory: 'The disk refused to delete it',
    UnableToDeleteFile: 'The disk refused to delete it',
};

const term = ref(props.search);
const find = () => router.get('/admin/deletions', term.value.trim() ? { search: term.value.trim() } : {}, { preserveState: true });

const retrying = ref('');
const retry = (id: string) =>
    router.post(`/admin/deletions/${id}/retry`, {}, { preserveScroll: true, onStart: () => (retrying.value = id), onFinish: () => (retrying.value = '') });
</script>

<template>
    <AppLayout title="Deletions" text="Every deletion is checked on the disk before it counts as done.">
        <section v-if="problems.length" role="alert" class="mb-6 flex gap-4 rounded-2xl border border-danger/40 p-5">
            <TriangleAlert class="mt-0.5 size-6 shrink-0 text-danger" aria-hidden="true" />
            <div class="space-y-1.5">
                <h2 class="font-semibold">Deletion needs attention</h2>
                <p v-for="problem in problems" :key="problem">{{ problem }}</p>
            </div>
        </section>
        <p v-else class="mb-6 flex items-center gap-3 rounded-2xl bg-wash p-5 font-medium">
            <CircleCheck class="size-6 shrink-0 text-brand" aria-hidden="true" /> Every document that was due is deleted.
        </p>

        <section v-if="troubled.length" class="mb-8">
            <h2 class="mb-3 text-lg font-semibold">Not deleted yet</h2>
            <ul class="divide-y divide-line rounded-2xl border border-line">
                <li v-for="file in troubled" :key="file.id" class="flex flex-wrap items-center gap-x-6 gap-y-2 px-5 py-4">
                    <div class="min-w-56 flex-1">
                        <p class="font-semibold">{{ file.shop }}{{ file.reference ? `, ${file.reference}` : '' }}</p>
                        <p class="text-ink-soft">
                            Due {{ moment(file.dueAt) }}, {{ plural(file.attempts, 'attempt')
                            }}{{ file.error ? `. ${errors[file.error] ?? file.error}` : '' }}
                        </p>
                    </div>
                    <BaseButton variant="secondary" :busy="retrying === file.id" @click="retry(file.id)">Try again now</BaseButton>
                </li>
            </ul>
        </section>

        <dl class="mb-3 grid gap-px overflow-hidden rounded-2xl border border-line bg-line sm:grid-cols-3">
            <div v-for="[label, value] in figures" :key="label" class="bg-white p-5">
                <dt class="text-ink-soft">{{ label }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ value }}</dd>
            </div>
        </dl>
        <p class="mb-8 text-ink-soft">
            {{ health.checkedAt ? `The whole disk was last compared with the database ${moment(health.checkedAt)}.` : 'The whole disk has not been checked yet.' }}
            {{ health.leftoversRemoved ? `Leftover documents found and removed so far: ${health.leftoversRemoved}.` : 'No leftover documents were ever found.' }}
        </p>

        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Deletion record</h2>
                <form role="search" class="flex gap-2" @submit.prevent="find">
                    <input
                        v-model="term"
                        type="search"
                        maxlength="20"
                        aria-label="Order number"
                        placeholder="Order number"
                        class="h-11 w-52 rounded-xl border border-line px-3.5"
                    />
                    <button type="submit" class="grid size-11 place-items-center rounded-xl border border-line hover:bg-wash" aria-label="Search">
                        <Search class="size-5" />
                    </button>
                </form>
            </div>
            <p v-if="!logs.data.length" class="rounded-2xl border border-line p-5 text-ink-soft">
                {{ search ? `No deletions for ${search}.` : 'Nothing has been deleted yet.' }}
            </p>
            <div v-else class="overflow-x-auto rounded-2xl border border-line">
                <table class="w-full min-w-2xl text-left">
                    <thead class="text-sm text-ink-soft">
                        <tr class="border-b border-line">
                            <th v-for="heading in ['Order', 'Shop', 'Reason', 'Due', 'Result']" :key="heading" class="px-5 py-3 font-medium">{{ heading }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="log in logs.data" :key="log.id">
                            <td class="px-5 py-3 font-medium tabular-nums">{{ log.reference ?? 'Not sent' }}</td>
                            <td class="px-5 py-3">{{ log.shop }}</td>
                            <td class="px-5 py-3 text-ink-soft">{{ reasons[log.trigger] }}</td>
                            <td class="px-5 py-3 whitespace-nowrap text-ink-soft">{{ moment(log.dueAt) }}</td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span v-if="log.delay !== null">Deleted{{ log.delay ? ` after ${time(log.delay)}` : ' at once' }}</span>
                                <span v-else class="font-medium text-danger">{{ log.status === 'failed' ? 'Failed, retrying' : 'In progress' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <nav v-if="logs.previous || logs.next" aria-label="Pages" class="mt-4 flex gap-6 font-medium text-brand">
                <Link v-if="logs.previous" :href="logs.previous" class="inline-flex h-11 items-center">Previous</Link>
                <Link v-if="logs.next" :href="logs.next" class="inline-flex h-11 items-center">Next</Link>
            </nav>
        </section>
    </AppLayout>
</template>
