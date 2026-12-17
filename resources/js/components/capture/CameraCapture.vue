<script setup lang="ts">
import { ArrowUp, Loader2, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { Button } from '@/components/ui/button';
import { HttpError, postFile, postJson } from '@/lib/http';
import captureRoutes from '@/routes/capture';
import { away, captureTargets, onScreen, pose, wrap } from './orientation';
import type { Pose, Target } from './orientation';

const props = defineProps<{
    name: string;
    minFrames: number;
    fieldOfView: number;
}>();

const emit = defineEmits<{ close: []; finished: [] }>();

/** How close the aim must be, and for how long, before the photo is taken. */
const AIM_DEGREES = 6;
const LEVEL_DEGREES = 8;
const HOLD_MS = 700;
/** Movement between two checks that still counts as holding still. */
const STEADY_DEGREES = 1.5;

const targets = captureTargets();
const video = ref<HTMLVideoElement | null>(null);
const current = shallowRef<Pose | null>(null);
const aspect = ref(9 / 16);
const taken = ref<Set<number>>(new Set());
const phase = ref<'intro' | 'starting' | 'shooting' | 'sending'>('intro');
const error = ref<string | null>(null);
/** The camera works, but the phone gives no motion readings to aim with. */
const noSensor = ref(false);
const sendingFailed = ref(false);
const holding = ref(0);

let stream: MediaStream | null = null;
let captureId: string | null = null;
let startYaw: number | null = null;
let heldSince: number | null = null;
let previous: Pose | null = null;
let uploads: Promise<unknown> = Promise.resolve();
const failed = new Map<number, FormData>();
let timer: ReturnType<typeof setInterval> | undefined;

const next = computed<{ target: Target; index: number } | null>(() => {
    const open = targets
        .map((target, index) => ({ target, index }))
        .filter((item) => !taken.value.has(item.index));

    if (!open.length) {
        return null;
    }

    const now = current.value;

    // Finish the ring you are on before looking up or down.
    const ring = open.filter(
        (item) => item.target.pitch === open[0].target.pitch,
    );

    return !now || startYaw === null
        ? ring[0]
        : ring.reduce((best, item) =>
              away(now, item.target, startYaw!) <
              away(now, best.target, startYaw!)
                  ? item
                  : best,
          );
});

const marker = computed(() => {
    if (!current.value || !next.value || startYaw === null) {
        return null;
    }

    return onScreen(
        current.value,
        next.value.target,
        startYaw,
        props.fieldOfView,
        aspect.value,
    );
});

/** Which way to move when the dot is out of view, in screen degrees. */
const arrow = computed(() => {
    const now = current.value;
    const goal = next.value?.target;

    if (marker.value || !now || !goal || startYaw === null) {
        return null;
    }

    const across = wrap(goal.yaw + startYaw - now.yaw);

    return Math.atan2(across, goal.pitch - now.pitch) * (180 / Math.PI);
});

const hint = computed(() => {
    const now = current.value;
    const goal = next.value?.target;

    if (!goal) {
        return 'All photos taken';
    }

    if (!now || startYaw === null) {
        return 'Hold the phone upright to begin';
    }

    if (away(now, goal, startYaw) < AIM_DEGREES) {
        return Math.abs(now.roll) > LEVEL_DEGREES
            ? 'Hold the phone straight'
            : 'Hold still…';
    }

    if (Math.abs(goal.pitch - now.pitch) > 15) {
        return goal.pitch > now.pitch ? 'Tilt up' : 'Tilt down';
    }

    if (marker.value) {
        return 'Line up the dot with the circle';
    }

    return wrap(goal.yaw + startYaw - now.yaw) > 0 ? 'Turn right' : 'Turn left';
});

/**
 * Some phones only send one of the two motion events. Once one of them has
 * spoken, the other is ignored so their headings never mix.
 */
let sensor: string | null = null;
const SENSOR_EVENTS = ['deviceorientation', 'deviceorientationabsolute'];

function moved(raw: Event): void {
    const event = raw as DeviceOrientationEvent;

    if (event.alpha === null || event.beta === null || event.gamma === null) {
        return;
    }

    sensor ??= event.type;

    if (event.type === sensor) {
        current.value = pose(event.alpha, event.beta, event.gamma);
    }
}

const listen = (): void =>
    SENSOR_EVENTS.forEach((name) => window.addEventListener(name, moved));

const unlisten = (): void =>
    SENSOR_EVENTS.forEach((name) => window.removeEventListener(name, moved));

/** Ten times a second: take the photo once the aim has been steady. */
function tick(): void {
    const now = current.value;

    if (phase.value !== 'shooting' || !now || !next.value) {
        return;
    }

    // The first photo decides which way is "front".
    if (startYaw === null) {
        if (Math.abs(now.pitch) < LEVEL_DEGREES) {
            startYaw = now.yaw;
        }

        return;
    }

    const turned = previous
        ? previous.forward.reduce(
              (sum, value, axis) => sum + value * now.forward[axis],
              0,
          )
        : 1;
    const moving =
        Math.acos(Math.min(1, turned)) * (180 / Math.PI) > STEADY_DEGREES;
    previous = now;

    const { target, index } = next.value;
    const steep = Math.abs(target.pitch) === 90;
    const aimed =
        !moving &&
        (steep
            ? Math.abs(now.pitch - target.pitch) < AIM_DEGREES * 2
            : away(now, target, startYaw) < AIM_DEGREES &&
              Math.abs(now.roll) < LEVEL_DEGREES);

    if (!aimed) {
        heldSince = null;
        holding.value = 0;

        return;
    }

    heldSince ??= Date.now();
    holding.value = Math.min(1, (Date.now() - heldSince) / HOLD_MS);

    if (holding.value >= 1) {
        heldSince = null;
        holding.value = 0;
        snap(index, now);
    }
}

function snap(index: number, at: Pose): void {
    const source = video.value;

    if (!source || startYaw === null) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = source.videoWidth;
    canvas.height = source.videoHeight;
    canvas.getContext('2d')?.drawImage(source, 0, 0);
    taken.value = new Set(taken.value).add(index);
    navigator.vibrate?.(60);

    const yaw = wrap(at.yaw - startYaw);

    canvas.toBlob(
        (blob) => {
            if (!blob) {
                return;
            }

            const body = new FormData();
            body.set('photo', blob, `${index}.jpg`);
            body.set('index', String(index));
            body.set('yaw', yaw.toFixed(2));
            body.set('pitch', at.pitch.toFixed(2));
            body.set('roll', at.roll.toFixed(2));
            send(index, body);
        },
        'image/jpeg',
        0.9,
    );
}

/** Photos go up one after another while shooting carries on. */
function send(index: number, body: FormData): void {
    uploads = uploads.then(async () => {
        try {
            await postFile(captureRoutes.frames.url(captureId!), body);
            failed.delete(index);
        } catch {
            failed.set(index, body);
        }
    });
}

async function start(): Promise<void> {
    error.value = null;
    noSensor.value = false;
    phase.value = 'starting';

    try {
        // iPhones only share motion after a tap and a yes.
        const motion = window.DeviceOrientationEvent as unknown as {
            requestPermission?: () => Promise<string>;
        };

        if (
            motion?.requestPermission &&
            (await motion.requestPermission()) !== 'granted'
        ) {
            throw new Error('Allow motion access to shoot a 360° photo.');
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error('This browser cannot open the camera.');
        }

        stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1920 },
                height: { ideal: 1080 },
            },
            audio: false,
        });
        listen();

        video.value!.srcObject = stream;
        await video.value!.play();
        aspect.value = video.value!.videoWidth / video.value!.videoHeight;

        if (aspect.value > 1) {
            throw new Error('Turn your phone upright, then start again.');
        }

        captureId ??= (
            await postJson<{ id: string }>(captureRoutes.store.url(), {
                name: props.name,
            })
        ).id;

        // Sensors can take a few seconds to wake up.
        for (let waited = 0; !current.value && waited < 4000; waited += 200) {
            await new Promise((resolve) => setTimeout(resolve, 200));
        }

        if (!current.value) {
            release();
            phase.value = 'intro';
            noSensor.value = true;

            return;
        }

        phase.value = 'shooting';
        timer = setInterval(tick, 100);
    } catch (exception) {
        release();
        phase.value = 'intro';
        error.value =
            exception instanceof DOMException
                ? 'Allow camera access to shoot a 360° photo.'
                : exception instanceof Error
                  ? exception.message
                  : 'The camera could not start.';
    }
}

