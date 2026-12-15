<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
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
    PhoneCall,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActivityTimeline from '@/components/crm/ActivityTimeline.vue';
import ProspectFields from '@/components/crm/ProspectFields.vue';
import type { ProspectFieldValues } from '@/components/crm/ProspectFields.vue';
import type { CrmActivity } from '@/components/crm/types';
import InfoHint from '@/components/InfoHint.vue';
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
import { useGenerationStatus } from '@/composables/useGenerationStatus';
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
    email_lookup_status: string;
    email_lookup_empty: boolean;
};

type Draft = { subject: string; body: string; kind: string };

const page = usePage();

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

// Email lookup: runs in the background, so check back until it finishes.
const lookingUpEmail = computed(
    () => props.prospect.email_lookup_status === 'queued',
);
useGenerationStatus(() => lookingUpEmail.value, ['prospect'], 3000);

function findEmail(): void {
    router.post(
        prospectRoutes.emailLookup.url(props.prospect.id),
        { website: details.website.trim() || undefined },
        { preserveScroll: true },
    );
}

watch(
    () => props.prospect.email_lookup_status,
    (status, previous) => {
        if (previous !== 'queued' || status === 'queued') {
            return;
        }

        if (props.prospect.email) {
            details.email = props.prospect.email;
            details.defaults('email', props.prospect.email);
            toast.success('Email saved.');
        } else if (props.prospect.email_lookup_empty) {
            toast.error('No email was found for this business.');
        } else if (status === 'failed') {
            toast.error(
                'The email lookup could not be completed. Please try again.',
            );
        }
    },
);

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

