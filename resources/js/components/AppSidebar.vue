<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    FolderArchive,
    FolderGit2,
    LayoutGrid,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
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
import { useLocale } from '@/composables/useLocale';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';
import type { User } from '@/types/auth';

const { t } = useLocale();
const page = usePage();
const currentUser = computed(() => page.props.auth?.user as User | undefined);

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [];

    if (currentUser.value?.is_superuser) {
        items.push({
            title: t('ui.dashboard'),
            href: dashboard(),
            icon: LayoutGrid,
        });
        items.push({
            title: t('common.user_management'),
            href: '/admin/users',
            icon: Users,
        });
    }

    items.push({
        title: t('app.title'),
        href: '/gedcom',
        icon: FolderArchive,
    });

    return items;
});

const footerNavItems = computed<NavItem[]>(() => [
    {
        title: t('ui.repository'),
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: t('ui.documentation'),
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link
                            :href="
                                currentUser?.is_superuser
                                    ? dashboard()
                                    : '/gedcom'
                            "
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
