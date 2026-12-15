<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import ProspectPicker from '@/components/ai-calling/ProspectPicker.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { hasProspects, noProspects, useAiCallingUrl } from '@/lib/aiCalling';
import { UserPlus } from '@lucide/vue';

const props = defineProps<{
    campaign: { id: number; name: string } | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const url = useAiCallingUrl();
const form = useForm({ selection: noProspects() });

// Every opening starts clean, so one campaign's choice never carries to another.
watch(open, (isOpen) => {
    if (isOpen) {
        form.selection = noProspects();
        form.clearErrors();
    }
});

function addLeads() {
    if (!props.campaign) {
        return;
    }

    form.post(url(`/campaigns/${props.campaign.id}/prospects`), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value) => !form.processing && (open = value)"
    >
        <DialogContent
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl"
        >
            <div class="border-b p-5 pr-12">
                <DialogTitle>Add prospects to {{ campaign?.name }}</DialogTitle>
                <DialogDescription class="mt-1.5">
                    The campaign calls only the prospects you add.
                </DialogDescription>
            </div>

            <div class="min-h-0 overflow-y-auto p-5">
                <ProspectPicker v-if="open" v-model="form.selection" />
            </div>

            <div class="space-y-2 border-t p-4">
                <p
                    v-if="Object.keys(form.errors).length"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ Object.values(form.errors)[0] }}
                </p>
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="ghost"
                        class="mr-auto"
                        :disabled="form.processing"
                        @click="open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        :disabled="
                            !hasProspects(form.selection) || form.processing
                        "
                        @click="addLeads"
                    >
                        <UserPlus class="size-4" />
                        {{ form.processing ? 'Adding…' : 'Add prospects' }}
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
