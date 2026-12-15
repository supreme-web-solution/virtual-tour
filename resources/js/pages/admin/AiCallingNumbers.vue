<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppSelect from '@/components/ai-calling/AppSelect.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard as adminDashboard } from '@/routes/admin';
import { settings } from '@/routes/admin/ai-calling';
import { aiCallingCountries } from '@/lib/aiCallingCountries';

interface SharedNumber {
    id: number;
    e164: string;
    label: string | null;
    status: string;
    daily_call_limit: number | null;
    calls_today: number;
    last_error: string | null;
}

interface FreeNumber {
    e164: string;
    country: string;
}

const props = defineProps<{
    sharedMode: boolean;
    ready: boolean;
    problem: string | null;
    numbers: SharedNumber[];
    free: FreeNumber[];
    activeCount: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: adminDashboard() },
            { title: 'AI Calling', href: settings() },
            { title: 'Calling numbers', href: '/admin/ai-calling/numbers' },
        ],
    },
});

const base = '/admin/ai-calling/numbers';

const toggling = ref(false);
function toggleShared() {
    toggling.value = true;
    router.put(
        `${base}/shared`,
        { on: !props.sharedMode },
        {
            preserveScroll: true,
            onFinish: () => (toggling.value = false),
        },
    );
}

const limits = ref<Record<number, string>>(
    Object.fromEntries(
        props.numbers.map((n) => [n.id, n.daily_call_limit?.toString() ?? '']),
    ),
);
function saveLimit(number: SharedNumber) {
    router.patch(
        `${base}/${number.id}/daily-limit`,
        { daily_call_limit: limits.value[number.id] || null },
        { preserveScroll: true },
    );
}

const retrying = ref<number | null>(null);

function retry(number: SharedNumber) {
    retrying.value = number.id;
    router.post(
        `${base}/${number.id}/retry`,
        {},
        {
            preserveScroll: true,
            onFinish: () => (retrying.value = null),
        },
    );
}

function remove(number: SharedNumber) {
    if (
        !confirm(
            `Remove ${number.e164}? Every workspace loses this number for calls.`,
        )
    ) {
        return;
    }
    router.delete(`${base}/${number.id}`, { preserveScroll: true });
}

const connectLabel = ref('');
const connecting = ref<string | null>(null);
function connect(number: FreeNumber) {
    connecting.value = number.e164;
    router.post(
        `${base}/connect`,
        { e164: number.e164, label: connectLabel.value || null },
        {
            preserveScroll: true,
            onFinish: () => (connecting.value = null),
        },
    );
}

const searchCountry = ref('US');
const searchArea = ref('');
const searching = ref(false);
const searchError = ref<string | null>(null);
const found = ref<{ e164: string; locality?: string | null }[]>([]);

