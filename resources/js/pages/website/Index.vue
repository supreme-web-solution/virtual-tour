<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    CalendarCheck,
    Check,
    ChevronRight,
    ExternalLink,
    Eye,
    EyeOff,
    ImagePlus,
    Inbox,
    Loader2,
    Mail,
    Monitor,
    Palette,
    PenLine,
    Phone,
    Plus,
    Rocket,
    Settings2,
    Smartphone,
    Store,
    Tablet,
    Target,
    Trash2,
    Upload,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import AgencySite from '@/components/agency-site/AgencySite.vue';
import type {
    AgencySiteData,
    SiteContent,
    SiteFont,
    SitePart,
    SiteSectionKey,
    SiteTemplate,
} from '@/components/agency-site/types';
import InputError from '@/components/InputError.vue';
import SocialLinksFields from '@/components/website/SocialLinksFields.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useMediaUpload } from '@/composables/useMediaUpload';
import { timeAgo } from '@/lib/format';
import { dashboard } from '@/routes';
import onboardingRoutes from '@/routes/onboarding';
import packageRoutes from '@/routes/packages';
import websiteRoutes from '@/routes/website';
import type { AssetTypeOption, Option } from '@/types';

type Enquiry = {
    id: string;
    kind: 'contact' | 'booking';
    name: string;
    email: string;
    phone: string | null;
    company: string | null;
    business_type: string | null;
    location: string | null;
    preferred_date: string | null;
    message: string | null;
    read: boolean;
    created_at: string;
};

const props = defineProps<{
    website: {
        template: SiteTemplate;
        font: SiteFont;
        content: SiteContent;
        published: boolean;
        address: string | null;
        url: string | null;
        base_url: string;
    };
    preview: AgencySiteData;
    templates: (Option & { description: string })[];
    fonts: SiteFont[];
    limits: { services: number; testimonials: number };
    enquiries: Enquiry[];
    tab: 'editor' | 'enquiries';
    assetTypes: AssetTypeOption[];
}>();

/**
 * Text inputs need strings: empty optional fields arrive as null.
 */
function withoutNulls(content: SiteContent): SiteContent {
    const banner = content.hero.banner_asset_id;
    const copy = JSON.parse(
        JSON.stringify(content, (_key, value) => (value === null ? '' : value)),
    ) as SiteContent;
    copy.hero.banner_asset_id = banner;

    return copy;
}

const page = usePage();

const view = ref<'editor' | 'enquiries'>(props.tab);
const panel = ref<'content' | 'design' | 'settings'>('content');
const device = ref<'desktop' | 'tablet' | 'mobile'>('desktop');
const selected = ref<SitePart | null>('hero');

const form = useForm({
    template: props.website.template,
    font: props.website.font,
    address: props.website.address ?? '',
    content: withoutNulls(props.website.content),
});

const bannerPreview = ref<string | null>(null);

const site = computed<AgencySiteData>(() => ({
    ...props.preview,
    template: form.template,
    font: form.font,
    content: form.content,
    banner_url:
        bannerPreview.value ??
        (form.content.hero.banner_asset_id ===
        props.website.content.hero.banner_asset_id
            ? props.preview.banner_url
            : null),
}));

const partLabels: Record<SitePart, string> = {
    hero: 'Banner',
    services: 'Services',
    industries: 'Industries',
    portfolio: 'Portfolio',
    pricing: 'Pricing',
    about: 'About',
    testimonials: 'Testimonials',
    booking: 'Book a tour',
    contact: 'Contact',
};

type TextField = {
    key: string;
    label: string;
    max: number;
    long?: boolean;
};

const textFields: Record<SitePart, TextField[]> = {
    hero: [
        { key: 'headline', label: 'Headline', max: 120 },
        { key: 'subheadline', label: 'Subheadline', max: 300, long: true },
        { key: 'cta_label', label: 'Button text', max: 40 },
    ],
    services: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
    industries: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
    portfolio: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
    pricing: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
    about: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'body', label: 'About your agency', max: 3000, long: true },
    ],
    testimonials: [],
    booking: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
    contact: [
        { key: 'title', label: 'Heading', max: 80 },
        { key: 'intro', label: 'Introduction', max: 300, long: true },
    ],
};

