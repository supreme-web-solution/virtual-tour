<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { CircleCheck, CircleDashed, ExternalLink } from '@lucide/vue';
import { computed, ref } from 'vue';
import InfoHint from '@/components/InfoHint.vue';
import InputError from '@/components/InputError.vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import admin from '@/routes/admin';
import type { SettingsField, SettingsGroup } from '@/types';

const props = defineProps<{ group: SettingsGroup }>();

/** Secret boxes always start empty: the saved key is never sent here. */
const current = (): Record<string, string | boolean> =>
    Object.fromEntries(
        props.group.fields.map((field: SettingsField) => [
            field.name,
            field.value,
        ]),
    );

const form = useForm<Record<string, string | boolean>>(current());
const errors = computed(() => form.errors as Record<string, string>);
const testing = ref(false);

function refill(): void {
    form.defaults(current());
    form.reset();
}

function save(): void {
    form.put(admin.settings.update.url(props.group.id), {
        preserveScroll: true,
        onSuccess: refill,
    });
}

function test(): void {
    router.post(
        admin.settings.test.url(props.group.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (testing.value = true),
            onFinish: () => (testing.value = false),
        },
    );
}

function removeSaved(): void {
    if (
        confirm(
            `Remove what was saved here for ${props.group.title}? The server's own settings will be used.`,
        )
    ) {
        router.delete(admin.settings.destroy.url(props.group.id), {
            preserveScroll: true,
            onSuccess: refill,
        });
    }
}
</script>

<template>
    <section
        :id="`settings-${group.id}`"
        class="flex flex-col rounded-xl border bg-card p-5 shadow-sm"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="font-medium">{{ group.title }}</h2>
            <span
                v-if="group.tab !== 'limits'"
                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs"
                :class="
                    group.connected
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                        : group.required
                          ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                          : 'bg-muted text-muted-foreground'
                "
            >
                <CircleCheck v-if="group.connected" class="size-3.5" />
                <CircleDashed v-else class="size-3.5" />
                {{
                    group.connected
                        ? 'Added'
                        : group.required
                          ? 'Needed'
                          : 'Optional'
                }}
            </span>
        </div>
        <p class="mt-1 text-sm text-muted-foreground">
            {{ group.description }}
        </p>
        <a
            v-if="group.link"
            :href="group.link"
            target="_blank"
            rel="noopener noreferrer"
            class="mt-1 inline-flex w-fit items-center gap-1 text-sm underline underline-offset-4"
        >
            Where to get this <ExternalLink class="size-3.5" />
        </a>

        <form class="mt-4 flex flex-1 flex-col gap-4" @submit.prevent="save">
            <div
                class="grid gap-4"
                :class="
                    group.id === 'credits'
                        ? 'sm:grid-cols-2 lg:grid-cols-3'
                        : ''
                "
            >
                <div
                    v-for="field in group.fields"
                    :key="field.name"
                    class="grid content-start gap-1.5"
                >
                    <label
                        v-if="field.type === 'toggle'"
                        class="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm"
                    >
                        <span class="flex items-center gap-1.5"
                            >{{ field.label }}
                            <InfoHint v-if="field.info" :text="field.info"
                        /></span>
                        <Switch
                            :model-value="form[field.name] === true"
                            @update:model-value="
                                form[field.name] = $event === true
                            "
                        />
                    </label>
                    <template v-else>
                        <Label
                            :for="`setting-${field.name}`"
                            class="flex items-center gap-1.5"
                            >{{ field.label }}
                            <InfoHint v-if="field.info" :text="field.info"
                        /></Label>
                        <NativeSelect
                            v-if="field.type === 'select'"
                            :id="`setting-${field.name}`"
                            v-model="form[field.name] as string"
                            :options="field.options"
                        />
                        <Input
                            v-else
                            :id="`setting-${field.name}`"
                            v-model="form[field.name] as string"
                            :type="
                                field.type === 'secret'
                                    ? 'password'
                                    : field.type === 'number' ||
                                        field.type === 'decimal'
                                      ? 'number'
                                      : field.type === 'email'
                                        ? 'email'
                                        : 'text'
                            "
                            :step="field.type === 'decimal' ? '0.1' : undefined"
                            :min="
                                field.type === 'number' ||
                                field.type === 'decimal'
                                    ? '0'
                                    : undefined
                            "
                            :autocomplete="
                                field.type === 'secret' ? 'new-password' : 'off'
                            "
                            :placeholder="
                                field.hint
                                    ? `Saved (${field.hint}). Type to replace`
                                    : field.placeholder ||
                                      (field.type === 'secret'
                                          ? 'Paste it here'
                                          : '')
                            "
                        />
                    </template>
                    <p v-if="field.help" class="text-xs text-muted-foreground">
                        {{ field.help }}
                    </p>
                    <InputError :message="errors[field.name]" />
                </div>
            </div>

            <div class="mt-auto flex flex-wrap items-center gap-2">
                <Button type="submit" size="sm" :disabled="form.processing"
                    >Save</Button
                >
                <Button
                    v-if="group.testable"
                    type="button"
                    size="sm"
                    variant="outline"
                    :disabled="testing || form.isDirty"
                    @click="test"
                >
                    {{ testing ? 'Checking…' : 'Test connection' }}
                </Button>
                <slot />
                <Button
                    v-if="group.saved_here"
                    type="button"
                    size="sm"
                    variant="ghost"
                    class="ml-auto text-muted-foreground"
                    @click="removeSaved"
                    >Remove saved</Button
                >
            </div>
            <p
                v-if="group.testable && form.isDirty"
                class="text-xs text-muted-foreground"
            >
                Save first, then test.
            </p>
        </form>
    </section>
</template>
