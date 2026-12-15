<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import StatusPill from '@/components/ai-calling/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { aiCallingCountries } from '@/lib/aiCallingCountries';
import { useAiCallingUrl } from '@/lib/aiCalling';
import { jsonRequest } from '@/lib/jsonRequest';
import { Phone, Search, ShieldCheck } from '@lucide/vue';

const props = defineProps<{ disabled?: boolean }>();

const countries = aiCallingCountries;

interface Found {
    e164: string;
    locality?: string | null;
}

type NumberType = 'local' | 'national' | 'mobile';

interface Order {
    id: number;
    country: string;
    number_type: NumberType;
    status:
        | 'awaiting_documents'
        | 'in_review'
        | 'action_needed'
        | 'declined'
        | 'expired';
    e164: string | null;
    note: string | null;
    continue_url: string | null;
    id_check_url: string | null;
}

const typeNames: Record<NumberType, string> = {
    local: 'Local number',
    national: 'National number',
    mobile: 'Mobile number',
};

const orderStates = {
    awaiting_documents: { label: 'Waiting for your documents', tone: 'amber' },
    in_review: { label: 'In review', tone: 'blue' },
    action_needed: { label: 'More information needed', tone: 'amber' },
    declined: { label: 'Declined', tone: 'red' },
    expired: { label: 'Link expired', tone: 'grey' },
} as const;

const countryName = (code: string) =>
    countries.find((c) => c.code === code)?.name ?? code;

const url = useAiCallingUrl();
const loading = ref(!props.disabled);
const free = ref<Found[]>([]);
const canBuy = ref(false);
/** Shared numbers are on: Tourverse provides the numbers, so nothing is bought or added here. */
const shared = ref(false);
const fee = ref(0);
const message = ref('');
const busy = ref<string | null>(null);

const showNew = ref(false);
const country = ref('US');
const areaCode = ref('');
const searching = ref(false);
const results = ref<Found[]>([]);
const searched = ref(false);

// Which number types each country sells, and whether they need identity documents.
const rules = ref<Record<string, Partial<Record<NumberType, boolean>>>>({});
const orders = ref<Order[]>([]);
const supportEmail = ref<string | null>(null);
const numberType = ref<NumberType>('local');
const verifying = ref(false);
// Set by the verification page when it sends the customer back.
const documentsSent = ref(
    new URLSearchParams(window.location.search).get('kyc') === 'submitted',
);

const types = computed(
    () => Object.keys(rules.value[country.value] ?? {}) as NumberType[],
);
// True when every number sold in the country asks for documents first.
const asksForDocuments = (code: string) => {
    const sold = Object.values(rules.value[code] ?? {});

    return sold.length > 0 && sold.every(Boolean);
};
const needsDocuments = computed(() => asksForDocuments(country.value));

watch([country, rules], () => {
    results.value = [];
    searched.value = false;
    message.value = '';
    numberType.value = types.value[0] ?? 'local';
});

async function load() {
    loading.value = true;
    const res = await jsonRequest<{
        numbers: Found[];
        can_buy: boolean;
        shared?: boolean;
        monthly_fee: number;
        rules: Record<string, Partial<Record<NumberType, boolean>>>;
        orders: Order[];
        arrived: number;
        support_email: string | null;
        message?: string;
    }>(url('/numbers/free'));
    loading.value = false;

    if (!res.ok) {
        message.value = res.message;

        return;
    }

    free.value = res.data.numbers;
    canBuy.value = res.data.can_buy;
    shared.value = res.data.shared ?? false;
    fee.value = res.data.monthly_fee;
    rules.value = res.data.rules ?? {};
    orders.value = res.data.orders ?? [];
    supportEmail.value = res.data.support_email;
    message.value = res.data.message ?? '';
    showNew.value =
        free.value.length === 0 && orders.value.length === 0 && canBuy.value;

    // An approved number just joined the workspace: show it on the page.
    if (res.data.arrived > 0) {
        router.reload();
    }
}

async function search() {
    searching.value = true;
    message.value = '';
    const query = new URLSearchParams({ country: country.value });

    if (areaCode.value.trim()) {
        query.set('area_code', areaCode.value.trim());
    }

    const res = await jsonRequest<{ numbers: Found[]; message?: string }>(
        url(`/numbers/search?${query}`),
    );
    searching.value = false;

    if (!res.ok) {
        message.value = res.message;

        return;
    }

    results.value = res.data.numbers;
    message.value = res.data.message ?? '';
    searched.value = true;
}

