import { computed, ref } from 'vue';
import { getJson } from '@/lib/http';
import { progress as tourProgress } from '@/routes/tours';
import type { CreateMode, TourBuild } from '@/types';

/**
 * The one "Create tour" dialog, opened from anywhere in the app (sidebar,
 * dashboard, tours list, a property page).
 *
 * The tour being built lives here too, not inside the dialog, so closing the
 * dialog never loses it: reopening shows the same progress, and the "New tour"
 * button can show that something is still being made.
 */
const isOpen = ref(false);
const initialMode = ref<CreateMode>('describe');
const propertyId = ref<string | null>(null);
const build = ref<TourBuild | null>(null);
const isBuilding = computed(
    () => build.value !== null && !build.value.is_finished,
);
let timer: ReturnType<typeof setTimeout> | undefined;

function poll(): void {
    clearTimeout(timer);

    if (!build.value || build.value.is_finished) {
        return;
    }

    timer = setTimeout(async () => {
        if (!build.value) {
            return;
        }

        try {
            build.value = (
                await getJson<{ tour: TourBuild }>(
                    tourProgress.url(build.value.id),
                )
            ).tour;
        } catch {
            // Keep trying: a slow request should not stop the progress view.
        }

        poll();
    }, 3000);
}

function trackBuild(started: TourBuild): void {
    build.value = started;
    poll();
}

function clearBuild(): void {
    clearTimeout(timer);
    build.value = null;
}

export function useCreateTour() {
    function openCreateTour(
        mode: CreateMode = 'describe',
        property: string | null = null,
    ): void {
        // A finished tour has been seen; start fresh. One still running stays.
        if (build.value?.is_finished) {
            clearBuild();
        }

        initialMode.value = mode;
        propertyId.value = property;
        isOpen.value = true;
    }

    return {
        isOpen,
        initialMode,
        propertyId,
        openCreateTour,
        build,
        isBuilding,
        trackBuild,
        clearBuild,
    };
}
