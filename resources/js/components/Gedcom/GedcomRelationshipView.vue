<script setup lang="ts">
import {
    ArrowDown,
    ArrowLeftRight,
    Crown,
    GitFork,
    Heart,
    Loader2,
    Search,
    Sparkles,
    User,
    Users,
    X,
} from '@lucide/vue';
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';

import GedcomRelationshipPersonCard from '@/components/Gedcom/GedcomRelationshipPersonCard.vue';
import type { RelationshipPerson } from '@/components/Gedcom/GedcomRelationshipPersonCard.vue';
import { useLocale } from '@/composables/useLocale';

interface BranchStep {
    person: RelationshipPerson;
    generation_from_ca: number;
    relation_from_prev: string;
    parent_name: string;
    is_endpoint: boolean;
    is_target: boolean;
}

interface FlatStep {
    person: RelationshipPerson;
    relation_from_prev: string | null;
    edge_type: 'start' | 'parent' | 'child' | 'spouse';
}

interface LineageTextLine {
    branch?: string;
    person_id?: string;
    text: string;
}

interface RelationshipResult {
    connected: boolean;
    type: 'self' | 'direct' | 'blood' | 'spouse' | 'marriage' | 'unrelated';
    is_blood: boolean;
    is_half: boolean;
    title: string;
    simple_summary?: string | null;
    a_to_b: string;
    b_to_a: string;
    a_to_b_simple?: string | null;
    b_to_a_simple?: string | null;
    a_relation_label: string;
    b_relation_label: string;
    description: string;
    distance: number | null;
    depth_a: number | null;
    depth_b: number | null;
    person_a: RelationshipPerson;
    person_b: RelationshipPerson;
    common_ancestor: RelationshipPerson | null;
    common_ancestors: RelationshipPerson[];
    branch_a: BranchStep[];
    branch_b: BranchStep[];
    path: FlatStep[];
    lineage_text: Array<LineageTextLine | string>;
}

const props = defineProps<{
    rootPersonId: string | null;
}>();

const emit = defineEmits<{
    (e: 'select-person', id: string): void;
}>();

const { t, locale } = useLocale();

// Selected people
const personA = ref<RelationshipPerson | null>(null);
const personB = ref<RelationshipPerson | null>(null);

// Search state for picker A
const queryA = ref('');
const resultsA = ref<RelationshipPerson[]>([]);
const loadingSearchA = ref(false);
const openA = ref(false);
let debounceA: ReturnType<typeof setTimeout> | null = null;

// Search state for picker B
const queryB = ref('');
const resultsB = ref<RelationshipPerson[]>([]);
const loadingSearchB = ref(false);
const openB = ref(false);
let debounceB: ReturnType<typeof setTimeout> | null = null;

const pickerARef = ref<HTMLElement | null>(null);
const pickerBRef = ref<HTMLElement | null>(null);

// Relationship calculation state
const result = ref<RelationshipResult | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);

const getAvatar = (p: RelationshipPerson | null): string | null => {
    if (!p) {
        return null;
    }

    return (
        p.portrait_url ||
        p.primary_media?.portrait_url ||
        p.primary_media?.url ||
        null
    );
};

const formatVitalShort = (p: RelationshipPerson): string => {
    const b = p.birth_date || (p.birth_year ? String(p.birth_year) : '?');
    const d = p.death_date || (p.death_year ? String(p.death_year) : '—');

    return `${b} – ${d}`;
};

const searchPeople = async (
    query: string,
    target: 'a' | 'b',
): Promise<void> => {
    const setLoading = (v: boolean) => {
        if (target === 'a') {
            loadingSearchA.value = v;
        } else {
            loadingSearchB.value = v;
        }
    };
    const setResults = (items: RelationshipPerson[]) => {
        if (target === 'a') {
            resultsA.value = items;
        } else {
            resultsB.value = items;
        }
    };

    setLoading(true);

    try {
        const params = new URLSearchParams({
            q: query.trim(),
            limit: '15',
            page: '1',
        });
        const res = await fetch(`/api/gedcom/search?${params.toString()}`);

        if (!res.ok) {
            throw new Error('Failed to search people.');
        }

        const json = await res.json();
        setResults(json.data || []);
    } catch {
        setResults([]);
    } finally {
        setLoading(false);
    }
};

