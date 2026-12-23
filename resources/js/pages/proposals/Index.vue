<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, FileSignature as HeaderIcon, Target, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import type { ProposalStatus } from '@/components/proposals/types';
import { statusClasses, statusLabels } from '@/components/proposals/types';
import { Button } from '@/components/ui/button';
import { formatMoney, timeAgo } from '@/lib/format';
import proposalRoutes from '@/routes/proposals';
import prospectRoutes from '@/routes/prospects';

type Row = {
    id: string;
    title: string;
    business: string | null;
    total_cents: number;
    currency: string;
    status: ProposalStatus;
    view_count: number;
    sent_at: string | null;
    updated_at: string | null;
};

const props = defineProps<{
    proposals: Row[];
    counts: Record<ProposalStatus, number>;
    filters: { status: ProposalStatus | null };
    canEdit: boolean;
}>();

const tabs = computed(() => [
    {
        value: null,
        label: 'All',
        count: Object.values(props.counts).reduce((sum, n) => sum + n, 0),
    },
    ...(Object.keys(statusLabels) as ProposalStatus[]).map((status) => ({
        value: status,
        label: statusLabels[status],
        count: props.counts[status] ?? 0,
    })),
]);

function remove(proposal: Row): void {
    if (confirm(`Delete "${proposal.title}"? The link will stop working.`)) {
        router.delete(proposalRoutes.destroy.url(proposal.id), {
            preserveScroll: true,
        });
    }
}

function filter(status: ProposalStatus | null): void {
    router.get(
        proposalRoutes.index.url({ query: status ? { status } : {} }),
        {},
        { preserveScroll: true, preserveState: true },
    );
}
</script>

<template>
    <Head title="Proposals" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Proposals"
            :icon="HeaderIcon"
            tone="violet"
            description="Priced offers for your prospects and clients. See when they open them, and when they accept."
        />

        <EmptyState
            v-if="!tabs[0].count"
            :icon="HeaderIcon"
            title="No proposals yet"
            description="Open a prospect or client and choose “Create proposal” to start one from your packages."
        >
            <Button as-child
                ><Link :href="prospectRoutes.index()"
                    ><Target /> Go to prospects</Link
                ></Button
            >
        </EmptyState>

        <template v-else>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="tab in tabs"
                    :key="tab.label"
                    type="button"
                    class="rounded-full border px-3 py-1 text-sm transition-colors"
                    :class="
                        filters.status === tab.value
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card text-muted-foreground hover:text-foreground'
                    "
                    @click="filter(tab.value)"
                >
                    {{ tab.label }}
                    <span class="ml-1 opacity-70">{{ tab.count }}</span>
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-card shadow-xs">
                <table class="w-full min-w-[640px] text-sm">
                    <thead
                        class="border-b text-left text-xs text-muted-foreground"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Proposal</th>
                            <th class="px-4 py-2.5 font-medium">Status</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Total
                            </th>
                            <th class="px-4 py-2.5 font-medium">Opened</th>
                            <th class="px-4 py-2.5 font-medium">Updated</th>
                            <th class="w-28 px-4 py-2.5 text-right font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="proposal in proposals"
                            :key="proposal.id"
                            class="cursor-pointer border-b last:border-0 hover:bg-muted/40"
                            @click="
                                router.visit(
                                    proposalRoutes.edit.url(proposal.id),
                                )
                            "
                        >
                            <td class="px-4 py-3">
                                <Link
                                    :href="proposalRoutes.edit(proposal.id)"
                                    class="font-medium hover:underline"
                                    @click.stop
                                    >{{ proposal.title }}</Link
                                >
                                <p class="text-xs text-muted-foreground">
                                    {{ proposal.business ?? '—' }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="statusClasses[proposal.status]"
                                    >{{ statusLabels[proposal.status] }}</span
                                >
                            </td>
                            <td
                                class="px-4 py-3 text-right font-medium tabular-nums"
                            >
                                {{
                                    formatMoney(
                                        proposal.total_cents,
                                        proposal.currency,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                <span
                                    v-if="proposal.view_count"
                                    class="inline-flex items-center gap-1"
                                    ><Eye class="size-3.5" />
                                    {{ proposal.view_count }}×</span
                                >
                                <template v-else>—</template>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ timeAgo(proposal.updated_at) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        as-child
                                    >
                                        <Link
                                            :href="
                                                proposalRoutes.edit.url(
                                                    proposal.id,
                                                )
                                            "
                                            @click.stop
                                            ><Eye /> View</Link
                                        >
                                    </Button>
                                    <Button
                                        v-if="canEdit"
                                        size="sm"
                                        variant="outline"
                                        class="text-red-600 hover:text-red-700"
                                        :aria-label="`Delete ${proposal.title}`"
                                        @click.stop="remove(proposal)"
                                    >
                                        <Trash2 /> Delete
                                    </Button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!proposals.length">
                            <td
                                colspan="6"
                                class="px-4 py-10 text-center text-muted-foreground"
                            >
                                No
                                {{
                                    filters.status
                                        ? statusLabels[
                                              filters.status
                                          ].toLowerCase()
                                        : ''
                                }}
                                proposals.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
