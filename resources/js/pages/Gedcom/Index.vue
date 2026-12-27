<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    BarChart2,
    ChevronDown,
    ChevronRight,
    Compass,
    FileText,
    FolderArchive,
    GitBranch,
    GitFork,
    Image as ImageIcon,
    LogOut,
    Menu,
    Moon,
    Network,
    PieChart,
    Search,
    ShieldCheck,
    Sparkles,
    Sun,
    Users,
    X,
} from '@lucide/vue';
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';

import GedcomDirectory from '@/components/Gedcom/GedcomDirectory.vue';
import GedcomFanView from '@/components/Gedcom/GedcomFanView.vue';
import GedcomHeritageView from '@/components/Gedcom/GedcomHeritageView.vue';
import GedcomLineageView from '@/components/Gedcom/GedcomLineageView.vue';
import GedcomMediaGallery from '@/components/Gedcom/GedcomMediaGallery.vue';
import GedcomPersonModal from '@/components/Gedcom/GedcomPersonModal.vue';
import GedcomRelationshipView from '@/components/Gedcom/GedcomRelationshipView.vue';
import GedcomSearchView from '@/components/Gedcom/GedcomSearchView.vue';
import GedcomStatsView from '@/components/Gedcom/GedcomStatsView.vue';
import GedcomTextView from '@/components/Gedcom/GedcomTextView.vue';
import GedcomTreeView from '@/components/Gedcom/GedcomTreeView.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { useAppearance } from '@/composables/useAppearance';
import { useLocale } from '@/composables/useLocale';
import { logout } from '@/routes';
import type { User } from '@/types/auth';

type TabType =
    | 'directory'
    | 'search'
    | 'tree'
    | 'heritage'
    | 'fan'
    | 'media'
    | 'text'
    | 'stats'
    | 'lineage'
    | 'relationship';
const validTabs: TabType[] = [
    'directory',
    'search',
    'tree',
    'heritage',
    'fan',
    'media',
    'text',
    'stats',
    'lineage',
    'relationship',
];

const props = defineProps<{
    stats: {
        total_individuals: number;
        total_families: number;
        total_media: number;
        media_types: {
            photos: number;
            documents: number;
            audio: number;
            other: number;
        };
        top_surnames: Record<string, number>;
    };
    rootPersonId: string | null;
    defaultTab?: TabType;
}>();

const page = usePage();
const currentUser = computed(() => page.props.auth?.user as User | undefined);
const { resolvedAppearance, updateAppearance } = useAppearance();
const { t } = useLocale();

const toggleTheme = () => {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
};

const getInitialTab = (): TabType => {
    if (typeof window !== 'undefined') {
        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab') as TabType | null;

        if (tabParam && validTabs.includes(tabParam)) {
            return tabParam;
        }

        const sessionStored = sessionStorage.getItem(
            'gedcom_active_tab',
        ) as TabType | null;

        if (sessionStored && validTabs.includes(sessionStored)) {
            return sessionStored;
        }

        const localStored = localStorage.getItem(
            'gedcom_active_tab',
        ) as TabType | null;

        if (localStored && validTabs.includes(localStored)) {
            return localStored;
        }
    }

    return props.defaultTab || 'heritage';
};

const activeTab = ref<TabType>(getInitialTab());

watch(
    activeTab,
    (newTab) => {
        if (typeof window !== 'undefined') {
            sessionStorage.setItem('gedcom_active_tab', newTab);
            localStorage.setItem('gedcom_active_tab', newTab);
            const url = new URL(window.location.href);

            if (url.searchParams.get('tab') !== newTab) {
                url.searchParams.set('tab', newTab);
                window.history.replaceState({}, '', url.toString());
            }
        }
    },
    { immediate: true },
);

const handlePopState = () => {
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab') as TabType | null;

    if (
        tabParam &&
        validTabs.includes(tabParam) &&
        activeTab.value !== tabParam
    ) {
        activeTab.value = tabParam;
    }
};

const handleKeyDown = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && activeMenuGroup.value !== null) {
        activeMenuGroup.value = null;
    }
};

onMounted(() => {
    window.addEventListener('popstate', handlePopState);
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('popstate', handlePopState);
    window.removeEventListener('keydown', handleKeyDown);
});

const selectedPersonId = ref<string | null>(null);

const getInitialFocusId = () => {
    if (typeof window !== 'undefined') {
        const stored = sessionStorage.getItem('gedcom_tree_focus_id');

        if (stored) {
            return stored;
        }
    }

    return props.rootPersonId;
};

type MenuGroupId = 'trees' | 'explore' | 'reports';

