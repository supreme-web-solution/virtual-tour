<script setup lang="ts">
import { formatCredits } from '@/lib/credits';
import { CreditCard as HeaderIcon } from '@lucide/vue';
import { Head, router } from '@inertiajs/vue3';
import { Check } from '@lucide/vue';
import { ref } from 'vue';
import UsageMeters from '@/components/billing/UsageMeters.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatEntitlement, formatPlanPrice } from '@/lib/billing';
import { formatDate, formatMoney, timeAgo } from '@/lib/format';
import billing from '@/routes/billing';
import type { EntitlementSummary } from '@/types';

const props = defineProps<{
    summary: EntitlementSummary;
    subscription: {
        status: string;
        status_label: string;
        current_period_end: string | null;
        auto_renew: boolean;
        paid_online: boolean;
        renews_by_card: boolean;
        grace_ends_at: string | null;
    } | null;
    cancelled: boolean;
    checkout: {
        trial_days: number;
        providers: { value: string; label: string }[];
        payments: {
            id: number;
            plan: string;
            amount_cents: number;
            currency: string;
            provider: string;
            paid_at: string | null;
        }[];
    };
    credits: {
        balance: number;
        reserved: number;
        available: number;
        recent: {
            id: number;
            type: string;
            amount: number;
            description: string;
            created_at: string;
        }[];
    };
    plans: {
        id: string;
        name: string;
        description: string | null;
        price_monthly: number | null;
        currency: string;
        is_current: boolean;
        pay_with: string[];
        limits: {
            key: string;
            label: string;
            value: number | boolean | null;
        }[];
    }[];
    contactEmail: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Plan & usage', href: billing.index() }],
    },
});

const paying = ref<string | null>(null);
const payError = ref<string | null>(null);

/** Opens the provider's payment page for one month of this plan. */
function pay(plan: string, provider: string): void {
    paying.value = `${plan}:${provider}`;
    payError.value = null;
    router.post(
        billing.checkout.url(),
        { plan, provider },
        {
            onError: (errors) => (payError.value = errors.plan ?? null),
            onFinish: () => (paying.value = null),
        },
    );
}

/** Stops the monthly charge; the plan stays until the paid time ends. */
function cancelSubscription(): void {
    if (
        confirm(
            'Cancel your subscription? You will not be charged again, and you keep your plan until the end of the time you have paid for.',
        )
    ) {
        router.post(
            billing.subscription.cancel.url(),
            {},
            { preserveScroll: true },
        );
    }
}

function changeCard(): void {
    router.post(
        billing.subscription.card.url(),
        {},
        {
            preserveScroll: true,
            onError: (errors) => (payError.value = errors.plan ?? null),
        },
    );
}

const providerLabel = (value: string): string =>
    props.checkout.providers.find((item) => item.value === value)?.label ??
    value;

/** Features a plan does not include are left out, so nobody asks for what is not on offer. */
function includedLimits<T extends { value: number | boolean | null }>(
    limits: T[],
): T[] {
    return limits.filter((limit) => limit.value !== false);
}

/** "Videos per month" reads as "videos per month" after a number; "AI credits" keeps its acronym. */
function lowerFirst(label: string): string {
    return /^[A-Z][a-z]/.test(label)
        ? label.charAt(0).toLowerCase() + label.slice(1)
        : label;
}
</script>

