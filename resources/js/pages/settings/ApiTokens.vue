<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import {
    Bot,
    Check,
    Clock,
    Copy,
    KeyRound,
    Loader2,
    Plus,
    Terminal,
    Trash2,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import InfoHint from '@/components/InfoHint.vue';
import InputError from '@/components/InputError.vue';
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
import { timeAgo } from '@/lib/format';
import { destroy, index, store } from '@/routes/api-tokens';

type Token = {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string | null;
};

const props = defineProps<{
    canManage: boolean;
    tokens: Token[];
    newToken: string | null;
    endpoints: { rest: string; mcp: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'API access', href: index() }],
    },
});

const copied = ref<string | null>(null);
const curlCommand = computed(
    () =>
        `curl -H "Authorization: Bearer YOUR_TOKEN" ${props.endpoints.rest}/tours`,
);
const creating = ref(false);
const revealing = ref(props.newToken !== null);
const removing = ref<Token | null>(null);
const removingOpen = ref(false);
const deleting = ref(false);

// The token is shown once, in a dialog, the moment it is created.
watch(
    () => props.newToken,
    (token) => {
        if (token) {
            creating.value = false;
            revealing.value = true;
        }
    },
);

async function copy(value: string, key: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = key;
        setTimeout(() => (copied.value = null), 1500);
    } catch {
        // Clipboard unavailable: the value stays selectable on screen.
    }
}

function askRemove(token: Token): void {
    removing.value = token;
    removingOpen.value = true;
}

function remove(): void {
    if (!removing.value) {
        return;
    }

    deleting.value = true;
    router.delete(destroy.url(removing.value.id), {
        preserveScroll: true,
        onSuccess: () => (removingOpen.value = false),
        onFinish: () => (deleting.value = false),
    });
}
</script>

