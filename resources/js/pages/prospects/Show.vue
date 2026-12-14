<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    Copy,
    FileSignature,
    Globe,
    Handshake,
    Loader2,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    Send,
    Sparkles,
    Star,
    Trash2,
    UserCheck,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ActivityTimeline from '@/components/crm/ActivityTimeline.vue';
import ProspectFields from '@/components/crm/ProspectFields.vue';
import type { ProspectFieldValues } from '@/components/crm/ProspectFields.vue';
import type { CrmActivity } from '@/components/crm/types';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney, timeAgo } from '@/lib/format';
import clientRoutes from '@/routes/clients';
import proposalRoutes from '@/routes/proposals';
import prospectRoutes from '@/routes/prospects';
import type { Option } from '@/types';

type Prospect = {
    id: string;
    name: string;
    category: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    country: string | null;
    maps_url: string | null;
    rating: number | null;
    reviews_count: number | null;
    tour_status: string;
    stage: string;
    deal_value: number | null;
    source: string;
    notes: string | null;
    assigned_to: string;
    assignee: string | null;
    client: { id: string; name: string } | null;
    created_at: string;
    last_contacted_at: string | null;
    unsubscribed: boolean;
};

type Draft = { subject: string; body: string; kind: string };

const props = defineProps<{
    prospect: Prospect;
    activities: CrmActivity[];
    packages: Option[];
    options: {
        stages: Option[];
        categories: Option[];
        tourStatuses: Option[];
        members: Option[];
        kinds: Option[];
        channels: Option[];
        tones: Option[];
    };
    ai: { available: boolean; cost: number; credits: number };
    currency: string;
    canEdit: boolean;
}>();

const labelOf = (list: Option[], value: string | null): string =>
    list.find((option) => option.value === value)?.label ?? '';

// Stage
function setStage(stage: string): void {
    router.patch(
        prospectRoutes.stage.url(props.prospect.id),
        { stage },
        { preserveScroll: true },
    );
}

// Details
function fieldsFrom(item: Prospect): ProspectFieldValues {
    return {
        name: item.name,
        category: item.category ?? '',
        contact_name: item.contact_name ?? '',
        email: item.email ?? '',
        phone: item.phone ?? '',
        website: item.website ?? '',
        address: item.address ?? '',
        city: item.city ?? '',
        country: item.country ?? '',
        maps_url: item.maps_url ?? '',
        rating: item.rating ?? '',
        reviews_count: item.reviews_count ?? '',
        tour_status: item.tour_status,
        stage: item.stage,
        deal_value: item.deal_value ?? '',
        notes: item.notes ?? '',
        assigned_to: item.assigned_to,
    };
}

const details = useForm<ProspectFieldValues>(fieldsFrom(props.prospect));

function saveDetails(): void {
    // The stage is changed from the header, so always send the current one.
    details
        .transform((data) => ({ ...data, stage: props.prospect.stage }))
        .put(prospectRoutes.update.url(props.prospect.id), {
            preserveScroll: true,
            onSuccess: () => details.defaults(),
        });
}

// Win
const converting = ref(false);

function convert(): void {
    converting.value = true;
    router.post(
        prospectRoutes.convert.url(props.prospect.id),
        {},
        { onFinish: () => (converting.value = false) },
    );
}

const confirmDelete = ref(false);

function destroy(): void {
    router.delete(prospectRoutes.destroy.url(props.prospect.id));
}

// Writer
const writer = useForm({
    kind: 'cold_email',
    tone: 'friendly',
    package: '',
    extra: '',
});

const draft = ref<Draft>({ subject: '', body: '', kind: 'cold_email' });
const hasDraft = computed(() => draft.value.body.trim() !== '');
const isEmail = computed(() =>
    ['cold_email', 'follow_up'].includes(draft.value.kind),
);
const canAfford = computed(() => props.ai.credits >= props.ai.cost);

watch(
    () => writer.kind,
    (kind) => (draft.value.kind = kind),
);

function write(): void {
    writer.post(prospectRoutes.write.url(props.prospect.id), {
        preserveScroll: true,
        onSuccess: (page) => {
            const flashed = (page.flash as { draft?: Draft } | undefined)
                ?.draft;

            if (flashed) {
                draft.value = { ...flashed };
            }
        },
    });
}

