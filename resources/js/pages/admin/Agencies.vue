<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Briefcase } from '@lucide/vue';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { formatDate } from '@/lib/format';
import admin from '@/routes/admin';
import type { Paginated } from '@/types';

type Agency = {
    id: string;
    name: string;
    owner: string;
    website_live: boolean;
    searches: number;
    prospects: number;
    proposals: number;
    won: number;
    projects: number;
    created_at: string | null;
};

const props = defineProps<{
    agencies: Paginated<Agency>;
    metrics: {
        agencies: number;
        activation_rate: number | null;
        days_to_launch: number | null;
        prospects_saved: number;
        searches: number;
        proposal_conversion: number | null;
        agencies_paid: number;
        days_to_first_revenue: number | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Admin', href: admin.dashboard() },
            { title: 'Agencies', href: admin.agencies() },
        ],
    },
});

const dash = (value: number | null, suffix = ''): string =>
    value === null ? '–' : `${value}${suffix}`;

const cards = computed(() => [
    {
        label: 'Time to first client money',
        value: dash(props.metrics.days_to_first_revenue, ' days'),
        hint: 'Median, sign-up to first paid invoice',
    },
    {
        label: 'Agencies paid by a client',
        value: String(props.metrics.agencies_paid),
        hint: `of ${props.metrics.agencies} agencies`,
    },
    {
        label: 'Activation',
        value: dash(props.metrics.activation_rate, '%'),
        hint: 'Saved at least one prospect',
    },
    {
        label: 'Time to launch',
        value: dash(props.metrics.days_to_launch, ' days'),
        hint: 'Median, sign-up to website live',
    },
    {
        label: 'Proposals won',
        value: dash(props.metrics.proposal_conversion, '%'),
        hint: 'Accepted out of those sent',
    },
    {
        label: 'Prospects saved',
        value: String(props.metrics.prospects_saved),
        hint: `${props.metrics.searches} business searches`,
    },
]);

const columns = [
    { key: 'searches', label: 'Searches' },
    { key: 'prospects', label: 'Prospects' },
    { key: 'proposals', label: 'Proposals' },
    { key: 'won', label: 'Won' },
    { key: 'projects', label: 'Projects' },
] as const;
</script>

<template>
    <Head title="Agencies · Admin" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <PageHeader
            title="Agencies"
            :icon="Briefcase"
            tone="violet"
            description="Whether agencies are getting clients, and how fast."
        />

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
            <div
                v-for="card in cards"
                :key="card.label"
                class="rounded-xl border bg-card p-4"
            >
                <p class="text-xs text-muted-foreground">{{ card.label }}</p>
                <p class="mt-1 text-xl font-semibold">{{ card.value }}</p>
                <p class="text-xs text-muted-foreground">{{ card.hint }}</p>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted-foreground">
                    <tr class="border-b">
                        <th class="p-3 font-medium">Agency</th>
                        <th class="p-3 font-medium">Website</th>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            class="p-3 text-right font-medium"
                        >
                            {{ column.label }}
                        </th>
                        <th class="p-3 font-medium">Joined</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr v-for="agency in agencies.data" :key="agency.id">
                        <td class="p-3">
                            <Link
                                :href="admin.workspaces.show(agency.id)"
                                class="font-medium hover:underline"
                                >{{ agency.name }}</Link
                            >
                            <span class="block text-xs text-muted-foreground">{{
                                agency.owner
                            }}</span>
                        </td>
                        <td class="p-3">
                            {{ agency.website_live ? 'Live' : '–' }}
                        </td>
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            class="p-3 text-right"
                        >
                            {{ agency[column.key] }}
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            {{ formatDate(agency.created_at) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <PaginationLinks :paginator="agencies" />
    </div>
</template>