function pick(e164: string, isNew: boolean) {
    if (
        isNew &&
        !confirm(
            fee.value > 0
                ? `Get ${e164}? It costs ${fee.value} calling credits a month.`
                : `Get ${e164} as your calling number?`,
        )
    ) {
        return;
    }

    send(e164, isNew);
}

function send(e164: string, isNew: boolean, another = false) {
    // Set when the carrier wants a second number in a few minutes confirmed.
    let question = '';

    busy.value = e164;
    router.post(
        url(isNew ? '/numbers/buy' : '/numbers'),
        isNew ? { e164, country: country.value, another } : { e164 },
        {
            preserveScroll: true,
            onError: (errors) => (question = errors.another_number ?? ''),
            onFinish: () => {
                busy.value = null;

                if (
                    question &&
                    confirm(
                        `A number was bought a few minutes ago. Nothing new has been bought yet. Get ${e164} too?`,
                    )
                ) {
                    send(e164, isNew, true);

                    return;
                }

                results.value = [];
                searched.value = false;
                load();
            },
        },
    );
}

function startCheck() {
    verifying.value = true;
    router.post(
        url('/numbers/verify'),
        { country: country.value, number_type: numberType.value },
        {
            preserveScroll: true,
            onFinish: () => (verifying.value = false),
        },
    );
}

function removeOrder(id: number) {
    router.delete(url(`/numbers/orders/${id}`), {
        preserveScroll: true,
        onFinish: () => load(),
    });
}

onMounted(() => {
    if (!props.disabled) {
        load();
    }
});

const row =
    'flex items-center gap-3 rounded-xl border bg-background px-3 py-2 text-sm';
const field =
    'h-10 rounded-lg border bg-background px-3 text-sm outline-none transition focus:border-primary focus:ring-2 focus:ring-primary/20';
</script>