<template>
    <Head title="Plan & usage" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Plan & usage"
            :icon="HeaderIcon"
            tone="emerald"
            description="What your workspace's plan includes, how much of it you use, and your AI credits."
        />

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <section class="space-y-4 rounded-lg border bg-card p-4 shadow-sm">
                <div
                    class="flex flex-wrap items-baseline justify-between gap-2"
                >
                    <h2 class="text-lg font-semibold">
                        {{ summary.plan.name }} plan
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            formatPlanPrice(
                                summary.plan.price_monthly,
                                summary.plan.currency,
                            )
                        }}<template v-if="summary.plan.price_monthly">
                            / month</template
                        >
                        <template v-if="subscription?.current_period_end">
                            ·
                            {{
                                subscription.status === 'trialing'
                                    ? 'free trial ends'
                                    : subscription.renews_by_card
                                      ? 'renews'
                                      : subscription.paid_online
                                        ? 'ends'
                                        : 'credits renew'
                            }}
                            {{ formatDate(subscription.current_period_end) }}
                        </template>
                    </p>
                </div>
                <p
                    v-if="subscription?.status === 'past_due'"
                    class="rounded-md bg-amber-50 p-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                >
                    <template v-if="subscription.renews_by_card">
                        Your last payment did not go through. Update your card
                        by {{ formatDate(subscription.grace_ends_at ?? '') }} to
                        keep your plan.
                    </template>
                    <template v-else>
                        Your payment is past due. Contact us to keep your plan.
                    </template>
                </p>
                <div
                    v-if="subscription?.renews_by_card"
                    class="flex flex-wrap gap-2"
                >
                    <Button size="sm" variant="outline" @click="changeCard"
                        >Change card</Button
                    >
                    <Button
                        size="sm"
                        variant="ghost"
                        @click="cancelSubscription"
                        >Cancel subscription</Button
                    >
                </div>
                <p
                    v-if="cancelled"
                    class="rounded-md bg-muted p-2 text-sm text-muted-foreground"
                >
                    Payment cancelled. You were not charged.
                </p>
                <UsageMeters :summary="summary" only-included />
            </section>

            <section class="space-y-3 rounded-lg border bg-card p-4 shadow-sm">
                <h2 class="font-medium">AI credits</h2>
                <p class="text-3xl font-semibold tabular-nums">
                    {{ formatCredits(credits.available) }}
                </p>
                <p class="text-xs text-muted-foreground">
                    available<template v-if="credits.reserved">
                        · {{ credits.reserved }} held for running
                        generations</template
                    >
                </p>
                <ul class="divide-y border-t text-sm">
                    <li
                        v-for="item in credits.recent"
                        :key="item.id"
                        class="flex justify-between gap-2 py-2"
                    >
                        <span class="min-w-0">
                            <span class="block truncate">{{
                                item.description
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                timeAgo(item.created_at)
                            }}</span>
                        </span>
                        <span
                            class="shrink-0 tabular-nums"
                            :class="item.amount > 0 ? 'text-emerald-600' : ''"
                        >
                            {{ item.amount > 0 ? '+' : '' }}{{ item.amount }}
                        </span>
                    </li>
                    <li
                        v-if="!credits.recent.length"
                        class="py-4 text-center text-muted-foreground"
                    >
                        No credit activity yet.
                    </li>
                </ul>
            </section>
        </div>

        <section v-if="plans.length" class="space-y-4">
            <div>
                <h2 class="font-medium">Plans</h2>
                <p
                    v-if="checkout.providers.length"
                    class="text-sm text-muted-foreground"
                >
                    Paid by card every month until you cancel. Switching plan
                    starts the new one today.
                    <span
                        v-if="checkout.trial_days"
                        class="font-medium text-foreground"
                    >
                        Your first {{ checkout.trial_days }} days are free.
                    </span>
                </p>
                <InputError :message="payError ?? undefined" />
            </div>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-col gap-3 rounded-lg border bg-card p-4 shadow-sm"
                    :class="
                        plan.is_current
                            ? 'border-primary ring-1 ring-primary'
                            : ''
                    "
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="font-medium">{{ plan.name }}</h3>
                            <span
                                v-if="plan.is_current"
                                class="rounded-full bg-primary px-2 py-0.5 text-[11px] text-primary-foreground"
                                >Current</span
                            >
                        </div>
                        <p class="text-xl font-semibold">
                            {{
                                formatPlanPrice(
                                    plan.price_monthly,
                                    plan.currency,
                                )
                            }}<span
                                v-if="plan.price_monthly"
                                class="text-sm font-normal text-muted-foreground"
                            >
                                / month</span
                            >
                        </p>
                        <p
                            v-if="plan.description"
                            class="text-sm text-muted-foreground"
                        >
                            {{ plan.description }}
                        </p>
                    </div>
                    <ul class="space-y-1.5 text-sm">
                        <li
                            v-for="limit in includedLimits(plan.limits)"
                            :key="limit.key"
                            class="flex items-start gap-2"
                        >
                            <Check
                                class="mt-0.5 size-4 shrink-0 text-emerald-600"
                            />
                            <span v-if="typeof limit.value === 'boolean'">{{
                                limit.label
                            }}</span>
                            <span v-else
                                >{{ formatEntitlement(limit.key, limit.value) }}
                                {{ lowerFirst(limit.label) }}</span
                            >
                        </li>
                    </ul>
                    <div
                        v-if="
                            plan.pay_with.length &&
                            !(plan.is_current && subscription?.renews_by_card)
                        "
                        class="mt-auto flex flex-col gap-2 pt-2"
                    >
                        <Button
                            v-for="provider in plan.pay_with"
                            :key="provider"
                            :variant="plan.is_current ? 'outline' : 'default'"
                            :disabled="paying !== null"
                            @click="pay(plan.id, provider)"
                        >
                            {{
                                checkout.trial_days
                                    ? 'Start free trial'
                                    : plan.is_current
                                      ? 'Subscribe'
                                      : 'Choose this plan'
                            }}
                            <template v-if="checkout.providers.length > 1">
                                · {{ providerLabel(provider) }}</template
                            >
                        </Button>
                    </div>
                </article>
            </div>
        </section>

        <section
            v-if="checkout.payments.length"
            class="space-y-2 rounded-lg border bg-card p-4 shadow-sm"
        >
            <h2 class="font-medium">Payments</h2>
            <ul class="divide-y text-sm">
                <li
                    v-for="item in checkout.payments"
                    :key="item.id"
                    class="flex flex-wrap items-center justify-between gap-2 py-2"
                >
                    <span
                        >{{ item.plan }} plan
                        <span class="text-muted-foreground"
                            >· {{ item.provider }} ·
                            {{ formatDate(item.paid_at) }}</span
                        ></span
                    >
                    <span class="tabular-nums">{{
                        formatMoney(item.amount_cents, item.currency)
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
