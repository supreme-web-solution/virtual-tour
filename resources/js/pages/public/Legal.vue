<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { legalDocument } from '@/components/legal/documents';
import { privacy, terms } from '@/routes/legal';

/**
 * The public Terms of Service and Privacy Policy.
 */
const props = defineProps<{
    document: 'terms' | 'privacy';
    supportEmail: string;
}>();

const page = usePage();
const app = computed(() => String(page.props.name ?? 'Tourverse'));
const content = computed(() =>
    legalDocument(props.document, app.value, props.supportEmail),
);
</script>

<template>
    <Head :title="content.title" />

    <main class="min-h-svh bg-muted/40 px-4 py-10 text-foreground">
        <article
            class="mx-auto max-w-3xl space-y-8 rounded-2xl border bg-card p-6 shadow-sm sm:p-10"
        >
            <header class="space-y-2">
                <Link
                    href="/"
                    class="text-sm text-muted-foreground hover:underline"
                    >← {{ app }}</Link
                >
                <h1 class="text-3xl font-semibold tracking-tight">
                    {{ content.title }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    Last updated {{ content.updated }}
                </p>
                <p class="pt-2">{{ content.intro }}</p>
            </header>

            <section
                v-for="(section, index) in content.sections"
                :key="section.heading"
                class="space-y-2"
            >
                <h2 class="text-lg font-semibold">
                    {{ index + 1 }}. {{ section.heading }}
                </h2>
                <p
                    v-for="paragraph in section.body"
                    :key="paragraph"
                    class="leading-relaxed text-muted-foreground"
                >
                    {{ paragraph }}
                </p>
            </section>

            <footer
                class="flex flex-wrap gap-4 border-t pt-6 text-sm text-muted-foreground"
            >
                <Link :href="terms()" class="hover:underline"
                    >Terms of Service</Link
                >
                <Link :href="privacy()" class="hover:underline"
                    >Privacy Policy</Link
                >
            </footer>
        </article>
    </main>
</template>
