<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CircleCheck, Copy, ExternalLink } from '@lucide/vue';
import { ref } from 'vue';
import type { PaymentProviderCard } from '@/components/billing/types';
import ProviderLogo from '@/components/billing/ProviderLogo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import accounts from '@/routes/payment-accounts';

const props = defineProps<{
    providers: PaymentProviderCard[];
    currency: string;
    canManage: boolean;
}>();

/** The provider whose key boxes are open. */
const connecting = ref<string | null>(null);
const form = useForm<Record<string, string>>({});
const copied = ref<string | null>(null);

function open(provider: PaymentProviderCard): void {
    form.clearErrors();
    form.defaults(
        Object.fromEntries(provider.fields.map((field) => [field.name, ''])),
    );
    form.reset();
    connecting.value = provider.value;
}

function connect(provider: PaymentProviderCard): void {
    form.transform((data) =>
        Object.fromEntries(
            provider.fields.map((field) => [field.name, data[field.name]]),
        ),
    ).put(accounts.store.url(provider.value), {
        preserveScroll: true,
        onSuccess: () => (connecting.value = null),
    });
}

function toggle(provider: PaymentProviderCard, enabled: boolean): void {
    router.patch(
        accounts.update.url(provider.value),
        { enabled },
        { preserveScroll: true },
    );
}

function disconnect(provider: PaymentProviderCard): void {
    if (
        confirm(
            `Disconnect ${provider.label}? Clients will no longer be able to pay through it.`,
        )
    ) {
        router.delete(accounts.destroy.url(provider.value), {
            preserveScroll: true,
        });
    }
}

async function copy(provider: PaymentProviderCard): Promise<void> {
    await navigator.clipboard.writeText(provider.webhook_url ?? '');
    copied.value = provider.value;
    setTimeout(() => (copied.value = null), 2000);
}

const errors = () => form.errors as Record<string, string>;
</script>

<template>
    <section class="space-y-3">
        <div>
            <h2 class="font-semibold">Take card payments</h2>
            <p class="text-sm text-muted-foreground">
                Connect your own account. Clients get a Pay button on their
                invoice, the money goes straight to you, and the invoice marks
                itself paid.
            </p>
        </div>

        <div class="grid gap-3 md:grid-cols-2">
            <article
                v-for="provider in props.providers"
                :key="provider.value"
                class="flex flex-col gap-3 rounded-xl border bg-card p-5"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <ProviderLogo :provider="provider.value" />
                        <h3 class="sr-only">{{ provider.label }}</h3>
                    </div>
                    <span
                        v-if="provider.connected"
                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs"
                        :class="
                            provider.test_mode
                                ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        <CircleCheck class="size-3.5" />
                        {{ provider.test_mode ? 'Test mode' : 'Connected' }}
                    </span>
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ provider.best_for }}
                </p>
                <p
                    v-if="!provider.works_with_currency"
                    class="text-sm text-amber-700 dark:text-amber-300"
                >
                    {{ provider.label }} cannot charge in {{ currency }}, so it
                    will not show on your invoices.
                </p>

                <template v-if="provider.connected">
                    <label
                        class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm"
                    >
                        <span>
                            Show the Pay button on invoices
                            <span
                                v-if="provider.hint"
                                class="block text-xs text-muted-foreground"
                                >Key {{ provider.hint }}</span
                            >
                        </span>
                        <Switch
                            :model-value="provider.enabled"
                            :disabled="!canManage"
                            @update:model-value="
                                toggle(provider, $event === true)
                            "
                        />
                    </label>
                    <p
                        v-if="provider.test_mode"
                        class="text-xs text-muted-foreground"
                    >
                        No real money moves in test mode. Replace the key with a
                        live one when you are ready.
                    </p>
                    <details v-if="provider.webhook_url" class="text-sm">
                        <summary class="cursor-pointer text-muted-foreground">
                            Optional: faster confirmation
                        </summary>
                        <p class="mt-2 text-xs text-muted-foreground">
                            Payments are confirmed without this. To confirm them
                            the second they happen, add this address as a
                            webhook in {{ provider.label }}.
                        </p>
                        <div class="mt-2 flex gap-2">
                            <Input
                                :model-value="provider.webhook_url"
                                readonly
                                :aria-label="`${provider.label} webhook address`"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="copy(provider)"
                            >
                                <Copy />
                                {{
                                    copied === provider.value
                                        ? 'Copied'
                                        : 'Copy'
                                }}
                            </Button>
                        </div>
                    </details>
                </template>

                <form
                    v-if="connecting === provider.value"
                    class="space-y-3 rounded-lg bg-muted/50 p-3"
                    @submit.prevent="connect(provider)"
                >
                    <ol class="list-decimal space-y-1 pl-4 text-sm">
                        <li>
                            <a
                                :href="provider.keys_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 underline underline-offset-4"
                                >Open your {{ provider.label }} keys
                                <ExternalLink class="size-3.5"
                            /></a>
                        </li>
                        <li>Copy what is asked for below and paste it here.</li>
                    </ol>
                    <div
                        v-for="field in provider.fields"
                        :key="field.name"
                        class="grid gap-1.5"
                    >
                        <Label :for="`${provider.value}-${field.name}`">{{
                            field.label
                        }}</Label>
                        <Input
                            :id="`${provider.value}-${field.name}`"
                            v-model="form[field.name]"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="field.placeholder"
                            required
                        />
                        <InputError :message="errors()[field.name]" />
                    </div>
                    <div class="flex gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="form.processing"
                            >{{
                                form.processing ? 'Checking…' : 'Check and save'
                            }}</Button
                        >
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            @click="connecting = null"
                            >Cancel</Button
                        >
                    </div>
                </form>

                <div
                    v-else-if="canManage"
                    class="mt-auto flex flex-wrap items-center gap-2"
                >
                    <Button
                        size="sm"
                        :variant="provider.connected ? 'outline' : 'default'"
                        @click="open(provider)"
                    >
                        {{
                            provider.connected
                                ? 'Replace key'
                                : `Connect ${provider.label}`
                        }}
                    </Button>
                    <Button
                        v-if="provider.connected"
                        size="sm"
                        variant="ghost"
                        class="ml-auto text-muted-foreground"
                        @click="disconnect(provider)"
                        >Disconnect</Button
                    >
                </div>
                <p v-else class="text-xs text-muted-foreground">
                    An owner or admin can connect this.
                </p>
            </article>
        </div>
    </section>
</template>
