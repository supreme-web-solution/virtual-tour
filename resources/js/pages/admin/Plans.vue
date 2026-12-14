<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    Package as HeaderIcon,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatEntitlement, formatPlanPrice } from '@/lib/billing';
import admin from '@/routes/admin';
import type { AdminPlan, EntitlementDefinition } from '@/types';

const props = defineProps<{
    plans: AdminPlan[];
    entitlementDefinitions: EntitlementDefinition[];
    currencies: string[];
    defaults: {
        currency: string;
        entitlements: Record<string, number | boolean | null>;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'Plans', href: admin.plans.index() },
        ],
    },
});

const page = usePage();
const planError = computed(
    () => (page.props.errors as Record<string, string>).plan,
);

const limitDefinitions = computed(() =>
    props.entitlementDefinitions.filter((definition) => !definition.feature),
);
const featureDefinitions = computed(() =>
    props.entitlementDefinitions.filter((definition) => definition.feature),
);
const currencyOptions = computed(() =>
    Array.from(
        new Set([...props.currencies, props.defaults.currency, form.currency]),
    ).map((code) => ({ value: code, label: code })),
);

const featuresOf = (plan: AdminPlan): EntitlementDefinition[] =>
    featureDefinitions.value.filter(
        (definition) => plan.entitlements[definition.key] === true,
    );

/**
 * Limits are edited as text ("" = unlimited) and features as booleans.
 */
const form = useForm({
    name: '',
    slug: '',
    description: '',
    pricing: 'paid' as 'free' | 'paid' | 'contact',
    price: '',
    currency: 'USD',
    is_default: false,
    is_active: true,
    sort_order: 0,
    limits: {} as Record<string, string>,
    features: {} as Record<string, boolean>,
});

const errors = computed(() => form.errors as Record<string, string>);
const editing = ref<AdminPlan | null>(null);
const formOpen = ref(false);
const moreOpen = ref(false);

const priceChoices = [
    { value: 'free' as const, label: 'Free' },
    { value: 'paid' as const, label: 'Monthly price' },
    { value: 'contact' as const, label: 'Contact us' },
];

function fill(
    plan: AdminPlan | null,
    source: Record<string, number | boolean | null>,
): void {
    form.clearErrors();
    moreOpen.value = false;
    form.name = plan?.name ?? '';
    form.slug = plan?.slug ?? '';
    form.description = plan?.description ?? '';
    form.pricing = !plan
        ? 'paid'
        : plan.price_monthly === null
          ? 'contact'
          : plan.price_monthly === 0
            ? 'free'
            : 'paid';
    form.price = plan?.price_monthly ? String(plan.price_monthly / 100) : '';
    form.currency = plan?.currency ?? props.defaults.currency;
    form.is_default = plan?.is_default ?? false;
    form.is_active = plan?.is_active ?? true;
    form.sort_order = plan?.sort_order ?? props.plans.length;
    form.limits = Object.fromEntries(
        limitDefinitions.value.map((definition) => [
            definition.key,
            source[definition.key] === null ||
            source[definition.key] === undefined
                ? ''
                : String(source[definition.key]),
        ]),
    );
    form.features = Object.fromEntries(
        featureDefinitions.value.map((definition) => [
            definition.key,
            source[definition.key] === true,
        ]),
    );
}

function openCreate(): void {
    editing.value = null;
    fill(null, props.defaults.entitlements);
    formOpen.value = true;
}

function openEdit(plan: AdminPlan): void {
    editing.value = plan;
    fill(plan, plan.entitlements);
    formOpen.value = true;
}

/** A new plan that starts with the same contents as an existing one. */
function openCopy(plan: AdminPlan): void {
    editing.value = null;
    fill(plan, plan.entitlements);
    form.name = `${plan.name} copy`;
    form.slug = '';
    form.is_default = false;
    form.sort_order = props.plans.length;
    formOpen.value = true;
}

/** The short code is made from the name unless one was typed. */
function slugFor(name: string): string {
    const base =
        name
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/(^-|-$)/g, '') || 'plan';
    let slug = base;

    for (let n = 2; props.plans.some((plan) => plan.slug === slug); n++) {
        slug = `${base}-${n}`;
    }

    return slug;
}

function submit(): void {
    const target = editing.value
        ? admin.plans.update(editing.value.id)
        : admin.plans.store();

    form.transform((data) => ({
        name: data.name,
        slug: data.slug.trim() || slugFor(data.name),
        description: data.description || null,
        price_monthly:
            data.pricing === 'contact'
                ? null
                : data.pricing === 'free'
                  ? 0
                  : Math.round(Number(data.price) * 100),
        currency: data.currency,
        is_default: data.is_default,
        is_active: data.is_active,
        sort_order: Number(data.sort_order) || 0,
        entitlements: {
            ...Object.fromEntries(
                Object.entries(data.limits).map(([key, value]) => [
                    key,
                    String(value).trim() === '' ? null : Number(value),
                ]),
            ),
            ...data.features,
        },
    })).submit(target, {
        preserveScroll: true,
        onSuccess: () => {
            formOpen.value = false;
        },
        onError: (failed) => {
            moreOpen.value = Boolean(failed.slug || failed.currency);
        },
    });
}

