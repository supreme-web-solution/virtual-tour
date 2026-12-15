<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import tours from '@/routes/tours';

/**
 * Confirms deleting one tour or several. Tours are deleted for good, so the
 * wording says so plainly.
 */
const props = defineProps<{ ids: string[]; names: string[] }>();
const emit = defineEmits<{ done: [] }>();
const open = defineModel<boolean>('open', { required: true });

const processing = ref(false);

function destroy(): void {
    processing.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('done');
        },
        onFinish: () => (processing.value = false),
    };

    if (props.ids.length === 1) {
        router.delete(tours.destroy.url(props.ids[0]), options);
    } else {
        router.delete(tours.destroyMany.url(), {
            ...options,
            data: { ids: props.ids },
        });
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>
                    {{
                        ids.length === 1
                            ? `Delete “${names[0]}”?`
                            : `Delete ${ids.length} tours?`
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        ids.length === 1
                            ? 'This tour and its scenes and hotspots will be deleted, and its public link will stop working.'
                            : 'These tours and their scenes and hotspots will be deleted, and their public links will stop working.'
                    }}
                    Your photos stay in the media library. This cannot be
                    undone.
                </DialogDescription>
            </DialogHeader>
            <ul
                v-if="ids.length > 1"
                class="max-h-32 space-y-1 overflow-y-auto rounded-lg border bg-muted/40 p-3 text-sm"
            >
                <li
                    v-for="(name, index) in names"
                    :key="index"
                    class="truncate"
                >
                    {{ name }}
                </li>
            </ul>
            <DialogFooter>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button
                    variant="destructive"
                    :disabled="processing"
                    @click="destroy"
                >
                    <Loader2 v-if="processing" class="animate-spin" />
                    {{
                        ids.length === 1
                            ? 'Delete tour'
                            : `Delete ${ids.length} tours`
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
