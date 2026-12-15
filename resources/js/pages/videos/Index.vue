<script setup lang="ts">
import { Clapperboard as HeaderIcon } from '@lucide/vue';
import { Head, Link } from '@inertiajs/vue3';
import { Clapperboard, Globe, Plus, Trash2, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import DeleteVideosDialog from '@/components/videos/DeleteVideosDialog.vue';
import { timeAgo } from '@/lib/format';
import videoRoutes from '@/routes/videos';
import type { Paginated, VideoSummary } from '@/types';

const props = defineProps<{
    videos: Paginated<VideoSummary>;
    can: { create: boolean };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Video Studio', href: videoRoutes.index() }],
    },
});

const selectedIds = ref<string[]>([]);
const deletable = computed(() =>
    props.videos.data.filter((video) => video.can.delete),
);
const allSelected = computed(
    () =>
        deletable.value.length > 0 &&
        selectedIds.value.length === deletable.value.length,
);

watch(
    () => props.videos.data,
    (list) => {
        const present = new Set(list.map((video) => video.id));
        selectedIds.value = selectedIds.value.filter((id) => present.has(id));
    },
);

function toggle(id: string): void {
    selectedIds.value = selectedIds.value.includes(id)
        ? selectedIds.value.filter((value) => value !== id)
        : [...selectedIds.value, id];
}

function toggleAll(): void {
    selectedIds.value = allSelected.value
        ? []
        : deletable.value.map((video) => video.id);
}

const deleting = ref<string[]>([]);
const confirming = ref(false);
const deletingNames = computed(() =>
    deleting.value.map(
        (id) =>
            props.videos.data.find((video) => video.id === id)?.title ??
            'Video',
    ),
);

function askDelete(ids: string[]): void {
    deleting.value = ids;
    confirming.value = true;
}

const statusTone: Record<string, string> = {
    completed:
        'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
    failed: 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300',
    ready: 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
};
</script>

<template>
    <Head title="Video Studio" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Video Studio"
            :icon="HeaderIcon"
            tone="rose"
            description="Turn property photos and tour scenes into cinematic videos with AI camera movement and music."
        >
            <template v-if="can.create" #actions>
                <Button as-child>
                    <Link :href="videoRoutes.create()"><Plus /> New video</Link>
                </Button>
            </template>
        </PageHeader>

        <div
            v-if="deletable.length > 1"
            class="-mb-2 flex items-center gap-2 text-sm"
        >
            <label
                class="flex cursor-pointer items-center gap-2 text-muted-foreground hover:text-foreground"
            >
                <Checkbox
                    :model-value="allSelected"
                    aria-label="Select all videos on this page"
                    @update:model-value="toggleAll"
                />
                Select all on this page
            </label>
        </div>

        <div
            v-if="videos.data.length"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
        >
            <div
                v-for="video in videos.data"
                :key="video.id"
                class="group relative overflow-hidden rounded-lg border bg-card transition-shadow"
                :class="
                    selectedIds.includes(video.id)
                        ? 'ring-2 ring-primary ring-offset-2 ring-offset-background'
                        : 'hover:shadow-md'
                "
            >
                <template v-if="video.can.delete">
                    <span
                        class="absolute top-2.5 left-2.5 z-10 grid size-7 place-items-center rounded-md bg-background/90 shadow-sm backdrop-blur transition-opacity"
                        :class="
                            selectedIds.length || selectedIds.includes(video.id)
                                ? 'opacity-100'
                                : 'opacity-0 group-hover:opacity-100 focus-within:opacity-100'
                        "
                    >
                        <Checkbox
                            :model-value="selectedIds.includes(video.id)"
                            :aria-label="`Select ${video.title}`"
                            @update:model-value="toggle(video.id)"
                        />
                    </span>
                    <button
                        type="button"
                        class="absolute top-2.5 right-2.5 z-10 grid size-8 place-items-center rounded-md bg-background/90 text-muted-foreground opacity-0 shadow-sm backdrop-blur transition group-hover:opacity-100 hover:text-destructive focus-visible:opacity-100"
                        :aria-label="`Delete ${video.title}`"
                        title="Delete video"
                        @click="askDelete([video.id])"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </template>
                <Link :href="videoRoutes.show(video.id)" class="block">
                    <div class="relative aspect-video overflow-hidden bg-muted">
                        <img
                            v-if="video.poster_url"
                            :src="video.poster_url"
                            :alt="video.title"
                            class="size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                            loading="lazy"
                        />
                        <div
                            v-else
                            class="flex size-full items-center justify-center"
                        >
                            <Clapperboard
                                class="size-8 text-muted-foreground/50"
                            />
                        </div>
                        <span
                            class="absolute right-2 bottom-2 rounded bg-black/60 px-1.5 py-0.5 text-[11px] text-white"
                        >
                            {{ video.aspect_ratio }} ·
                            {{ video.requested_duration }}s
                        </span>
                    </div>
                    <div class="space-y-2 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="truncate font-medium">
                                {{ video.title }}
                            </h3>
                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="
                                    statusTone[video.status] ??
                                    'bg-muted text-muted-foreground'
                                "
                                >{{ video.status_label }}</span
                            >
                        </div>
                        <div
                            class="flex items-center justify-between text-xs text-muted-foreground"
                        >
                            <span class="truncate"
                                >{{ video.style_label
                                }}<template v-if="video.property">
                                    · {{ video.property.name }}</template
                                ></span
                            >
                            <span class="flex shrink-0 items-center gap-2">
                                <Globe
                                    v-if="video.is_published"
                                    class="size-3.5 text-emerald-600"
                                    aria-label="Published"
                                />
                                {{ timeAgo(video.updated_at) }}
                            </span>
                        </div>
                    </div>
                </Link>
            </div>
        </div>

        <EmptyState
            v-else
            :icon="Clapperboard"
            title="No videos yet"
            description="Pick up to 9 photos or tour scenes, choose a style and AI plans the shots for you."
        >
            <Button v-if="can.create" as-child>
                <Link :href="videoRoutes.create()"
                    ><Plus /> Create your first video</Link
                >
            </Button>
        </EmptyState>

        <PaginationLinks :paginator="videos" />

        <div
            v-if="selectedIds.length"
            class="sticky bottom-4 z-10 mx-auto flex w-fit max-w-full flex-wrap items-center gap-2 rounded-full border bg-card px-4 py-2 text-sm shadow-lg"
        >
            <span class="font-medium tabular-nums"
                >{{ selectedIds.length }} selected</span
            >
            <button
                v-if="!allSelected"
                type="button"
                class="text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                @click="toggleAll"
            >
                Select all {{ deletable.length }}
            </button>
            <Button
                size="sm"
                variant="destructive"
                class="rounded-full"
                @click="askDelete(selectedIds)"
            >
                <Trash2 /> Delete
            </Button>
            <Button
                size="icon-sm"
                variant="ghost"
                class="rounded-full"
                aria-label="Clear selection"
                @click="selectedIds = []"
            >
                <X />
            </Button>
        </div>

        <DeleteVideosDialog
            v-model:open="confirming"
            :ids="deleting"
            :names="deletingNames"
            @done="selectedIds = []"
        />
    </div>
</template>
