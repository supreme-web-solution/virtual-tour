<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Globe,
    ImagePlus,
    Loader2,
    MapPin,
    Orbit,
    Phone,
    Rocket,
    Store,
    Upload,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { countryOptions } from '@/components/discover/places';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import ColorField from '@/components/brand/ColorField.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useMediaUpload } from '@/composables/useMediaUpload';
import { dashboard } from '@/routes';
import onboarding from '@/routes/onboarding';
import type { AssetTypeOption, Option } from '@/types';

type Agency = {
    name: string;
    logo: { id: string; thumbnail_url: string | null } | null;
    primary_color: string | null;
    secondary_color: string | null;
    accent_color: string | null;
    website: string | null;
    tagline: string | null;
    markets: string[];
    country: string | null;
    city: string | null;
    service_areas: string | null;
    currency: string;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
};

const props = defineProps<{
    agency: Agency;
    firstRun: boolean;
    markets: Option[];
    currencies: string[];
    assetTypes: AssetTypeOption[];
}>();

const steps = [
    { key: 'name', title: 'Name your agency', fields: ['name', 'tagline'] },
    {
        key: 'brand',
        title: 'Logo and colours',
        fields: [
            'logo_asset_id',
            'primary_color',
            'secondary_color',
            'accent_color',
        ],
    },
    { key: 'market', title: 'Who you sell to', fields: ['markets'] },
    {
        key: 'location',
        title: 'Where you work',
        fields: ['country', 'city', 'service_areas', 'currency'],
    },
    {
        key: 'contact',
        title: 'How clients reach you',
        fields: ['email', 'phone', 'whatsapp', 'website'],
    },
    { key: 'publish', title: 'Launch', fields: [] },
] as const;

// Step -1 is the choice between agency and tour-creator mode.
const step = ref(props.firstRun ? -1 : 0);
const current = computed(() => steps[step.value] ?? null);

// Kept separate from the form so the saved choice stays in the list.
const countries = countryOptions(props.agency.country ?? '');

const form = useForm({
    name: props.agency.name,
    tagline: props.agency.tagline ?? '',
    logo_asset_id: props.agency.logo?.id ?? null,
    primary_color: props.agency.primary_color ?? '#2563eb',
    secondary_color: props.agency.secondary_color ?? '#0f172a',
    accent_color: props.agency.accent_color ?? '#10b981',
    markets: [...props.agency.markets],
    country: props.agency.country ?? 'United States',
    city: props.agency.city ?? '',
    service_areas: props.agency.service_areas ?? '',
    currency: props.agency.currency,
    email: props.agency.email ?? '',
    phone: props.agency.phone ?? '',
    whatsapp: props.agency.whatsapp ?? '',
    website: props.agency.website ?? '',
});

const canContinue = computed(() => {
    switch (current.value?.key) {
        case 'name':
            return form.name.trim() !== '';
        case 'market':
            return form.markets.length > 0;
        case 'location':
            return form.country.trim() !== '' && form.currency !== '';
        default:
            return true;
    }
});

function next(): void {
    if (step.value < steps.length - 1 && canContinue.value) {
        step.value++;
    }
}

function back(): void {
    if (step.value > (props.firstRun ? -1 : 0)) {
        step.value--;
    }
}

function toggleMarket(value: string): void {
    form.markets = form.markets.includes(value)
        ? form.markets.filter((market) => market !== value)
        : [...form.markets, value];
}

function submit(): void {
    form.submit(onboarding.store(), {
        onError: (errors) => {
            // Jump back to the first step with a problem.
            const index = steps.findIndex((item) =>
                (item.fields as readonly string[]).some((field) =>
                    Object.keys(errors).some(
                        (key) => key === field || key.startsWith(`${field}.`),
                    ),
                ),
            );

            if (index >= 0) {
                step.value = index;
            }
        },
    });
}

const choosingCreator = ref(false);

function chooseCreator(): void {
    choosingCreator.value = true;
    router.post(
        onboarding.creator.url(),
        {},
        { onFinish: () => (choosingCreator.value = false) },
    );
}

// Logo upload straight to storage, then use it.
const upload = useMediaUpload(props.assetTypes);
const logoInput = ref<HTMLInputElement | null>(null);
const logoPreview = ref<string | null>(
    props.agency.logo?.thumbnail_url ?? null,
);
const logoError = computed(
    () => upload.items.value.find((item) => item.status === 'error')?.error,
);

