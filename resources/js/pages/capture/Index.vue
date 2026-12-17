<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { AlertCircle, Camera, Loader2, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CameraCapture from '@/components/capture/CameraCapture.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { timeAgo } from '@/lib/format';
import { requestJson } from '@/lib/http';
import captureRoutes from '@/routes/capture';
import media from '@/routes/media';

type Capture = {
    id: string;
    name: string;
    status: 'stitching' | 'completed' | 'failed';
    error: string | null;
    thumbnail_url: string | null;
    created_at: string | null;
};

const props = defineProps<{
    captures: Capture[];
    minFrames: number;
    fieldOfView: number;
}>();

const name = ref('');
const shooting = ref(false);

const pending = computed(() =>
    props.captures.some((item) => item.status === 'stitching'),
);
const { start, stop } = usePoll(
    5000,
    { only: ['captures'] },
    { autoStart: false },
);
watch(pending, (busy) => (busy ? start() : stop()), { immediate: true });

function finished(): void {
    shooting.value = false;
    name.value = '';
    router.reload({ only: ['captures'] });
}

async function remove(capture: Capture): Promise<void> {
    if (
        confirm(
            `Remove "${capture.name}" from this list? A finished image stays in your media library.`,
        )
    ) {
        await requestJson('DELETE', captureRoutes.destroy.url(capture.id));
        router.reload({ only: ['captures'] });
    }
}
</script>

<template>
    <Head title="360° camera" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="360° camera"
            :icon="Camera"
            tone="sky"
            description="Shoot a real 360° photo of a room with your phone. No 360° camera needed."
        />

        <form
            class="flex max-w-xl flex-wrap items-end gap-3 rounded-xl border bg-card p-4 shadow-xs"
            @submit.prevent="shooting = true"
        >
            <label class="grid min-w-52 flex-1 gap-1.5 text-sm font-medium">
                What are you shooting?
                <input
                    v-model="name"
                    required
                    maxlength="120"
                    placeholder="For example, Main dining room"
                    class="h-9 w-full rounded-lg border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </label>
            <Button type="submit" :disabled="!name.trim()">
                <Camera /> Open camera
            </Button>
            <p class="w-full text-xs text-muted-foreground">
                Works on a phone with a motion sensor. Takes 30 guided photos,
                then joins them into one 360° image in your media library, ready
                for a tour or Google Street View.
            </p>
        </form>

        <ul
            v-if="captures.length"
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
            <li
                v-for="capture in captures"
                :key="capture.id"
                class="overflow-hidden rounded-xl border bg-card shadow-xs"
            >
                <img
                    v-if="capture.thumbnail_url"
                    :src="capture.thumbnail_url"
                    :alt="capture.name"
                    class="aspect-2/1 w-full object-cover"
                />
                <div
                    v-else
                    class="flex aspect-2/1 items-center justify-center gap-2 bg-muted text-sm text-muted-foreground"
                >
                    <template v-if="capture.status === 'stitching'">
                        <Loader2 class="size-4 animate-spin" /> Joining your
                        photos…
                    </template>
                    <template v-else-if="capture.status === 'failed'">
                        <AlertCircle class="size-4 text-red-500" /> Did not work
                    </template>
                    <template v-else>Removed from the library</template>
                </div>
                <div class="flex items-start gap-2 p-3">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">
                            {{ capture.name }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                capture.error ??
                                timeAgo(capture.created_at ?? '')
                            }}
                        </p>
                        <Link
                            v-if="capture.status === 'completed'"
                            :href="media.index()"
                            class="text-xs font-medium text-primary hover:underline"
                            >See in media library</Link
                        >
                    </div>
                    <button
                        type="button"
                        class="text-muted-foreground hover:text-foreground"
                        :aria-label="`Remove ${capture.name}`"
                        @click="remove(capture)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </li>
        </ul>

        <CameraCapture
            v-if="shooting"
            :name="name.trim()"
            :min-frames="minFrames"
            :field-of-view="fieldOfView"
            @close="shooting = false"
            @finished="finished"
        />
    </div>
</template>
