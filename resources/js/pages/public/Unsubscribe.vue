<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Loader2, MailX } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/outreach/unsubscribe';

/**
 * Stop an agency's outreach emails to this address.
 */
const props = defineProps<{
    agency: string;
    email: string;
    done: boolean;
    token: string;
}>();

const form = useForm({});

function unsubscribe(): void {
    form.post(store.url(props.token), { preserveScroll: true });
}
</script>

<template>
    <Head title="Unsubscribe" />

    <main
        class="flex min-h-svh items-center justify-center bg-muted/40 p-6 text-foreground"
    >
        <div
            class="w-full max-w-sm space-y-4 rounded-2xl border bg-card p-8 text-center shadow-sm"
        >
            <template v-if="done">
                <CheckCircle2 class="mx-auto size-10 text-emerald-500" />
                <h1 class="text-lg font-semibold">You're unsubscribed</h1>
                <p class="text-sm text-muted-foreground">
                    {{ agency }} won't email {{ email }} through Tourverse
                    again.
                </p>
            </template>
            <template v-else>
                <MailX class="mx-auto size-10 text-muted-foreground" />
                <h1 class="text-lg font-semibold">
                    Stop emails from {{ agency }}?
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{ email }} will no longer get their emails sent through
                    Tourverse.
                </p>
                <Button
                    class="w-full"
                    :disabled="form.processing"
                    @click="unsubscribe"
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    Unsubscribe
                </Button>
            </template>
        </div>
    </main>
</template>
