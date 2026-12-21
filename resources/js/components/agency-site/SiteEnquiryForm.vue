<script setup lang="ts">
import NativeSelect from '@/components/NativeSelect.vue';
import { useForm } from '@inertiajs/vue3';
import { CheckCircle2, Loader2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useSite } from '@/components/agency-site/context';

/**
 * The message form and the booking form. Both go to the agency's enquiries.
 * Visiting from a package's button fills in the message for the visitor.
 */
const props = defineProps<{ kind: 'contact' | 'booking' }>();

const site = useSite();
const theme = computed(() => site.theme.value);
const sent = ref(false);
const today = new Date().toISOString().slice(0, 10);

const form = useForm({
    kind: props.kind,
    name: '',
    email: '',
    phone: '',
    company: '',
    business_type: '',
    location: '',
    preferred_date: '',
    message: '',
    hp_note: '',
    form_token: site.formToken.value ?? '',
});

onMounted(() => {
    const chosen = new URLSearchParams(window.location.search).get('package');

    if (chosen && props.kind === 'booking') {
        form.message = `I am interested in the ${chosen} package.`;
    }
});

const markets = computed(() => [
    { value: '', label: 'Type of business' },
    ...site.site.value.markets.map((market) => ({
        value: market.value,
        label: market.label,
    })),
]);

function send(): void {
    if (site.editing.value || !site.enquiryUrl.value) {
        return;
    }

    form.post(site.enquiryUrl.value, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            sent.value = true;
            form.reset(
                'name',
                'email',
                'phone',
                'message',
                'company',
                'location',
                'preferred_date',
            );
        },
    });
}

const field = computed(() => [
    'w-full border px-3.5 py-2.5 text-sm outline-none transition focus:ring-2 focus:ring-[var(--site-primary)]/40',
    theme.value.input,
]);
</script>

<template>
    <div
        v-if="sent"
        class="flex flex-col items-center gap-3 p-10 text-center"
        :class="theme.card"
    >
        <CheckCircle2
            class="size-10"
            :style="{ color: 'var(--site-accent)' }"
        />
        <p class="text-lg font-semibold">
            {{
                kind === 'booking'
                    ? 'Thank you. We have your booking request.'
                    : 'Thank you. Your message is on its way.'
            }}
        </p>
        <p class="text-sm" :class="theme.muted">
            We will reply within one working day.
        </p>
        <button
            type="button"
            class="text-sm font-semibold underline underline-offset-4"
            @click="sent = false"
        >
            Send another
        </button>
    </div>

    <form
        v-else
        class="grid gap-4 p-6 @3xl:p-8"
        :class="theme.card"
        @submit.prevent="send"
    >
        <div class="grid gap-4 @xl:grid-cols-2">
            <label class="grid gap-1.5 text-sm font-medium"
                >Your name
                <input
                    v-model="form.name"
                    type="text"
                    required
                    maxlength="120"
                    autocomplete="name"
                    :class="field"
                />
                <span v-if="form.errors.name" class="text-xs text-red-500">{{
                    form.errors.name
                }}</span>
            </label>
            <label class="grid gap-1.5 text-sm font-medium"
                >Email
                <input
                    v-model="form.email"
                    type="email"
                    required
                    maxlength="255"
                    autocomplete="email"
                    :class="field"
                />
                <span v-if="form.errors.email" class="text-xs text-red-500">{{
                    form.errors.email
                }}</span>
            </label>
        </div>
        <div class="grid gap-4 @xl:grid-cols-2">
            <label class="grid gap-1.5 text-sm font-medium"
                >Phone (optional)
                <input
                    v-model="form.phone"
                    type="tel"
                    maxlength="40"
                    autocomplete="tel"
                    :class="field"
                />
                <span v-if="form.errors.phone" class="text-xs text-red-500">{{
                    form.errors.phone
                }}</span>
            </label>
            <label
                v-if="kind === 'booking'"
                class="grid gap-1.5 text-sm font-medium"
                >Business (optional)
                <input
                    v-model="form.company"
                    type="text"
                    maxlength="120"
                    autocomplete="organization"
                    :class="field"
                />
            </label>
        </div>
        <template v-if="kind === 'booking'">
            <div class="grid gap-4 @xl:grid-cols-2">
                <div class="grid gap-1.5 text-sm font-medium">
                    Type of business
                    <NativeSelect
                        v-model="form.business_type"
                        :options="markets"
                        placeholder="Choose…"
                        aria-label="Type of business"
                    />
                </div>
                <label class="grid gap-1.5 text-sm font-medium"
                    >Preferred date
                    <input
                        v-model="form.preferred_date"
                        type="date"
                        :min="today"
                        :class="field"
                    />
                    <span
                        v-if="form.errors.preferred_date"
                        class="text-xs text-red-500"
                        >{{ form.errors.preferred_date }}</span
                    >
                </label>
            </div>
            <label class="grid gap-1.5 text-sm font-medium"
                >Address of the space
                <input
                    v-model="form.location"
                    type="text"
                    maxlength="255"
                    autocomplete="street-address"
                    :class="field"
                />
            </label>
        </template>
        <label class="grid gap-1.5 text-sm font-medium"
            >{{
                kind === 'booking'
                    ? 'Anything we should know? (optional)'
                    : 'Message'
            }}
            <textarea
                v-model="form.message"
                rows="4"
                maxlength="2000"
                :required="kind === 'contact'"
                :class="field"
            />
            <span v-if="form.errors.message" class="text-xs text-red-500">{{
                form.errors.message
            }}</span>
        </label>
        <input
            v-model="form.hp_note"
            type="text"
            tabindex="-1"
            autocomplete="off"
            aria-hidden="true"
            class="absolute -left-[9999px] h-0 w-0 opacity-0"
        />
        <button
            type="submit"
            class="inline-flex items-center justify-center gap-2 px-6 py-3 font-semibold text-white transition hover:brightness-110 disabled:opacity-60"
            :class="theme.button"
            :style="{ background: 'var(--site-primary)' }"
            :disabled="form.processing"
        >
            <Loader2 v-if="form.processing" class="size-4 animate-spin" />
            {{ kind === 'booking' ? 'Request a booking' : 'Send message' }}
        </button>
    </form>
</template>
