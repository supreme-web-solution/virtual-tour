<script setup lang="ts">
/**
 * A small brand mark for a payment provider, drawn as a wordmark in the
 * provider's colours so no image files are needed.
 */
defineProps<{ provider: string }>();
</script>

<template>
    <span
        v-if="provider === 'stripe'"
        class="inline-flex h-9 items-center rounded-lg bg-[#635BFF] px-3 text-lg leading-none font-bold tracking-tight text-white lowercase"
        aria-label="Stripe"
        >stripe</span
    >
    <span
        v-else-if="provider === 'paypal'"
        class="inline-flex h-9 items-center rounded-lg bg-[#F5F8FF] px-3 text-lg leading-none font-extrabold tracking-tight italic ring-1 ring-[#003087]/15"
        aria-label="PayPal"
        ><span class="text-[#003087]">Pay</span
        ><span class="text-[#009CDE]">Pal</span></span
    >
</template>
