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
    Plus,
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
import InfoHint from '@/components/InfoHint.vue';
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

const composing = ref(false);

const labels: Record<string, string> = {
    note: 'Note',
    call: 'What happened on the call?',
    meeting: 'What happened in the meeting?',
    message: 'What was in the message?',
};

function submit(): void {
    form.post(props.storeUrl, {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('subject', 'body', 'occurred_at');
            composing.value = false;
        },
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
        <div
            v-if="canEdit"
            class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-3 shadow-xs"
        >
            <p class="text-sm text-muted-foreground">
                Keep a record of calls, meetings, messages and notes.
            </p>
            <Button size="sm" @click="composing = true">
                <Plus /> Log activity
            </Button>
        </div>

        <Dialog v-model:open="composing">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Log an activity</DialogTitle>
                    <DialogDescription>
                        Add something that happened. Your whole team can see it
                        on the timeline.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <button
                            v-for="option in composerTypes"
                            :key="option.value"
                            type="button"
                            class="flex flex-col items-center gap-1.5 rounded-xl border p-3 text-sm transition"
                            :class="
                                form.type === option.value
                                    ? 'border-primary bg-primary/5 text-foreground ring-1 ring-primary'
                                    : 'bg-card text-muted-foreground hover:text-foreground'
                            "
                            @click="form.type = option.value"
                        >
                            <span
                                class="grid size-8 place-items-center rounded-full"
                                :class="tones[option.value]"
                                ><component
                                    :is="icons[option.value]"
                                    class="size-4"
                            /></span>
                            {{ option.label }}
                        </button>
                    </div>

                    <label
                        v-if="form.type === 'message'"
                        class="grid gap-1.5 text-sm font-medium"
                    >
                        Sent through
                        <NativeSelect
                            v-model="form.channel"
                            :options="channels"
                        />
                    </label>

                    <label class="grid gap-1.5 text-sm font-medium">
                        {{ labels[form.type] }}
                        <Textarea
                            v-model="form.body"
                            rows="4"
                            maxlength="10000"
                            class="font-normal"
                            :placeholder="placeholder"
                        />
                    </label>
                    <InputError
                        :message="form.errors.body || form.errors.channel"
                    />

                    <label class="grid gap-1.5 text-sm font-medium">
                        <span class="flex items-center gap-1.5"
                            >When did it happen? (optional)
                            <InfoHint
                                text="Leave empty to use right now. Set a date and time if you are adding something that already happened."
                        /></span>
                        <input
                            v-model="form.occurred_at"
                            type="datetime-local"
                            class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                        />
                    </label>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="composing = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                form.processing ||
                                (form.type === 'note' && !form.body.trim())
                            "
                        >
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            Add to timeline
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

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
