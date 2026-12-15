<script setup lang="ts">
import { MessageSquare } from '@lucide/vue';
import { ref } from 'vue';
import CommentsPanel from '@/components/CommentsPanel.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { TeamComments } from '@/types';

defineProps<{
    comments: TeamComments;
}>();

const open = ref(false);
</script>

<template>
    <Button variant="outline" size="sm" @click="open = true">
        <MessageSquare /> Team notes
        <span
            v-if="comments.items.length"
            class="rounded-full bg-primary/10 px-1.5 text-xs text-primary tabular-nums"
            >{{ comments.items.length }}</span
        >
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <MessageSquare class="size-4" /> Team notes
                </DialogTitle>
                <DialogDescription>
                    Only people in this workspace can see these.
                </DialogDescription>
            </DialogHeader>
            <CommentsPanel :comments="comments" bare />
        </DialogContent>
    </Dialog>
</template>
