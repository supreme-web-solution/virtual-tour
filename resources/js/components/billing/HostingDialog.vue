<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Loader2 } from '@lucide/vue';
import { computed, watch } from 'vue';
import { billingField } from '@/components/billing/types';
import type { PlanOption, TourOption } from '@/components/billing/types';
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
import hostingRoutes from '@/routes/hosting';
import type { Option } from '@/types';

const props = defineProps<{
    clients: Option[];
    tours: TourOption[];
    plans: PlanOption[];
    currency: string;
}>();
const open = defineModel<boolean>('open', { required: true });

const nextMonth = (): string =>
    new Date(Date.now() + 30 * 86_400_000).toISOString().slice(0, 10);

const form = useForm({
    client: '',
    tour: '',
    plan: '',
    name: 'Tour hosting',
    amount: '',
    billing: 'monthly',
    next_renewal_on: nextMonth(),
});

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

// The client's own tours, plus tours not linked to anyone.
const clientTours = computed(() =>
    props.tours.filter(
        (tour) => tour.client === null || tour.client === form.client,
    ),
);

watch(
    () => form.plan,
    (value) => {
        const plan = props.plans.find((option) => option.value === value);

        if (plan) {
            form.name = plan.label;
            form.amount = String(plan.price);
            form.billing = plan.billing;
        }
    },
);

function save(): void {
    form.post(hostingRoutes.store.url(), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90svh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Charge a client regularly</DialogTitle>
                <DialogDescription
                    >For hosting or a care plan. We email each invoice for
                    you.</DialogDescription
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
                <label class="grid gap-1.5 text-sm font-medium">
                    Tour (paused if unpaid, when that is switched on)
                    <NativeSelect
                        v-model="form.tour"
                        :options="clientTours"
                        placeholder="No particular tour"
                    />
                </label>
                <label
                    v-if="plans.length"
                    class="grid gap-1.5 text-sm font-medium"
                >
                    Use one of your services
                    <NativeSelect
                        v-model="form.plan"
                        :options="plans"
                        placeholder="Custom price"
                    />
                </label>
                <label class="grid gap-1.5 text-sm font-medium">
                    Name on the invoice
                    <input v-model="form.name" :class="billingField" />
                    <InputError :message="form.errors.name" />
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="grid gap-1.5 text-sm font-medium">
                        Price ({{ currency }})
                        <input
                            v-model="form.amount"
                            type="number"
                            min="0"
                            step="0.01"
                            :class="billingField"
                        />
                        <InputError :message="form.errors.amount" />
                    </label>
                    <label class="grid gap-1.5 text-sm font-medium">
                        How often
                        <NativeSelect
                            v-model="form.billing"
                            :options="[
                                { value: 'monthly', label: 'Every month' },
                                { value: 'yearly', label: 'Every year' },
                            ]"
                        />
                    </label>
                </div>
                <label class="grid gap-1.5 text-sm font-medium">
                    First payment due
                    <input
                        v-model="form.next_renewal_on"
                        type="date"
                        :class="billingField"
                    />
                    <InputError :message="form.errors.next_renewal_on" />
                </label>
                <Button
                    type="submit"
                    class="w-full"
                    :disabled="form.processing || !form.client || !form.amount"
                >
                    <Loader2 v-if="form.processing" class="animate-spin" />
                    Start charging
                </Button>
            </form>
        </DialogContent>
    </Dialog>
</template>