const partNotes: Partial<Record<SitePart, string>> = {
    industries: 'Lists the kinds of business you chose in Agency details.',
    portfolio: 'Shows your latest published public tours automatically.',
    pricing: 'Shows your active packages from Services & pricing.',
    contact: 'Email, phone, WhatsApp and location come from Agency details.',
};

function sectionData(part: SitePart): Record<string, unknown> {
    return form.content[part] as unknown as Record<string, unknown>;
}

function textValue(part: SitePart, key: string): string {
    return (sectionData(part)[key] as string | null) ?? '';
}

function setText(part: SitePart, key: string, value: string | number): void {
    sectionData(part)[key] = String(value);
}

function isEnabled(part: SitePart): boolean {
    return part === 'hero' ? true : form.content[part].enabled;
}

function toggleSection(part: SiteSectionKey): void {
    form.content[part].enabled = !form.content[part].enabled;
}

function move(part: SiteSectionKey, offset: -1 | 1): void {
    const order = form.content.layout.order;
    const from = order.indexOf(part);
    const to = from + offset;

    if (to < 0 || to >= order.length) {
        return;
    }

    order.splice(from, 1);
    order.splice(to, 0, part);
}

const inspector = ref<HTMLElement | null>(null);

async function select(part: SitePart, scrollPreview = true): Promise<void> {
    selected.value = part;
    panel.value = 'content';
    await nextTick();
    inspector.value
        ?.querySelector(`[data-part="${part}"]`)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });

    if (scrollPreview) {
        document
            .querySelector(`#site-${part === 'hero' ? 'top' : part}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

// Services and testimonials lists.
function addService(): void {
    form.content.services.items.push({
        title: 'New service',
        description: '',
    });
}

function addTestimonial(): void {
    form.content.testimonials.items.push({
        quote: '',
        author: '',
        role: '',
    });
    form.content.testimonials.enabled = true;
}

function errorFor(path: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[path];
}

// Banner upload.
const upload = useMediaUpload(props.assetTypes);
const bannerInput = ref<HTMLInputElement | null>(null);
const uploadError = computed(
    () => upload.items.value.find((item) => item.status === 'error')?.error,
);

function pickBanner(event: Event): void {
    const input = event.target as HTMLInputElement;

    if (input.files?.length) {
        upload.clear();
        upload.add([input.files[0]]);
        void upload.start('photo', null);
    }

    input.value = '';
}

watch(
    () => upload.items.value.map((item) => item.asset?.id ?? null),
    () => {
        const done = upload.items.value.find((item) => item.asset);

        if (done?.asset) {
            form.content.hero.banner_asset_id = done.asset.id;
            bannerPreview.value = done.asset.secure_url;
            upload.remove(done.key);
        }
    },
);

function removeBanner(): void {
    form.content.hero.banner_asset_id = null;
    bannerPreview.value = null;
}

// Saving and publishing.
const socialErrors = computed(() =>
    Object.fromEntries(
        Object.entries(form.errors)
            .filter(([key]) => key.startsWith('content.socials.'))
            .map(([key, message]) => [
                key.replace('content.socials.', ''),
                message,
            ]),
    ),
);

function save(then?: () => void): void {
    form.put(websiteRoutes.update.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
            then?.();
        },
        onError: (errors) => {
            const first = Object.keys(errors)[0] ?? '';

            if (
                first === 'address' ||
                first.startsWith('content.seo') ||
                first.startsWith('content.socials')
            ) {
                panel.value = 'settings';
            } else if (first.startsWith('content.')) {
                const part = first.split('.')[1] as SitePart;
                void select(part);
            }
        },
    });
}

const publishing = ref(false);

function setPublished(published: boolean): void {
    const go = () => {
        publishing.value = true;
        router.post(
            websiteRoutes.publish.url(),
            { published },
            {
                preserveScroll: true,
                onFinish: () => (publishing.value = false),
            },
        );
    };

    if (form.isDirty) {
        save(go);
    } else {
        go();
    }
}

const fontLabels: Record<SiteFont, string> = {
    sans: 'Clean',
    serif: 'Elegant',
    rounded: 'Friendly',
};

const fontStacks: Record<SiteFont, string> = {
    sans: 'ui-sans-serif, system-ui, sans-serif',
    serif: 'Georgia, Cambria, serif',
    rounded: 'ui-rounded, "Nunito", system-ui, sans-serif',
};

const deviceWidth = computed(
    () => ({ desktop: '100%', tablet: '820px', mobile: '390px' })[device.value],
);

const unread = computed(
    () => props.enquiries.filter((enquiry) => !enquiry.read).length,
);

function markRead(enquiry: Enquiry, read: boolean): void {
    router.patch(
        websiteRoutes.enquiries.read.url(enquiry.id),
        { read },
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <Head title="Website" />

    <div class="flex h-svh flex-col">
        <!-- Toolbar -->
        <header
            class="flex flex-wrap items-center gap-3 border-b bg-card px-4 py-2.5"
        >
            <Button variant="ghost" size="sm" as-child>
                <Link :href="dashboard()"><ArrowLeft /> Back</Link>
            </Button>
            <div class="min-w-0">
                <p class="text-sm leading-tight font-semibold">Website</p>
                <p class="truncate text-xs text-muted-foreground">
                    <span
                        class="mr-1 inline-block size-1.5 rounded-full align-middle"
                        :class="
                            website.published
                                ? 'bg-emerald-500'
                                : 'bg-muted-foreground/50'
                        "
                    />
                    {{ website.published ? 'Live' : 'Not published' }}
                    <template v-if="website.url">
                        ·
                        <a
                            :href="website.url"
                            target="_blank"
                            rel="noopener"
                            class="hover:underline"
                            >{{ website.url.replace(/^https?:\/\//, '') }}</a
                        >
                    </template>
                </p>
            </div>

            <div class="mx-auto flex rounded-lg border p-0.5" role="tablist">
                <Button
                    size="sm"
                    :variant="view === 'editor' ? 'secondary' : 'ghost'"
                    @click="view = 'editor'"
                    ><PenLine /> Editor</Button
                >
                <Button
                    size="sm"
                    :variant="view === 'enquiries' ? 'secondary' : 'ghost'"
                    @click="view = 'enquiries'"
                    ><Inbox /> Enquiries
                    <span
                        v-if="unread"
                        class="rounded-full bg-sky-500 px-1.5 text-[10px] font-semibold text-white"
                        >{{ unread }}</span
                    ></Button
                >
            </div>

            <div class="flex items-center gap-2">
                <div
                    v-if="view === 'editor'"
                    class="hidden rounded-lg border p-0.5 md:flex"
                    role="group"
                    aria-label="Preview size"
                >
                    <Button
                        v-for="item in [
                            {
                                value: 'desktop',
                                icon: Monitor,
                                label: 'Desktop',
                            },
                            { value: 'tablet', icon: Tablet, label: 'Tablet' },
                            {
                                value: 'mobile',
                                icon: Smartphone,
                                label: 'Phone',
                            },
                        ] as const"
                        :key="item.value"
                        size="icon-sm"
                        :variant="device === item.value ? 'secondary' : 'ghost'"
                        :aria-label="item.label"
                        :aria-pressed="device === item.value"
                        @click="device = item.value"
                    >
                        <component :is="item.icon" />
                    </Button>
                </div>
                <Button
                    v-if="website.url && website.published"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <a :href="website.url" target="_blank" rel="noopener"
                        ><ExternalLink /> View site</a
                    >
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="!form.isDirty || form.processing"
                    @click="save()"
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    <Check v-else />
                    {{ form.isDirty ? 'Save' : 'Saved' }}
                </Button>
                <Button
                    v-if="!website.published"
                    size="sm"
                    class="bg-sky-500 text-white hover:bg-sky-600"
                    :disabled="publishing || form.processing"
                    @click="setPublished(true)"
                >
                    <Loader2 v-if="publishing" class="animate-spin" />
                    <Rocket v-else />
                    {{ form.isDirty ? 'Save & publish' : 'Publish' }}
                </Button>
                <Button
                    v-else
                    variant="ghost"
                    size="sm"
                    :disabled="publishing"
                    @click="setPublished(false)"
                    >Unpublish</Button
                >
            </div>
        </header>

        <!-- Editor -->
        <div v-if="view === 'editor'" class="flex min-h-0 flex-1">
            <aside
                class="flex w-full max-w-sm shrink-0 flex-col border-r bg-card"
            >
                <div class="grid grid-cols-3 gap-1 border-b p-2">
                    <Button
                        v-for="item in [
                            {
                                value: 'content',
                                label: 'Content',
                                icon: PenLine,
                            },
                            { value: 'design', label: 'Design', icon: Palette },
                            {
                                value: 'settings',
                                label: 'Settings',
                                icon: Settings2,
                            },
                        ] as const"
                        :key="item.value"
                        size="sm"
                        :variant="panel === item.value ? 'secondary' : 'ghost'"
                        @click="panel = item.value"
                        ><component :is="item.icon" /> {{ item.label }}</Button
                    >
                </div>

                <div ref="inspector" class="min-h-0 flex-1 overflow-y-auto p-3">
                    <!-- Content: every section, in page order -->
                    <div v-if="panel === 'content'" class="space-y-2">
                        <p class="px-1 pb-1 text-xs text-muted-foreground">
                            Click a section here or in the preview to edit it.
                            Hide or reorder sections with the controls.
                        </p>
                        <div
                            v-for="(part, index) in [
                                'hero',
                                ...form.content.layout.order,
                            ] as SitePart[]"
                            :key="part"
                            :data-part="part"
                            class="scroll-mt-3 rounded-lg border transition"
                            :class="
                                selected === part
                                    ? 'border-sky-500 shadow-sm'
                                    : 'hover:border-foreground/20'
                            "
                        >
                            <div class="flex items-center gap-1 p-1.5 pl-3">
                                <button
                                    type="button"
                                    class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm font-medium"
                                    :class="
                                        isEnabled(part)
                                            ? ''
                                            : 'text-muted-foreground line-through'
                                    "
                                    @click="
                                        selected === part
                                            ? (selected = null)
                                            : select(part)
                                    "
                                >
                                    <ChevronRight
                                        class="size-4 shrink-0 transition"
                                        :class="
                                            selected === part ? 'rotate-90' : ''
                                        "
                                    />
                                    {{ partLabels[part] }}
                                </button>
                                <template v-if="part !== 'hero'">
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="`Move ${partLabels[part]} up`"
                                        :disabled="index === 1"
                                        @click="move(part, -1)"
                                        ><ArrowUp
                                    /></Button>
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="`Move ${partLabels[part]} down`"
                                        :disabled="
                                            index ===
                                            form.content.layout.order.length
                                        "
                                        @click="move(part, 1)"
                                        ><ArrowDown
                                    /></Button>
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        :aria-label="
                                            isEnabled(part)
                                                ? `Hide ${partLabels[part]}`
                                                : `Show ${partLabels[part]}`
                                        "
                                        @click="toggleSection(part)"
                                    >
                                        <Eye v-if="isEnabled(part)" />
                                        <EyeOff v-else />
                                    </Button>
                                </template>
                            </div>

                            <div
                                v-if="selected === part"
                                class="space-y-4 border-t p-3"
                            >
                                <p
                                    v-if="partNotes[part]"
                                    class="rounded-md bg-muted/60 px-2.5 py-2 text-xs text-muted-foreground"
                                >
                                    {{ partNotes[part] }}
                                    <Link
                                        v-if="part !== 'portfolio'"
                                        :href="
                                            part === 'pricing'
                                                ? packageRoutes.index()
                                                : onboardingRoutes.show()
                                        "
                                        class="font-medium text-foreground underline-offset-2 hover:underline"
                                        >Edit</Link
                                    >
                                </p>

                                <!-- Banner image -->
                                <div v-if="part === 'hero'" class="space-y-2">
                                    <Label>Banner image</Label>
                                    <div
                                        class="relative aspect-[21/9] overflow-hidden rounded-md border bg-muted"
                                    >
                                        <img
                                            v-if="site.banner_url"
                                            :src="site.banner_url"
                                            alt=""
                                            class="size-full object-cover"
                                        />
                                        <div
                                            v-else
                                            class="flex size-full items-center justify-center text-muted-foreground"
                                        >
                                            <ImagePlus class="size-6" />
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            :disabled="upload.running.value"
                                            @click="bannerInput?.click()"
                                        >
                                            <Loader2
                                                v-if="upload.running.value"
                                                class="animate-spin"
                                            />
                                            <Upload v-else />
                                            {{
                                                upload.running.value
                                                    ? 'Uploading…'
                                                    : 'Upload image'
                                            }}
                                        </Button>
                                        <Button
                                            v-if="
                                                form.content.hero
                                                    .banner_asset_id
                                            "
                                            variant="ghost"
                                            size="sm"
                                            @click="removeBanner"
                                            >Use latest tour cover</Button
                                        >
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        Without an image, the cover of your
                                        latest public tour is used.
                                    </p>
                                    <InputError
                                        :message="
                                            uploadError ??
                                            errorFor(
                                                'content.hero.banner_asset_id',
                                            )
                                        "
                                    />
                                    <input
                                        ref="bannerInput"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="hidden"
                                        @change="pickBanner"
                                    />
                                </div>

                                <div
                                    v-for="field in textFields[part]"
                                    :key="field.key"
                                    class="grid gap-1.5"
                                >
                                    <Label
                                        :for="`field-${part}-${field.key}`"
                                        >{{ field.label }}</Label
                                    >
                                    <Textarea
                                        v-if="field.long"
                                        :id="`field-${part}-${field.key}`"
                                        :model-value="
                                            textValue(part, field.key)
                                        "
                                        :maxlength="field.max"
                                        :rows="part === 'about' ? 6 : 3"
                                        @update:model-value="
                                            setText(part, field.key, $event)
                                        "
                                    />
                                    <Input
                                        v-else
                                        :id="`field-${part}-${field.key}`"
                                        :model-value="
                                            textValue(part, field.key)
                                        "
                                        :maxlength="field.max"
                                        @update:model-value="
                                            setText(part, field.key, $event)
                                        "
                                    />
                                    <InputError
                                        :message="
                                            errorFor(
                                                `content.${part}.${field.key}`,
                                            )
                                        "
                                    />
                                </div>

                                <!-- Services list -->
                                <div
                                    v-if="part === 'services'"
                                    class="space-y-3"
                                >
                                    <div
                                        v-for="(service, serviceIndex) in form
                                            .content.services.items"
                                        :key="serviceIndex"
                                        class="space-y-2 rounded-md border bg-muted/30 p-2.5"
                                    >
                                        <div class="flex items-center gap-2">
                                            <Input
                                                v-model="service.title"
                                                maxlength="80"
                                                placeholder="Service name"
                                                class="h-8"
                                            />
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Remove service"
                                                @click="
                                                    form.content.services.items.splice(
                                                        serviceIndex,
                                                        1,
                                                    )
                                                "
                                                ><Trash2
                                            /></Button>
                                        </div>
                                        <Textarea
                                            v-model="service.description"
                                            maxlength="300"
                                            rows="2"
                                            placeholder="Short description"
                                        />
                                        <InputError
                                            :message="
                                                errorFor(
                                                    `content.services.items.${serviceIndex}.title`,
                                                )
                                            "
                                        />
                                    </div>
                                    <Button
                                        v-if="
                                            form.content.services.items.length <
                                            limits.services
                                        "
                                        variant="outline"
                                        size="sm"
                                        class="w-full"
                                        @click="addService"
                                        ><Plus /> Add service</Button
                                    >
                                </div>

                                <!-- Testimonials list -->
                                <div
                                    v-if="part === 'testimonials'"
                                    class="space-y-3"
                                >
                                    <p
                                        v-if="
                                            !form.content.testimonials.items
                                                .length
                                        "
                                        class="text-xs text-muted-foreground"
                                    >
                                        Add what happy clients said. The section
                                        shows once it has at least one.
                                    </p>
                                    <div
                                        v-for="(
                                            testimonial, testimonialIndex
                                        ) in form.content.testimonials.items"
                                        :key="testimonialIndex"
                                        class="space-y-2 rounded-md border bg-muted/30 p-2.5"
                                    >
                                        <Textarea
                                            v-model="testimonial.quote"
                                            maxlength="500"
                                            rows="3"
                                            placeholder="What they said"
                                        />
                                        <div class="flex items-center gap-2">
                                            <Input
                                                v-model="testimonial.author"
                                                maxlength="80"
                                                placeholder="Name"
                                                class="h-8"
                                            />
                                            <Input
                                                v-model="testimonial.role"
                                                maxlength="80"
                                                placeholder="Business"
                                                class="h-8"
                                            />
                                            <Button
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label="Remove testimonial"
                                                @click="
                                                    form.content.testimonials.items.splice(
                                                        testimonialIndex,
                                                        1,
                                                    )
                                                "
                                                ><Trash2
                                            /></Button>
                                        </div>
                                        <InputError
                                            :message="
                                                errorFor(
                                                    `content.testimonials.items.${testimonialIndex}.quote`,
                                                ) ??
                                                errorFor(
                                                    `content.testimonials.items.${testimonialIndex}.author`,
                                                )
                                            "
                                        />
                                    </div>
                                    <Button
                                        v-if="
                                            form.content.testimonials.items
                                                .length < limits.testimonials
                                        "
                                        variant="outline"
                                        size="sm"
                                        class="w-full"
                                        @click="addTestimonial"
                                        ><Plus /> Add testimonial</Button
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Design -->
                    <div v-else-if="panel === 'design'" class="space-y-6">
                        <div class="space-y-2">
                            <Label>Template</Label>
                            <button
                                v-for="template in templates"
                                :key="template.value"
                                type="button"
                                class="flex w-full items-start gap-3 rounded-lg border p-3 text-left transition"
                                :class="
                                    form.template === template.value
                                        ? 'border-sky-500 bg-sky-50 dark:bg-sky-950/30'
                                        : 'hover:bg-muted/50'
                                "
                                :aria-pressed="form.template === template.value"
                                @click="
                                    form.template =
                                        template.value as SiteTemplate
                                "
                            >
                                <span
                                    class="mt-0.5 h-10 w-14 shrink-0 overflow-hidden rounded border"
                                    :class="{
                                        'bg-gradient-to-t from-slate-800 to-slate-400':
                                            template.value === 'modern',
                                        'bg-[#faf7f2]':
                                            template.value === 'classic',
                                        'bg-slate-950':
                                            template.value === 'bold',
                                    }"
                                >
                                    <span
                                        v-if="template.value === 'classic'"
                                        class="mt-2 ml-1.5 block h-6 w-5 rounded-sm bg-stone-300"
                                    />
                                    <span
                                        v-if="template.value === 'bold'"
                                        class="mt-3 ml-1.5 block h-1.5 w-9 rounded-sm bg-white"
                                    />
                                </span>
                                <span class="space-y-0.5">
                                    <span class="block text-sm font-medium">{{
                                        template.label
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ template.description }}</span
                                    >
                                </span>
                            </button>
                        </div>

                        <div class="space-y-2">
                            <Label>Font</Label>
                            <div class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="font in fonts"
                                    :key="font"
                                    type="button"
                                    class="rounded-lg border p-3 text-center transition"
                                    :class="
                                        form.font === font
                                            ? 'border-sky-500 bg-sky-50 dark:bg-sky-950/30'
                                            : 'hover:bg-muted/50'
                                    "
                                    :aria-pressed="form.font === font"
                                    @click="form.font = font"
                                >
                                    <span
                                        class="block text-xl"
                                        :style="{
                                            fontFamily: fontStacks[font],
                                        }"
                                        >Aa</span
                                    >
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ fontLabels[font] }}</span
                                    >
                                </button>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <Label>Logo and colours</Label>
                            <div class="flex items-center gap-2">
                                <span
                                    v-for="colour in [
                                        preview.brand.primary_color,
                                        preview.brand.secondary_color,
                                        preview.brand.accent_color,
                                    ]"
                                    :key="colour"
                                    class="size-7 rounded-full border"
                                    :style="{ background: colour }"
                                />
                                <Button
                                    variant="outline"
                                    size="sm"
                                    class="ml-auto"
                                    as-child
                                >
                                    <Link :href="onboardingRoutes.show()"
                                        ><Store /> Agency details</Link
                                    >
                                </Button>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Your logo and brand colours are shared with your
                                tours and proposals.
                            </p>
                        </div>
                    </div>

                    <!-- Settings -->
                    <div v-else class="space-y-6">
                        <div class="grid gap-2">
                            <Label for="site-address">Website address</Label>
                            <div
                                class="flex items-center overflow-hidden rounded-md border focus-within:ring-2 focus-within:ring-ring/50"
                            >
                                <span
                                    class="truncate border-r bg-muted px-2 py-2 text-xs text-muted-foreground"
                                    >{{
                                        website.base_url.replace(
                                            /^https?:\/\//,
                                            '',
                                        )
                                    }}</span
                                >
                                <input
                                    id="site-address"
                                    v-model="form.address"
                                    maxlength="40"
                                    class="min-w-0 flex-1 bg-transparent px-2 py-2 text-sm outline-none"
                                    placeholder="your-agency"
                                    @input="
                                        form.address = form.address
                                            .toLowerCase()
                                            .replace(/[^a-z0-9-]/g, '-')
                                    "
                                />
                            </div>
                            <InputError :message="form.errors.address" />
                            <p class="text-xs text-muted-foreground">
                                Your tour gallery uses the same name. A custom
                                domain can be connected on the Brand page.
                            </p>
                        </div>

                        <div class="space-y-3">
                            <Label>Search engines</Label>
                            <div class="grid gap-1.5">
                                <Label
                                    for="seo-title"
                                    class="text-xs font-normal text-muted-foreground"
                                    >Page title</Label
                                >
                                <Input
                                    id="seo-title"
                                    v-model="form.content.seo.title"
                                    maxlength="70"
                                    :placeholder="`${preview.brand.name} · ${form.content.hero.headline}`"
                                />
                                <InputError
                                    :message="errorFor('content.seo.title')"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label
                                    for="seo-description"
                                    class="text-xs font-normal text-muted-foreground"
                                    >Description</Label
                                >
                                <Textarea
                                    id="seo-description"
                                    v-model="form.content.seo.description"
                                    maxlength="160"
                                    rows="3"
                                    :placeholder="
                                        form.content.hero.subheadline ?? ''
                                    "
                                />
                                <InputError
                                    :message="
                                        errorFor('content.seo.description')
                                    "
                                />
                            </div>
                        </div>

                        <SocialLinksFields
                            v-model="form.content.socials"
                            :errors="socialErrors"
                        />
                    </div>
                </div>
            </aside>

            <!-- Live preview -->
            <main
                class="hidden min-w-0 flex-1 justify-center overflow-hidden bg-muted/40 p-4 md:flex"
            >
                <div
                    class="h-full overflow-y-auto rounded-xl border bg-background shadow-lg transition-[width] duration-300"
                    :style="{ width: deviceWidth, maxWidth: '100%' }"
                >
                    <AgencySite
                        :site="site"
                        editing
                        :selected="selected"
                        @select="select($event, false)"
                    />
                </div>
            </main>
        </div>

        <!-- Enquiries -->
        <div v-else class="min-h-0 flex-1 overflow-y-auto">
            <div class="mx-auto max-w-3xl space-y-3 p-4 sm:p-6">
                <div
                    v-if="!enquiries.length"
                    class="flex flex-col items-center gap-3 rounded-xl border border-dashed p-12 text-center"
                >
                    <Inbox class="size-8 text-muted-foreground" />
                    <p class="font-medium">No enquiries yet</p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        Messages and booking requests from your website land
                        here, and we email you each one.
                    </p>
                </div>
                <article
                    v-for="enquiry in enquiries"
                    :key="enquiry.id"
                    class="space-y-3 rounded-xl border bg-card p-4 shadow-xs"
                    :class="enquiry.read ? '' : 'border-sky-500/50'"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-2 font-medium">
                                <span
                                    v-if="!enquiry.read"
                                    class="size-2 rounded-full bg-sky-500"
                                />
                                {{ enquiry.name }}
                                <span
                                    v-if="enquiry.company"
                                    class="font-normal text-muted-foreground"
                                    >· {{ enquiry.company }}</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ timeAgo(enquiry.created_at) }}
                            </p>
                        </div>
                        <span
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="
                                enquiry.kind === 'booking'
                                    ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                    : 'bg-sky-500/10 text-sky-700 dark:text-sky-400'
                            "
                        >
                            <CalendarCheck
                                v-if="enquiry.kind === 'booking'"
                                class="size-3"
                            />
                            <Mail v-else class="size-3" />
                            {{
                                enquiry.kind === 'booking'
                                    ? 'Booking request'
                                    : 'Message'
                            }}
                        </span>
                    </div>
                    <dl class="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
                        <div class="flex gap-2">
                            <dt class="text-muted-foreground">Email</dt>
                            <dd class="truncate">
                                <a
                                    :href="`mailto:${enquiry.email}`"
                                    class="hover:underline"
                                    >{{ enquiry.email }}</a
                                >
                            </dd>
                        </div>
                        <div v-if="enquiry.phone" class="flex gap-2">
                            <dt class="text-muted-foreground">Phone</dt>
                            <dd>{{ enquiry.phone }}</dd>
                        </div>
                        <div v-if="enquiry.business_type" class="flex gap-2">
                            <dt class="text-muted-foreground">Business</dt>
                            <dd>{{ enquiry.business_type }}</dd>
                        </div>
                        <div v-if="enquiry.preferred_date" class="flex gap-2">
                            <dt class="text-muted-foreground">Date</dt>
                            <dd>{{ enquiry.preferred_date }}</dd>
                        </div>
                        <div
                            v-if="enquiry.location"
                            class="flex gap-2 sm:col-span-2"
                        >
                            <dt class="text-muted-foreground">Address</dt>
                            <dd>{{ enquiry.location }}</dd>
                        </div>
                    </dl>
                    <p
                        v-if="enquiry.message"
                        class="rounded-md bg-muted/50 p-3 text-sm whitespace-pre-line"
                    >
                        {{ enquiry.message }}
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button size="sm" as-child>
                            <a :href="`mailto:${enquiry.email}`"
                                ><Mail /> Reply</a
                            >
                        </Button>
                        <Button
                            v-if="enquiry.phone"
                            size="sm"
                            variant="outline"
                            as-child
                        >
                            <a :href="`tel:${enquiry.phone}`"><Phone /> Call</a>
                        </Button>
                        <Button
                            v-if="page.props.workspace?.mode !== 'creator'"
                            size="sm"
                            variant="outline"
                            @click="
                                router.post(
                                    websiteRoutes.enquiries.prospect.url(
                                        enquiry.id,
                                    ),
                                )
                            "
                            ><Target /> Add to prospects</Button
                        >
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="markRead(enquiry, !enquiry.read)"
                            >{{
                                enquiry.read ? 'Mark unread' : 'Mark read'
                            }}</Button
                        >
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>
