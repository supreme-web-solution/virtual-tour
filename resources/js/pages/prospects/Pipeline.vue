<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Columns3 as HeaderIcon, List, Plus } from '@lucide/vue';
import { ref, watch } from 'vue';
import { VueDraggable } from 'vue-draggable-plus';
import EmptyState from '@/components/EmptyState.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { formatMoney, timeAgo } from '@/lib/format';
import pipelineRoutes from '@/routes/pipeline';
import prospectRoutes from '@/routes/prospects';
import type { Option } from '@/types';

type Card = {
    id: string;
    name: string;
    category: string | null;
    city: string | null;
    deal_value_cents: number | null;
    assignee: string | null;
    last_contacted_at: string | null;
};

type Column = {
    stage: string;
    label: string;
    total: number;
    value_cents: number;
    cards: Card[];
};

const props = defineProps<{
    columns: Column[];
    assigned: string;
    members: Option[];
    currency: string;
    canEdit: boolean;
}>();

// Local copy that drag-and-drop can rearrange; the server is the truth.
const copy = (columns: Column[]): Column[] =>
    columns.map((column) => ({ ...column, cards: [...column.cards] }));

const board = ref<Column[]>(copy(props.columns));
watch(
    () => props.columns,
    (columns) => (board.value = copy(columns)),
);

const assigned = ref(props.assigned);
watch(assigned, (value) =>
    router.get(pipelineRoutes.index.url(), value ? { assigned: value } : {}, {
        preserveState: true,
        replace: true,
    }),
);

const accent: Record<string, string> = {
    new: 'bg-slate-400',
    contacted: 'bg-sky-500',
    responded: 'bg-indigo-500',
    qualified: 'bg-violet-500',
    proposal_sent: 'bg-amber-500',
    negotiation: 'bg-orange-500',
    won: 'bg-emerald-500',
    lost: 'bg-rose-500',
};

function moved(stage: string, event: { item: HTMLElement }): void {
    const id = event.item.dataset.id;

    if (!id) {
        return;
    }

    router.patch(
        prospectRoutes.stage.url(id),
        { stage },
        { preserveScroll: true, preserveState: true, only: ['columns'] },
    );
}

const total = props.columns.reduce((sum, column) => sum + column.total, 0);
</script>

<template>
    <Head title="Pipeline" />

    <div class="flex min-h-0 flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Pipeline"
            :icon="HeaderIcon"
            tone="violet"
            description="Drag a prospect to the next stage as the deal moves on."
        >
            <div class="flex flex-wrap items-center gap-2">
                <NativeSelect
                    v-model="assigned"
                    :options="[{ value: 'me', label: 'Mine' }, ...members]"
                    placeholder="Everyone"
                    class="w-40"
                />
                <Button variant="outline" as-child>
                    <Link :href="prospectRoutes.index()"><List /> List</Link>
                </Button>
            </div>
        </PageHeader>

        <EmptyState
            v-if="!total && !assigned"
            :icon="HeaderIcon"
            title="Your pipeline is empty"
            description="Add prospects and they'll show up here, ready to move from first contact to won."
        >
            <Button as-child>
                <Link :href="prospectRoutes.index()"
                    ><Plus /> Add prospects</Link
                >
            </Button>
        </EmptyState>

        <div v-else class="-mx-4 overflow-x-auto px-4 pb-2 sm:-mx-6 sm:px-6">
            <div class="flex gap-3">
                <section
                    v-for="column in board"
                    :key="column.stage"
                    class="flex w-64 shrink-0 flex-col rounded-xl border bg-muted/30"
                    :class="column.stage === 'lost' ? 'opacity-75' : ''"
                >
                    <header class="space-y-0.5 border-b px-3 py-2.5">
                        <div class="flex items-center gap-2">
                            <span
                                class="size-2 rounded-full"
                                :class="accent[column.stage]"
                            />
                            <h2 class="text-sm font-medium">
                                {{ column.label }}
                            </h2>
                            <span class="ml-auto text-xs text-muted-foreground">
                                {{ column.total }}
                            </span>
                        </div>
                        <p
                            v-if="column.value_cents"
                            class="pl-4 text-xs text-muted-foreground"
                        >
                            {{ formatMoney(column.value_cents, currency) }}
                        </p>
                    </header>

                    <VueDraggable
                        v-model="column.cards"
                        group="pipeline"
                        :animation="150"
                        :disabled="!canEdit"
                        ghost-class="opacity-40"
                        class="flex min-h-24 flex-1 flex-col gap-2 p-2"
                        @add="moved(column.stage, $event)"
                    >
                        <Link
                            v-for="card in column.cards"
                            :key="card.id"
                            :data-id="card.id"
                            :href="prospectRoutes.show(card.id)"
                            class="block rounded-lg border bg-card p-3 text-sm shadow-xs transition hover:border-foreground/20"
                            :class="
                                canEdit
                                    ? 'cursor-grab active:cursor-grabbing'
                                    : ''
                            "
                            draggable="false"
                        >
                            <p class="truncate font-medium">{{ card.name }}</p>
                            <p
                                v-if="card.category || card.city"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{
                                    [card.category, card.city]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>
                            <div
                                class="mt-2 flex items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span v-if="card.deal_value_cents !== null">{{
                                    formatMoney(card.deal_value_cents, currency)
                                }}</span>
                                <span class="ml-auto truncate">
                                    {{
                                        card.last_contacted_at
                                            ? timeAgo(card.last_contacted_at)
                                            : (card.assignee ?? '')
                                    }}
                                </span>
                            </div>
                        </Link>
                    </VueDraggable>

                    <p
                        v-if="column.total > column.cards.length"
                        class="px-3 pb-2.5 text-xs text-muted-foreground"
                    >
                        +{{ column.total - column.cards.length }} more in the
                        list
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