interface MenuItem {
    tab: TabType;
    labelKey: string;
    descKey: string;
    icon: typeof Sparkles;
    iconBoxClass: string;
    badgeKey?: string;
}

interface MenuGroup {
    id: MenuGroupId;
    labelKey: string;
    titleKey: string;
    subtitleKey: string;
    icon: typeof GitBranch;
    items: MenuItem[];
}

const menuGroups: MenuGroup[] = [
    {
        id: 'trees',
        labelKey: 'nav.group.trees',
        titleKey: 'nav.group.trees_title',
        subtitleKey: 'nav.group.trees_subtitle',
        icon: GitBranch,
        items: [
            {
                tab: 'heritage',
                labelKey: 'nav.heritage_full',
                descKey: 'nav.desc.heritage',
                icon: Sparkles,
                iconBoxClass:
                    'border border-slate-700 bg-slate-900 text-amber-400 dark:bg-slate-800',
                badgeKey: 'nav.classic',
            },
            {
                tab: 'tree',
                labelKey: 'nav.tree',
                descKey: 'nav.desc.tree',
                icon: GitBranch,
                iconBoxClass: 'bg-indigo-600 text-white',
            },
            {
                tab: 'fan',
                labelKey: 'nav.fan',
                descKey: 'nav.desc.fan',
                icon: PieChart,
                iconBoxClass: 'bg-sky-600 text-white',
            },
        ],
    },
    {
        id: 'explore',
        labelKey: 'nav.group.explore',
        titleKey: 'nav.group.explore_title',
        subtitleKey: 'nav.group.explore_subtitle',
        icon: Compass,
        items: [
            {
                tab: 'search',
                labelKey: 'nav.search',
                descKey: 'nav.desc.search',
                icon: Search,
                iconBoxClass: 'bg-indigo-600 text-white',
            },
            {
                tab: 'directory',
                labelKey: 'nav.directory',
                descKey: 'nav.desc.directory',
                icon: Users,
                iconBoxClass: 'bg-purple-600 text-white',
            },
            {
                tab: 'media',
                labelKey: 'nav.media',
                descKey: 'nav.desc.media',
                icon: ImageIcon,
                iconBoxClass: 'bg-rose-600 text-white',
            },
        ],
    },
    {
        id: 'reports',
        labelKey: 'nav.group.reports',
        titleKey: 'nav.group.reports_title',
        subtitleKey: 'nav.group.reports_subtitle',
        icon: BarChart2,
        items: [
            {
                tab: 'relationship',
                labelKey: 'nav.relationship_full',
                descKey: 'nav.desc.relationship',
                icon: GitFork,
                iconBoxClass:
                    'bg-gradient-to-br from-indigo-600 to-purple-600 text-white',
            },
            {
                tab: 'lineage',
                labelKey: 'nav.lineage',
                descKey: 'nav.desc.lineage',
                icon: Network,
                iconBoxClass: 'bg-indigo-700 text-white',
            },
            {
                tab: 'stats',
                labelKey: 'nav.stats',
                descKey: 'nav.desc.stats',
                icon: BarChart2,
                iconBoxClass: 'bg-amber-600 text-white',
            },
            {
                tab: 'text',
                labelKey: 'nav.text',
                descKey: 'nav.desc.text',
                icon: FileText,
                iconBoxClass: 'bg-emerald-600 text-white',
            },
        ],
    },
];

const currentRootPersonId = ref<string | null>(getInitialFocusId());
const activeMenuGroup = ref<MenuGroupId | null>(null);
const isMobileMenuOpen = ref(false);

const currentMenuGroup = computed(
    () =>
        menuGroups.find((group) => group.id === activeMenuGroup.value) ?? null,
);

const isGroupActive = (group: MenuGroup) =>
    group.items.some((item) => item.tab === activeTab.value);

const openMenuGroup = (groupId: MenuGroupId) => {
    activeMenuGroup.value =
        activeMenuGroup.value === groupId ? null : groupId;
};

const changeRootPerson = (id: string) => {
    currentRootPersonId.value = id;

    if (typeof window !== 'undefined') {
        sessionStorage.setItem('gedcom_tree_focus_id', id);
    }
};

const selectPerson = (id: string) => {
    selectedPersonId.value = id;
};

const openInTree = (id: string) => {
    changeRootPerson(id);
    activeTab.value = 'tree';
    selectedPersonId.value = null;
};

const switchTab = (tab: TabType) => {
    activeTab.value = tab;
    activeMenuGroup.value = null;
    isMobileMenuOpen.value = false;
};
</script>

