<script setup lang="ts">
import BaseButton from '@/Components/BaseButton.vue';
import ShopSubscription from '@/Components/ShopSubscription.vue';
import ShopProfileForm from '@/Components/ShopProfileForm.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import TextField from '@/Components/TextField.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import type { Plan, ShopProfile, Subscription, Usage } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface Branch {
    id: string;
    name: string;
    code: string;
    phone: string | null;
    address: string | null;
    isPrimary: boolean;
    isActive: boolean;
}

const props = defineProps<{
    details: { id: string; status: 'pending' | 'active' | 'suspended'; suspensionReason: string | null; createdAt: string };
    profile: ShopProfile;
    owner: { name: string; email: string; hasJoined: boolean };
    counts: { employees: number; qrCodes: number };
    branches: Branch[];
    subscription: Subscription | null;
    usage: Usage[];
    plans: Plan[];
    trialDays: number;
    timezones: string[];
}>();

const base = `/admin/shops/${props.details.id}`;
const busy = ref(false);
const during = { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) };

const suspendDialog = ref<HTMLDialogElement>();
const suspension = useForm({ reason: '' });
const suspend = () =>
    suspension.post(`${base}/suspend`, {
        preserveScroll: true,
        onSuccess: () => {
            suspendDialog.value?.close();
            suspension.reset();
        },
    });

const branchDialog = ref<HTMLDialogElement>();
const editing = ref<Branch | null>(null);
const branch = useForm({ name: '', code: '', phone: '' as string | null, address: '' as string | null });

function openBranch(target: Branch | null) {
    editing.value = target;
    branch.clearErrors();
    branch.name = target?.name ?? '';
    branch.code = target?.code ?? '';
    branch.phone = target?.phone ?? '';
    branch.address = target?.address ?? '';
    branchDialog.value?.showModal();
}

function saveBranch() {
    const options = { preserveScroll: true, onSuccess: () => branchDialog.value?.close() };
    branch.transform((data) => ({ ...data, code: data.code.toUpperCase() }));
    if (editing.value) branch.put(`${base}/branches/${editing.value.id}`, options);
    else branch.post(`${base}/branches`, options);
}

function setBranchActive(target: Branch, active: boolean) {
    if (!active && !window.confirm(`Close ${target.name}? Its QR code stops taking orders until you open it again.`)) return;
    router.put(`${base}/branches/${target.id}/active`, { active }, during);
}

const created = new Date(props.details.createdAt).toLocaleDateString(undefined, { dateStyle: 'medium' });
</script>