watch(queryA, (val) => {
    if (debounceA) {
        clearTimeout(debounceA);
    }

    debounceA = setTimeout(() => searchPeople(val, 'a'), 220);
});

watch(queryB, (val) => {
    if (debounceB) {
        clearTimeout(debounceB);
    }

    debounceB = setTimeout(() => searchPeople(val, 'b'), 220);
});

const openPicker = (target: 'a' | 'b') => {
    if (target === 'a') {
        openA.value = true;
        openB.value = false;

        if (resultsA.value.length === 0) {
            searchPeople(queryA.value, 'a');
        }
    } else {
        openB.value = true;
        openA.value = false;

        if (resultsB.value.length === 0) {
            searchPeople(queryB.value, 'b');
        }
    }
};

const choosePerson = (target: 'a' | 'b', person: RelationshipPerson) => {
    if (target === 'a') {
        personA.value = person;
        openA.value = false;
        queryA.value = '';
    } else {
        personB.value = person;
        openB.value = false;
        queryB.value = '';
    }
};

const clearPerson = (target: 'a' | 'b') => {
    if (target === 'a') {
        personA.value = null;
        queryA.value = '';
    } else {
        personB.value = null;
        queryB.value = '';
    }

    result.value = null;
    error.value = null;
};

const swapPeople = () => {
    const tmp = personA.value;
    personA.value = personB.value;
    personB.value = tmp;
};

const useRootAs = async (target: 'a' | 'b') => {
    if (!props.rootPersonId) {
        return;
    }

    try {
        const res = await fetch(
            `/api/gedcom/person/${encodeURIComponent(props.rootPersonId)}`,
        );

        if (!res.ok) {
            return;
        }

        const json = await res.json();
        const p = json.person;

        if (p) {
            choosePerson(target, {
                id: p.id,
                name: p.name,
                given_name: p.given_name,
                surname: p.surname,
                sex: p.sex,
                birth_date: p.birth_date,
                birth_year: p.birth_year,
                birth_place: p.birth_place,
                death_date: p.death_date,
                death_year: p.death_year,
                death_place: p.death_place,
                primary_media: p.primary_media,
                portrait_url:
                    p.portrait_url || p.primary_media?.portrait_url || null,
            });
        }
    } catch {
        // Ignore silent fetch error
    }
};

const fetchRelationship = async () => {
    if (!personA.value || !personB.value) {
        result.value = null;
        error.value = null;

        return;
    }

    loading.value = true;
    error.value = null;

    try {
        const params = new URLSearchParams({
            a: personA.value.id,
            b: personB.value.id,
        });
        const res = await fetch(
            `/api/gedcom/relationship?${params.toString()}`,
        );
        const json = await res.json();

        if (!res.ok) {
            throw new Error(json.error || t('rel.error_calc'));
        }

        result.value = json as RelationshipResult;
    } catch (e: unknown) {
        error.value = e instanceof Error ? e.message : t('rel.error_calc');
        result.value = null;
    } finally {
        loading.value = false;
    }
};

watch([personA, personB, locale], () => {
    fetchRelationship();
});

const handleClickOutside = (event: MouseEvent) => {
    const target = event.target as Node;

    if (pickerARef.value && !pickerARef.value.contains(target)) {
        openA.value = false;
    }

    if (pickerBRef.value && !pickerBRef.value.contains(target)) {
        openB.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);

    if (debounceA) {
        clearTimeout(debounceA);
    }

    if (debounceB) {
        clearTimeout(debounceB);
    }
});

