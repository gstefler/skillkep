<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BookOpen,
    Building2,
    ChartColumn,
    GraduationCap,
    LayoutDashboard,
    Network,
    ReceiptText,
    ShieldCheck,
    Tags,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useRole } from '@/composables/useRole';
import { dashboard } from '@/routes';
import { index as admins } from '@/routes/admins';
import { index as billingReports } from '@/routes/billing';
import { index as pricing } from '@/routes/billing/pricing';
import { index as settlements } from '@/routes/billing/settlements';
import { index as companies } from '@/routes/companies';
import { index as courses } from '@/routes/courses';
import { index as distributors } from '@/routes/distributors';
import { index as learners } from '@/routes/learners';
import { index as manageCourses } from '@/routes/manage/courses';
import type { NavGroup } from '@/types';

// Navigation depends on the role (ADR-0008): learners only see their course
// list; company admins manage their company's learners and courses;
// distributor admins also manage their companies and admins; superadmins
// also manage distributors. Both of those also see the billing pages, but
// only superadmins see prices and discounts. A group with a label renders an overline heading.
const { isLearner, isSuperAdmin, canManageCompanies } = useRole();

const navGroups = computed<NavGroup[]>(() => {
    if (isLearner.value) {
        return [
            {
                items: [
                    { title: 'Képzéseim', href: courses(), icon: BookOpen },
                ],
            },
        ];
    }

    const groups: NavGroup[] = [
        {
            items: [
                {
                    title: 'Irányítópult',
                    href: dashboard(),
                    icon: LayoutDashboard,
                },
            ],
        },
    ];

    const manage: NavGroup = {
        label: 'Szervezet',
        items: [],
    };

    if (isSuperAdmin.value) {
        manage.items.push({
            title: 'Disztribútorok',
            href: distributors(),
            icon: Network,
        });
    }

    if (canManageCompanies.value) {
        manage.items.push(
            { title: 'Cégek', href: companies(), icon: Building2 },
            { title: 'Adminisztrátorok', href: admins(), icon: ShieldCheck },
        );
    }

    manage.items.push(
        { title: 'Képzések', href: manageCourses(), icon: BookOpen },
        { title: 'Tanulók', href: learners(), icon: GraduationCap },
    );

    groups.push(manage);

    if (canManageCompanies.value) {
        const billing: NavGroup = {
            label: 'Pénzügy',
            items: [
                {
                    title: 'Kimutatások',
                    href: billingReports(),
                    icon: ChartColumn,
                },
                {
                    title: 'Elszámolások',
                    href: settlements(),
                    icon: ReceiptText,
                },
            ],
        };

        if (isSuperAdmin.value) {
            billing.items.push({
                title: 'Árak és kedvezmények',
                href: pricing(),
                icon: Tags,
            });
        }

        groups.push(billing);
    }

    return groups;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <!-- Brand cell lines up with the topbar, like .kep-shell__brand -->
        <SidebarHeader
            class="h-(--kep-topbar-height) justify-center border-b border-sidebar-border px-3 py-0"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="h-10 hover:bg-transparent [&>svg]:size-7"
                    >
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-5 py-4">
            <NavMain
                v-for="(group, index) in navGroups"
                :key="group.label ?? index"
                :label="group.label"
                :items="group.items"
            />
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border p-3">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
