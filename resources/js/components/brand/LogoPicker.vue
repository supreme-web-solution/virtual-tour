<script setup lang="ts">
import { ImageIcon, Loader2, Search } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import brand from '@/routes/brand';

type Logo = {
    id: string;
    name: string | null;
    thumbnail_url: string | null;
    is_logo: boolean;
};

/**
 * Picks the brand logo from the media library. Images are fetched a page at a
 * time as the dialog is opened and scrolled, so a large library never slows
 * the brand page down.
 */
const props = defineProps<{ selected: Logo | null }>();
const emit = defineEmits<{ pick: [logo: Logo | null] }>();
const open = defineModel<boolean>('open', { required: true });

const items = ref<Logo[]>([]);
const nextPage = ref<number | null>(1);
const loading = ref(false);
const failed = ref(false);
const search = ref('');
let generation = 0;

async function load(reset = false): Promise<void> {
    if (loading.value || (!reset && nextPage.value === null)) {
        return;
    }

    if (reset) {
        generation++;
        items.value = [];
        nextPage.value = 1;
    }

    const current = generation;
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch(
            brand.logos.url({
                query: {
                    page: nextPage.value ?? 1,
                    q: search.value.trim() || undefined,
                },
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error('failed');
        }

        const body = (await response.json()) as {
            data: Logo[];
            next_page: number | null;
        };

        if (current === generation) {
            items.value.push(...body.data);
            nextPage.value = body.next_page;
        }
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(open, (isOpen) => {
    if (isOpen) {
        search.value = '';
        void load(true);
    }
});

const searchSoon = useDebounceFn(() => void load(true), 300);

function choose(logo: Logo | null): void {
    emit('pick', logo);
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[85vh] gap-3 sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Choose your logo</DialogTitle>
                <DialogDescription>
                    Pick an image from your media library. Logos you uploaded
                    come first.
                </DialogDescription>
            </DialogHeader>

            <div class="relative">
                <Search
                    class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    class="pl-9"
                    placeholder="Search by file name"
                    aria-label="Search images"
                    @input="searchSoon"
                />
            </div>

            <div class="min-h-40 overflow-y-auto pr-1">
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                    <button
                        type="button"
                        class="flex aspect-[4/3] items-center justify-center rounded-md border text-xs text-muted-foreground hover:bg-muted"
                        :class="!props.selected ? 'ring-2 ring-primary' : ''"
                        @click="choose(null)"
                    >
                        No logo
                    </button>
                    <button
                        v-for="logo in items"
                        :key="logo.id"
                        type="button"
                        class="group relative aspect-[4/3] overflow-hidden rounded-md border bg-muted"
                        :class="
                            props.selected?.id === logo.id
                                ? 'ring-2 ring-primary'
                                : 'hover:border-foreground/30'
                        "
                        :title="logo.name ?? undefined"
                        @click="choose(logo)"
                    >
                        <img
                            v-if="logo.thumbnail_url"
                            :src="logo.thumbnail_url"
                            :alt="logo.name ?? 'Image'"
                            class="size-full object-contain"
                            loading="lazy"
                            decoding="async"
                        />
                        <ImageIcon
                            v-else
                            class="m-auto size-6 text-muted-foreground/50"
                        />
                        <span
                            v-if="logo.is_logo"
                            class="absolute bottom-1 left-1 rounded bg-black/60 px-1.5 text-[10px] text-white"
                            >Logo</span
                        >
                    </button>
                </div>

                <p
                    v-if="!loading && !items.length && !failed"
                    class="py-8 text-center text-sm text-muted-foreground"
                >
                    No images found. Upload one in the media library first.
                </p>
                <p
                    v-if="failed"
                    class="py-4 text-center text-sm text-red-700 dark:text-red-300"
                >
                    The images could not be loaded.
                    <button
                        type="button"
                        class="underline underline-offset-4"
                        @click="load()"
                    >
                        Try again
                    </button>
                </p>

                <div
                    v-if="nextPage !== null || loading"
                    class="flex justify-center py-3"
                >
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="loading"
                        @click="load()"
                    >
                        <Loader2 v-if="loading" class="animate-spin" />
                        {{ loading ? 'Loading…' : 'Show more' }}
                    </Button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