async function finish(): Promise<void> {
    phase.value = 'sending';
    sendingFailed.value = false;
    clearInterval(timer);

    for (const [index, body] of failed) {
        send(index, body);
    }

    await uploads;

    if (failed.size) {
        sendingFailed.value = true;
        error.value = `${failed.size} photos did not upload. Check your connection and try again.`;

        return;
    }

    try {
        await postJson(captureRoutes.finish.url(captureId!));
        release();
        emit('finished');
    } catch (exception) {
        sendingFailed.value = true;
        error.value =
            exception instanceof HttpError
                ? exception.message
                : 'Something went wrong. Please try again.';
    }
}

function release(): void {
    clearInterval(timer);
    unlisten();
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
}

function close(): void {
    if (
        taken.value.size &&
        !confirm('Leave the camera? The photos taken so far are discarded.')
    ) {
        return;
    }

    release();
    emit('close');
}

onMounted(() => (document.body.style.overflow = 'hidden'));
onBeforeUnmount(() => {
    release();
    document.body.style.overflow = '';
});
</script>

<template>
    <div class="fixed inset-0 z-50 flex flex-col bg-black text-white">
        <div class="flex items-center justify-between gap-3 p-3">
            <p class="truncate text-sm font-medium">{{ name }}</p>
            <p class="ml-auto text-sm tabular-nums">
                {{ taken.size }} / {{ targets.length }}
            </p>
            <button type="button" aria-label="Close camera" @click="close">
                <X class="size-6" />
            </button>
        </div>

        <div class="relative flex min-h-0 flex-1 items-center justify-center">
            <div
                class="relative max-h-full max-w-full"
                :style="{ aspectRatio: aspect, height: '100%' }"
            >
                <video
                    ref="video"
                    playsinline
                    muted
                    class="size-full object-fill"
                />
                <template v-if="phase === 'shooting'">
                    <span
                        class="absolute top-1/2 left-1/2 size-16 -translate-1/2 rounded-full border-4"
                        :class="holding ? 'border-emerald-400' : 'border-white'"
                        :style="{ scale: 1 - holding * 0.25 }"
                    />
                    <ArrowUp
                        v-if="arrow !== null"
                        class="absolute top-1/2 left-1/2 size-12 text-sky-400 drop-shadow"
                        :style="{
                            translate: '-50% -50%',
                            transform: `rotate(${arrow}deg) translateY(-4.5rem)`,
                        }"
                    />
                    <span
                        v-if="marker"
                        class="absolute size-8 -translate-1/2 rounded-full bg-sky-400 shadow-lg"
                        :style="{
                            left: `${50 + marker.x * 50}%`,
                            top: `${50 - marker.y * 50}%`,
                        }"
                    />
                    <p
                        class="absolute inset-x-0 bottom-3 mx-auto w-fit rounded-full bg-black/70 px-4 py-1.5 text-sm font-medium"
                        aria-live="polite"
                    >
                        {{ hint }}
                    </p>
                </template>
            </div>

            <div
                v-if="phase !== 'shooting'"
                class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-black/85 p-6 text-center"
            >
                <template v-if="phase === 'intro'">
                    <h2 class="text-lg font-semibold">Before you start</h2>
                    <ul
                        class="max-w-xs list-disc space-y-1 pl-5 text-left text-sm text-white/80"
                    >
                        <li>Stand in the middle of the room.</li>
                        <li>
                            Turn the phone around itself, not around your body.
                            A tripod or monopod gives a much cleaner result.
                        </li>
                        <li>Turn on the lights and keep people still.</li>
                        <li>
                            Line each dot up with the circle and hold still. The
                            photo takes itself.
                        </li>
                        <li>
                            Take all {{ targets.length }}, including the ceiling
                            and floor. Avoid mirrors.
                        </li>
                    </ul>
                    <div
                        v-if="noSensor"
                        class="max-w-sm rounded-xl bg-white/10 p-4 text-left text-sm text-white"
                        role="status"
                    >
                        <p class="font-semibold">
                            This phone can't guide a 360° shot
                        </p>
                        <p class="mt-1 text-white/70">
                            It isn't giving the motion readings we need. Try one
                            of these:
                        </p>
                        <ul class="mt-2 list-disc space-y-1 pl-4">
                            <li>Open this page on another phone.</li>
                            <li>
                                In Chrome, allow Motion sensors under Settings,
                                Site settings, then try again.
                            </li>
                            <li>
                                Use a 360° camera and upload the photo to your
                                media library.
                            </li>
                        </ul>
                    </div>
                    <Button @click="start">Start camera</Button>
                </template>
                <template v-else-if="phase === 'starting'">
                    <Loader2 class="size-8 animate-spin" />
                    <p class="text-sm">Starting the camera…</p>
                </template>
                <template v-else-if="!sendingFailed">
                    <Loader2 class="size-8 animate-spin" />
                    <p class="text-sm">Sending your photos…</p>
                </template>
                <Button v-else @click="finish">Try again</Button>
                <p v-if="error" class="text-sm text-red-400" role="alert">
                    {{ error }}
                </p>
            </div>
        </div>

        <div
            v-if="phase === 'shooting'"
            class="flex flex-col items-center gap-2 p-3 text-center"
        >
            <Button :disabled="taken.size < minFrames" @click="finish">
                {{
                    taken.size < minFrames
                        ? `${minFrames - taken.size} more before you can finish`
                        : 'Finish and create the 360°'
                }}
            </Button>
        </div>
    </div>
</template>