const copied = ref(false);

async function copy(): Promise<void> {
    const text = isEmail.value
        ? `Subject: ${draft.value.subject}\n\n${draft.value.body}`
        : draft.value.body;

    await navigator.clipboard.writeText(text);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

const whatsappNumber = computed(() =>
    (props.prospect.phone ?? '').replace(/\D/g, ''),
);

const whatsappUrl = computed(
    () =>
        `https://wa.me/${whatsappNumber.value}?text=${encodeURIComponent(draft.value.body)}`,
);

const kindChannel: Record<string, string | null> = {
    cold_email: 'email',
    follow_up: 'email',
    whatsapp: 'whatsapp',
    instagram: 'instagram',
    linkedin: 'linkedin',
    call_script: null,
};

const logging = ref(false);

function logAsSent(): void {
    const channel = kindChannel[draft.value.kind];

    logging.value = true;
    router.post(
        prospectRoutes.activities.store.url(props.prospect.id),
        channel
            ? {
                  type: 'message',
                  channel,
                  subject: isEmail.value ? draft.value.subject : null,
                  body: draft.value.body,
              }
            : {
                  type: 'note',
                  subject: 'Call script',
                  body: draft.value.body,
              },
        {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
            onFinish: () => (logging.value = false),
        },
    );
}

const emailForm = useForm({ subject: '', body: '' });
const confirmSend = ref(false);

function sendEmail(): void {
    emailForm
        .transform(() => ({
            subject: draft.value.subject,
            body: draft.value.body,
        }))
        .post(prospectRoutes.email.url(props.prospect.id), {
            preserveScroll: true,
            onSuccess: () => {
                confirmSend.value = false;
                clearDraft();
            },
            onError: () => (confirmSend.value = false),
        });
}

function clearDraft(): void {
    draft.value = { subject: '', body: '', kind: writer.kind };
}

const emailBlocked = computed(() => {
    if (!props.prospect.email) {
        return 'Add an email address to send from Tourverse.';
    }

    if (props.prospect.unsubscribed) {
        return 'This address unsubscribed from your emails.';
    }

    return '';
});

const fieldClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
</script>

<template>
    <Head :title="prospect.name" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <Link
                    :href="prospectRoutes.index()"
                    class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    ><ArrowLeft class="size-4" /> Prospects</Link
                >
                <h1 class="truncate text-2xl font-semibold tracking-tight">
                    {{ prospect.name }}
                </h1>
                <p
                    class="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground"
                >
                    <span v-if="prospect.category">{{
                        labelOf(options.categories, prospect.category)
                    }}</span>
                    <span v-if="prospect.city">· {{ prospect.city }}</span>
                    <span
                        v-if="prospect.rating !== null"
                        class="inline-flex items-center gap-1"
                        >·
                        <Star
                            class="size-3.5 fill-amber-400 text-amber-400"
                        />{{ prospect.rating.toFixed(1) }}
                        <template v-if="prospect.reviews_count"
                            >({{ prospect.reviews_count }})</template
                        ></span
                    >
                    <span
                        >·
                        {{
                            prospect.last_contacted_at
                                ? `contacted ${timeAgo(prospect.last_contacted_at)}`
                                : 'not contacted yet'
                        }}</span
                    >
                    <span v-if="prospect.deal_value !== null"
                        >·
                        {{
                            formatMoney(
                                Math.round(prospect.deal_value * 100),
                                currency,
                            )
                        }}</span
                    >
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <NativeSelect
                    :model-value="prospect.stage"
                    :options="options.stages"
                    :disabled="!canEdit"
                    class="w-44"
                    aria-label="Stage"
                    @update:model-value="setStage(String($event))"
                />
                <Button
                    v-if="canEdit"
                    variant="outline"
                    @click="
                        router.post(proposalRoutes.store.url(), {
                            prospect: prospect.id,
                            package: writer.package || null,
                        })
                    "
                    ><FileSignature /> Create proposal</Button
                >
                <Button v-if="prospect.client" as-child>
                    <Link :href="clientRoutes.show(prospect.client.id)"
                        ><UserCheck /> View client</Link
                    >
                </Button>
                <Button
                    v-else-if="canEdit"
                    class="bg-emerald-600 text-white hover:bg-emerald-700"
                    :disabled="converting"
                    @click="convert"
                >
                    <Loader2 v-if="converting" class="animate-spin" />
                    <Handshake v-else />
                    Won — make client
                </Button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button v-if="prospect.email" size="sm" variant="outline" as-child
                ><a :href="`mailto:${prospect.email}`"
                    ><Mail /> {{ prospect.email }}</a
                ></Button
            >
            <Button v-if="prospect.phone" size="sm" variant="outline" as-child
                ><a :href="`tel:${prospect.phone}`"
                    ><Phone /> {{ prospect.phone }}</a
                ></Button
            >
            <Button v-if="whatsappNumber" size="sm" variant="outline" as-child
                ><a
                    :href="`https://wa.me/${whatsappNumber}`"
                    target="_blank"
                    rel="noopener"
                    ><MessageCircle /> WhatsApp</a
                ></Button
            >
            <Button v-if="prospect.website" size="sm" variant="outline" as-child
                ><a :href="prospect.website" target="_blank" rel="noopener"
                    ><Globe /> Website</a
                ></Button
            >
            <Button
                v-if="prospect.maps_url"
                size="sm"
                variant="outline"
                as-child
                ><a :href="prospect.maps_url" target="_blank" rel="noopener"
                    ><MapPin /> Maps</a
                ></Button
            >
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <div class="min-w-0 space-y-6">
                <!-- Message writer -->
                <section
                    v-if="canEdit"
                    class="@container space-y-4 rounded-xl border bg-card p-4 shadow-xs"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-2"
                    >
                        <div>
                            <h2 class="flex items-center gap-2 font-medium">
                                <Sparkles class="size-4 text-violet-500" />
                                Write a message
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                AI drafts it from this business's details and
                                your agency profile. Edit it, then send, copy or
                                log it.
                            </p>
                        </div>
                    </div>

                    <form
                        class="grid gap-3 @lg:grid-cols-3"
                        @submit.prevent="write"
                    >
                        <label class="grid gap-1.5 text-sm font-medium">
                            Message
                            <NativeSelect
                                v-model="writer.kind"
                                :options="options.kinds"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Tone
                            <NativeSelect
                                v-model="writer.tone"
                                :options="options.tones"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            Suggest a package
                            <NativeSelect
                                v-model="writer.package"
                                :options="packages"
                                placeholder="None"
                            />
                        </label>
                        <label
                            class="grid gap-1.5 text-sm font-medium @lg:col-span-3"
                        >
                            Anything to mention? (optional)
                            <input
                                v-model="writer.extra"
                                maxlength="500"
                                placeholder="e.g. we just did a tour for a hotel nearby, offer a free sample scene"
                                :class="fieldClass"
                                class="font-normal"
                            />
                        </label>
                        <div
                            class="flex flex-wrap items-center gap-3 @lg:col-span-3"
                        >
                            <Button
                                type="submit"
                                :disabled="
                                    writer.processing ||
                                    !ai.available ||
                                    !canAfford
                                "
                            >
                                <Loader2
                                    v-if="writer.processing"
                                    class="animate-spin"
                                />
                                <Sparkles v-else />
                                {{
                                    hasDraft ? 'Write another' : 'Write with AI'
                                }}
                            </Button>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="!ai.available"
                                    >AI writing isn't set up yet. You can still
                                    write the message yourself below.</template
                                >
                                <template v-else-if="!canAfford"
                                    >You need {{ ai.cost }} credit to write a
                                    message.</template
                                >
                                <template v-else
                                    >{{ ai.cost }} credit per draft ·
                                    {{ ai.credits }} left</template
                                >
                            </p>
                        </div>
                        <InputError
                            :message="writer.errors.kind"
                            class="@lg:col-span-3"
                        />
                    </form>

                    <div class="space-y-3 border-t pt-4">
                        <label
                            v-if="isEmail"
                            class="grid gap-1.5 text-sm font-medium"
                        >
                            Subject
                            <input
                                v-model="draft.subject"
                                maxlength="200"
                                :class="fieldClass"
                                class="font-normal"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            {{
                                draft.kind === 'call_script'
                                    ? 'Script'
                                    : 'Message'
                            }}
                            <Textarea
                                v-model="draft.body"
                                rows="10"
                                maxlength="10000"
                                class="font-normal"
                                placeholder="Write your message here, or let AI draft it."
                            />
                        </label>
                        <InputError
                            :message="
                                emailForm.errors.body ||
                                emailForm.errors.subject
                            "
                        />
                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                v-if="isEmail"
                                :disabled="
                                    !hasDraft ||
                                    !draft.subject.trim() ||
                                    !!emailBlocked
                                "
                                :title="emailBlocked"
                                @click="confirmSend = true"
                                ><Send /> Send email</Button
                            >
                            <Button
                                v-if="
                                    draft.kind === 'whatsapp' && whatsappNumber
                                "
                                :class="
                                    hasDraft
                                        ? ''
                                        : 'pointer-events-none opacity-50'
                                "
                                :aria-disabled="!hasDraft"
                                as-child
                            >
                                <a
                                    :href="whatsappUrl"
                                    target="_blank"
                                    rel="noopener"
                                    ><MessageCircle /> Open in WhatsApp</a
                                >
                            </Button>
                            <Button
                                variant="outline"
                                :disabled="!hasDraft"
                                @click="copy"
                            >
                                <Check v-if="copied" />
                                <Copy v-else />
                                {{ copied ? 'Copied' : 'Copy' }}
                            </Button>
                            <Button
                                variant="outline"
                                :disabled="!hasDraft || logging"
                                @click="logAsSent"
                            >
                                {{
                                    draft.kind === 'call_script'
                                        ? 'Save to timeline'
                                        : 'Log as sent'
                                }}
                            </Button>
                            <p
                                v-if="isEmail && emailBlocked"
                                class="text-xs text-muted-foreground"
                            >
                                {{ emailBlocked }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Timeline -->
                <section class="space-y-3">
                    <h2 class="font-medium">Timeline</h2>
                    <ActivityTimeline
                        :activities="activities"
                        :store-url="
                            prospectRoutes.activities.store.url(prospect.id)
                        "
                        :channels="options.channels"
                        :can-edit="canEdit"
                    />
                </section>
            </div>

            <!-- Details -->
            <section
                class="h-fit space-y-4 rounded-xl border bg-card p-4 shadow-xs"
            >
                <div>
                    <h2 class="font-medium">Details</h2>
                    <p class="text-xs text-muted-foreground">
                        {{ prospect.source }} · added
                        {{ timeAgo(prospect.created_at) }}
                    </p>
                </div>
                <form class="space-y-4" @submit.prevent="saveDetails">
                    <ProspectFields
                        :form="details"
                        :options="options"
                        :currency="currency"
                        :disabled="!canEdit"
                    />
                    <div v-if="canEdit" class="flex items-center gap-2">
                        <Button
                            type="submit"
                            :disabled="details.processing || !details.isDirty"
                        >
                            <Loader2
                                v-if="details.processing"
                                class="animate-spin"
                            />
                            Save
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="ml-auto text-destructive"
                            @click="confirmDelete = true"
                            ><Trash2 /> Delete</Button
                        >
                    </div>
                </form>
            </section>
        </div>

        <Dialog v-model:open="confirmSend">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Send this email?</DialogTitle>
                    <DialogDescription>
                        To {{ prospect.contact_name || prospect.name }} at
                        {{ prospect.email }}. It's sent under your agency's name
                        with an unsubscribe link, and replies come to your
                        email.
                    </DialogDescription>
                </DialogHeader>
                <p class="rounded-md bg-muted p-3 text-sm font-medium">
                    {{ draft.subject }}
                </p>
                <DialogFooter>
                    <Button variant="ghost" @click="confirmSend = false"
                        >Cancel</Button
                    >
                    <Button :disabled="emailForm.processing" @click="sendEmail">
                        <Loader2
                            v-if="emailForm.processing"
                            class="animate-spin"
                        />
                        <Send v-else /> Send
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="confirmDelete">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Delete {{ prospect.name }}?</DialogTitle>
                    <DialogDescription
                        >Their details, notes and timeline are removed. A client
                        made from them is kept. This can't be
                        undone.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="confirmDelete = false"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="destroy"
                        >Delete</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