async function search() {
    searching.value = true;
    searchError.value = null;
    try {
        const query = new URLSearchParams({
            country: searchCountry.value.toUpperCase(),
            area_code: searchArea.value,
        });
        const response = await fetch(`${base}/search?${query.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await response.json();
        found.value = data.numbers ?? [];
        searchError.value = data.message ?? null;
    } catch {
        searchError.value =
            'We could not search for numbers right now. Please try again.';
    } finally {
        searching.value = false;
    }
}

const buying = ref<string | null>(null);
function buy(e164: string) {
    buying.value = e164;
    router.post(
        `${base}/buy`,
        {
            e164,
            country: searchCountry.value.toUpperCase(),
            label: null,
        },
        {
            preserveScroll: true,
            onFinish: () => (buying.value = null),
        },
    );
}

const canTurnOn = computed(() => props.activeCount > 0);
const statusLabel = (status: string) =>
    status === 'active'
        ? 'Ready'
        : status === 'error'
          ? 'Needs attention'
          : 'Setting up';
</script>

<template>
    <Head title="Calling numbers" />

    <div class="space-y-6 p-4 md:p-6">
        <Heading
            title="Calling numbers"
            description="Numbers you set up here are the ones every workspace calls from while shared numbers are on."
        />

        <div
            v-if="problem"
            class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
        >
            {{ problem }}
        </div>
        <div
            v-if="!ready"
            class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
        >
            The carrier and calling provider keys are not set up yet, so numbers
            cannot be bought or added.
        </div>

        <section class="rounded-2xl border bg-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-semibold">Shared numbers</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            sharedMode
                                ? 'On. Every workspace calls from these numbers, and customers cannot buy their own.'
                                : 'Off. Workspaces use the numbers they set up themselves.'
                        }}
                    </p>
                </div>
                <Button
                    type="button"
                    :variant="sharedMode ? 'outline' : 'default'"
                    :disabled="toggling || (!sharedMode && !canTurnOn)"
                    data-test="toggle-shared"
                    @click="toggleShared"
                >
                    {{
                        sharedMode
                            ? 'Turn shared numbers off'
                            : 'Turn shared numbers on'
                    }}
                </Button>
            </div>
            <p
                v-if="!sharedMode && !canTurnOn"
                class="mt-3 text-xs text-muted-foreground"
            >
                {{
                    numbers.length
                        ? 'None of your numbers is ready yet. Fix or remove the one below first.'
                        : 'Add at least one number below first.'
                }}
            </p>
        </section>

        <section class="rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Your numbers</h2>
            <p class="mb-4 text-sm text-muted-foreground">
                Set how many calls a number may place each day. Leave it empty
                for no limit.
            </p>

            <p
                v-if="numbers.length === 0"
                class="text-sm text-muted-foreground"
            >
                No shared numbers yet.
            </p>

            <ul v-else class="divide-y">
                <li
                    v-for="number in numbers"
                    :key="number.id"
                    class="flex flex-wrap items-center gap-4 py-3"
                    data-test="shared-number"
                >
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">
                            {{ number.e164 }}
                            <span
                                v-if="number.label"
                                class="font-normal text-muted-foreground"
                                >· {{ number.label }}</span
                            >
                        </div>
                        <div class="text-xs text-muted-foreground">
                            {{ statusLabel(number.status) }} ·
                            {{ number.calls_today }} call{{
                                number.calls_today === 1 ? '' : 's'
                            }}
                            today
                        </div>
                        <div
                            v-if="number.last_error"
                            class="text-xs text-destructive"
                        >
                            {{ number.last_error }}
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <Label :for="`limit-${number.id}`" class="text-xs"
                            >Calls a day</Label
                        >
                        <Input
                            :id="`limit-${number.id}`"
                            v-model="limits[number.id]"
                            type="number"
                            min="0"
                            placeholder="No limit"
                            class="h-9 w-28"
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            @click="saveLimit(number)"
                        >
                            Save
                        </Button>
                    </div>

                    <Button
                        v-if="number.status === 'error'"
                        type="button"
                        size="sm"
                        :disabled="retrying !== null"
                        @click="retry(number)"
                    >
                        {{
                            retrying === number.id ? 'Setting up…' : 'Try again'
                        }}
                    </Button>

                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        class="text-destructive"
                        @click="remove(number)"
                    >
                        Remove
                    </Button>
                </li>
            </ul>
        </section>

        <section class="rounded-2xl border bg-card p-5">
            <h2 class="font-semibold">Add a number</h2>

            <div v-if="free.length > 0" class="mt-3">
                <p class="mb-2 text-sm text-muted-foreground">
                    Numbers already in your carrier account:
                </p>
                <div class="mb-3 grid gap-2 sm:max-w-md">
                    <Label for="connect-label">Label (optional)</Label>
                    <Input
                        id="connect-label"
                        v-model="connectLabel"
                        placeholder="Main line"
                    />
                </div>
                <ul class="divide-y">
                    <li
                        v-for="number in free"
                        :key="number.e164"
                        class="flex items-center justify-between py-2"
                    >
                        <span
                            >{{ number.e164 }}
                            <span class="text-xs text-muted-foreground">{{
                                number.country
                            }}</span></span
                        >
                        <Button
                            type="button"
                            size="sm"
                            :disabled="connecting !== null"
                            @click="connect(number)"
                        >
                            Add
                        </Button>
                    </li>
                </ul>
            </div>

            <div class="mt-5">
                <p class="mb-2 text-sm text-muted-foreground">
                    Or buy a new number:
                </p>
                <div class="flex flex-wrap items-end gap-2">
                    <div class="grid gap-1">
                        <Label for="country">Country</Label>
                        <AppSelect
                            id="country"
                            v-model="searchCountry"
                            aria-label="Country"
                            class="h-9 w-48 rounded-lg border bg-background px-3 text-sm"
                        >
                            <option
                                v-for="c in aiCallingCountries"
                                :key="c.code"
                                :value="c.code"
                            >
                                {{ c.name }}
                            </option>
                        </AppSelect>
                    </div>
                    <div class="grid gap-1">
                        <Label for="area">Area code (optional)</Label>
                        <Input
                            id="area"
                            v-model="searchArea"
                            class="h-9 w-32"
                        />
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="searching || !ready"
                        @click="search"
                    >
                        {{ searching ? 'Searching…' : 'Search' }}
                    </Button>
                </div>
                <p v-if="searchError" class="mt-2 text-sm text-destructive">
                    {{ searchError }}
                </p>
                <ul v-if="found.length" class="mt-3 divide-y">
                    <li
                        v-for="number in found"
                        :key="number.e164"
                        class="flex items-center justify-between py-2"
                    >
                        <span
                            >{{ number.e164 }}
                            <span
                                v-if="number.locality"
                                class="text-xs text-muted-foreground"
                                >{{ number.locality }}</span
                            ></span
                        >
                        <Button
                            type="button"
                            size="sm"
                            :disabled="buying !== null"
                            @click="buy(number.e164)"
                        >
                            {{ buying === number.e164 ? 'Buying…' : 'Buy' }}
                        </Button>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>
