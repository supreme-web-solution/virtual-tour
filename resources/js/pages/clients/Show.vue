<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    FileSignature,
    Building2,
    Globe,
    Link2,
    Loader2,
    Mail,
    Phone,
    Trash2,
    Unlink,
} from '@lucide/vue';
import { ref } from 'vue';
import ClientForm from '@/components/clients/ClientForm.vue';
import ClientWork from '@/components/clients/ClientWork.vue';
import ActivityTimeline from '@/components/crm/ActivityTimeline.vue';
import type { CrmActivity } from '@/components/crm/types';
import type { ClientFields } from '@/components/clients/ClientForm.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { timeAgo } from '@/lib/format';
import clientRoutes from '@/routes/clients';
import proposalRoutes from '@/routes/proposals';
import propertyRoutes from '@/routes/properties';
import type { Option, Property } from '@/types';

type ClientDetail = {
    id: string;
    name: string;
    category: string | null;
    category_label: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    country: string | null;
    notes: string | null;
    created_at: string;
    won_from: { id: string; created_at: string } | null;
};

const props = defineProps<{
    client: ClientDetail;
    properties: Property[];
    unassignedProperties: Option[];
    activities: CrmActivity[];
    portal: { url: string | null; viewed_at: string | null };
    projects: InstanceType<typeof ClientWork>['$props']['projects'];
    channels: Option[];
    categories: Option[];
    canEdit: boolean;
}>();

const form = useForm<ClientFields>({
    name: props.client.name,
    category: props.client.category ?? '',
    contact_name: props.client.contact_name ?? '',
    email: props.client.email ?? '',
    phone: props.client.phone ?? '',
    website: props.client.website ?? '',
    address: props.client.address ?? '',
    city: props.client.city ?? '',
    country: props.client.country ?? '',
    notes: props.client.notes ?? '',
});

function save(): void {
    form.put(clientRoutes.update.url(props.client.id), {
        preserveScroll: true,
        onSuccess: () => form.defaults(),
    });
}

const attachId = ref('');
const linking = ref(false);

function attach(): void {
    if (!attachId.value) {
        return;
    }

    router.patch(
        clientRoutes.properties.url(props.client.id),
        { attach: [attachId.value] },
        {
            preserveScroll: true,
            onSuccess: () => {
                attachId.value = '';
                linking.value = false;
            },
        },
    );
}

function detach(property: Property): void {
    router.patch(
        clientRoutes.properties.url(props.client.id),
        { detach: property.id },
        { preserveScroll: true },
    );
}

const confirmDelete = ref(false);

function destroy(): void {
    router.delete(clientRoutes.destroy.url(props.client.id));
}
</script>