<template>
    <AppLayout :title="profile.name" :text="`Added ${created}`">
        <template #action>
            <div class="flex items-center gap-3">
                <StatusBadge :status="details.status" />
                <BaseButton v-if="details.status !== 'active'" :busy="busy" @click="router.post(`${base}/activate`, {}, during)">
                    {{ details.status === 'suspended' ? 'Restore shop' : 'Activate shop' }}
                </BaseButton>
                <BaseButton v-if="details.status !== 'suspended'" variant="danger" @click="suspendDialog?.showModal()">Suspend</BaseButton>
            </div>
        </template>

        <div class="space-y-12">
            <p v-if="details.suspensionReason" class="rounded-xl bg-danger-wash px-4 py-3 text-danger">
                Suspended: {{ details.suspensionReason }}
            </p>

            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-wash p-6">
                <div>
                    <h2 class="font-semibold">{{ owner.name }}</h2>
                    <p class="text-ink-soft">{{ owner.email }}</p>
                    <p class="mt-1 text-sm text-ink-soft">
                        {{ counts.employees }} active employee{{ counts.employees === 1 ? '' : 's' }}, {{ counts.qrCodes }} active QR code{{
                            counts.qrCodes === 1 ? '' : 's'
                        }}
                    </p>
                </div>
                <BaseButton v-if="!owner.hasJoined" variant="secondary" :busy="busy" @click="router.post(`${base}/invitation`, {}, during)">
                    Resend invitation
                </BaseButton>
            </section>

            <ShopSubscription :action="`${base}/subscription`" :subscription="subscription" :usage="usage" :plans="plans" :trial-days="trialDays" />

            <section>
                <div class="mb-4 flex items-center justify-between gap-4">
                    <h2 class="text-lg font-semibold">Branches</h2>
                    <BaseButton variant="secondary" @click="openBranch(null)">Add branch</BaseButton>
                </div>
                <ul class="divide-y divide-line rounded-2xl border border-line">
                    <li v-for="item in branches" :key="item.id" class="flex flex-wrap items-center justify-between gap-4 p-5">
                        <div class="min-w-0">
                            <p class="font-medium" :class="{ 'text-ink-soft': !item.isActive }">
                                {{ item.name }}
                                <span v-if="item.isPrimary" class="ml-1.5 rounded-md bg-brand-wash px-2 py-0.5 text-sm text-brand-deep">
                                    Primary
                                </span>
                                <span v-if="!item.isActive" class="ml-1.5 rounded-md bg-wash px-2 py-0.5 text-sm">Closed</span>
                            </p>
                            <p class="text-sm text-ink-soft">{{ [item.code, item.phone, item.address].filter(Boolean).join(' · ') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <BaseButton
                                v-if="!item.isPrimary && item.isActive"
                                variant="secondary"
                                :busy="busy"
                                @click="router.put(`${base}/branches/${item.id}/primary`, {}, during)"
                            >
                                Make primary
                            </BaseButton>
                            <BaseButton variant="secondary" @click="openBranch(item)">Edit</BaseButton>
                            <BaseButton
                                v-if="!item.isPrimary"
                                :variant="item.isActive ? 'danger' : 'secondary'"
                                :busy="busy"
                                @click="setBranchActive(item, !item.isActive)"
                            >
                                {{ item.isActive ? 'Close' : 'Open' }}
                            </BaseButton>
                        </div>
                    </li>
                </ul>
            </section>

            <section class="max-w-2xl">
                <h2 class="mb-5 text-lg font-semibold">Shop details</h2>
                <ShopProfileForm :profile="profile" :timezones="timezones" :action="base" />
            </section>
        </div>

        <dialog
            ref="suspendDialog"
            aria-labelledby="suspend-title"
            class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="suspend-title" class="text-xl font-semibold tracking-tight">Suspend {{ profile.name }}?</h2>
            <p class="mt-2 text-ink-soft">Staff lose access at once and customers can’t place orders. You can restore the shop later.</p>
            <form class="mt-6 space-y-5" @submit.prevent="suspend">
                <TextField
                    v-model="suspension.reason"
                    label="Reason"
                    required
                    hint="The shop’s owner sees this."
                    :error="suspension.errors.reason"
                />
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="suspendDialog?.close()">Cancel</BaseButton>
                    <BaseButton type="submit" variant="danger" :busy="suspension.processing">Suspend shop</BaseButton>
                </div>
            </form>
        </dialog>

        <dialog
            ref="branchDialog"
            aria-labelledby="branch-title"
            class="m-auto w-[min(28rem,calc(100vw-2rem))] rounded-2xl p-6 text-ink backdrop:bg-ink/40 sm:p-8"
        >
            <h2 id="branch-title" class="text-xl font-semibold tracking-tight">{{ editing ? `Edit ${editing.name}` : 'Add branch' }}</h2>
            <form class="mt-6 space-y-5" @submit.prevent="saveBranch">
                <TextField v-model="branch.name" label="Branch name" required :error="branch.errors.name" />
                <TextField
                    v-model="branch.code"
                    label="Short code"
                    required
                    maxlength="20"
                    hint="Letters, numbers and dashes, such as NORTH-1."
                    :error="branch.errors.code"
                />
                <TextField v-model="branch.phone" label="Phone (optional)" type="tel" :error="branch.errors.phone" />
                <TextField v-model="branch.address" label="Address (optional)" :error="branch.errors.address" />
                <div class="flex justify-end gap-2">
                    <BaseButton variant="secondary" @click="branchDialog?.close()">Cancel</BaseButton>
                    <BaseButton type="submit" :busy="branch.processing">{{ editing ? 'Save changes' : 'Add branch' }}</BaseButton>
                </div>
            </form>
        </dialog>
    </AppLayout>
</template>
