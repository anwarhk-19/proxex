<script setup lang="ts">
import DocumentViewer from '@/Components/DocumentViewer.vue';
import type { OrderItem } from '@/types';
import { X } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';

defineProps<{ item: OrderItem; openUrl: string }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
onMounted(() => dialog.value?.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        aria-label="Preview"
        class="m-auto h-[92dvh] w-[min(56rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl text-ink backdrop:bg-ink/60"
        @close="emit('close')"
    >
        <div class="flex h-full flex-col">
            <div class="flex items-center justify-between gap-3 border-b border-line py-2 pr-2 pl-4">
                <p class="truncate font-medium">{{ item.name }}</p>
                <button
                    type="button"
                    class="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-wash"
                    aria-label="Close"
                    @click="dialog?.close()"
                >
                    <X class="size-5" />
                </button>
            </div>
            <DocumentViewer class="min-h-0 flex-1" :preview-url="openUrl" :format="item.format" />
        </div>
    </dialog>
</template>
