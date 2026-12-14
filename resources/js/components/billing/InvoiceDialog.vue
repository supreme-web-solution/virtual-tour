<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2, Plus, Trash2 } from '@lucide/vue';
import { computed, watch } from 'vue';
import { billingField } from '@/components/billing/types';
import type { InvoicePrefill } from '@/components/billing/types';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatMoney } from '@/lib/format';
import invoiceRoutes from '@/routes/invoices';
import type { Option } from '@/types';

const props = defineProps<{
    clients: Option[];
    currency: string;
    prefill: InvoicePrefill | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const inDays = (days: number): string =>
    new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10);

const blank = () => ({ description: '', quantity: 1, amount: '' });

const form = useForm({
    client: '',
    project: null as string | null,
    items: [blank()],
    due_on: inDays(7),
    notes: '',
    send: true,
});

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        form.reset();
        form.clearErrors();

        if (props.prefill) {
            form.client = props.prefill.client;
            form.project = props.prefill.project;
            form.items = [
                {
                    description: props.prefill.description,
                    quantity: 1,
                    amount: String(props.prefill.amount ?? ''),
                },
            ];
        }
    },
    { immediate: true },
);

const total = computed(() =>
    form.items.reduce(
        (sum, item) =>
            sum + Math.round(Number(item.amount || 0) * 100) * item.quantity,
        0,
    ),
);

function half(): void {
    form.items = form.items.map((item) => ({
        ...item,
        description: `${item.description} (50% deposit)`,
        amount: String(Number(item.amount || 0) / 2),
    }));
}

const itemsError = computed(
    () =>
        Object.entries(form.errors as Record<string, string>).find(([key]) =>
            key.startsWith('items'),
        )?.[1],
);

function save(): void {
    form.post(invoiceRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>New invoice</DialogTitle>
                <DialogDescription
                    >Your client gets a page showing what they owe and how to
                    pay you.</DialogDescription
                >
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="save">
                <label class="grid gap-1.5 text-sm font-medium">
                    Client
                    <NativeSelect
                        v-model="form.client"
                        :options="clients"
                        placeholder="Choose a client"
                    />
                    <InputError :message="form.errors.client" />
                </label>

                <div class="space-y-2">
                    <p class="text-sm font-medium">What is it for?</p>
                    <div
                        v-for="(item, index) in form.items"
                        :key="index"
                        class="flex gap-2"
                    >
                        <input
                            v-model="item.description"
                            aria-label="Description"
                            placeholder="Description"
                            :class="[billingField, 'min-w-0 flex-1']"
                        />
                        <input
                            v-model.number="item.quantity"
                            type="number"
                            min="1"
                            aria-label="Quantity"
                            :class="[billingField, '!w-16']"
                        />
                        <input
                            v-model="item.amount"
                            type="number"
                            min="0"
                            step="0.01"
                            aria-label="Price each"
                            placeholder="Price"
                            :class="[billingField, '!w-28']"
                        />
                        <Button
                            v-if="form.items.length > 1"
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove line"
                            @click="form.items.splice(index, 1)"
                            ><Trash2
                        /></Button>
                    </div>
                    <InputError :message="itemsError" />
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="form.items.push(blank())"
                                ><Plus /> Add line</Button
                            >
                            <Button
                                v-if="prefill"
                                type="button"
                                size="sm"
                                variant="outline"
                                @click="half"
                                >Make it a 50% deposit</Button
                            >
                        </div>
                        <p class="text-sm font-semibold">
                            Total {{ formatMoney(total, currency) }}
                        </p>
                    </div>
                </div>

                <label class="grid gap-1.5 text-sm font-medium">
                    Due date
                    <input
                        v-model="form.due_on"
                        type="date"
                        :class="billingField"
                    />
                    <InputError :message="form.errors.due_on" />
                </label>

                <label class="flex items-center gap-2 text-sm">
                    <input
                        v-model="form.send"
                        type="checkbox"
                        class="size-4 accent-primary"
                    />
                    Email it to the client now
                </label>

                <Button
                    type="submit"
                    class="w-full"
                    :disabled="form.processing || !form.client || total <= 0"
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    Create invoice
                </Button>
            </form>
        </DialogContent>
    </Dialog>
</template>