function pickLogo(event: Event): void {
    const input = event.target as HTMLInputElement;

    if (input.files?.length) {
        upload.clear();
        upload.add([input.files[0]]);
        void upload.start('logo', null);
    }

    input.value = '';
}

watch(
    () => upload.items.value.map((item) => item.asset?.id ?? null),
    () => {
        const done = upload.items.value.find((item) => item.asset);

        if (done?.asset) {
            form.logo_asset_id = done.asset.id;
            logoPreview.value =
                done.asset.thumbnail_url ?? done.asset.secure_url;
            upload.remove(done.key);
        }
    },
);

function removeLogo(): void {
    form.logo_asset_id = null;
    logoPreview.value = null;
}

const initials = computed(
    () =>
        form.name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join('') || 'A',
);

const dragging = ref(false);

function dropLogo(event: DragEvent): void {
    dragging.value = false;
    const file = event.dataTransfer?.files?.[0];

    if (file) {
        upload.clear();
        upload.add([file]);
        void upload.start('logo', null);
    }
}

const themes = [
    {
        name: 'Ocean',
        primary: '#2563eb',
        secondary: '#0f172a',
        accent: '#10b981',
    },
    {
        name: 'Sunset',
        primary: '#ea580c',
        secondary: '#1c1917',
        accent: '#f59e0b',
    },
    {
        name: 'Forest',
        primary: '#059669',
        secondary: '#052e16',
        accent: '#84cc16',
    },
    {
        name: 'Royal',
        primary: '#7c3aed',
        secondary: '#1e1b4b',
        accent: '#ec4899',
    },
    {
        name: 'Rose',
        primary: '#e11d48',
        secondary: '#1f2937',
        accent: '#fb7185',
    },
    {
        name: 'Slate',
        primary: '#334155',
        secondary: '#0f172a',
        accent: '#38bdf8',
    },
    {
        name: 'Teal',
        primary: '#0d9488',
        secondary: '#042f2e',
        accent: '#f97316',
    },
    {
        name: 'Gold',
        primary: '#b45309',
        secondary: '#1c1917',
        accent: '#eab308',
    },
];

type Theme = (typeof themes)[number];

const isTheme = (theme: Theme): boolean =>
    form.primary_color.toLowerCase() === theme.primary &&
    form.secondary_color.toLowerCase() === theme.secondary &&
    form.accent_color.toLowerCase() === theme.accent;

function applyTheme(theme: Theme): void {
    form.primary_color = theme.primary;
    form.secondary_color = theme.secondary;
    form.accent_color = theme.accent;
}

const previewSlug = computed(
    () =>
        form.name
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '') || 'your-agency',
);

const marketLabels = computed(() =>
    props.markets
        .filter((market) => form.markets.includes(market.value))
        .map((market) => market.label),
);

const progress = computed(() =>
    step.value < 0 ? 0 : ((step.value + 1) / steps.length) * 100,
);
</script>

