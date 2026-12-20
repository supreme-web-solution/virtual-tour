<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BarChart3,
    Building2,
    Camera,
    Clapperboard,
    Coins,
    CreditCard,
    Briefcase,
    FileText,
    Flag,
    Gauge,
    Globe,
    Images,
    KeyRound,
    LibraryBig,
    LayoutGrid,
    Orbit,
    PhoneCall,
    Package,
    FileSignature,
    FolderKanban,
    Radar,
    UserRoundSearch,
    UserSearch,
    Receipt,
    Target,
    UserCheck,
    Palette,
    HeartPulse,
    Server,
    SlidersHorizontal,
    TriangleAlert,
    UserCog,
    Users,
    Wand2,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import SidebarSearch from '@/components/SidebarSearch.vue';
import WorkspaceSwitcher from '@/components/WorkspaceSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import admin from '@/routes/admin';
import adminAiCalling from '@/routes/admin/ai-calling';
import aiCalling from '@/routes/ai-calling';
import apiTokens from '@/routes/api-tokens';
import analytics from '@/routes/analytics';
import billing from '@/routes/billing';
import brand from '@/routes/brand';
import invoices from '@/routes/invoices';
import media from '@/routes/media';
import properties from '@/routes/properties';
import team from '@/routes/team';
import tours from '@/routes/tours';
import videos from '@/routes/videos';
import website from '@/routes/website';
import clients from '@/routes/clients';
import packages from '@/routes/packages';
import agentFinder from '@/routes/agent-finder';
import decisionMakers from '@/routes/decision-makers';
import discover from '@/routes/discover';
import projects from '@/routes/projects';
import proposals from '@/routes/proposals';
import capture from '@/routes/capture';
import resources from '@/routes/resources';
import prospects from '@/routes/prospects';
import type { NavItem } from '@/types';

const page = usePage();

const homeNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid, exact: true },
];

// Creator mode is just the tour maker; agency mode adds the business side.
const isAgency = computed(() => page.props.workspace?.mode !== 'creator');

// The work: tours, then everything made from them.
const createNavItems = computed<NavItem[]>(() => [
    { title: 'Tours', href: tours.index(), icon: Orbit },
    ...(page.props.workspace?.plan.features.video_studio
        ? [{ title: 'Videos', href: videos.index(), icon: Clapperboard }]
        : []),
    { title: 'Properties', href: properties.index(), icon: Building2 },
    { title: 'Media library', href: media.index(), icon: Images },
    ...(page.props.features.camera_360
        ? [{ title: '360° camera', href: capture.index(), icon: Camera }]
        : []),
]);

// Winning work, in the order it happens. The pipeline board sits inside
// Prospects.
const findNavItems = computed<NavItem[]>(() => [
    { title: 'Find businesses', href: discover.index(), icon: Radar },
    { title: 'Agent finder', href: agentFinder.index(), icon: UserSearch },
    {
        title: 'Decision makers',
        href: decisionMakers.index(),
        icon: UserRoundSearch,
    },
    { title: 'Prospects', href: prospects.index(), icon: Target },
    ...(page.props.workspace?.ai_calling
        ? [{ title: 'AI calling', href: aiCalling.index(), icon: PhoneCall }]
        : []),
    { title: 'Proposals', href: proposals.index(), icon: FileSignature },
]);

// Looking after the work once it is won.
const clientNavItems: NavItem[] = [
    { title: 'Clients', href: clients.index(), icon: UserCheck },
    { title: 'Projects', href: projects.index(), icon: FolderKanban },
    { title: 'Invoices', href: invoices.index(), icon: Receipt },
];

const businessNavItems = computed<NavItem[]>(() => [
    ...(page.props.workspace?.can?.manage
        ? [{ title: 'Website', href: website.edit(), icon: Globe }]
        : []),
    ...(isAgency.value
        ? [
              {
                  title: 'Services & pricing',
                  href: packages.index(),
                  icon: Package,
              },
              {
                  title: 'Resources',
                  href: resources.index(),
                  icon: LibraryBig,
              },
          ]
        : []),
    { title: 'Analytics', href: analytics.index(), icon: BarChart3 },
]);

const hasBrandFeatures = computed(() => {
    const features = page.props.workspace?.plan.features;

    return Boolean(
        features?.remove_branding ||
        features?.custom_domain ||
        features?.tracking_scripts,
    );
});

// Workspace settings; billing and branding only for owners and admins.
const workspaceNavItems = computed<NavItem[]>(() => [
    { title: 'Team', href: team.index(), icon: Users },
    // Brand & domain only exists for plans with white-label, a custom domain or tracking.
    ...(page.props.workspace?.can?.manage && hasBrandFeatures.value
        ? [{ title: 'Brand & domain', href: brand.index(), icon: Palette }]
        : []),
    ...(page.props.workspace?.can?.manage
        ? [{ title: 'Plan & usage', href: billing.index(), icon: CreditCard }]
        : []),
    ...(page.props.workspace?.can?.manage &&
    page.props.workspace?.plan.features.api_access
        ? [{ title: 'API access', href: apiTokens.index(), icon: KeyRound }]
        : []),
]);

const isAdmin = computed(() => page.props.auth.user?.is_admin === true);

// Running the business side of the platform.
const adminNavItems: NavItem[] = [
    { title: 'Overview', href: admin.dashboard(), icon: Gauge, exact: true },
    {
        title: 'Settings',
        href: admin.settings.index(),
        icon: SlidersHorizontal,
    },
    { title: 'AI calling', href: adminAiCalling.settings(), icon: PhoneCall },
    { title: 'Plans', href: admin.plans.index(), icon: Package },
    { title: 'Agencies', href: admin.agencies(), icon: Briefcase },
    { title: 'Workspaces', href: admin.workspaces.index(), icon: Building2 },
    { title: 'Users', href: admin.users.index(), icon: UserCog },
    { title: 'Resources', href: admin.resources.index(), icon: LibraryBig },
];

// Keeping an eye on what is happening.
const monitorNavItems: NavItem[] = [
    { title: 'Content', href: admin.content.index(), icon: FileText },
    { title: 'Reports', href: admin.reports.index(), icon: Flag },
    { title: 'AI generations', href: admin.generations.index(), icon: Wand2 },
    { title: 'Credits', href: admin.credits.index(), icon: Coins },
    {
        title: 'Cloudflare hostnames',
        href: admin.cloudflareHostnames.index(),
        icon: Globe,
    },
    { title: 'Failed jobs', href: admin.jobs.index(), icon: TriangleAlert },
    {
        title: 'Provider health',
        href: admin.providerHealth.index(),
        icon: HeartPulse,
    },
    { title: 'System', href: admin.system(), icon: Server },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarSearch class="px-0" />
        </SidebarHeader>

        <SidebarContent
            class="[scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
            <NavMain label="Home" :items="homeNavItems" />
            <template v-if="isAgency">
                <NavMain label="Find clients" :items="findNavItems" />
                <NavMain label="Clients" :items="clientNavItems" />
            </template>
            <NavMain label="Create" :items="createNavItems" />
            <NavMain
                :label="isAgency ? 'My business' : 'Grow'"
                :items="businessNavItems"
            />
            <NavMain label="Workspace" :items="workspaceNavItems" />
            <template v-if="isAdmin">
                <NavMain label="Admin" :items="adminNavItems" />
                <NavMain label="Admin · Monitoring" :items="monitorNavItems" />
            </template>
        </SidebarContent>

        <SidebarFooter>
            <WorkspaceSwitcher />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