const normalizedLineageText = computed(() => {
    if (!result.value) {
        return [];
    }

    return result.value.lineage_text.map((line) =>
        typeof line === 'string'
            ? { text: line, branch: 'default', person_id: undefined }
            : line,
    );
});
</script>

<template>
    <div class="space-y-6">
        <!-- Header & Picker Card -->
        <section
            class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-600 to-purple-600 text-white shadow-md"
                    >
                        <GitFork class="h-5 w-5" />
                    </div>
                    <div>
                        <h2
                            class="text-lg font-extrabold tracking-tight text-slate-900 dark:text-white"
                        >
                            {{ t('rel.title') }}
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ t('rel.subtitle') }}
                        </p>
                    </div>
                </div>
            </div>

            <div
                class="grid grid-cols-1 items-start gap-4 md:grid-cols-[1fr_auto_1fr]"
            >
                <!-- Person A Picker -->
                <div ref="pickerARef" class="relative">
                    <div class="mb-1.5 flex items-center justify-between">
                        <label
                            class="text-xs font-extrabold tracking-wider text-indigo-600 uppercase dark:text-indigo-400"
                        >
                            {{ t('rel.person_a') }}
                        </label>
                        <button
                            v-if="rootPersonId && !personA"
                            type="button"
                            @click="useRootAs('a')"
                            class="cursor-pointer text-[11px] font-semibold text-indigo-600 hover:underline dark:text-indigo-400"
                        >
                            {{ t('rel.use_tree_focus') }}
                        </button>
                    </div>

                    <!-- Selected Person A Card -->
                    <div
                        v-if="personA"
                        class="flex items-center gap-3 rounded-2xl border-2 border-indigo-500 bg-indigo-50/70 p-3 dark:border-indigo-500/70 dark:bg-indigo-950/30"
                    >
                        <img
                            v-if="getAvatar(personA)"
                            :src="getAvatar(personA)!"
                            :alt="personA.name"
                            class="h-12 w-12 shrink-0 rounded-full border-2 border-indigo-500 object-cover"
                        />
                        <div
                            v-else
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border-2 border-indigo-500 bg-white text-slate-400 dark:bg-slate-800"
                        >
                            <User class="h-6 w-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-sm font-extrabold text-slate-900 dark:text-white"
                            >
                                {{ personA.name }}
                            </p>
                            <p
                                class="truncate text-[11px] text-slate-600 dark:text-slate-300"
                            >
                                {{ formatVitalShort(personA) }}
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="clearPerson('a')"
                            class="cursor-pointer rounded-xl bg-white/80 p-1.5 text-slate-500 transition-colors hover:bg-white hover:text-slate-800 dark:bg-slate-800 dark:text-slate-400 dark:hover:text-white"
                            :title="t('rel.change_person_a')"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Search Input A -->
                    <div v-else class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="queryA"
                            @focus="openPicker('a')"
                            type="text"
                            :placeholder="t('rel.search_first')"
                            class="w-full rounded-2xl border border-slate-300 bg-slate-50 py-3 pr-4 pl-10 text-sm text-slate-900 transition-all placeholder:text-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:focus:bg-slate-900"
                        />
                    </div>

                    <!-- Dropdown A -->
                    <div
                        v-if="openA && !personA"
                        class="absolute right-0 left-0 z-30 mt-2 max-h-80 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-2xl dark:border-slate-700 dark:bg-slate-900"
                    >
                        <div
                            v-if="loadingSearchA"
                            class="flex items-center justify-center gap-2 py-6 text-xs text-slate-500"
                        >
                            <Loader2 class="h-4 w-4 animate-spin" />
                            <span>{{ t('rel.searching') }}</span>
                        </div>
                        <div
                            v-else-if="resultsA.length === 0"
                            class="py-6 text-center text-xs text-slate-500"
                        >
                            {{ t('rel.no_matches') }}
                        </div>
                        <button
                            v-for="p in resultsA"
                            :key="p.id"
                            type="button"
                            @click="choosePerson('a', p)"
                            class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-2.5 py-2 text-left transition-colors hover:bg-indigo-50 dark:hover:bg-slate-800"
                        >
                            <img
                                v-if="getAvatar(p)"
                                :src="getAvatar(p)!"
                                :alt="p.name"
                                class="h-10 w-10 shrink-0 rounded-full border border-slate-200 object-cover dark:border-slate-700"
                            />
                            <div
                                v-else
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-slate-400 dark:border-slate-700 dark:bg-slate-800"
                            >
                                <User class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-xs font-bold text-slate-900 dark:text-white"
                                >
                                    {{ p.name }}
                                </p>
                                <p
                                    class="truncate text-[11px] text-slate-500 dark:text-slate-400"
                                >
                                    {{ formatVitalShort(p) }}
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Swap Button -->
                <div class="flex justify-center md:pt-6">
                    <button
                        type="button"
                        @click="swapPeople"
                        :disabled="!personA && !personB"
                        class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-slate-600 transition-all hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-600 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-indigo-600 dark:hover:text-indigo-300"
                        :title="t('rel.swap')"
                    >
                        <ArrowLeftRight class="h-4 w-4" />
                    </button>
                </div>

                <!-- Person B Picker -->
                <div ref="pickerBRef" class="relative">
                    <div class="mb-1.5 flex items-center justify-between">
                        <label
                            class="text-xs font-extrabold tracking-wider text-emerald-600 uppercase dark:text-emerald-400"
                        >
                            {{ t('rel.person_b') }}
                        </label>
                        <button
                            v-if="rootPersonId && !personB"
                            type="button"
                            @click="useRootAs('b')"
                            class="cursor-pointer text-[11px] font-semibold text-emerald-600 hover:underline dark:text-emerald-400"
                        >
                            {{ t('rel.use_tree_focus') }}
                        </button>
                    </div>

                    <!-- Selected Person B Card -->
                    <div
                        v-if="personB"
                        class="flex items-center gap-3 rounded-2xl border-2 border-emerald-500 bg-emerald-50/70 p-3 dark:border-emerald-500/70 dark:bg-emerald-950/30"
                    >
                        <img
                            v-if="getAvatar(personB)"
                            :src="getAvatar(personB)!"
                            :alt="personB.name"
                            class="h-12 w-12 shrink-0 rounded-full border-2 border-emerald-500 object-cover"
                        />
                        <div
                            v-else
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full border-2 border-emerald-500 bg-white text-slate-400 dark:bg-slate-800"
                        >
                            <User class="h-6 w-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p
                                class="truncate text-sm font-extrabold text-slate-900 dark:text-white"
                            >
                                {{ personB.name }}
                            </p>
                            <p
                                class="truncate text-[11px] text-slate-600 dark:text-slate-300"
                            >
                                {{ formatVitalShort(personB) }}
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="clearPerson('b')"
                            class="cursor-pointer rounded-xl bg-white/80 p-1.5 text-slate-500 transition-colors hover:bg-white hover:text-slate-800 dark:bg-slate-800 dark:text-slate-400 dark:hover:text-white"
                            :title="t('rel.change_person_b')"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <!-- Search Input B -->
                    <div v-else class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="queryB"
                            @focus="openPicker('b')"
                            type="text"
                            :placeholder="t('rel.search_second')"
                            class="w-full rounded-2xl border border-slate-300 bg-slate-50 py-3 pr-4 pl-10 text-sm text-slate-900 transition-all placeholder:text-slate-400 focus:border-emerald-500 focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-white dark:focus:bg-slate-900"
                        />
                    </div>

                    <!-- Dropdown B -->
                    <div
                        v-if="openB && !personB"
                        class="absolute right-0 left-0 z-30 mt-2 max-h-80 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-2xl dark:border-slate-700 dark:bg-slate-900"
                    >
                        <div
                            v-if="loadingSearchB"
                            class="flex items-center justify-center gap-2 py-6 text-xs text-slate-500"
                        >
                            <Loader2 class="h-4 w-4 animate-spin" />
                            <span>{{ t('rel.searching') }}</span>
                        </div>
                        <div
                            v-else-if="resultsB.length === 0"
                            class="py-6 text-center text-xs text-slate-500"
                        >
                            {{ t('rel.no_matches') }}
                        </div>
                        <button
                            v-for="p in resultsB"
                            :key="p.id"
                            type="button"
                            @click="choosePerson('b', p)"
                            class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-2.5 py-2 text-left transition-colors hover:bg-emerald-50 dark:hover:bg-slate-800"
                        >
                            <img
                                v-if="getAvatar(p)"
                                :src="getAvatar(p)!"
                                :alt="p.name"
                                class="h-10 w-10 shrink-0 rounded-full border border-slate-200 object-cover dark:border-slate-700"
                            />
                            <div
                                v-else
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-slate-400 dark:border-slate-700 dark:bg-slate-800"
                            >
                                <User class="h-5 w-5" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="truncate text-xs font-bold text-slate-900 dark:text-white"
                                >
                                    {{ p.name }}
                                </p>
                                <p
                                    class="truncate text-[11px] text-slate-500 dark:text-slate-400"
                                >
                                    {{ formatVitalShort(p) }}
                                </p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Empty Prompt State -->
        <div
            v-if="!personA || !personB"
            class="flex flex-col items-center justify-center rounded-3xl border border-dashed border-slate-300 bg-white/60 px-6 py-16 text-center dark:border-slate-700 dark:bg-slate-900/40"
        >
            <div
                class="mb-4 flex h-16 w-16 items-center justify-center rounded-3xl bg-indigo-100 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400"
            >
                <Users class="h-8 w-8" />
            </div>
            <h3 class="text-base font-extrabold text-slate-900 dark:text-white">
                {{ t('rel.empty_title') }}
            </h3>
            <p
                class="mt-1.5 max-w-md text-xs text-slate-500 dark:text-slate-400"
            >
                {{ t('rel.empty_desc') }}
            </p>
        </div>

        <!-- Loading State -->
        <div
            v-else-if="loading"
            class="flex flex-col items-center justify-center rounded-3xl border border-slate-200 bg-white px-6 py-16 text-center dark:border-slate-800 dark:bg-slate-900"
        >
            <Loader2 class="mb-3 h-8 w-8 animate-spin text-indigo-600" />
            <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">
                {{ t('rel.loading') }}
            </p>
        </div>

        <!-- Error State -->
        <div
            v-else-if="error"
            class="rounded-3xl border border-rose-200 bg-rose-50 px-6 py-8 text-center text-sm font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
        >
            {{ error }}
        </div>

        <!-- Relationship Result -->
        <template v-else-if="result">
            <!-- Summary Banner -->
            <section
                class="overflow-hidden rounded-3xl border border-slate-800 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 p-6 text-white shadow-xl"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[10px] font-extrabold tracking-wider uppercase"
                        :class="
                            !result.connected
                                ? 'border-slate-500/50 bg-slate-800 text-slate-200'
                                : result.is_blood
                                  ? 'border-amber-400/50 bg-amber-500/20 text-amber-200'
                                  : 'border-pink-400/50 bg-pink-500/20 text-pink-200'
                        "
                    >
                        <Sparkles v-if="result.is_blood" class="h-3 w-3" />
                        <Heart v-else-if="result.connected" class="h-3 w-3" />
                        {{
                            !result.connected
                                ? t('rel.badge_not_connected')
                                : result.is_blood
                                  ? result.is_half
                                      ? t('rel.badge_half_blood')
                                      : t('rel.badge_blood')
                                  : t('rel.badge_marriage')
                        }}
                    </span>
                    <span
                        v-if="result.distance !== null && result.distance > 0"
                        class="rounded-full border border-white/20 bg-white/10 px-2.5 py-0.5 text-[10px] font-bold tracking-wider text-slate-200 uppercase"
                    >
                        {{ result.distance }}
                        {{
                            result.distance === 1
                                ? t('rel.step')
                                : t('rel.steps')
                        }}
                        {{ t('rel.apart') }}
                    </span>
                </div>

                <h3
                    class="mt-3 text-2xl font-extrabold tracking-tight sm:text-3xl"
                >
                    {{ result.title }}
                </h3>
                <p
                    v-if="result.simple_summary"
                    class="mt-1.5 inline-flex items-center gap-1.5 rounded-xl border border-amber-400/30 bg-amber-500/15 px-3 py-1 text-sm font-bold text-amber-200"
                >
                    <span>{{ t('rel.in_simple_terms') }}</span>
                    <span class="text-white">{{ result.simple_summary }}</span>
                </p>
                <p class="mt-2 max-w-3xl text-sm text-indigo-100/90">
                    {{ result.description }}
                </p>

                <div
                    v-if="result.connected && result.type !== 'self'"
                    class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2"
                >
                    <div
                        class="rounded-2xl border border-indigo-400/30 bg-indigo-500/15 px-4 py-3"
                    >
                        <p
                            class="text-[10px] font-extrabold tracking-wider text-indigo-300 uppercase"
                        >
                            {{
                                t('rel.from_perspective', {
                                    name: result.person_a.name,
                                })
                            }}
                        </p>
                        <p class="mt-0.5 text-sm font-semibold text-white">
                            {{ result.a_to_b_simple || result.a_to_b }}
                        </p>
                        <p
                            v-if="result.a_to_b_simple"
                            class="mt-1 text-xs text-indigo-200/80"
                        >
                            ({{ result.a_to_b }})
                        </p>
                    </div>
                    <div
                        class="rounded-2xl border border-emerald-400/30 bg-emerald-500/15 px-4 py-3"
                    >
                        <p
                            class="text-[10px] font-extrabold tracking-wider text-emerald-300 uppercase"
                        >
                            {{
                                t('rel.from_perspective', {
                                    name: result.person_b.name,
                                })
                            }}
                        </p>
                        <p class="mt-0.5 text-sm font-semibold text-white">
                            {{ result.b_to_a_simple || result.b_to_a }}
                        </p>
                        <p
                            v-if="result.b_to_a_simple"
                            class="mt-1 text-xs text-emerald-200/80"
                        >
                            ({{ result.b_to_a }})
                        </p>
                    </div>
                </div>
            </section>

            <!-- Illustrated Lineage Diagram -->
            <section
                v-if="result.connected"
                class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs sm:p-8 dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="mb-6 flex items-center justify-between gap-2">
                    <h4
                        class="text-sm font-extrabold tracking-wide text-slate-900 uppercase dark:text-white"
                    >
                        {{ t('rel.illustrated_lineage') }}
                    </h4>
                    <span
                        class="text-[11px] text-slate-500 dark:text-slate-400"
                    >
                        {{ t('rel.click_profile') }}
                    </span>
                </div>

                <!-- Case 1: Two-Branch Blood Relationship (Common Ancestor -> Branch A & Branch B) -->
                <div
                    v-if="
                        result.branch_a.length > 0 && result.branch_b.length > 0
                    "
                    class="flex flex-col items-center"
                >
                    <!-- Common Ancestor(s) at top -->
                    <div class="flex flex-col items-center">
                        <span
                            class="mb-3 inline-flex items-center gap-1.5 rounded-full border border-amber-300 bg-amber-100 px-3 py-1 text-[11px] font-extrabold tracking-wider text-amber-800 uppercase dark:border-amber-500/40 dark:bg-amber-950/60 dark:text-amber-300"
                        >
                            <Crown class="h-3.5 w-3.5" />
                            {{
                                result.common_ancestors.length > 1
                                    ? t('rel.common_ancestors')
                                    : t('rel.common_ancestor')
                            }}
                        </span>

                        <div
                            class="flex flex-col items-center justify-center gap-3 sm:flex-row"
                        >
                            <template
                                v-for="(ca, caIdx) in result.common_ancestors"
                                :key="ca.id"
                            >
                                <GedcomRelationshipPersonCard
                                    :person="ca"
                                    role="ancestor"
                                    @select="emit('select-person', $event)"
                                />
                                <Heart
                                    v-if="
                                        caIdx <
                                        result.common_ancestors.length - 1
                                    "
                                    class="h-5 w-5 shrink-0 text-pink-500"
                                />
                            </template>
                        </div>
                    </div>

                    <!-- Fork connector -->
                    <div
                        class="flex h-10 w-full max-w-2xl flex-col items-center"
                    >
                        <div class="h-5 w-0.5 bg-slate-300 dark:bg-slate-600" />
                        <div
                            class="hidden h-0.5 w-1/2 bg-slate-300 sm:block dark:bg-slate-600"
                        />
                        <div class="hidden h-5 w-1/2 justify-between sm:flex">
                            <div
                                class="h-full w-0.5 bg-indigo-400 dark:bg-indigo-500"
                            />
                            <div
                                class="h-full w-0.5 bg-emerald-400 dark:bg-emerald-500"
                            />
                        </div>
                    </div>

                    <!-- Side-by-side lineage branches -->
                    <div
                        class="grid w-full max-w-4xl grid-cols-1 gap-8 sm:grid-cols-2 sm:gap-6"
                    >
                        <!-- Branch A -->
                        <div class="flex flex-col items-center">
                            <span
                                class="mb-3 rounded-full bg-indigo-100 px-3 py-0.5 text-[10px] font-extrabold tracking-wider text-indigo-700 uppercase dark:bg-indigo-950/60 dark:text-indigo-300"
                            >
                                {{
                                    t('rel.line_of', {
                                        name:
                                            result.person_a.given_name ||
                                            result.person_a.name,
                                    })
                                }}
                            </span>

                            <template
                                v-for="(step, idx) in result.branch_a"
                                :key="step.person.id + '-a-' + idx"
                            >
                                <div
                                    v-if="idx > 0"
                                    class="my-2 flex flex-col items-center"
                                >
                                    <div
                                        class="h-4 w-0.5 bg-indigo-300 dark:bg-indigo-700"
                                    />
                                    <span
                                        class="rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300"
                                    >
                                        {{ step.relation_from_prev }}
                                    </span>
                                    <ArrowDown
                                        class="h-3.5 w-3.5 text-indigo-400"
                                    />
                                </div>
                                <div
                                    v-else
                                    class="mb-2 flex flex-col items-center"
                                >
                                    <span
                                        class="rounded-full border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300"
                                    >
                                        {{ step.relation_from_prev }}
                                    </span>
                                    <ArrowDown
                                        class="h-3.5 w-3.5 text-indigo-400"
                                    />
                                </div>

                                <GedcomRelationshipPersonCard
                                    :person="step.person"
                                    :role="
                                        step.is_endpoint ? 'personA' : 'normal'
                                    "
                                    :badge="
                                        step.is_endpoint
                                            ? t('rel.person_a')
                                            : null
                                    "
                                    @select="emit('select-person', $event)"
                                />
                            </template>
                        </div>

                        <!-- Branch B -->
                        <div class="flex flex-col items-center">
                            <span
                                class="mb-3 rounded-full bg-emerald-100 px-3 py-0.5 text-[10px] font-extrabold tracking-wider text-emerald-700 uppercase dark:bg-emerald-950/60 dark:text-emerald-300"
                            >
                                {{
                                    t('rel.line_of', {
                                        name:
                                            result.person_b.given_name ||
                                            result.person_b.name,
                                    })
                                }}
                            </span>

                            <template
                                v-for="(step, idx) in result.branch_b"
                                :key="step.person.id + '-b-' + idx"
                            >
                                <div
                                    v-if="idx > 0"
                                    class="my-2 flex flex-col items-center"
                                >
                                    <div
                                        class="h-4 w-0.5 bg-emerald-300 dark:bg-emerald-700"
                                    />
                                    <span
                                        class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                                    >
                                        {{ step.relation_from_prev }}
                                    </span>
                                    <ArrowDown
                                        class="h-3.5 w-3.5 text-emerald-400"
                                    />
                                </div>
                                <div
                                    v-else
                                    class="mb-2 flex flex-col items-center"
                                >
                                    <span
                                        class="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
                                    >
                                        {{ step.relation_from_prev }}
                                    </span>
                                    <ArrowDown
                                        class="h-3.5 w-3.5 text-emerald-400"
                                    />
                                </div>

                                <GedcomRelationshipPersonCard
                                    :person="step.person"
                                    :role="
                                        step.is_endpoint ? 'personB' : 'normal'
                                    "
                                    :badge="
                                        step.is_endpoint
                                            ? t('rel.person_b')
                                            : null
                                    "
                                    @select="emit('select-person', $event)"
                                />
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Case 2: Linear Chain (Direct ancestor/descendant, spouse, marriage path, or self) -->
                <div v-else class="flex flex-col items-center">
                    <template
                        v-for="(step, idx) in result.path"
                        :key="step.person.id + '-p-' + idx"
                    >
                        <div
                            v-if="idx > 0"
                            class="my-2.5 flex flex-col items-center"
                        >
                            <div
                                class="h-4 w-0.5 bg-slate-300 dark:bg-slate-600"
                            />
                            <span
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[10px] font-bold"
                                :class="
                                    step.edge_type === 'spouse'
                                        ? 'border-pink-200 bg-pink-50 text-pink-700 dark:border-pink-800 dark:bg-pink-950/60 dark:text-pink-300'
                                        : 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'
                                "
                            >
                                <Heart
                                    v-if="step.edge_type === 'spouse'"
                                    class="h-3 w-3"
                                />
                                {{ step.relation_from_prev }}
                            </span>
                            <ArrowDown
                                v-if="step.edge_type !== 'spouse'"
                                class="h-3.5 w-3.5 text-slate-400"
                            />
                        </div>

                        <GedcomRelationshipPersonCard
                            :person="step.person"
                            :role="
                                idx === 0
                                    ? 'personA'
                                    : idx === result.path.length - 1
                                      ? 'personB'
                                      : 'normal'
                            "
                            :badge="
                                result.type === 'self'
                                    ? t('rel.selected')
                                    : idx === 0
                                      ? t('rel.person_a')
                                      : idx === result.path.length - 1
                                        ? t('rel.person_b')
                                        : null
                            "
                            @select="emit('select-person', $event)"
                        />
                    </template>
                </div>
            </section>

            <!-- Text Lineage Breakdown -->
            <section
                v-if="normalizedLineageText.length > 0"
                class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <h4
                    class="mb-4 text-sm font-extrabold tracking-wide text-slate-900 uppercase dark:text-white"
                >
                    {{ t('rel.step_by_step') }}
                </h4>
                <ol class="space-y-2.5">
                    <li
                        v-for="(line, idx) in normalizedLineageText"
                        :key="idx"
                        class="flex items-start gap-3 rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-200"
                    >
                        <span
                            class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-extrabold text-white"
                            :class="
                                line.branch === 'a'
                                    ? 'bg-indigo-600'
                                    : line.branch === 'b'
                                      ? 'bg-emerald-600'
                                      : 'bg-slate-500'
                            "
                        >
                            {{ idx + 1 }}
                        </span>
                        <span>{{ line.text }}</span>
                    </li>
                </ol>
            </section>
        </template>
    </div>
</template>