<template>
    <Head :title="firstRun ? 'Launch your agency' : 'Agency details'" />

    <div
        class="flex min-h-svh flex-col bg-gradient-to-b from-sky-50 via-background to-background dark:from-sky-950/30"
    >
        <header class="flex items-center justify-between px-6 py-5">
            <div class="flex items-center gap-2 font-semibold">
                <span
                    class="flex size-8 items-center justify-center rounded-lg bg-sky-400 text-[#0a1029]"
                >
                    <AppLogoIcon class="size-5" />
                </span>
                Tourverse
            </div>
            <Link
                v-if="!firstRun"
                :href="dashboard()"
                class="text-sm text-muted-foreground hover:text-foreground"
                >Cancel</Link
            >
        </header>

        <main class="mx-auto flex w-full max-w-2xl flex-1 flex-col px-4 pb-10">
            <!-- Choice: agency or just tours -->
            <section v-if="step === -1" class="my-auto space-y-8 py-6">
                <div class="space-y-2 text-center">
                    <h1 class="text-3xl font-semibold tracking-tight">
                        Welcome to Tourverse
                    </h1>
                    <p class="text-muted-foreground">
                        How do you want to use it?
                    </p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <button
                        type="button"
                        class="group flex flex-col gap-3 rounded-2xl border-2 border-sky-500 bg-card p-6 text-left shadow-sm transition hover:shadow-md"
                        @click="step = 0"
                    >
                        <span
                            class="flex size-11 items-center justify-center rounded-xl bg-sky-500 text-white"
                            ><Rocket class="size-5"
                        /></span>
                        <span class="text-lg font-semibold"
                            >Start my virtual tour agency</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >Your own branded agency with a website, tools to
                            find clients, proposals and recurring hosting
                            income.</span
                        >
                        <span
                            class="mt-auto flex items-center gap-1 text-sm font-medium text-sky-600 dark:text-sky-400"
                            >Recommended
                            <ArrowRight
                                class="size-4 transition group-hover:translate-x-0.5"
                        /></span>
                    </button>
                    <button
                        type="button"
                        class="group flex flex-col gap-3 rounded-2xl border bg-card p-6 text-left shadow-xs transition hover:border-foreground/20 hover:shadow-sm disabled:opacity-60"
                        :disabled="choosingCreator"
                        @click="chooseCreator"
                    >
                        <span
                            class="flex size-11 items-center justify-center rounded-xl bg-muted text-foreground"
                            ><Orbit class="size-5"
                        /></span>
                        <span class="text-lg font-semibold"
                            >I just want to create tours</span
                        >
                        <span class="text-sm text-muted-foreground"
                            >Go straight to making 360° virtual tours. You can
                            launch an agency later.</span
                        >
                        <span
                            class="mt-auto flex items-center gap-1 text-sm font-medium text-muted-foreground"
                        >
                            <Loader2
                                v-if="choosingCreator"
                                class="size-4 animate-spin"
                            />
                            Skip setup
                        </span>
                    </button>
                </div>
            </section>

            <template v-else-if="current">
                <div class="mt-2 mb-8 space-y-3">
                    <div
                        class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                    >
                        <span>{{
                            firstRun
                                ? 'Launch your virtual tour agency'
                                : 'Agency details'
                        }}</span>
                        <span>Step {{ step + 1 }} of {{ steps.length }}</span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full rounded-full bg-sky-500 transition-all duration-500"
                            :style="{ width: `${progress}%` }"
                        />
                    </div>
                </div>

                <section
                    class="rounded-2xl border bg-card p-6 shadow-sm sm:p-8"
                >
                    <h1 class="text-2xl font-semibold tracking-tight">
                        {{ current.title }}
                    </h1>

                    <!-- 1. Name -->
                    <div v-if="current.key === 'name'" class="mt-6 space-y-5">
                        <p class="text-sm text-muted-foreground">
                            This is the name clients see on your website,
                            proposals and tours.
                        </p>
                        <div class="grid gap-2">
                            <Label for="agency-name">Agency name</Label>
                            <Input
                                id="agency-name"
                                v-model="form.name"
                                maxlength="120"
                                placeholder="e.g. Elite Virtual Tours"
                                autofocus
                                @keydown.enter.prevent="next"
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-tagline"
                                >Tagline
                                <span class="font-normal text-muted-foreground"
                                    >(optional)</span
                                ></Label
                            >
                            <Input
                                id="agency-tagline"
                                v-model="form.tagline"
                                maxlength="160"
                                placeholder="e.g. Immersive 360° tours for hotels and homes"
                            />
                            <InputError :message="form.errors.tagline" />
                        </div>
                    </div>

                    <!-- 2. Brand -->
                    <div
                        v-else-if="current.key === 'brand'"
                        class="mt-6 space-y-7"
                    >
                        <p class="text-sm text-muted-foreground">
                            Your logo and colours appear on your website,
                            proposals and invoices. You can change them any
                            time.
                        </p>

                        <!-- Logo -->
                        <div class="space-y-2">
                            <p class="text-sm font-medium">Logo</p>
                            <div
                                class="flex flex-wrap items-center gap-5 rounded-2xl border border-dashed bg-muted/30 p-4 transition"
                                :class="
                                    dragging
                                        ? 'border-sky-500 bg-sky-50 dark:bg-sky-950/30'
                                        : ''
                                "
                                @dragover.prevent="dragging = true"
                                @dragleave="dragging = false"
                                @drop.prevent="dropLogo"
                            >
                                <div
                                    class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl border bg-card shadow-xs"
                                >
                                    <img
                                        v-if="logoPreview"
                                        :src="logoPreview"
                                        alt=""
                                        class="size-full object-contain p-2"
                                    />
                                    <span
                                        v-else
                                        class="flex size-full items-center justify-center text-2xl font-semibold text-white"
                                        :style="{
                                            background: `linear-gradient(135deg, ${form.primary_color}, ${form.accent_color})`,
                                        }"
                                        >{{ initials }}</span
                                    >
                                </div>
                                <div class="min-w-0 flex-1 space-y-2">
                                    <p class="text-sm">
                                        <span class="font-medium">{{
                                            logoPreview
                                                ? 'Looking good.'
                                                : 'Drop your logo here'
                                        }}</span>
                                        {{ ' ' }}
                                        <span class="text-muted-foreground">{{
                                            logoPreview
                                                ? 'Replace it any time.'
                                                : 'or choose a file.'
                                        }}</span>
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            :variant="
                                                logoPreview
                                                    ? 'outline'
                                                    : 'default'
                                            "
                                            size="sm"
                                            :disabled="upload.running.value"
                                            @click="logoInput?.click()"
                                        >
                                            <Loader2
                                                v-if="upload.running.value"
                                                class="animate-spin"
                                            />
                                            <Upload v-else />
                                            {{
                                                upload.running.value
                                                    ? 'Uploading…'
                                                    : logoPreview
                                                      ? 'Replace logo'
                                                      : 'Choose a file'
                                            }}
                                        </Button>
                                        <Button
                                            v-if="logoPreview"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            @click="removeLogo"
                                            >Remove</Button
                                        >
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        PNG, JPG, WebP or SVG. No logo yet? Skip
                                        it: we show your initials until you add
                                        one.
                                    </p>
                                    <InputError
                                        :message="
                                            logoError ??
                                            form.errors.logo_asset_id
                                        "
                                    />
                                </div>
                                <input
                                    ref="logoInput"
                                    type="file"
                                    accept="image/png,image/jpeg,image/svg+xml,image/webp"
                                    class="hidden"
                                    @change="pickLogo"
                                />
                            </div>
                        </div>

                        <!-- Colours -->
                        <div class="space-y-3">
                            <p class="text-sm font-medium">Colours</p>
                            <div
                                class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                                role="group"
                                aria-label="Colour themes"
                            >
                                <button
                                    v-for="theme in themes"
                                    :key="theme.name"
                                    type="button"
                                    class="flex flex-col gap-2 rounded-xl border p-2.5 text-left transition hover:border-foreground/30"
                                    :class="
                                        isTheme(theme)
                                            ? 'border-sky-500 bg-sky-50 ring-1 ring-sky-500 dark:bg-sky-950/30'
                                            : 'bg-card'
                                    "
                                    :aria-pressed="isTheme(theme)"
                                    @click="applyTheme(theme)"
                                >
                                    <span
                                        class="flex h-7 overflow-hidden rounded-lg ring-1 ring-black/10"
                                    >
                                        <span
                                            class="flex-[2]"
                                            :style="{
                                                background: theme.primary,
                                            }"
                                        />
                                        <span
                                            class="flex-1"
                                            :style="{
                                                background: theme.secondary,
                                            }"
                                        />
                                        <span
                                            class="flex-1"
                                            :style="{
                                                background: theme.accent,
                                            }"
                                        />
                                    </span>
                                    <span
                                        class="flex items-center justify-between text-xs font-medium"
                                        >{{ theme.name
                                        }}<Check
                                            v-if="isTheme(theme)"
                                            class="size-3.5 text-sky-600"
                                    /></span>
                                </button>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <ColorField
                                    v-model="form.primary_color"
                                    label="Main colour"
                                />
                                <ColorField
                                    v-model="form.secondary_color"
                                    label="Dark colour"
                                />
                                <ColorField
                                    v-model="form.accent_color"
                                    label="Highlight"
                                />
                            </div>
                            <InputError
                                :message="
                                    form.errors.primary_color ??
                                    form.errors.secondary_color ??
                                    form.errors.accent_color
                                "
                            />
                        </div>

                        <!-- Live preview -->
                        <div class="space-y-2">
                            <p class="text-sm font-medium">Preview</p>
                            <div
                                class="overflow-hidden rounded-2xl border shadow-sm"
                            >
                                <div
                                    class="flex items-center gap-1.5 border-b bg-muted/60 px-3 py-2"
                                >
                                    <span
                                        class="size-2.5 rounded-full bg-red-400/70"
                                    />
                                    <span
                                        class="size-2.5 rounded-full bg-amber-400/70"
                                    />
                                    <span
                                        class="size-2.5 rounded-full bg-emerald-400/70"
                                    />
                                    <span
                                        class="mx-auto truncate rounded-md bg-background px-3 py-0.5 text-[11px] text-muted-foreground"
                                        >tourverse.com/{{ previewSlug }}</span
                                    >
                                </div>
                                <div
                                    class="space-y-4 px-5 py-6 text-white"
                                    :style="{
                                        background: `linear-gradient(135deg, ${form.secondary_color} 55%, ${form.primary_color})`,
                                    }"
                                >
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="flex size-8 items-center justify-center overflow-hidden rounded-lg bg-white/15 text-xs font-semibold"
                                        >
                                            <img
                                                v-if="logoPreview"
                                                :src="logoPreview"
                                                alt=""
                                                class="size-full object-contain"
                                            />
                                            <template v-else>{{
                                                initials
                                            }}</template>
                                        </span>
                                        <span
                                            class="truncate text-sm font-semibold"
                                            >{{
                                                form.name || 'Your agency'
                                            }}</span
                                        >
                                    </div>
                                    <p
                                        class="max-w-sm text-xl leading-snug font-semibold"
                                    >
                                        {{
                                            form.tagline ||
                                            'Immersive 360° virtual tours'
                                        }}
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <span
                                            class="rounded-lg px-3.5 py-2 text-xs font-semibold text-white shadow-sm"
                                            :style="{
                                                background: form.primary_color,
                                            }"
                                            >Book a tour</span
                                        >
                                        <span
                                            class="rounded-lg border px-3.5 py-2 text-xs font-semibold"
                                            :style="{
                                                borderColor: form.accent_color,
                                                color: form.accent_color,
                                            }"
                                            >See our work</span
                                        >
                                    </div>
                                </div>
                                <div
                                    class="grid grid-cols-3 gap-2 bg-background p-3"
                                >
                                    <span
                                        v-for="n in 3"
                                        :key="n"
                                        class="space-y-1.5 rounded-lg border p-2"
                                    >
                                        <span
                                            class="block h-8 rounded-md"
                                            :style="{
                                                background:
                                                    n === 2
                                                        ? form.accent_color
                                                        : form.primary_color,
                                                opacity: 0.18 + n * 0.12,
                                            }"
                                        />
                                        <span
                                            class="block h-1.5 w-3/4 rounded-full bg-muted"
                                        />
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Market -->
                    <div
                        v-else-if="current.key === 'market'"
                        class="mt-6 space-y-4"
                    >
                        <p class="text-sm text-muted-foreground">
                            Pick every kind of business you want to sell virtual
                            tours to. This shapes your website and the clients
                            we help you find.
                        </p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <button
                                v-for="market in markets"
                                :key="market.value"
                                type="button"
                                class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-left text-sm transition"
                                :class="
                                    form.markets.includes(market.value)
                                        ? 'border-sky-500 bg-sky-50 font-medium dark:bg-sky-950/40'
                                        : 'hover:bg-muted/50'
                                "
                                :aria-pressed="
                                    form.markets.includes(market.value)
                                "
                                @click="toggleMarket(market.value)"
                            >
                                {{ market.label }}
                                <span
                                    class="flex size-5 items-center justify-center rounded-full border"
                                    :class="
                                        form.markets.includes(market.value)
                                            ? 'border-sky-500 bg-sky-500 text-white'
                                            : ''
                                    "
                                >
                                    <Check
                                        v-if="
                                            form.markets.includes(market.value)
                                        "
                                        class="size-3"
                                    />
                                </span>
                            </button>
                        </div>
                        <InputError :message="form.errors.markets" />
                    </div>

                    <!-- 4. Location -->
                    <div
                        v-else-if="current.key === 'location'"
                        class="mt-6 grid gap-5 sm:grid-cols-2"
                    >
                        <div class="grid gap-2">
                            <Label for="agency-country">Country</Label>
                            <NativeSelect
                                id="agency-country"
                                v-model="form.country"
                                :options="countries"
                                searchable
                            />
                            <InputError :message="form.errors.country" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-city">City</Label>
                            <Input
                                id="agency-city"
                                v-model="form.city"
                                maxlength="80"
                                placeholder="e.g. Austin"
                            />
                            <InputError :message="form.errors.city" />
                        </div>
                        <div class="grid gap-2 sm:col-span-2">
                            <Label for="agency-areas">Service areas</Label>
                            <Input
                                id="agency-areas"
                                v-model="form.service_areas"
                                maxlength="255"
                                placeholder="e.g. Downtown, East Austin, South Congress"
                            />
                            <InputError :message="form.errors.service_areas" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-currency"
                                >Operating currency</Label
                            >
                            <NativeSelect
                                id="agency-currency"
                                v-model="form.currency"
                                :options="
                                    currencies.map((currency) => ({
                                        value: currency,
                                        label: currency,
                                    }))
                                "
                            />
                            <InputError :message="form.errors.currency" />
                        </div>
                    </div>

                    <!-- 5. Contact -->
                    <div
                        v-else-if="current.key === 'contact'"
                        class="mt-6 grid gap-5 sm:grid-cols-2"
                    >
                        <p class="text-sm text-muted-foreground sm:col-span-2">
                            Shown on your website and proposals. All optional.
                        </p>
                        <div class="grid gap-2">
                            <Label for="agency-email">Business email</Label>
                            <Input
                                id="agency-email"
                                v-model="form.email"
                                type="email"
                                maxlength="255"
                            />
                            <InputError :message="form.errors.email" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-phone">Phone</Label>
                            <Input
                                id="agency-phone"
                                v-model="form.phone"
                                type="tel"
                                maxlength="40"
                            />
                            <InputError :message="form.errors.phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-whatsapp">WhatsApp</Label>
                            <Input
                                id="agency-whatsapp"
                                v-model="form.whatsapp"
                                type="tel"
                                maxlength="40"
                            />
                            <InputError :message="form.errors.whatsapp" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="agency-website">Existing website</Label>
                            <Input
                                id="agency-website"
                                v-model="form.website"
                                type="url"
                                maxlength="255"
                                placeholder="https://"
                            />
                            <InputError :message="form.errors.website" />
                        </div>
                    </div>

                    <!-- 6. Publish -->
                    <div v-else class="mt-6 space-y-5">
                        <p class="text-sm text-muted-foreground">
                            {{
                                firstRun
                                    ? 'Check your details, then launch. Your agency website goes live straight away, written from these details. You can edit every word of it afterwards.'
                                    : 'Check your details, then save.'
                            }}
                        </p>
                        <dl class="divide-y rounded-xl border text-sm">
                            <div class="flex items-center gap-3 p-3">
                                <Store
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <dt class="w-24 text-muted-foreground">
                                    Agency
                                </dt>
                                <dd class="min-w-0 flex-1 truncate font-medium">
                                    {{ form.name }}
                                </dd>
                            </div>
                            <div class="flex items-center gap-3 p-3">
                                <Globe
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <dt class="w-24 text-muted-foreground">
                                    Sells to
                                </dt>
                                <dd class="min-w-0 flex-1">
                                    {{ marketLabels.join(', ') }}
                                </dd>
                            </div>
                            <div class="flex items-center gap-3 p-3">
                                <MapPin
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <dt class="w-24 text-muted-foreground">
                                    Based in
                                </dt>
                                <dd class="min-w-0 flex-1">
                                    {{
                                        [form.city, form.country]
                                            .filter(Boolean)
                                            .join(', ')
                                    }}
                                    · {{ form.currency }}
                                </dd>
                            </div>
                            <div class="flex items-center gap-3 p-3">
                                <Phone
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <dt class="w-24 text-muted-foreground">
                                    Contact
                                </dt>
                                <dd class="min-w-0 flex-1 truncate">
                                    {{
                                        [form.email, form.phone]
                                            .filter(Boolean)
                                            .join(' · ') || 'Not set'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="mt-8 flex items-center justify-between gap-3">
                        <Button
                            v-if="step > (firstRun ? -1 : 0)"
                            type="button"
                            variant="ghost"
                            @click="back"
                        >
                            <ArrowLeft /> Back
                        </Button>
                        <span v-else />
                        <Button
                            v-if="current.key !== 'publish'"
                            type="button"
                            :disabled="!canContinue"
                            @click="next"
                        >
                            Continue <ArrowRight />
                        </Button>
                        <Button
                            v-else
                            type="button"
                            class="bg-sky-500 text-white hover:bg-sky-600"
                            :disabled="form.processing"
                            @click="submit"
                        >
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            <Rocket v-else />
                            {{ firstRun ? 'Launch my agency' : 'Save details' }}
                        </Button>
                    </div>
                </section>
            </template>
        </main>
    </div>
</template>
