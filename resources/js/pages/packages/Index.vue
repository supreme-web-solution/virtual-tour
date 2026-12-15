<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    Check,
    EyeOff,
    Loader2,
    Package as HeaderIcon,
    Pencil,
    Plus,
    Star,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import type { SitePackage } from '@/components/agency-site/types';
import EmptyState from '@/components/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/format';
import packageRoutes from '@/routes/packages';
import type { Option } from '@/types';

const props = defineProps<{
    packages: SitePackage[];
    currency: string;
    currencies: string[];
    billingOptions: Option[];
    limit: number;
    canManage: boolean;
}>();

const open = ref(false);
const editing = ref<SitePackage | null>(null);

const blank = () => ({
    name: '',
    description: '',
    price: '' as string | number,
    currency: props.currency,
    billing: 'one_off',
    scenes: '' as string | number,
    includes_hotspots: true,
    includes_floor_plan: false,
    includes_branding: true,
    delivery_days: '' as string | number,
    hosting_months: '' as string | number,
    add_ons: [] as { name: string; price: string | number }[],
    is_featured: false,
    is_active: true,
});

const form = useForm(blank());

function openNew(): void {
    editing.value = null;
    form.defaults(blank());
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(item: SitePackage): void {
    editing.value = item;
    form.defaults({
        name: item.name,
        description: item.description ?? '',
        price: item.price_cents / 100,
        currency: item.currency,
        billing: item.billing,
        scenes: item.scenes ?? '',
        includes_hotspots: item.includes_hotspots,
        includes_floor_plan: item.includes_floor_plan,
        includes_branding: item.includes_branding,
        delivery_days: item.delivery_days ?? '',
        hosting_months: item.hosting_months ?? '',
        add_ons: item.add_ons.map((addOn) => ({
            name: addOn.name,
            price: addOn.price_cents / 100,
        })),
        is_featured: item.is_featured,
        is_active: item.is_active,
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (editing.value) {
        form.put(packageRoutes.update.url(editing.value.id), options);
    } else {
        form.post(packageRoutes.store.url(), options);
    }
}

function move(item: SitePackage, direction: 'up' | 'down'): void {
    router.patch(
        packageRoutes.move.url(item.id),
        { direction },
        { preserveScroll: true },
    );
}

const deleting = ref<SitePackage | null>(null);

function destroy(): void {
    if (!deleting.value) {
        return;
    }

    router.delete(packageRoutes.destroy.url(deleting.value.id), {
        preserveScroll: true,
        onFinish: () => (deleting.value = null),
    });
}

const includes = [
    { key: 'includes_hotspots', label: 'Interactive hotspots' },
    { key: 'includes_floor_plan', label: 'Floor plan' },
    { key: 'includes_branding', label: 'Their branding on the tour' },
] as const;

const numbers = [
    { key: 'scenes', label: '360° scenes (up to)', max: 1000 },
    { key: 'delivery_days', label: 'Delivery (days)', max: 365 },
    { key: 'hosting_months', label: 'Hosting included (months)', max: 120 },
] as const;

function features(item: SitePackage): string[] {
    return [
        item.scenes ? `Up to ${item.scenes} scenes` : null,
        item.includes_hotspots ? 'Hotspots' : null,
        item.includes_floor_plan ? 'Floor plan' : null,
        item.includes_branding ? 'Branding' : null,
        item.delivery_days ? `${item.delivery_days}-day delivery` : null,
        item.hosting_months
            ? `${item.hosting_months} ${item.hosting_months === 1 ? 'month' : 'months'} hosting`
            : null,
    ].filter((feature): feature is string => feature !== null);
}

const atLimit = computed(() => props.packages.length >= props.limit);

function errorFor(path: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[path];
}
</script>

<template>
    <Head title="Services & pricing" />

    <div class="flex flex-col gap-6 p-4 sm:p-6">
        <PageHeader
            title="Services & pricing"
            :icon="HeaderIcon"
            tone="emerald"
            description="The virtual tour packages you sell. Active packages appear on your website and, soon, in your proposals."
        >
            <Button
                v-if="canManage && packages.length"
                :disabled="atLimit"
                @click="openNew"
                ><Plus /> New package</Button
            >
        </PageHeader>

        <EmptyState
            v-if="!packages.length"
            :icon="HeaderIcon"
            title="No packages yet"
            description="Most agencies start with three: a starter tour, a professional tour with a floor plan, and a premium package with hosting."
        >
            <Button v-if="canManage" class="mt-5" @click="openNew"
                ><Plus /> Create your first package</Button
            >
        </EmptyState>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="(item, index) in packages"
                :key="item.id"
                class="flex flex-col gap-4 rounded-xl border bg-card p-5 shadow-xs"
                :class="[
                    item.is_featured ? 'ring-2 ring-sky-500' : '',
                    item.is_active ? '' : 'opacity-60',
                ]"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 space-y-1">
                        <p class="flex items-center gap-2 font-semibold">
                            <span class="truncate">{{ item.name }}</span>
                            <Star
                                v-if="item.is_featured"
                                class="size-4 shrink-0 fill-amber-400 text-amber-400"
                            />
                        </p>
                        <p class="text-2xl font-bold">
                            {{ formatMoney(item.price_cents, item.currency) }}
                            <span
                                class="text-sm font-normal text-muted-foreground"
                                >{{ item.billing_label }}</span
                            >
                        </p>
                    </div>
                    <span
                        v-if="!item.is_active"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                        ><EyeOff class="size-3" /> Hidden</span
                    >
                </div>
                <p
                    v-if="item.description"
                    class="text-sm text-muted-foreground"
                >
                    {{ item.description }}
                </p>
                <ul class="flex flex-wrap gap-1.5">
                    <li
                        v-for="feature in features(item)"
                        :key="feature"
                        class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-xs"
                    >
                        <Check class="size-3 text-emerald-500" />
                        {{ feature }}
                    </li>
                </ul>
                <p
                    v-if="item.add_ons.length"
                    class="text-xs text-muted-foreground"
                >
                    Add-ons:
                    {{
                        item.add_ons
                            .map(
                                (addOn) =>
                                    `${addOn.name} (${formatMoney(addOn.price_cents, item.currency)})`,
                            )
                            .join(', ')
                    }}
                </p>
                <div
                    v-if="canManage"
                    class="mt-auto flex items-center gap-1 border-t pt-3"
                >
                    <Button variant="outline" size="sm" @click="openEdit(item)"
                        ><Pencil /> Edit</Button
                    >
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Move earlier"
                        :disabled="index === 0"
                        @click="move(item, 'up')"
                        ><ArrowUp
                    /></Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Move later"
                        :disabled="index === packages.length - 1"
                        @click="move(item, 'down')"
                        ><ArrowDown
                    /></Button>
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        class="ml-auto text-destructive"
                        aria-label="Delete package"
                        @click="deleting = item"
                        ><Trash2
                    /></Button>
                </div>
            </article>
        </div>

        <!-- Create / edit -->
        <Dialog v-model:open="open">
            <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? 'Edit package' : 'New package'
                    }}</DialogTitle>
                    <DialogDescription
                        >What clients get, and what it costs.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submit">
                    <div class="grid gap-1.5">
                        <Label for="package-name">Name</Label>
                        <Input
                            id="package-name"
                            v-model="form.name"
                            maxlength="80"
                            placeholder="e.g. Professional tour"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="package-description">Description</Label>
                        <Textarea
                            id="package-description"
                            v-model="form.description"
                            maxlength="500"
                            rows="2"
                        />
                        <InputError :message="form.errors.description" />
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <div class="grid gap-1.5">
                            <Label for="package-price">Price</Label>
                            <Input
                                id="package-price"
                                v-model="form.price"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label>Currency</Label>
                            <NativeSelect
                                v-model="form.currency"
                                :options="
                                    currencies.map((code) => ({
                                        value: code,
                                        label: code,
                                    }))
                                "
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label>Billing</Label>
                            <NativeSelect
                                v-model="form.billing"
                                :options="billingOptions"
                            />
                        </div>
                    </div>
                    <InputError
                        :message="
                            form.errors.price ??
                            form.errors.currency ??
                            form.errors.billing
                        "
                    />

                    <div class="grid grid-cols-3 gap-3">
                        <label
                            v-for="field in numbers"
                            :key="field.key"
                            class="grid content-end gap-1.5 text-sm font-medium"
                        >
                            {{ field.label }}
                            <input
                                v-model="form[field.key]"
                                type="number"
                                min="1"
                                :max="field.max"
                                class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm font-normal shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            />
                            <InputError :message="errorFor(field.key)" />
                        </label>
                    </div>

                    <div class="grid gap-2 rounded-lg border p-3">
                        <label
                            v-for="item in includes"
                            :key="item.key"
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            {{ item.label }}
                            <Switch v-model="form[item.key]" />
                        </label>
                    </div>

                    <div class="grid gap-2">
                        <Label>Add-ons</Label>
                        <div
                            v-for="(addOn, addOnIndex) in form.add_ons"
                            :key="addOnIndex"
                            class="flex items-center gap-2"
                        >
                            <input
                                v-model="addOn.name"
                                maxlength="80"
                                placeholder="e.g. Drone photos"
                                class="h-9 min-w-0 flex-1 rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            />
                            <input
                                v-model="addOn.price"
                                type="number"
                                min="0"
                                step="0.01"
                                placeholder="Price"
                                class="h-9 w-28 rounded-md border border-input bg-card px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Remove add-on"
                                @click="form.add_ons.splice(addOnIndex, 1)"
                                ><Trash2
                            /></Button>
                        </div>
                        <Button
                            v-if="form.add_ons.length < 8"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="justify-self-start"
                            @click="form.add_ons.push({ name: '', price: '' })"
                            ><Plus /> Add-on</Button
                        >
                        <InputError
                            :message="
                                Object.entries(form.errors).find(([key]) =>
                                    key.startsWith('add_ons'),
                                )?.[1]
                            "
                        />
                    </div>

                    <div class="grid gap-2 rounded-lg border p-3">
                        <label
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <span
                                >Show on my website
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Hidden packages stay available for
                                    proposals.</span
                                ></span
                            >
                            <Switch v-model="form.is_active" />
                        </label>
                        <label
                            class="flex items-center justify-between gap-3 text-sm"
                        >
                            <span
                                >Highlight as most popular
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Stands out on your pricing section.</span
                                ></span
                            >
                            <Switch v-model="form.is_featured" />
                        </label>
                    </div>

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
                            {{ editing ? 'Save package' : 'Add package' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete -->
        <Dialog
            :open="deleting !== null"
            @update:open="(value) => !value && (deleting = null)"
        >
            <DialogContent class="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Delete {{ deleting?.name }}?</DialogTitle>
                    <DialogDescription
                        >It disappears from your website straight away. This
                        can't be undone.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="ghost" @click="deleting = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="destroy"
                        >Delete package</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
