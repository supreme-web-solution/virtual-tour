<script setup lang="ts">
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Check, ChevronsUpDown, Loader2, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import workspaces from '@/routes/workspaces';

const page = usePage();
const current = computed(() => page.props.workspace);
const list = computed(() => page.props.workspaces);

const createOpen = ref(false);
const createForm = useForm({ name: '' });

function switchTo(id: string): void {
    if (id !== current.value?.id) {
        router.post(workspaces.switch.url(id));
    }
}

function openCreate(): void {
    createForm.reset();
    createForm.clearErrors();
    createOpen.value = true;
}

function create(): void {
    createForm.submit(workspaces.store(), {
        onSuccess: () => (createOpen.value = false),
    });
}
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <SidebarMenuButton
                            :tooltip="current?.name ?? 'Workspace'"
                        >
                            <span
                                class="flex size-5 items-center justify-center rounded bg-sidebar-accent text-[10px] font-semibold"
                            >
                                {{ current?.name.charAt(0).toUpperCase() }}
                            </span>
                            <span class="truncate">{{ current?.name }}</span>
                            <ChevronsUpDown class="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" class="w-60">
                        <DropdownMenuLabel class="text-xs text-muted-foreground"
                            >Your workspaces</DropdownMenuLabel
                        >
                        <DropdownMenuItem
                            v-for="workspace in list"
                            :key="workspace.id"
                            @click="switchTo(workspace.id)"
                        >
                            <span class="min-w-0 flex-1 truncate">{{
                                workspace.name
                            }}</span>
                            <span
                                class="text-xs text-muted-foreground capitalize"
                                >{{ workspace.role }}</span
                            >
                            <Check
                                v-if="workspace.id === current?.id"
                                class="size-4"
                            />
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem @select="openCreate">
                            <Plus class="size-4" /> New workspace
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>

        <Dialog v-model:open="createOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>New workspace</DialogTitle>
                    <DialogDescription>
                        A separate space with its own tours, media, team,
                        branding and plan. Use one per agency or brand.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="create">
                    <div class="grid gap-2">
                        <Label for="new-workspace-name">Name</Label>
                        <Input
                            id="new-workspace-name"
                            v-model="createForm.name"
                            maxlength="120"
                            placeholder="e.g. Elite Virtual Tours"
                            autofocus
                        />
                        <InputError :message="createForm.errors.name" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            @click="createOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                createForm.processing || !createForm.name.trim()
                            "
                        >
                            <Loader2
                                v-if="createForm.processing"
                                class="animate-spin"
                            />
                            Create workspace
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </SidebarGroup>
</template>