<template>
    <Head :title="t('app.title')" />

    <div
        class="flex min-h-dvh min-h-screen flex-col bg-slate-100 font-sans text-slate-900 transition-colors duration-200 selection:bg-indigo-500 selection:text-white dark:bg-slate-950 dark:text-slate-100"
    >
        <!-- Main Top Bar -->
        <header
            class="sticky top-0 z-40 border-b border-slate-200 bg-white/90 pt-[env(safe-area-inset-top,0px)] backdrop-blur-md transition-colors duration-200 dark:border-slate-800 dark:bg-slate-900/90"
        >
            <div
                class="mx-auto flex h-16 max-w-[96rem] items-center justify-between gap-4 px-4 sm:px-6 lg:px-8"
            >
                <!-- Left Section: Logo & Title -->
                <div class="flex items-center gap-3">
                    <div class="flex items-center gap-2.5">
                        <div
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-tr from-indigo-600 to-indigo-400 text-white shadow-md"
                        >
                            <FolderArchive class="h-5 w-5" />
                        </div>
                        <div>
                            <h1
                                class="text-sm leading-none font-extrabold tracking-tight text-slate-900 dark:text-white"
                            >
                                {{ t('app.title') }}
                            </h1>
                            <p
                                class="mt-0.5 text-[11px] font-medium text-indigo-600 dark:text-indigo-400"
                            >
                                {{ t('app.subtitle') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Desktop Grouped Navigation (Hidden on mobile < md) -->
                <nav
                    class="hidden items-center gap-1 rounded-2xl border border-slate-300/80 bg-slate-200/80 p-1.5 text-xs font-bold md:flex dark:border-slate-800 dark:bg-slate-950/80"
                >
                    <button
                        v-for="group in menuGroups"
                        :key="group.id"
                        @click="openMenuGroup(group.id)"
                        class="flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 transition-colors"
                        :class="
                            isGroupActive(group) || activeMenuGroup === group.id
                                ? 'bg-indigo-600 text-white shadow-md'
                                : 'text-slate-600 hover:bg-slate-300/60 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/80 dark:hover:text-slate-200'
                        "
                        :aria-expanded="activeMenuGroup === group.id"
                    >
                        <component :is="group.icon" class="h-4 w-4" />
                        <span>{{ t(group.labelKey) }}</span>
                        <ChevronDown
                            class="h-3.5 w-3.5 opacity-75 transition-transform duration-150"
                            :class="
                                activeMenuGroup === group.id ? 'rotate-180' : ''
                            "
                        />
                    </button>
                </nav>

                <!-- Right Section: Language, Theme Switcher, Mobile Burger Button, Desktop User & Logout -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <!-- Language Switcher -->
                    <LocaleSwitcher />

                    <!-- Light / Dark Theme Switcher Button -->
                    <button
                        @click="toggleTheme"
                        class="cursor-pointer rounded-xl border border-slate-300/80 bg-slate-200 p-2 text-slate-700 transition-colors hover:bg-slate-300 hover:text-slate-900 dark:border-slate-700/60 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white"
                        :title="
                            resolvedAppearance === 'dark'
                                ? t('common.switch_to_light')
                                : t('common.switch_to_dark')
                        "
                    >
                        <Sun
                            v-if="resolvedAppearance === 'dark'"
                            class="h-4 w-4 text-amber-400"
                        />
                        <Moon
                            v-else
                            class="h-4 w-4 text-indigo-600 dark:text-indigo-400"
                        />
                    </button>

                    <!-- Mobile Burger Menu Toggle Button (< md) -->
                    <button
                        @click="isMobileMenuOpen = !isMobileMenuOpen"
                        class="cursor-pointer rounded-xl border border-slate-300 bg-slate-200 p-2 text-slate-700 transition-colors hover:text-slate-900 md:hidden dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:text-white"
                        :aria-label="t('common.toggle_mobile_menu')"
                    >
                        <X
                            v-if="isMobileMenuOpen"
                            class="h-5 w-5 text-indigo-600 dark:text-indigo-400"
                        />
                        <Menu
                            v-else
                            class="h-5 w-5 text-slate-700 dark:text-slate-300"
                        />
                    </button>

                    <Link
                        v-if="currentUser?.is_superuser"
                        href="/admin/users"
                        class="hidden items-center gap-1.5 rounded-xl border border-purple-500/30 bg-purple-500/10 px-3 py-1.5 text-xs font-semibold text-purple-700 transition-colors hover:bg-purple-500/20 lg:inline-flex dark:text-purple-300"
                    >
                        <ShieldCheck class="h-3.5 w-3.5" />
                        {{ t('common.user_management') }}
                    </Link>

                    <!-- Desktop User Info & Logout (Hidden on mobile < md) -->
                    <div
                        v-if="currentUser"
                        class="hidden items-center gap-2.5 border-l border-slate-300 pl-2 md:flex dark:border-slate-800"
                    >
                        <div class="hidden flex-col text-right lg:flex">
                            <span
                                class="flex items-center justify-end gap-1 text-xs font-semibold text-slate-800 dark:text-slate-200"
                            >
                                {{ currentUser.name }}
                            </span>
                            <span
                                class="text-[10px] leading-none text-slate-500 dark:text-slate-400"
                                >{{ currentUser.email }}</span
                            >
                        </div>

                        <!-- Desktop Logout Button -->
                        <Link
                            :href="logout()"
                            method="post"
                            as="button"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-300 bg-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 transition-colors hover:border-rose-500/30 hover:bg-rose-500/10 hover:text-rose-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:text-rose-300"
                            :title="t('common.logout')"
                        >
                            <LogOut class="h-4 w-4" />
                            <span class="hidden sm:inline">{{
                                t('common.logout')
                            }}</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Mobile Burger Menu Slide-Down Drawer -->
            <div
                v-if="isMobileMenuOpen"
                class="animate-in space-y-3 border-b border-slate-200 bg-white/95 px-4 py-4 shadow-2xl backdrop-blur-xl duration-200 slide-in-from-top-2 md:hidden dark:border-slate-800 dark:bg-slate-900/95"
            >
                <div
                    class="px-2 text-[11px] font-extrabold tracking-wider text-slate-400 uppercase dark:text-slate-500"
                >
                    {{ t('nav.navigation_and_views') }}
                </div>

                <div class="space-y-3">
                    <div
                        v-for="group in menuGroups"
                        :key="group.id"
                        class="space-y-1.5"
                    >
                        <div
                            class="flex items-center gap-2 px-2 text-[10px] font-extrabold tracking-wider text-slate-400 uppercase dark:text-slate-500"
                        >
                            <component :is="group.icon" class="h-3.5 w-3.5" />
                            <span>{{ t(group.labelKey) }}</span>
                        </div>

                        <div class="grid grid-cols-1 gap-1.5">
                            <button
                                v-for="item in group.items"
                                :key="item.tab"
                                @click="switchTab(item.tab)"
                                class="flex w-full cursor-pointer items-center justify-between rounded-xl px-4 py-2.5 text-xs font-bold transition-all"
                                :class="
                                    activeTab === item.tab
                                        ? 'bg-indigo-600 text-white shadow-md'
                                        : 'bg-slate-100 text-slate-800 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700'
                                "
                            >
                                <div class="flex items-center gap-3">
                                    <component
                                        :is="item.icon"
                                        class="h-4 w-4"
                                    />
                                    <span>{{ t(item.labelKey) }}</span>
                                </div>
                                <ChevronRight class="h-4 w-4 opacity-50" />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Mobile User Section & Logout Button -->
                <div
                    v-if="currentUser"
                    class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800"
                >
                    <div
                        class="px-2 text-xs font-bold text-slate-800 dark:text-slate-200"
                    >
                        {{ currentUser.name }}
                        <span
                            class="block text-[10px] font-normal text-slate-400"
                            >{{ currentUser.email }}</span
                        >
                    </div>

                    <Link
                        v-if="currentUser?.is_superuser"
                        href="/admin/users"
                        class="flex w-full items-center justify-between rounded-xl border border-purple-500/30 bg-purple-500/10 px-4 py-2.5 text-xs font-bold text-purple-700 dark:text-purple-300"
                    >
                        <div class="flex items-center gap-3">
                            <ShieldCheck class="h-4 w-4" />
                            <span>{{ t('common.user_management') }}</span>
                        </div>
                        <ChevronRight class="h-4 w-4 opacity-50" />
                    </Link>

                    <Link
                        :href="logout()"
                        method="post"
                        as="button"
                        class="flex w-full cursor-pointer items-center justify-between rounded-xl border border-rose-500/20 bg-rose-500/10 px-4 py-2.5 text-xs font-bold text-rose-600 dark:text-rose-400"
                    >
                        <div class="flex items-center gap-3">
                            <LogOut class="h-4 w-4" />
                            <span>{{ t('common.logout') }}</span>
                        </div>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Body Area -->
        <main
            class="mx-auto flex min-h-0 w-full max-w-[96rem] flex-1 flex-col px-2 py-2 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] sm:px-6 sm:py-6 lg:px-8"
        >
            <!-- Active Tab Content -->
            <div class="flex min-h-0 flex-1 flex-col space-y-4 sm:space-y-6">
                <!-- Classic Heritage Pedigree Chart View -->
                <GedcomHeritageView
                    v-if="activeTab === 'heritage'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                    @change-root="changeRootPerson"
                />

                <!-- Interactive Ancestor/Descendant Family Tree View -->
                <GedcomTreeView
                    v-else-if="activeTab === 'tree'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                    @change-root="changeRootPerson"
                />

                <!-- Full Ancestral Lineage Report View -->
                <GedcomLineageView
                    v-else-if="activeTab === 'lineage'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                    @change-root="changeRootPerson"
                />

                <!-- Two-Person Relationship Finder View -->
                <GedcomRelationshipView
                    v-else-if="activeTab === 'relationship'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                />

                <!-- Permission-Scoped Statistics & Demographics Page -->
                <GedcomStatsView
                    v-else-if="activeTab === 'stats'"
                    @select-person="selectPerson"
                />

                <!-- Radial Ancestry Fan Chart View -->
                <GedcomFanView
                    v-else-if="activeTab === 'fan'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                    @change-root="changeRootPerson"
                />

                <!-- Printable Text & Outline Report View -->
                <GedcomTextView
                    v-else-if="activeTab === 'text'"
                    :root-person-id="currentRootPersonId"
                    @select-person="selectPerson"
                />

                <!-- People Directory & Search Table -->
                <GedcomDirectory
                    v-else-if="activeTab === 'directory'"
                    @select-person="selectPerson"
                />

                <!-- Full-Text Simple & Advanced Search -->
                <GedcomSearchView
                    v-else-if="activeTab === 'search'"
                    @select-person="selectPerson"
                    @open-in-tree="openInTree"
                />

                <!-- Media Gallery Explorer -->
                <GedcomMediaGallery
                    v-else-if="activeTab === 'media'"
                    @select-person="selectPerson"
                />
            </div>
        </main>

        <!-- Individual Detail Modal Drawer -->
        <GedcomPersonModal
            :person-id="selectedPersonId"
            @close="selectedPersonId = null"
            @select-person="selectPerson"
            @open-tree="openInTree"
            @open-in-tree="openInTree"
        />

        <!-- Menu Group Submenu Modal -->
        <div
            v-if="currentMenuGroup"
            class="fixed inset-0 z-50 flex animate-in items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm duration-150 fade-in"
            @click.self="activeMenuGroup = null"
        >
            <div
                class="w-full max-w-2xl space-y-6 overflow-hidden rounded-3xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow-md"
                        >
                            <component
                                :is="currentMenuGroup.icon"
                                class="h-5 w-5"
                            />
                        </div>
                        <div>
                            <h2
                                class="text-base font-extrabold text-slate-900 dark:text-white"
                            >
                                {{ t(currentMenuGroup.titleKey) }}
                            </h2>
                            <p
                                class="text-xs text-slate-500 dark:text-slate-400"
                            >
                                {{ t(currentMenuGroup.subtitleKey) }}
                            </p>
                        </div>
                    </div>
                    <button
                        @click="activeMenuGroup = null"
                        class="cursor-pointer rounded-xl bg-slate-100 p-2 text-slate-400 transition-colors hover:text-slate-700 dark:bg-slate-800 dark:hover:text-white"
                        :aria-label="t('common.close')"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Submenu Items Cards Grid -->
                <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                    <button
                        v-for="item in currentMenuGroup.items"
                        :key="item.tab"
                        @click="switchTab(item.tab)"
                        class="group flex cursor-pointer items-start gap-3.5 rounded-2xl border p-4 text-left transition-all"
                        :class="
                            activeTab === item.tab
                                ? 'border-indigo-500 bg-indigo-50/80 dark:bg-indigo-950/40'
                                : 'border-slate-200 bg-slate-50 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800/50 dark:hover:border-indigo-700'
                        "
                    >
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl shadow-md transition-transform group-hover:scale-105"
                            :class="item.iconBoxClass"
                        >
                            <component :is="item.icon" class="h-5 w-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-1.5">
                                <h3
                                    class="text-xs font-extrabold text-slate-900 group-hover:text-indigo-600 dark:text-white dark:group-hover:text-indigo-400"
                                >
                                    {{ t(item.labelKey) }}
                                </h3>
                                <span
                                    v-if="item.badgeKey"
                                    class="rounded-full border border-amber-500/30 bg-amber-500/20 px-1.5 py-0.5 text-[9px] font-extrabold text-amber-700 uppercase dark:text-amber-300"
                                >
                                    {{ t(item.badgeKey) }}
                                </span>
                            </div>
                            <p
                                class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400"
                            >
                                {{ t(item.descKey) }}
                            </p>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