<template>
    <Head :title="client.name" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <Link
                    :href="clientRoutes.index()"
                    class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    ><ArrowLeft class="size-4" /> Clients</Link
                >
                <h1 class="text-2xl font-semibold tracking-tight">
                    {{ client.name }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        [
                            client.category_label,
                            client.city,
                            `client since ${timeAgo(client.created_at)}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')
                    }}
                    <template v-if="client.won_from">
                        · won from your prospects</template
                    >
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="canEdit"
                    size="sm"
                    @click="
                        router.post(proposalRoutes.store.url(), {
                            client: client.id,
                        })
                    "
                    ><FileSignature /> Create proposal</Button
                >
                <Button v-if="client.email" variant="outline" size="sm" as-child
                    ><a :href="`mailto:${client.email}`"
                        ><Mail /> Email</a
                    ></Button
                >
                <Button v-if="client.phone" variant="outline" size="sm" as-child
                    ><a :href="`tel:${client.phone}`"><Phone /> Call</a></Button
                >
                <Button
                    v-if="client.website"
                    variant="outline"
                    size="sm"
                    as-child
                    ><a :href="client.website" target="_blank" rel="noopener"
                        ><Globe /> Website</a
                    ></Button
                >
            </div>
        </div>

        <ClientWork
            :client-id="client.id"
            :has-email="Boolean(client.email)"
            :portal="portal"
            :projects="projects"
            :can-edit="canEdit"
        />

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <!-- Properties -->
            <section class="space-y-3">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="font-medium">Properties and tours</h2>
                        <p class="text-sm text-muted-foreground">
                            Spaces you photograph for this client.
                        </p>
                    </div>
                    <Button
                        v-if="canEdit && unassignedProperties.length"
                        size="sm"
                        variant="outline"
                        @click="linking = true"
                        ><Link2 /> Link a property</Button
                    >
                </div>

                <div
                    v-if="!properties.length"
                    class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                >
                    <Building2 class="mx-auto mb-2 size-6" />
                    No properties linked yet. Create the property first, then
                    link it here.
                    <Link
                        :href="propertyRoutes.index()"
                        class="mt-1 block font-medium text-foreground hover:underline"
                        >Go to properties</Link
                    >
                </div>
                <ul v-else class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="property in properties"
                        :key="property.id"
                        class="flex items-center gap-3 p-3"
                    >
                        <div
                            class="size-12 shrink-0 overflow-hidden rounded-md bg-muted"
                        >
                            <img
                                v-if="property.cover?.thumbnail_url"
                                :src="property.cover.thumbnail_url"
                                alt=""
                                class="size-full object-cover"
                            />
                        </div>
                        <Link
                            :href="propertyRoutes.show(property.id)"
                            class="min-w-0 flex-1"
                        >
                            <p class="truncate font-medium hover:underline">
                                {{ property.name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{
                                    [
                                        property.property_type_label,
                                        property.location,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </p>
                        </Link>
                        <Button
                            v-if="canEdit"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Unlink ${property.name}`"
                            @click="detach(property)"
                            ><Unlink
                        /></Button>
                    </li>
                </ul>

                <div class="space-y-3 pt-4">
                    <h2 class="font-medium">Timeline</h2>
                    <ActivityTimeline
                        :activities="activities"
                        :store-url="
                            clientRoutes.activities.store.url(client.id)
                        "
                        :channels="channels"
                        :can-edit="canEdit"
                    />
                </div>
            </section>

            <!-- Details -->
            <section
                class="h-fit space-y-4 rounded-xl border bg-card p-4 shadow-xs"
            >
                <h2 class="font-medium">Details</h2>
                <form class="grid gap-4" @submit.prevent="save">
                    <ClientForm
                        :form="form"
                        :categories="categories"
                        :disabled="!canEdit"
                    />
                    <div v-if="canEdit" class="flex items-center gap-2">
                        <Button
                            type="submit"
                            :disabled="form.processing || !form.isDirty"
                        >
                            <Loader2
                                v-if="form.processing"
                                class="animate-spin"
                            />
                            Save
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="ml-auto text-destructive"
                            @click="confirmDelete = true"
                            ><Trash2 /> Delete client</Button
                        >
                    </div>
                </form>
            </section>
        </div>

        <Dialog v-model:open="linking">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Link a property to {{ client.name }}</DialogTitle
                    >
                    <DialogDescription>
                        Choose a property you photograph for this client. Its
                        tours will show up on this page.
                    </DialogDescription>
                </DialogHeader>
                <label class="grid gap-1.5 text-sm font-medium">
                    Property
                    <NativeSelect
                        v-model="attachId"
                        :options="unassignedProperties"
                        placeholder="Choose a property…"
                    />
                </label>
                <DialogFooter>
                    <Button variant="ghost" @click="linking = false"
                        >Cancel</Button
                    >
                    <Button :disabled="!attachId" @click="attach"
                        ><Link2 /> Link property</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="confirmDelete">
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Delete {{ client.name }}?</DialogTitle>
                    <DialogDescription
                        >The client record goes. Their properties and tours are
                        kept and simply unlinked. Only owners and admins can do
                        this.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="confirmDelete = false"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="destroy"
                        >Delete client</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