<template>
    <div class="space-y-3">
        <div
            v-if="loading"
            class="space-y-2"
            role="status"
            aria-label="Looking for numbers"
        >
            <div class="h-11 animate-pulse rounded-xl bg-muted" />
        </div>

        <template v-else-if="!disabled">
            <p
                v-if="documentsSent"
                role="status"
                class="rounded-xl border border-primary/30 bg-primary/5 px-3 py-2 text-sm"
            >
                Your documents were sent. The number appears here once the phone
                carrier approves them, which can take a few business days.
            </p>

            <div v-if="orders.length">
                <div class="mb-2 text-sm font-medium">Requested numbers</div>
                <ul class="space-y-2">
                    <li
                        v-for="o in orders"
                        :key="o.id"
                        class="rounded-xl border bg-background px-3 py-2 text-sm"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <ShieldCheck class="size-4 text-primary" />
                            <span class="flex-1 font-medium">
                                {{ countryName(o.country) }} ·
                                {{ typeNames[o.number_type] }}
                                <template v-if="o.e164"
                                    >· {{ o.e164 }}</template
                                >
                            </span>
                            <StatusPill :tone="orderStates[o.status].tone">
                                {{ orderStates[o.status].label }}
                            </StatusPill>
                        </div>
                        <p
                            v-if="o.note"
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            {{ o.note }}
                        </p>
                        <p
                            v-if="
                                o.status === 'action_needed' ||
                                o.status === 'declined'
                            "
                            class="mt-1 text-xs text-muted-foreground"
                        >
                            <a
                                v-if="supportEmail"
                                :href="`mailto:${supportEmail}`"
                                class="font-medium text-primary underline"
                                >Contact support</a
                            >
                            <template v-else>Please contact support</template>
                            {{
                                o.status === 'declined'
                                    ? 'if you need help with this check.'
                                    : 'to finish the check.'
                            }}
                        </p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <Button v-if="o.continue_url" as-child size="sm">
                                <a :href="o.continue_url">Send documents</a>
                            </Button>
                            <Button v-if="o.id_check_url" as-child size="sm">
                                <a
                                    :href="o.id_check_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    >Verify your ID</a
                                >
                            </Button>
                            <Button
                                v-if="
                                    o.status !== 'in_review' &&
                                    o.status !== 'action_needed'
                                "
                                type="button"
                                size="sm"
                                variant="ghost"
                                @click="removeOrder(o.id)"
                            >
                                Remove
                            </Button>
                        </div>
                    </li>
                </ul>
            </div>

            <div
                v-if="shared"
                class="rounded-xl border bg-muted/40 px-4 py-3 text-sm"
                data-test="shared-numbers-notice"
            >
                Tourverse provides the calling numbers for everyone right now,
                so there is nothing to buy or add. Your campaigns call from
                them.
            </div>

            <div v-if="free.length">
                <div class="mb-2 text-sm font-medium">Ready to use</div>
                <ul class="space-y-2">
                    <li v-for="n in free" :key="n.e164" :class="row">
                        <Phone class="size-4 text-primary" />
                        <span class="flex-1 font-medium">{{ n.e164 }}</span>
                        <Button
                            size="sm"
                            :disabled="busy !== null"
                            @click="pick(n.e164, false)"
                        >
                            {{
                                busy === n.e164
                                    ? 'Setting up…'
                                    : 'Use this number'
                            }}
                        </Button>
                    </li>
                </ul>
            </div>

            <template v-if="canBuy">
                <Button
                    v-if="(free.length || orders.length) && !showNew"
                    type="button"
                    variant="link"
                    class="px-0"
                    @click="showNew = true"
                >
                    Get a different number
                </Button>

                <div v-if="showNew" class="space-y-3">
                    <p class="text-xs text-muted-foreground">
                        Choose where your calls come from. People are more
                        likely to pick up a local number.
                        <template v-if="fee > 0"
                            >Each number costs {{ fee }} calling credits a
                            month.</template
                        >
                    </p>
                    <form
                        class="flex flex-wrap gap-2"
                        @submit.prevent="needsDocuments || search()"
                    >
                        <AppSelect
                            v-model="country"
                            aria-label="Country"
                            :class="field"
                        >
                            <option
                                v-for="c in countries"
                                :key="c.code"
                                :value="c.code"
                            >
                                {{ c.name
                                }}{{
                                    asksForDocuments(c.code)
                                        ? ' (ID check)'
                                        : ''
                                }}
                            </option>
                        </AppSelect>
                        <template v-if="!needsDocuments">
                            <input
                                v-model="areaCode"
                                placeholder="Area code (optional)"
                                aria-label="Area code"
                                :class="field"
                                class="w-44"
                            />
                            <Button
                                type="submit"
                                class="h-10"
                                :disabled="searching"
                            >
                                <Search class="size-4" />
                                {{ searching ? 'Searching…' : 'Find numbers' }}
                            </Button>
                        </template>
                    </form>

                    <div
                        v-if="needsDocuments"
                        class="space-y-3 rounded-xl border bg-muted/40 p-3"
                    >
                        <p class="text-sm">
                            Numbers in {{ countryName(country) }} need an
                            identity check first. You send your ID and address
                            details on a secure verification page, the phone
                            carrier reviews them, then your number is assigned
                            and appears here. You can't pick the exact number.
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Have your ID or business registration and proof of
                            address ready. Approval can take a few business
                            days.
                            <template v-if="fee > 0"
                                >The monthly charge starts once the number is
                                active.</template
                            >
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <AppSelect
                                v-model="numberType"
                                aria-label="Number type"
                                :class="field"
                            >
                                <option v-for="t in types" :key="t" :value="t">
                                    {{ typeNames[t] }}
                                </option>
                            </AppSelect>
                            <Button
                                type="button"
                                class="h-10"
                                :disabled="verifying"
                                @click="startCheck"
                            >
                                <ShieldCheck class="size-4" />
                                {{
                                    verifying
                                        ? 'Opening…'
                                        : 'Start identity check'
                                }}
                            </Button>
                        </div>
                    </div>

                    <ul
                        v-if="results.length && !needsDocuments"
                        class="space-y-2"
                    >
                        <li v-for="n in results" :key="n.e164" :class="row">
                            <Phone class="size-4 text-primary" />
                            <span class="flex-1">
                                <span class="font-medium">{{ n.e164 }}</span>
                                <span
                                    v-if="n.locality"
                                    class="text-muted-foreground"
                                >
                                    · {{ n.locality }}</span
                                >
                            </span>
                            <Button
                                size="sm"
                                :disabled="busy !== null"
                                @click="pick(n.e164, true)"
                            >
                                {{
                                    busy === n.e164
                                        ? 'Setting up…'
                                        : 'Get this number'
                                }}
                            </Button>
                        </li>
                    </ul>
                    <p
                        v-else-if="searched && !message"
                        class="text-sm text-muted-foreground"
                    >
                        No numbers found. Try another area code.
                    </p>
                </div>
            </template>

            <p
                v-else-if="!free.length && !orders.length && !message"
                class="text-sm text-muted-foreground"
            >
                No numbers are available right now. Please contact support.
            </p>
            <p v-if="message" role="alert" class="text-sm text-destructive">
                {{ message }}
            </p>
        </template>
    </div>
</template>