const writerOpen = ref(false);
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
            onSuccess: () => {
                clearDraft();
                writerOpen.value = false;
            },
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
                writerOpen.value = false;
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
            <Button
                v-if="
                    prospect.phone &&
                    canEdit &&
                    page.props.workspace?.ai_calling
                "
                size="sm"
                variant="outline"
                as-child
                ><Link :href="`/ai-calling/campaigns?prospects=${prospect.id}`"
                    ><PhoneCall /> Call with AI</Link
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
                <!-- Reach out -->
                <section
                    v-if="canEdit"
                    class="flex flex-wrap items-center gap-4 rounded-xl border bg-card p-4 shadow-xs"
                >
                    <span
                        class="grid size-11 shrink-0 place-items-center rounded-xl bg-violet-500/10 text-violet-600 dark:text-violet-400"
                    >
                        <Send class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-medium">Reach out to this business</h2>
                        <p class="text-sm text-muted-foreground">
                            <template v-if="hasDraft"
                                >You have a message in progress. Open it to keep
                                editing, send or copy it.</template
                            >
                            <template v-else
                                >Write an email, WhatsApp message or call
                                script. AI can draft it for you, or you can
                                write your own.</template
                            >
                        </p>
                    </div>
                    <Button @click="writerOpen = true">
                        <Sparkles v-if="!hasDraft" />
                        <Send v-else />
                        {{ hasDraft ? 'Continue message' : 'Write a message' }}
                    </Button>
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
                        :email-lookup="
                            canEdit
                                ? {
                                      status: prospect.email_lookup_status,
                                      empty: prospect.email_lookup_empty,
                                      mapsUrl:
                                          details.maps_url || prospect.maps_url,
                                  }
                                : undefined
                        "
                        @lookup="findEmail"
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

        <!-- Write a message -->
        <Dialog v-model:open="writerOpen">
            <DialogContent
                class="max-h-[90vh] gap-5 overflow-y-auto sm:max-w-2xl"
            >
                <DialogHeader>
                    <DialogTitle
                        >Write a message to {{ prospect.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Choose what to send, let AI draft it if you like, then
                        edit and send it.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="write">
                    <p class="flex items-center gap-2 text-sm font-medium">
                        <span
                            class="grid size-5 place-items-center rounded-full bg-primary/10 text-xs text-primary"
                            >1</span
                        >
                        What do you want to send?
                    </p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="kind in options.kinds"
                            :key="kind.value"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-sm transition"
                            :class="
                                writer.kind === kind.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card text-muted-foreground hover:text-foreground'
                            "
                            @click="writer.kind = kind.value"
                        >
                            {{ kind.label }}
                        </button>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="grid gap-1.5 text-sm font-medium">
                            <span class="flex items-center gap-1.5"
                                >Tone
                                <InfoHint
                                    text="How the message sounds. Friendly suits most local businesses. Choose formal for larger companies."
                            /></span>
                            <NativeSelect
                                v-model="writer.tone"
                                :options="options.tones"
                            />
                        </label>
                        <label class="grid gap-1.5 text-sm font-medium">
                            <span class="flex items-center gap-1.5"
                                >Package to suggest
                                <InfoHint
                                    text="Pick one of your service packages and the message will mention it. Leave on None to just start a conversation."
                            /></span>
                            <NativeSelect
                                v-model="writer.package"
                                :options="packages"
                                placeholder="None"
                            />
                        </label>
                    </div>
                    <label class="grid gap-1.5 text-sm font-medium">
                        <span class="flex items-center gap-1.5"
                            >Anything to mention? (optional)
                            <InfoHint
                                text="Add a detail you want in the message, such as a recent job nearby or an offer. AI will work it in."
                        /></span>
                        <input
                            v-model="writer.extra"
                            maxlength="500"
                            placeholder="e.g. we just did a tour for a hotel nearby, offer a free sample scene"
                            :class="fieldClass"
                            class="font-normal"
                        />
                    </label>

                    <div
                        class="flex flex-wrap items-center gap-3 rounded-xl border border-dashed bg-muted/30 p-3"
                    >
                        <Button
                            type="submit"
                            :disabled="
                                writer.processing || !ai.available || !canAfford
                            "
                        >
                            <Loader2
                                v-if="writer.processing"
                                class="animate-spin"
                            />
                            <Sparkles v-else />
                            {{
                                hasDraft
                                    ? 'Draft another with AI'
                                    : 'Draft it with AI'
                            }}
                        </Button>
                        <p class="min-w-0 flex-1 text-xs text-muted-foreground">
                            <template v-if="!ai.available"
                                >AI drafting isn't set up yet. You can still
                                write the message yourself below.</template
                            >
                            <template v-else-if="!canAfford"
                                >You need {{ ai.cost }} credit to draft a
                                message. You can still write it yourself
                                below.</template
                            >
                            <template v-else
                                >AI writes it from this business's details and
                                your agency profile. Costs {{ ai.cost }} credit
                                ({{ ai.credits }} left).</template
                            >
                        </p>
                    </div>
                    <InputError :message="writer.errors.kind" />
                </form>

                <div class="space-y-3 border-t pt-4">
                    <p class="flex items-center gap-2 text-sm font-medium">
                        <span
                            class="grid size-5 place-items-center rounded-full bg-primary/10 text-xs text-primary"
                            >2</span
                        >
                        Your message
                    </p>
                    <label
                        v-if="isEmail"
                        class="grid gap-1.5 text-sm font-medium"
                    >
                        Subject
                        <input
                            v-model="draft.subject"
                            maxlength="200"
                            placeholder="e.g. A virtual tour for your hotel"
                            :class="fieldClass"
                            class="font-normal"
                        />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        {{
                            draft.kind === 'call_script' ? 'Script' : 'Message'
                        }}
                        <Textarea
                            v-model="draft.body"
                            rows="9"
                            maxlength="10000"
                            class="font-normal"
                            placeholder="Write your message here, or use “Draft it with AI” above."
                        />
                    </label>
                    <InputError
                        :message="
                            emailForm.errors.body || emailForm.errors.subject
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
                            v-if="draft.kind === 'whatsapp' && whatsappNumber"
                            :class="
                                hasDraft ? '' : 'pointer-events-none opacity-50'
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
                        <span class="inline-flex items-center gap-1">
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
                            <InfoHint
                                text="Use this after you sent the message yourself, for example from your phone. It adds the message to this business's timeline so your team can see it."
                            />
                        </span>
                    </div>
                    <p
                        v-if="isEmail && emailBlocked"
                        class="flex items-start gap-1.5 rounded-lg bg-amber-500/10 p-2 text-xs text-amber-700 dark:text-amber-300"
                    >
                        {{ emailBlocked }}
                        Use the small search button in the Email box on the
                        right to find it.
                    </p>
                </div>
            </DialogContent>
        </Dialog>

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