const deleting = ref<AdminPlan | null>(null);

function confirmDelete(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(admin.plans.destroy(deleting.value.id).url, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="Plans · Admin" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <PageHeader
            title="Plans"
            :icon="HeaderIcon"
            tone="emerald"
            description="What people get, and what it costs. Saving a plan changes it for everyone on it."
        >
            <template #actions>
                <Button @click="openCreate"><Plus /> New plan</Button>
            </template>
        </PageHeader>

        <p class="text-sm text-muted-foreground">
            The plan marked “New accounts start here” is given to everyone who
            signs up. To move someone to another plan, open their account under
            <Link
                :href="admin.workspaces.index()"
                class="underline underline-offset-4"
                >Workspaces</Link
            >. Online card payment for plans is not available yet.
        </p>

        <p
            v-if="planError"
            class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
        >
            {{ planError }}
        </p>

        <div
            v-if="!plans.length"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <h2 class="font-medium">No plans yet</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Until there is a plan, nobody is limited. Start with a free one
                and make it the default.
            </p>
            <Button class="mt-4" @click="openCreate"
                ><Plus /> Create the first plan</Button
            >
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <article
                v-for="plan in plans"
                :key="plan.id"
                class="flex flex-col rounded-xl border bg-card p-5 shadow-sm"
                :class="{
                    'border-primary': plan.is_default,
                    'opacity-70': !plan.is_active,
                }"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-medium">{{ plan.name }}</h2>
                    <span
                        v-if="plan.is_default"
                        class="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary"
                        >New accounts start here</span
                    >
                    <span
                        v-if="!plan.is_active"
                        class="rounded-full bg-muted px-2 py-0.5 text-xs"
                        >Hidden</span
                    >
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums">
                    {{ formatPlanPrice(plan.price_monthly, plan.currency) }}
                    <span
                        v-if="plan.price_monthly"
                        class="text-sm font-normal text-muted-foreground"
                        >a month</span
                    >
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ plan.description }}
                </p>
                <p class="mt-2 text-xs text-muted-foreground">
                    {{ plan.workspaces ?? 0 }}
                    {{ plan.workspaces === 1 ? 'account' : 'accounts' }}
                    assigned
                </p>

                <dl class="mt-3 space-y-1 border-t pt-3 text-sm">
                    <div
                        v-for="definition in limitDefinitions"
                        :key="definition.key"
                        class="flex justify-between gap-3"
                    >
                        <dt class="text-muted-foreground">
                            {{ definition.label.replace(' (MB)', '') }}
                        </dt>
                        <dd class="tabular-nums">
                            {{
                                formatEntitlement(
                                    definition.key,
                                    plan.entitlements[definition.key] ?? null,
                                )
                            }}
                        </dd>
                    </div>
                </dl>
                <ul class="mt-3 space-y-1 border-t pt-3 text-sm">
                    <li
                        v-for="definition in featuresOf(plan)"
                        :key="definition.key"
                        class="flex items-start gap-2"
                    >
                        <Check
                            class="mt-0.5 size-4 shrink-0 text-emerald-600"
                        />
                        {{ definition.label }}
                    </li>
                    <li
                        v-if="!featuresOf(plan).length"
                        class="text-muted-foreground"
                    >
                        No extra features
                    </li>
                </ul>

                <div class="mt-auto flex gap-2 pt-4">
                    <Button size="sm" @click="openEdit(plan)"
                        ><Pencil /> Edit</Button
                    >
                    <Button size="sm" variant="outline" @click="openCopy(plan)"
                        ><Copy /> Copy</Button
                    >
                    <Button
                        v-if="!plan.is_default"
                        size="icon"
                        variant="ghost"
                        class="ml-auto size-8"
                        :aria-label="`Delete ${plan.name}`"
                        @click="deleting = plan"
                        ><Trash2
                    /></Button>
                </div>
            </article>
        </div>

        <!-- Create / edit -->
        <Dialog v-model:open="formOpen">
            <DialogContent
                class="max-h-[90dvh] gap-5 overflow-y-auto sm:max-w-2xl"
            >
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? `Edit ${editing.name}` : 'New plan'
                    }}</DialogTitle>
                    <DialogDescription>
                        Three short steps. Lowering a limit never deletes
                        anything; people just cannot add more.
                    </DialogDescription>
                </DialogHeader>

                <form class="grid gap-7" @submit.prevent="submit">
                    <section class="grid gap-4">
                        <h3 class="text-sm font-medium">1. Name and price</h3>
                        <div class="grid gap-1.5">
                            <Label for="plan-name">Plan name</Label>
                            <Input
                                id="plan-name"
                                v-model="form.name"
                                maxlength="80"
                                placeholder="For example, Starter"
                                required
                            />
                            <InputError :message="form.errors.name" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="plan-description"
                                >Who it is for (optional)</Label
                            >
                            <Textarea
                                id="plan-description"
                                v-model="form.description"
                                rows="2"
                                maxlength="500"
                            />
                        </div>
                        <div class="flex flex-wrap items-end gap-3">
                            <div
                                class="flex gap-1 rounded-lg border p-1"
                                role="radiogroup"
                                aria-label="Price type"
                            >
                                <button
                                    v-for="choice in priceChoices"
                                    :key="choice.value"
                                    type="button"
                                    role="radio"
                                    :aria-checked="
                                        form.pricing === choice.value
                                    "
                                    class="rounded-md px-3 py-1 text-sm"
                                    :class="
                                        form.pricing === choice.value
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground'
                                    "
                                    @click="form.pricing = choice.value"
                                >
                                    {{ choice.label }}
                                </button>
                            </div>
                            <template v-if="form.pricing === 'paid'">
                                <div class="grid gap-1.5">
                                    <Label for="plan-price"
                                        >Price a month</Label
                                    >
                                    <Input
                                        id="plan-price"
                                        v-model="form.price"
                                        type="number"
                                        min="0.5"
                                        step="0.01"
                                        class="w-32"
                                        required
                                    />
                                </div>
                                <NativeSelect
                                    v-model="form.currency"
                                    :options="currencyOptions"
                                    class="w-28"
                                    aria-label="Currency"
                                />
                            </template>
                        </div>
                        <InputError :message="errors.price_monthly" />
                    </section>

                    <section class="grid gap-3">
                        <div>
                            <h3 class="text-sm font-medium">
                                2. How much they get
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Leave a box empty for unlimited.
                            </p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div
                                v-for="definition in limitDefinitions"
                                :key="definition.key"
                                class="grid content-start gap-1.5"
                            >
                                <Label :for="`limit-${definition.key}`">{{
                                    definition.label
                                }}</Label>
                                <Input
                                    :id="`limit-${definition.key}`"
                                    v-model="form.limits[definition.key]"
                                    type="number"
                                    min="0"
                                    placeholder="Unlimited"
                                />
                                <p class="text-xs text-muted-foreground">
                                    {{ definition.help }}
                                </p>
                                <InputError
                                    :message="
                                        errors[`entitlements.${definition.key}`]
                                    "
                                />
                            </div>
                        </div>
                    </section>

                    <section class="grid gap-3">
                        <h3 class="text-sm font-medium">
                            3. What is switched on
                        </h3>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="definition in featureDefinitions"
                                :key="definition.key"
                                class="flex items-start justify-between gap-3 rounded-lg border px-3 py-2 text-sm"
                            >
                                <span>
                                    {{ definition.label }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ definition.help }}</span
                                    >
                                </span>
                                <Switch
                                    :model-value="form.features[definition.key]"
                                    @update:model-value="
                                        form.features[definition.key] =
                                            $event === true
                                    "
                                />
                            </label>
                        </div>
                    </section>

                    <section class="grid gap-3 rounded-lg bg-muted/50 p-4">
                        <label
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <span>
                                Offer this plan
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Off hides it from the plan list.</span
                                >
                            </span>
                            <Switch
                                :model-value="form.is_active"
                                @update:model-value="
                                    form.is_active = $event === true
                                "
                            />
                        </label>
                        <label
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <span>
                                New accounts start here
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Only one plan can have this.</span
                                >
                            </span>
                            <Switch
                                :model-value="form.is_default"
                                @update:model-value="
                                    form.is_default = $event === true
                                "
                            />
                        </label>
                        <InputError :message="errors.is_default" />

                        <button
                            type="button"
                            class="w-fit text-sm underline underline-offset-4"
                            :aria-expanded="moreOpen"
                            @click="moreOpen = !moreOpen"
                        >
                            {{ moreOpen ? 'Fewer options' : 'More options' }}
                        </button>
                        <div v-if="moreOpen" class="grid gap-4 sm:grid-cols-2">
                            <div class="grid content-start gap-1.5">
                                <Label for="plan-sort">Position in list</Label>
                                <Input
                                    id="plan-sort"
                                    v-model.number="form.sort_order"
                                    type="number"
                                    min="0"
                                    max="1000"
                                />
                            </div>
                            <div class="grid content-start gap-1.5">
                                <Label for="plan-slug">Short code</Label>
                                <Input
                                    id="plan-slug"
                                    v-model="form.slug"
                                    maxlength="60"
                                    placeholder="Made from the name"
                                />
                                <InputError :message="form.errors.slug" />
                            </div>
                        </div>
                    </section>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="formOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            editing ? 'Save plan' : 'Create plan'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete -->
        <Dialog
            :open="deleting !== null"
            @update:open="(open) => !open && (deleting = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete {{ deleting?.name }}?</DialogTitle>
                    <DialogDescription>
                        The plan is removed for good. A plan that people are
                        subscribed to cannot be deleted; turn “Offer this plan”
                        off instead.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="deleting = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="confirmDelete"
                        >Delete plan</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
