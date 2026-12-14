<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    CalendarDays,
    Eye,
    FileCheck2,
    FileSignature,
    FileX2,
    MessageSquarePlus,
    ThumbsUp,
    Undo2,
    Handshake,
    Loader2,
    Mail,
    MessageCircle,
    Phone,
    StickyNote,
    Trash2,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, timeAgo } from '@/lib/format';
import activityRoutes from '@/routes/activities';
import type { Option } from '@/types';
import type { ActivityType, CrmActivity } from './types';

/**
 * A prospect's or client's history, newest first, with a box to log a
 * note, call, meeting or message.
 */
const props = defineProps<{
    activities: CrmActivity[];
    storeUrl: string;
    channels: Option[];
    canEdit: boolean;
}>();

const page = usePage();
const canManage = computed(() => Boolean(page.props.workspace?.can?.manage));

const icons: Record<ActivityType, Component> = {
    note: StickyNote,
    call: Phone,
    meeting: CalendarDays,
    message: MessageCircle,
    email: Mail,
    stage_change: ArrowRightLeft,
    converted: Handshake,
    proposal_sent: FileSignature,
    proposal_viewed: Eye,
    proposal_accepted: FileCheck2,
    proposal_declined: FileX2,
    client_approved: ThumbsUp,
    revision_requested: Undo2,
    project_request: MessageSquarePlus,
};

const tones: Record<ActivityType, string> = {
    note: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    call: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    meeting: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
    message: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    email: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
    stage_change: 'bg-muted text-muted-foreground',
    converted: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
    proposal_sent: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
    proposal_viewed: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    proposal_accepted:
        'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
    proposal_declined: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    client_approved: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
    revision_requested: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    project_request: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
};

const composerTypes: { value: ActivityType; label: string }[] = [
    { value: 'note', label: 'Note' },
    { value: 'call', label: 'Call' },
    { value: 'meeting', label: 'Meeting' },
    { value: 'message', label: 'Message' },
];

const loggable: ActivityType[] = ['note', 'call', 'meeting', 'message'];

const form = useForm({
    type: 'note' as ActivityType,
    channel: 'whatsapp',
    subject: '',
    body: '',
    occurred_at: '',
});

const placeholder = computed(
    () =>
        ({
            note: 'Write a note…',
            call: 'How did the call go? What was agreed?',
            meeting: 'Who did you meet and what happened?',
            message: 'Paste or summarise the message you sent…',
        })[form.type as 'note' | 'call' | 'meeting' | 'message'] ?? '',
);

function submit(): void {
    form.post(props.storeUrl, {
        preserveScroll: true,
        onSuccess: () => form.reset('subject', 'body', 'occurred_at'),
    });
}

function remove(activity: CrmActivity): void {
    router.delete(activityRoutes.destroy.url(activity.id), {
        preserveScroll: true,
    });
}

function title(activity: CrmActivity): string {
    if (activity.type === 'stage_change') {
        return `Moved from ${activity.meta.from_label} to ${activity.meta.to_label}`;
    }

    if (activity.type === 'message' && activity.channel_label) {
        return `${activity.channel_label} message`;
    }

    return activity.subject && activity.type !== 'email'
        ? activity.subject
        : activity.type_label;
}

const expanded = ref<string[]>([]);

function toggle(id: string): void {
    expanded.value = expanded.value.includes(id)
        ? expanded.value.filter((item) => item !== id)
        : [...expanded.value, id];
}
</script>

<template>
    <div class="space-y-4">
        <form
            v-if="canEdit"
            class="space-y-3 rounded-xl border bg-card p-3 shadow-xs"
            @submit.prevent="submit"
        >
            <div class="flex flex-wrap items-center gap-1">
                <button
                    v-for="option in composerTypes"
                    :key="option.value"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-sm transition"
                    :class="
                        form.type === option.value
                            ? 'bg-foreground text-background'
                            : 'text-muted-foreground hover:bg-muted'
                    "
                    @click="form.type = option.value"
                >
                    <component :is="icons[option.value]" class="size-3.5" />
                    {{ option.label }}
                </button>
                <NativeSelect
                    v-if="form.type === 'message'"
                    v-model="form.channel"
                    :options="channels"
                    class="ml-auto h-8 w-36"
                />
            </div>
            <Textarea
                v-model="form.body"
                rows="3"
                maxlength="10000"
                :placeholder="placeholder"
            />
            <InputError :message="form.errors.body || form.errors.channel" />
            <div class="flex flex-wrap items-center gap-2">
                <label class="text-xs text-muted-foreground">
                    When
                    <input
                        v-model="form.occurred_at"
                        type="datetime-local"
                        class="ml-1 rounded-md border border-input bg-transparent px-2 py-1 text-xs"
                    />
                </label>
                <Button
                    type="submit"
                    size="sm"
                    class="ml-auto"
                    :disabled="
                        form.processing ||
                        (form.type === 'note' && !form.body.trim())
                    "
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    Add to timeline
                </Button>
            </div>
        </form>

        <p
            v-if="!activities.length"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Nothing here yet. Calls, messages, emails and stage changes will
            appear here.
        </p>

        <ol v-else class="relative space-y-1">
            <li
                v-for="activity in activities"
                :key="activity.id"
                class="group relative flex gap-3 rounded-lg p-2 hover:bg-muted/40"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full"
                    :class="tones[activity.type]"
                >
                    <component :is="icons[activity.type]" class="size-4" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <p class="text-sm font-medium">
                            {{ title(activity) }}
                        </p>
                        <p
                            class="text-xs text-muted-foreground"
                            :title="formatDate(activity.occurred_at)"
                        >
                            {{ activity.user ? `${activity.user} · ` : ''
                            }}{{ timeAgo(activity.occurred_at) }}
                        </p>
                    </div>
                    <p
                        v-if="activity.type === 'email'"
                        class="text-sm text-muted-foreground"
                    >
                        To {{ activity.meta.to }} — “{{ activity.subject }}”
                    </p>
                    <p
                        v-if="activity.body"
                        class="mt-0.5 text-sm whitespace-pre-line text-muted-foreground"
                        :class="
                            expanded.includes(activity.id) ? '' : 'line-clamp-4'
                        "
                    >
                        {{ activity.body }}
                    </p>
                    <button
                        v-if="activity.body && activity.body.length > 280"
                        type="button"
                        class="text-xs font-medium text-foreground hover:underline"
                        @click="toggle(activity.id)"
                    >
                        {{
                            expanded.includes(activity.id)
                                ? 'Show less'
                                : 'Show more'
                        }}
                    </button>
                </div>
                <Button
                    v-if="
                        canEdit &&
                        loggable.includes(activity.type) &&
                        (activity.mine || canManage)
                    "
                    variant="ghost"
                    size="icon-sm"
                    class="opacity-0 group-hover:opacity-100 focus-visible:opacity-100"
                    :aria-label="`Delete ${activity.type_label}`"
                    @click="remove(activity)"
                    ><Trash2
                /></Button>
            </li>
        </ol>
    </div>
</template>
