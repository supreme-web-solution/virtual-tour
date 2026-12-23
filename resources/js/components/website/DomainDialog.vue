<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import {
    Check,
    CircleCheck,
    Clock,
    Copy,
    Globe,
    RefreshCw,
    TriangleAlert,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { timeAgo } from '@/lib/format';
import billing from '@/routes/billing';
import {
    destroy as destroyDomain,
    store as storeDomain,
    verify as verifyDomain,
} from '@/routes/brand/domain';

export type CustomDomain = {
    domain: {
        host: string;
        status: 'pending' | 'verified' | 'failed';
        txt_name: string;
        txt_value: string;
        last_error: string | null;
        last_checked_at: string | null;
        is_serving: boolean;
        url: string;
        cloudflare: {
            https_live: boolean;
            ownership_txt_name: string | null;
            ownership_txt_value: string | null;
            errors: string[];
        } | null;
    } | null;
    dns: { cname_target: string; a_record: string | null };
    can_connect: boolean;
};

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    custom: CustomDomain;
    errors: Record<string, string>;
    site: {
        platform: string | null;
        domain: string | null;
        published: boolean;
    };
}>();

const host = ref('');
const connecting = ref(false);
const checking = ref(false);
const copied = ref<string | null>(null);

const domain = computed(() => props.custom.domain);
const error = computed(() => props.errors.host ?? props.errors.plan);
const live = computed(
    () =>
        !!domain.value?.is_serving &&
        (!domain.value.cloudflare || domain.value.cloudflare.https_live),
);

const records = computed(() => {
    const current = domain.value;

    if (!current) {
        return [];
    }

    const ownership = current.cloudflare;

    return [
        {
            type: 'TXT',
            name: current.txt_name,
            value: current.txt_value,
            note: 'Proves you own the domain.',
        },
        {
            type: 'CNAME',
            name: current.host,
            value: props.custom.dns.cname_target,
            note: props.custom.dns.a_record
                ? `Or an A record to ${props.custom.dns.a_record} for a root domain.`
                : 'Points the domain at the platform.',
        },
        ...(ownership?.ownership_txt_name && ownership.ownership_txt_value
            ? [
                  {
                      type: 'TXT',
                      name: ownership.ownership_txt_name,
                      value: ownership.ownership_txt_value,
                      note: 'Lets the secure certificate be issued. Needed only if it stays pending.',
                  },
              ]
            : []),
    ];
});

function connect(): void {
    connecting.value = true;
    router.post(
        storeDomain().url,
        { host: host.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (host.value = ''),
            onFinish: () => (connecting.value = false),
        },
    );
}

function check(): void {
    checking.value = true;
    router.post(
        verifyDomain().url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (checking.value = false),
        },
    );
}

function remove(): void {
    if (
        confirm(
            `Remove ${domain.value?.host}? Your site and tour links will use the platform address again.`,
        )
    ) {
        router.delete(destroyDomain().url, {
            preserveScroll: true,
            preserveState: true,
        });
    }
}