<template>
    <Head title="API access" />

    <h1 class="sr-only">API access</h1>

    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <Heading
                variant="small"
                title="API access"
                description="Read this workspace's properties, tours, leads and media from your own tools or an AI assistant."
            />
            <Button v-if="canManage" @click="creating = true">
                <Plus /> Create token
            </Button>
        </div>

        <section class="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="flex items-center justify-between border-b px-4 py-3">
                <h3 class="flex items-center gap-2 text-sm font-medium">
                    <KeyRound class="size-4 text-muted-foreground" /> Your
                    tokens
                    <span
                        v-if="tokens.length"
                        class="rounded-full bg-muted px-2 text-xs font-normal text-muted-foreground tabular-nums"
                        >{{ tokens.length }}</span
                    >
                </h3>
                <InfoHint
                    text="A token lets another app or an AI assistant read this workspace. Make one per app so you can remove it on its own."
                />
            </div>

            <ul v-if="tokens.length" class="divide-y">
                <li
                    v-for="token in tokens"
                    :key="token.id"
                    class="flex items-center gap-3 px-4 py-3 text-sm"
                >
                    <span
                        class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"
                    >
                        <KeyRound class="size-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ token.name }}</p>
                        <p
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Clock class="size-3" />
                            Created {{ timeAgo(token.created_at) }} ·
                            {{
                                token.last_used_at
                                    ? `last used ${timeAgo(token.last_used_at)}`
                                    : 'never used'
                            }}
                        </p>
                    </div>
                    <Button
                        v-if="canManage"
                        size="icon"
                        variant="ghost"
                        class="hover:text-destructive"
                        :aria-label="`Delete ${token.name}`"
                        @click="askRemove(token)"
                    >
                        <Trash2 />
                    </Button>
                </li>
            </ul>
            <div
                v-else
                class="flex flex-col items-center gap-2 px-6 py-10 text-center"
            >
                <span
                    class="grid size-11 place-items-center rounded-full bg-muted text-muted-foreground"
                >
                    <KeyRound class="size-5" />
                </span>
                <p class="text-sm font-medium">No tokens yet</p>
                <p class="max-w-xs text-sm text-muted-foreground">
                    {{
                        canManage
                            ? 'Create a token to let another app or an AI assistant read this workspace.'
                            : 'Only workspace owners and admins can create tokens.'
                    }}
                </p>
                <Button v-if="canManage" class="mt-1" @click="creating = true">
                    <Plus /> Create token
                </Button>
            </div>
        </section>

        <section class="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div class="border-b px-4 py-3">
                <h3 class="text-sm font-medium">How to use it</h3>
                <p class="text-sm text-muted-foreground">
                    Send the token as a Bearer header. Tokens are read-only and
                    limited to this workspace (60 requests a minute).
                </p>
            </div>

            <div class="space-y-5 p-4 text-sm">
                <div class="space-y-1.5">
                    <p class="flex items-center gap-2 text-xs font-medium">
                        <Terminal class="size-3.5" /> REST API
                    </p>
                    <div class="flex items-start gap-2">
                        <code
                            class="min-w-0 flex-1 rounded-lg border bg-muted/50 px-3 py-2 text-xs break-all"
                            >curl -H "Authorization: Bearer YOUR_TOKEN"
                            {{ endpoints.rest }}/tours</code
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            @click="copy(curlCommand, 'rest')"
                        >
                            <Check v-if="copied === 'rest'" /><Copy v-else />
                            Copy
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Also: /workspace, /properties, /properties/{id},
                        /tours/{id}, /leads, /media. Lists take ?per_page=.
                    </p>
                </div>

                <div class="space-y-1.5">
                    <p class="flex items-center gap-2 text-xs font-medium">
                        <Bot class="size-3.5" /> MCP (Claude and other AI
                        assistants)
                    </p>
                    <div class="flex items-start gap-2">
                        <code
                            class="min-w-0 flex-1 rounded-lg border bg-muted/50 px-3 py-2 text-xs break-all"
                            >{{ endpoints.mcp }}</code
                        >
                        <Button
                            size="sm"
                            variant="outline"
                            @click="copy(endpoints.mcp, 'mcp')"
                        >
                            <Check v-if="copied === 'mcp'" /><Copy v-else />
                            Copy
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Add it as a remote MCP server with the header
                        Authorization: Bearer YOUR_TOKEN.
                    </p>
                </div>
            </div>
        </section>

        <!-- Create -->
        <Dialog v-model:open="creating">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Create a token</DialogTitle>
                    <DialogDescription>
                        Name it after the app that will use it, so you know
                        which one to remove later.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="store.form()"
                    class="space-y-4"
                    :reset-on-success="['name']"
                    v-slot="{ errors, processing }"
                >
                    <div class="grid gap-2">
                        <Label for="token-name">Token name</Label>
                        <Input
                            id="token-name"
                            name="name"
                            maxlength="60"
                            placeholder="e.g. Website sync"
                            autofocus
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="creating = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="processing">
                            <Loader2 v-if="processing" class="animate-spin" />
                            <KeyRound v-else /> Create token
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <!-- Shown once -->
        <Dialog v-model:open="revealing">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Copy your new token</DialogTitle>
                    <DialogDescription>
                        It is shown only once. If you lose it, delete it and
                        make a new one.
                    </DialogDescription>
                </DialogHeader>
                <div
                    class="rounded-lg border border-emerald-500/40 bg-emerald-500/5 p-3"
                >
                    <code class="block text-xs break-all select-all">{{
                        newToken
                    }}</code>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="revealing = false"
                        >Done</Button
                    >
                    <Button v-if="newToken" @click="copy(newToken, 'new')">
                        <Check v-if="copied === 'new'" /><Copy v-else />
                        {{ copied === 'new' ? 'Copied' : 'Copy token' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Delete -->
        <Dialog v-model:open="removingOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete “{{ removing?.name }}”?</DialogTitle>
                    <DialogDescription>
                        Apps using this token will stop working straight away.
                        This cannot be undone.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="removingOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        variant="destructive"
                        :disabled="deleting"
                        @click="remove"
                    >
                        <Loader2 v-if="deleting" class="animate-spin" />
                        Delete token
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
