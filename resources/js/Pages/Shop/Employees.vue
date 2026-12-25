<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { SharedProps } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';

interface Employee {
    id: string;
    name: string;
    email: string;
    jobTitle: string | null;
    branch: { id: string; name: string } | null;
    permissions: string[];
    isActive: boolean;
    hasJoined: boolean;
    canEdit: boolean;
}

defineProps<{
    employees: Employee[];
    branches: { id: string; name: string }[];
    grantable: { value: string; label: string }[];
}>();

const base = `/shops/${usePage<SharedProps>().props.shop!.id}/employees`;
const dialog = ref<HTMLDialogElement>();
const editing = ref<Employee | null>(null);
const busyId = ref<string | null>(null);
const form = useForm({ name: '', email: '', job_title: '' as string | null, branch: '', permissions: [] as string[] });

async function open(employee: Employee | null) {
    editing.value = employee;
    form.clearErrors();
    form.name = employee?.name ?? '';
    form.email = employee?.email ?? '';
    form.job_title = employee?.jobTitle ?? '';
    form.branch = employee?.branch?.id ?? '';
    form.permissions = [...(employee?.permissions ?? [])];
    await nextTick();
    dialog.value?.showModal();
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => dialog.value?.close() };
    form.transform((data) => ({ ...data, branch: data.branch || null }));
    if (editing.value) form.put(`${base}/${editing.value.id}`, options);
    else form.post(base, options);
}

const during = (employee: Employee) => ({
    preserveScroll: true,
    onStart: () => (busyId.value = employee.id),
    onFinish: () => (busyId.value = null),
});

function setActive(employee: Employee, active: boolean) {
    if (!active && !window.confirm(`Remove ${employee.name}’s access to this shop? You can restore it later.`)) return;
    router.put(`${base}/${employee.id}/active`, { active }, during(employee));
}

const resend = (employee: Employee) => router.post(`${base}/${employee.id}/invitation`, {}, during(employee));

const permissionError = () => Object.entries(form.errors).find(([key]) => key.startsWith('permissions'))?.[1];
</script>

<template>
    <AppLayout title="Employees" text="Every employee can view, preview and print orders. Anything else needs a permission.">
        <template #action>
            <BaseButton @click="open(null)">Invite employee</BaseButton>
        </template>

        <p v-if="!employees.length" class="rounded-2xl bg-wash p-6 text-ink-soft">
            Nobody has been invited yet. Each person you invite gets an email with a link to choose their own password.
        </p>
        <ul v-else class="divide-y divide-line rounded-2xl border border-line">
            <li v-for="employee in employees" :key="employee.id" class="flex flex-wrap items-center justify-between gap-4 p-5">
                <div class="min-w-0">
                    <p class="font-medium" :class="{ 'text-ink-soft': !employee.isActive }">
                        {{ employee.name }}
                        <span v-if="!employee.isActive" class="ml-1.5 rounded-md bg-wash px-2 py-0.5 text-sm text-ink-soft">No access</span>
                        <span v-else-if="!employee.hasJoined" class="ml-1.5 rounded-md bg-brand-wash px-2 py-0.5 text-sm text-brand-deep">
                            Invited
                        </span>
                    </p>
                    <p class="truncate text-sm text-ink-soft">
                        {{ [employee.email, employee.jobTitle, employee.branch?.name].filter(Boolean).join(' · ') }}
                    </p>
                </div>
                <div v-if="employee.canEdit" class="flex flex-wrap gap-2">
                    <BaseButton
                        v-if="employee.isActive && !employee.hasJoined"
                        variant="secondary"
                        :busy="busyId === employee.id"
                        @click="resend(employee)"
                    >
                        Resend invitation
                    </BaseButton>
                    <BaseButton variant="secondary" @click="open(employee)">Edit</BaseButton>
                    <BaseButton
                        :variant="employee.isActive ? 'danger' : 'secondary'"
                        :busy="busyId === employee.id"
                        @click="setActive(employee, !employee.isActive)"
                    >
                        {{ employee.isActive ? 'Remove access' : 'Restore access' }}
                    </BaseButton>
                </div>
            </li>
        </ul>

        <dialog
            ref="dialog"
            aria-labelledby="employee-dialog-title"
            class="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="employee-dialog-title" class="text-xl font-semibold tracking-tight">
                {{ editing ? `Edit ${editing.name}` : 'Invite employee' }}
            </h2>
            <form class="mt-6 space-y-5" @submit.prevent="save">
                <TextField v-model="form.name" label="Name" required :error="form.errors.name" />
                <TextField
                    v-model="form.email"
                    label="Email"
                    type="email"
                    required
                    :readonly="!!editing"
                    :error="form.errors.email"
                />
                <TextField v-model="form.job_title" label="Job title (optional)" :error="form.errors.job_title" />
                <div v-if="branches.length">
                    <label for="employee-branch" class="mb-1.5 block text-sm font-medium">Branch</label>
                    <select id="employee-branch" v-model="form.branch" class="h-11 w-full rounded-xl border border-line bg-white px-3">
                        <option value="">All branches</option>
                        <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
                    </select>
                    <p v-if="form.errors.branch" class="mt-1.5 text-sm text-danger">{{ form.errors.branch }}</p>
                </div>
                <fieldset v-if="grantable.length">
                    <legend class="mb-2 text-sm font-medium">Permissions</legend>
                    <div class="grid gap-x-4 sm:grid-cols-2">
                        <label v-for="permission in grantable" :key="permission.value" class="flex min-h-10 items-center gap-2.5">
                            <input v-model="form.permissions" type="checkbox" :value="permission.value" class="size-4 accent-brand" />
                            {{ permission.label }}
                        </label>
                    </div>
                    <p v-if="permissionError()" class="mt-1.5 text-sm text-danger">{{ permissionError() }}</p>
                </fieldset>
                <div class="flex justify-end gap-2 pt-2">
                    <BaseButton variant="secondary" @click="dialog?.close()">Cancel</BaseButton>
                    <BaseButton type="submit" :busy="form.processing">{{ editing ? 'Save changes' : 'Send invitation' }}</BaseButton>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