async function copy(value: string): Promise<void> {
    await navigator.clipboard.writeText(value);
    copied.value = value;
    setTimeout(() => (copied.value = null), 1500);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <Globe class="size-4" /> Your own web address
                </DialogTitle>
                <DialogDescription>
                    Show your website and tours on your own domain, for example
                    <span class="font-mono">www.youragency.com</span>. The same
                    domain is used for your tour links.
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="!custom.can_connect && !domain"
                class="rounded-md border border-dashed p-4 text-sm"
            >
                Custom domains are part of higher plans.
                <Link :href="billing.index().url" class="font-medium underline"
                    >See plans</Link
                >
            </div>

            <form
                v-else-if="!domain"
                class="space-y-2"
                @submit.prevent="connect"
            >
                <div class="flex flex-col gap-2 sm:flex-row">
                    <Input
                        v-model="host"
                        class="flex-1"
                        placeholder="www.youragency.com"
                        aria-label="Domain"
                        autocapitalize="off"
                        spellcheck="false"
                    />
                    <Button
                        type="submit"
                        :disabled="connecting || host.trim() === ''"
                    >
                        Connect domain
                    </Button>
                </div>
                <InputError :message="error" />
                <p class="text-xs text-muted-foreground">
                    Next we show the DNS records to add at the company where you
                    bought the domain.
                </p>
            </form>

            <template v-else>
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3"
                >
                    <div class="flex items-center gap-2">
                        <CircleCheck
                            v-if="live"
                            class="size-5 text-emerald-600"
                        />
                        <TriangleAlert
                            v-else-if="domain.status === 'failed'"
                            class="size-5 text-red-600"
                        />
                        <Clock v-else class="size-5 text-amber-600" />
                        <div>
                            <p class="font-mono text-sm">{{ domain.host }}</p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="live"
                                    >Connected and secure (HTTPS)</template
                                >
                                <template v-else-if="domain.is_serving"
                                    >Verified · setting up the secure
                                    certificate</template
                                >
                                <template v-else-if="domain.status === 'failed'"
                                    >Stopped working · DNS records are
                                    missing</template
                                >
                                <template
                                    v-else-if="domain.status === 'verified'"
                                    >Verified, but your plan no longer includes
                                    custom domains</template
                                >
                                <template v-else>Waiting for DNS</template>
                                <template v-if="domain.last_checked_at">
                                    · checked
                                    {{
                                        timeAgo(domain.last_checked_at)
                                    }}</template
                                >
                            </p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            :disabled="checking"
                            @click="check"
                        >
                            <RefreshCw
                                :class="checking ? 'animate-spin' : ''"
                            />
                            Check now
                        </Button>
                        <Button size="sm" variant="ghost" @click="remove"
                            >Remove</Button
                        >
                    </div>
                </div>

                <p
                    v-for="message in domain.cloudflare?.errors ?? []"
                    :key="message"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ message }}
                </p>
                <p
                    v-if="domain.last_error && !domain.is_serving"
                    class="text-sm text-red-700 dark:text-red-300"
                >
                    {{ domain.last_error }}
                </p>

                <div v-if="!live" class="space-y-2">
                    <p class="text-sm">
                        Add these records where you manage your domain:
                    </p>
                    <div class="overflow-x-auto rounded-md border">
                        <table class="w-full text-sm">
                            <thead
                                class="text-left text-xs text-muted-foreground"
                            >
                                <tr class="border-b">
                                    <th class="px-3 py-2 font-medium">Type</th>
                                    <th class="px-3 py-2 font-medium">Name</th>
                                    <th class="px-3 py-2 font-medium">Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="record in records"
                                    :key="record.type + record.name"
                                    class="border-b align-top last:border-0"
                                >
                                    <td class="px-3 py-2 font-mono text-xs">
                                        {{ record.type }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <button
                                            type="button"
                                            class="flex items-center gap-1 text-left font-mono text-xs break-all hover:underline"
                                            @click="copy(record.name)"
                                        >
                                            {{ record.name }}
                                            <Check
                                                v-if="copied === record.name"
                                                class="size-3 shrink-0"
                                            />
                                            <Copy
                                                v-else
                                                class="size-3 shrink-0 opacity-50"
                                            />
                                        </button>
                                    </td>
                                    <td class="px-3 py-2">
                                        <button
                                            type="button"
                                            class="flex items-center gap-1 text-left font-mono text-xs break-all hover:underline"
                                            @click="copy(record.value)"
                                        >
                                            {{ record.value }}
                                            <Check
                                                v-if="copied === record.value"
                                                class="size-3 shrink-0"
                                            />
                                            <Copy
                                                v-else
                                                class="size-3 shrink-0 opacity-50"
                                            />
                                        </button>
                                        <p
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            {{ record.note }}
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        DNS changes can take up to an hour. We check
                        automatically, and the secure certificate is issued once
                        the domain is verified.
                    </p>
                </div>

                <div v-else class="space-y-2 rounded-md border p-3 text-sm">
                    <p class="font-medium">Where your website is live</p>
                    <p
                        v-if="!site.published"
                        class="text-xs text-muted-foreground"
                    >
                        Your website isn't published yet. Publish it and it will
                        open on both addresses below.
                    </p>
                    <ul class="space-y-1.5">
                        <li
                            v-if="site.domain"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <span
                                class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-xs text-emerald-700 dark:text-emerald-300"
                                >Your domain</span
                            >
                            <a
                                :href="site.domain"
                                target="_blank"
                                rel="noopener"
                                class="font-mono text-xs underline"
                                >{{ site.domain }}</a
                            >
                        </li>
                        <li
                            v-if="site.platform"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                                >Platform address</span
                            >
                            <a
                                :href="site.platform"
                                target="_blank"
                                rel="noopener"
                                class="font-mono text-xs underline"
                                >{{ site.platform }}</a
                            >
                        </li>
                    </ul>
                    <p class="text-xs text-muted-foreground">
                        Visitors who open your domain see your website. Your
                        tour and video share links use the same domain.
                    </p>
                </div>
            </template>
        </DialogContent>
    </Dialog>
</template>
