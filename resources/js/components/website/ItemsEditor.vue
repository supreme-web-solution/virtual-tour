<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

/**
 * A list of items that each have a title and a short text, such as the steps
 * of how it works or the questions of a FAQ.
 */
const items = defineModel<{ title: string; description: string }[]>({
    required: true,
});

const props = defineProps<{
    max: number;
    addLabel: string;
    titlePlaceholder: string;
    descriptionPlaceholder: string;
    titleMax?: number;
    descriptionMax?: number;
}>();

const add = () => items.value.push({ title: '', description: '' });
const remove = (index: number) => items.value.splice(index, 1);
</script>

<template>
    <div class="space-y-3">
        <div
            v-for="(item, index) in items"
            :key="index"
            class="space-y-2 rounded-md border bg-muted/30 p-2.5"
        >
            <div class="flex items-center gap-2">
                <Input
                    v-model="item.title"
                    :maxlength="props.titleMax ?? 80"
                    :placeholder="titlePlaceholder"
                    class="h-8"
                />
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label="Remove"
                    @click="remove(index)"
                    ><Trash2
                /></Button>
            </div>
            <Textarea
                v-model="item.description"
                :maxlength="props.descriptionMax ?? 300"
                rows="2"
                :placeholder="descriptionPlaceholder"
            />
        </div>
        <Button
            v-if="items.length < max"
            variant="outline"
            size="sm"
            class="w-full"
            @click="add"
            ><Plus /> {{ addLabel }}</Button
        >
    </div>
</template>
