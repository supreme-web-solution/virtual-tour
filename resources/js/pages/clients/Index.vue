<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    Loader2,
    Mail,
    Orbit,
    Phone,
    Plus,
    Search,
    UserCheck as HeaderIcon,
} from '@lucide/vue';
import { ref, watch } from 'vue';
import ClientForm from '@/components/clients/ClientForm.vue';
import type { ClientFields } from '@/components/clients/ClientForm.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import clientRoutes from '@/routes/clients';
import prospectRoutes from '@/routes/prospects';
import type { Option, Paginated } from '@/types';

type ClientCard = {
    id: string;
    name: string;
    category_label: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    city: string | null;
    properties_count: number;
    tours_count: number;
};

const props = defineProps<{
    clients: Paginated<ClientCard>;
    search: string;
    categories: Option[];
    canEdit: boolean;
}>();

const search = ref(props.search);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(
        () =>
            router.get(
                clientRoutes.index.url(),
                search.value ? { search: search.value } : {},
                { preserveState: true, replace: true },
            ),
        300,
    );
});

const open = ref(false);
const form = useForm<ClientFields>({
    name: '',
    category: '',
    contact_name: '',
    email: '',
    phone: '',
    website: '',
    address: '',
    city: '',
    country: '',
    notes: '',
});

function submit(): void {
    form.post(clientRoutes.store.url());
}
</script>

<template>
    <Head title="Clients" />

    <div class="flex flex-col gap-5 p-4 sm:p-6">
        <PageHeader
            title="Clients"
            :icon="HeaderIcon"
            tone="emerald"
            description="Businesses you work for, with their properties and tours in one place."
        >
            <Button v-if="canEdit" @click="open = true"
                ><Plus /> Add client</Button
            >
        </PageHeader>

        <EmptyState
            v-if="!clients.total && !search"
            :icon="HeaderIcon"
            title="No clients yet"
            description="Win a prospect to turn it into a client, or add a client you already work with."
        >
            <div class="flex flex-wrap justify-center gap-2">
                <Button v-if="canEdit" @click="open = true"
                    ><Plus /> Add a client</Button
                >
                <Button variant="outline" as-child>
                    <Link :href="prospectRoutes.index()">Go to prospects</Link>
                </Button>
            </div>
        </EmptyState>

        <template v-else>
            <label class="relative max-w-md">
                <span class="sr-only">Search clients</span>
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search clients…"
                    class="h-9 w-full rounded-md border border-input bg-card pr-3 pl-9 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                />
            </label>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Link
                    v-for="client in clients.data"
                    :key="client.id"
                    :href="clientRoutes.show(client.id)"
                    class="group flex flex-col gap-3 rounded-xl border bg-card p-5 shadow-xs transition hover:border-foreground/20 hover:shadow-sm"
                >
                    <div>
                        <p class="font-semibold group-hover:underline">
                            {{ client.name }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                [client.category_label, client.city]
                                    .filter(Boolean)
                                    .join(' · ') || 'Client'
                            }}
                        </p>
                    </div>
                    <div class="space-y-1 text-sm text-muted-foreground">
                        <p
                            v-if="client.contact_name"
                            class="truncate text-foreground"
                        >
                            {{ client.contact_name }}
                        </p>
                        <p
                            v-if="client.email"
                            class="flex items-center gap-1.5 truncate"
                        >
                            <Mail class="size-3.5 shrink-0" />{{ client.email }}
                        </p>
                        <p
                            v-if="client.phone"
                            class="flex items-center gap-1.5"
                        >
                            <Phone class="size-3.5 shrink-0" />{{
                                client.phone
                            }}
                        </p>
                    </div>
                    <div
                        class="mt-auto flex gap-4 border-t pt-3 text-xs text-muted-foreground"
                    >
                        <span class="flex items-center gap-1"
                            ><Building2 class="size-3.5" />
                            {{ client.properties_count }} properties</span
                        >
                        <span class="flex items-center gap-1"
                            ><Orbit class="size-3.5" />
                            {{ client.tours_count }} tours</span
                        >
                    </div>
                </Link>
            </div>
            <p
                v-if="!clients.data.length"
                class="py-10 text-center text-sm text-muted-foreground"
            >
                No clients match “{{ search }}”.
            </p>

            <PaginationLinks
                v-if="clients.last_page > 1"
                :paginator="clients"
            />
        </template>

        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add client</DialogTitle>
                    <DialogDescription
                        >A business you already work for.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <ClientForm :form="form" :categories="categories" />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            Add client
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
