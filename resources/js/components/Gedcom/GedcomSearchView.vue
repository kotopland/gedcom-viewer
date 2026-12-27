<script setup lang="ts">
import {
    Briefcase,
    Calendar,
    ChevronLeft,
    ChevronRight,
    FileText,
    GitBranch,
    Image as ImageIcon,
    MapPin,
    RotateCcw,
    Search,
    SlidersHorizontal,
    Sparkles,
    User,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';

import { useLocale } from '@/composables/useLocale';

type SearchMode = 'simple' | 'advanced';
type SearchScope =
    'name' | 'places' | 'occupation' | 'notes' | 'events' | 'media';

interface SearchSnippet {
    field: SearchScope;
    label: string;
    text: string;
}

interface SearchResultItem {
    id: string;
    name: string;
    given_name: string;
    surname: string;
    sex: string;
    birth_date: string | null;
    birth_place: string | null;
    birth_year: number | null;
    death_date: string | null;
    death_place: string | null;
    death_year: number | null;
    occupation: string | null;
    primary_media: { url?: string; portrait_url?: string } | null;
    portrait_url: string | null;
    media_count: number;
    notes_count: number;
    matched_fields: SearchScope[];
    snippets: SearchSnippet[];
    score: number;
}

interface SearchMeta {
    total: number;
    page: number;
    limit: number;
    last_page: number;
    mode: SearchMode;
    sort: string;
    query_time_ms: number;
    active_filters_count: number;
    highlight_terms: string[];
    facets: {
        matched_fields: Record<string, number>;
        genders: Record<string, number>;
    };
}

interface HighlightSegment {
    text: string;
    highlight: boolean;
}

const emit = defineEmits<{
    (e: 'select-person', id: string): void;
    (e: 'open-in-tree', id: string): void;
}>();

const { t, genderLabel } = useLocale();

const allScopes: SearchScope[] = [
    'name',
    'places',
    'occupation',
    'notes',
    'events',
    'media',
];

const eventTypes = [
    'BIRT',
    'CHR',
    'BAPT',
    'MARR',
    'DIV',
    'DEAT',
    'BURI',
    'OCCU',
    'RESI',
    'CENS',
    'EMIG',
    'IMMI',
    'EVEN',
    'NOTE',
];

const mode = ref<SearchMode>('simple');
const simpleQuery = ref('');
const selectedScopes = ref<SearchScope[]>([]);

// Advanced filters
const exactPhrase = ref('');
const excludeWords = ref('');
const givenName = ref('');
const surname = ref('');
const place = ref('');
const occupation = ref('');
const notesQuery = ref('');
const eventType = ref('');
const gender = ref('');
const livingStatus = ref<'all' | 'living' | 'deceased'>('all');
const birthYearFrom = ref<string>('');
const birthYearTo = ref<string>('');
const deathYearFrom = ref<string>('');
const deathYearTo = ref<string>('');
const hasMedia = ref(false);
const hasNotes = ref(false);
const sortBy = ref('relevance');

const loading = ref(false);
const hasSearched = ref(false);
const results = ref<SearchResultItem[]>([]);
const meta = ref<SearchMeta>({
    total: 0,
    page: 1,
    limit: 20,
    last_page: 1,
    mode: 'simple',
    sort: 'relevance',
    query_time_ms: 0,
    active_filters_count: 0,
    highlight_terms: [],
    facets: {
        matched_fields: {},
        genders: {},
    },
});
const errorMessage = ref<string | null>(null);

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

const activeAdvancedCount = computed(() => {
    let count = 0;

    if (exactPhrase.value.trim()) {
        count++;
    }

    if (excludeWords.value.trim()) {
        count++;
    }

    if (givenName.value.trim()) {
        count++;
    }

    if (surname.value.trim()) {
        count++;
    }

    if (place.value.trim()) {
        count++;
    }

    if (occupation.value.trim()) {
        count++;
    }

    if (notesQuery.value.trim()) {
        count++;
    }

    if (eventType.value) {
        count++;
    }

    if (gender.value) {
        count++;
    }

    if (livingStatus.value !== 'all') {
        count++;
    }

    if (birthYearFrom.value.trim()) {
        count++;
    }

    if (birthYearTo.value.trim()) {
        count++;
    }

    if (deathYearFrom.value.trim()) {
        count++;
    }

    if (deathYearTo.value.trim()) {
        count++;
    }

    if (hasMedia.value) {
        count++;
    }

    if (hasNotes.value) {
        count++;
    }

    if (selectedScopes.value.length > 0) {
        count++;
    }

    return count;
});

const scopeLabel = (scope: SearchScope): string => t(`search.field_${scope}`);

const scopeBadgeClass = (scope: SearchScope): string => {
    switch (scope) {
        case 'name':
            return 'bg-indigo-500/10 text-indigo-700 border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30';
        case 'places':
            return 'bg-emerald-500/10 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30';
        case 'occupation':
            return 'bg-amber-500/10 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30';
        case 'notes':
            return 'bg-purple-500/10 text-purple-700 border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-500/30';
        case 'events':
            return 'bg-sky-500/10 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30';
        case 'media':
            return 'bg-rose-500/10 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30';
    }
};

const toggleScope = (scope: SearchScope) => {
    const idx = selectedScopes.value.indexOf(scope);

    if (idx === -1) {
        selectedScopes.value.push(scope);
    } else {
        selectedScopes.value.splice(idx, 1);
    }

    if (mode.value === 'simple' && simpleQuery.value.trim()) {
        runSearch(1);
    }
};

const clearScopes = () => {
    selectedScopes.value = [];

    if (mode.value === 'simple' && simpleQuery.value.trim()) {
        runSearch(1);
    }
};

const switchMode = (newMode: SearchMode) => {
    mode.value = newMode;
};

const hasAnyCriteria = computed(() => {
    return simpleQuery.value.trim() !== '' || activeAdvancedCount.value > 0;
});

const buildSearchParams = (page: number): URLSearchParams => {
    const params = new URLSearchParams();
    params.append('mode', mode.value);
    params.append('sort', sortBy.value);
    params.append('page', page.toString());
    params.append('limit', '20');

    if (simpleQuery.value.trim()) {
        params.append('q', simpleQuery.value.trim());
    }

    if (selectedScopes.value.length > 0) {
        for (const s of selectedScopes.value) {
            params.append('fields[]', s);
        }
    }

    if (mode.value === 'advanced') {
        if (exactPhrase.value.trim()) {
            params.append('exact_phrase', exactPhrase.value.trim());
        }

        if (excludeWords.value.trim()) {
            params.append('exclude_words', excludeWords.value.trim());
        }

        if (givenName.value.trim()) {
            params.append('given_name', givenName.value.trim());
        }

        if (surname.value.trim()) {
            params.append('surname', surname.value.trim());
        }

        if (place.value.trim()) {
            params.append('place', place.value.trim());
        }

        if (occupation.value.trim()) {
            params.append('occupation', occupation.value.trim());
        }

        if (notesQuery.value.trim()) {
            params.append('notes', notesQuery.value.trim());
        }

        if (eventType.value) {
            params.append('event_type', eventType.value);
        }

        if (gender.value) {
            params.append('gender', gender.value);
        }

        if (livingStatus.value !== 'all') {
            params.append('living_status', livingStatus.value);
        }

        if (birthYearFrom.value.trim()) {
            params.append('birth_year_from', birthYearFrom.value.trim());
        }

        if (birthYearTo.value.trim()) {
            params.append('birth_year_to', birthYearTo.value.trim());
        }

        if (deathYearFrom.value.trim()) {
            params.append('death_year_from', deathYearFrom.value.trim());
        }

        if (deathYearTo.value.trim()) {
            params.append('death_year_to', deathYearTo.value.trim());
        }

        if (hasMedia.value) {
            params.append('has_media', '1');
        }

        if (hasNotes.value) {
            params.append('has_notes', '1');
        }
    }

    return params;
};

const runSearch = async (page = 1) => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
        debounceTimer = null;
    }

    errorMessage.value = null;
    loading.value = true;
    hasSearched.value = true;

    try {
        const params = buildSearchParams(page);
        const res = await fetch(`/api/gedcom/text-search?${params.toString()}`);

        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }

        const payload = (await res.json()) as {
            data: SearchResultItem[];
            meta: SearchMeta;
        };

        results.value = payload.data;
        meta.value = payload.meta;
    } catch (e) {
        console.error('Text search failed:', e);
        errorMessage.value = t('common.error');
        results.value = [];
    } finally {
        loading.value = false;
    }
};

const onSimpleInput = () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }

    if (!simpleQuery.value.trim() && selectedScopes.value.length === 0) {
        hasSearched.value = false;
        results.value = [];

        return;
    }

    debounceTimer = setTimeout(() => {
        runSearch(1);
    }, 280);
};

const clearAll = () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
        debounceTimer = null;
    }

    simpleQuery.value = '';
    selectedScopes.value = [];
    exactPhrase.value = '';
    excludeWords.value = '';
    givenName.value = '';
    surname.value = '';
    place.value = '';
    occupation.value = '';
    notesQuery.value = '';
    eventType.value = '';
    gender.value = '';
    livingStatus.value = 'all';
    birthYearFrom.value = '';
    birthYearTo.value = '';
    deathYearFrom.value = '';
    deathYearTo.value = '';
    hasMedia.value = false;
    hasNotes.value = false;
    sortBy.value = 'relevance';
    errorMessage.value = null;
    hasSearched.value = false;
    results.value = [];
};

const onSortChange = () => {
    if (hasSearched.value || hasAnyCriteria.value) {
        runSearch(1);
    }
};

const escapeRegex = (s: string): string =>
    s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const highlightSegments = (
    text: string,
    terms: string[],
): HighlightSegment[] => {
    if (!text) {
        return [];
    }

    const cleaned = terms
        .map((item) => item.trim())
        .filter((item) => item.length > 0)
        .sort((a, b) => b.length - a.length);

    if (cleaned.length === 0) {
        return [{ text, highlight: false }];
    }

    const pattern = new RegExp(`(${cleaned.map(escapeRegex).join('|')})`, 'gi');
    const parts = text.split(pattern);

    return parts
        .filter((part) => part.length > 0)
        .map((part) => ({
            text: part,
            highlight: cleaned.some(
                (term) => term.toLowerCase() === part.toLowerCase(),
            ),
        }));
};

onBeforeUnmount(() => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }
});
</script>

<template>
    <div class="space-y-6">
        <!-- Header & Search Panel -->
        <div
            class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <!-- Top Header Bar with Mode Switcher -->
            <div
                class="flex flex-col justify-between gap-4 border-b border-slate-100 bg-gradient-to-r from-indigo-50/70 via-white to-white px-5 py-4 sm:flex-row sm:items-center dark:border-slate-800 dark:from-indigo-950/30 dark:via-slate-900 dark:to-slate-900"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm"
                    >
                        <Search class="h-5 w-5" />
                    </div>
                    <div>
                        <h2
                            class="text-base font-extrabold tracking-tight text-slate-900 dark:text-white"
                        >
                            {{ t('search.title') }}
                        </h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ t('search.subtitle') }}
                        </p>
                    </div>
                </div>

                <!-- Segmented Simple / Advanced Mode Toggle -->
                <div
                    class="inline-flex self-start rounded-xl border border-slate-200 bg-slate-100 p-1 text-xs font-bold sm:self-auto dark:border-slate-700 dark:bg-slate-800"
                >
                    <button
                        type="button"
                        @click="switchMode('simple')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 transition-all"
                        :class="
                            mode === 'simple'
                                ? 'bg-white text-indigo-600 shadow-xs dark:bg-slate-700 dark:text-indigo-300'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'
                        "
                    >
                        <Sparkles class="h-3.5 w-3.5" />
                        {{ t('search.mode_simple') }}
                    </button>
                    <button
                        type="button"
                        @click="switchMode('advanced')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 transition-all"
                        :class="
                            mode === 'advanced'
                                ? 'bg-white text-indigo-600 shadow-xs dark:bg-slate-700 dark:text-indigo-300'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'
                        "
                    >
                        <SlidersHorizontal class="h-3.5 w-3.5" />
                        {{ t('search.mode_advanced') }}
                        <span
                            v-if="activeAdvancedCount > 0"
                            class="ml-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white"
                        >
                            {{ activeAdvancedCount }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Simple Search Form -->
            <form
                v-if="mode === 'simple'"
                @submit.prevent="runSearch(1)"
                class="space-y-4 p-5"
            >
                <div class="flex flex-col gap-2.5 sm:flex-row">
                    <div class="relative flex-1">
                        <Search
                            class="absolute top-1/2 left-4 h-5 w-5 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="simpleQuery"
                            @input="onSimpleInput"
                            type="text"
                            :placeholder="t('search.simple_placeholder')"
                            class="w-full rounded-xl border border-slate-300 bg-slate-50 py-3 pr-10 pl-12 text-sm text-slate-900 placeholder-slate-400 transition-colors focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800/80 dark:text-white dark:focus:bg-slate-800"
                        />
                        <button
                            v-if="simpleQuery"
                            type="button"
                            @click="
                                simpleQuery = '';
                                onSimpleInput();
                            "
                            class="absolute top-1/2 right-3 -translate-y-1/2 cursor-pointer rounded-md p-1 text-slate-400 hover:bg-slate-200 hover:text-slate-700 dark:hover:bg-slate-700 dark:hover:text-white"
                            :title="t('search.clear')"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <button
                        type="submit"
                        class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-indigo-600 px-6 py-3 text-sm font-bold text-white shadow-sm transition-colors hover:bg-indigo-500 disabled:opacity-60"
                        :disabled="loading"
                    >
                        <Search class="h-4 w-4" />
                        {{ t('search.submit') }}
                    </button>
                </div>

                <!-- Scope Pills & Hint -->
                <div
                    class="flex flex-col justify-between gap-3 pt-1 lg:flex-row lg:items-center"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span
                            class="mr-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400"
                        >
                            {{ t('search.scope_label') }}
                        </span>
                        <button
                            type="button"
                            @click="clearScopes"
                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                selectedScopes.length === 0
                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                    : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                            "
                        >
                            {{ t('search.scope_all') }}
                        </button>
                        <button
                            v-for="scope in allScopes"
                            :key="scope"
                            type="button"
                            @click="toggleScope(scope)"
                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                selectedScopes.includes(scope)
                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                    : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                            "
                        >
                            {{ scopeLabel(scope) }}
                        </button>
                    </div>

                    <p class="text-[11px] text-slate-400 dark:text-slate-500">
                        {{ t('search.simple_hint') }}
                    </p>
                </div>
            </form>

            <!-- Advanced Search Form -->
            <form v-else @submit.prevent="runSearch(1)" class="space-y-6 p-5">
                <!-- Section 1: Text & Phrase Matching -->
                <div class="space-y-3">
                    <h3
                        class="text-[11px] font-extrabold tracking-wider text-slate-500 uppercase dark:text-slate-400"
                    >
                        {{ t('search.section_text') }}
                    </h3>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.any_words') }}
                            </span>
                            <input
                                v-model="simpleQuery"
                                type="text"
                                :placeholder="t('search.any_words_placeholder')"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.exact_phrase') }}
                            </span>
                            <input
                                v-model="exactPhrase"
                                type="text"
                                :placeholder="
                                    t('search.exact_phrase_placeholder')
                                "
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.exclude_words') }}
                            </span>
                            <input
                                v-model="excludeWords"
                                type="text"
                                :placeholder="
                                    t('search.exclude_words_placeholder')
                                "
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                    </div>

                    <!-- Scope Checkboxes -->
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <span
                            class="mr-1 text-[11px] font-semibold text-slate-500 dark:text-slate-400"
                        >
                            {{ t('search.scope_label') }}
                        </span>
                        <button
                            type="button"
                            @click="clearScopes"
                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                selectedScopes.length === 0
                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                    : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                            "
                        >
                            {{ t('search.scope_all') }}
                        </button>
                        <button
                            v-for="scope in allScopes"
                            :key="scope"
                            type="button"
                            @click="toggleScope(scope)"
                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition-colors"
                            :class="
                                selectedScopes.includes(scope)
                                    ? 'border-indigo-600 bg-indigo-600 text-white'
                                    : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                            "
                        >
                            {{ scopeLabel(scope) }}
                        </button>
                    </div>
                </div>

                <!-- Section 2: Name & Identity -->
                <div
                    class="space-y-3 border-t border-slate-100 pt-5 dark:border-slate-800"
                >
                    <h3
                        class="text-[11px] font-extrabold tracking-wider text-slate-500 uppercase dark:text-slate-400"
                    >
                        {{ t('search.section_identity') }}
                    </h3>
                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.given_name') }}
                            </span>
                            <input
                                v-model="givenName"
                                type="text"
                                :placeholder="
                                    t('search.given_name_placeholder')
                                "
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.surname') }}
                            </span>
                            <input
                                v-model="surname"
                                type="text"
                                :placeholder="t('search.surname_placeholder')"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('dir.gender') }}
                            </span>
                            <select
                                v-model="gender"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            >
                                <option value="">
                                    {{ t('dir.all_genders') }}
                                </option>
                                <option value="M">
                                    {{ t('common.male') }}
                                </option>
                                <option value="F">
                                    {{ t('common.female') }}
                                </option>
                                <option value="U">
                                    {{ t('search.unknown_gender') }}
                                </option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.living_status') }}
                            </span>
                            <select
                                v-model="livingStatus"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            >
                                <option value="all">
                                    {{ t('search.status_all') }}
                                </option>
                                <option value="living">
                                    {{ t('search.status_living') }}
                                </option>
                                <option value="deceased">
                                    {{ t('search.status_deceased') }}
                                </option>
                            </select>
                        </label>
                    </div>
                </div>

                <!-- Section 3: Places, Occupation & Events -->
                <div
                    class="space-y-3 border-t border-slate-100 pt-5 dark:border-slate-800"
                >
                    <h3
                        class="text-[11px] font-extrabold tracking-wider text-slate-500 uppercase dark:text-slate-400"
                    >
                        {{ t('search.section_details') }}
                    </h3>
                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.place') }}
                            </span>
                            <input
                                v-model="place"
                                type="text"
                                :placeholder="t('search.place_placeholder')"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.occupation') }}
                            </span>
                            <input
                                v-model="occupation"
                                type="text"
                                :placeholder="
                                    t('search.occupation_placeholder')
                                "
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.notes') }}
                            </span>
                            <input
                                v-model="notesQuery"
                                type="text"
                                :placeholder="t('search.notes_placeholder')"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            />
                        </label>
                        <label class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.event_type') }}
                            </span>
                            <select
                                v-model="eventType"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                            >
                                <option value="">
                                    {{ t('search.any_event') }}
                                </option>
                                <option
                                    v-for="tag in eventTypes"
                                    :key="tag"
                                    :value="tag"
                                >
                                    {{ t(`search.event_${tag}`) }}
                                </option>
                            </select>
                        </label>
                    </div>
                </div>

                <!-- Section 4: Year Ranges & Flags -->
                <div
                    class="space-y-3 border-t border-slate-100 pt-5 dark:border-slate-800"
                >
                    <h3
                        class="text-[11px] font-extrabold tracking-wider text-slate-500 uppercase dark:text-slate-400"
                    >
                        {{ t('search.section_dates') }}
                    </h3>
                    <div
                        class="grid grid-cols-1 gap-4 lg:grid-cols-3 lg:items-end"
                    >
                        <div class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.birth_year') }}
                            </span>
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="birthYearFrom"
                                    type="number"
                                    :placeholder="t('search.from_year')"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                                <span class="text-xs text-slate-400">–</span>
                                <input
                                    v-model="birthYearTo"
                                    type="number"
                                    :placeholder="t('search.to_year')"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                            </div>
                        </div>

                        <div class="space-y-1">
                            <span
                                class="text-xs font-semibold text-slate-700 dark:text-slate-300"
                            >
                                {{ t('search.death_year') }}
                            </span>
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="deathYearFrom"
                                    type="number"
                                    :placeholder="t('search.from_year')"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                                <span class="text-xs text-slate-400">–</span>
                                <input
                                    v-model="deathYearTo"
                                    type="number"
                                    :placeholder="t('search.to_year')"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:bg-white focus:ring-2 focus:ring-indigo-500/30 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                                />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pb-1">
                            <label
                                class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 select-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            >
                                <input
                                    v-model="hasMedia"
                                    type="checkbox"
                                    class="rounded-sm border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                {{ t('search.has_media') }}
                            </label>
                            <label
                                class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 select-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            >
                                <input
                                    v-model="hasNotes"
                                    type="checkbox"
                                    class="rounded-sm border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                {{ t('search.has_notes') }}
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Action Bar -->
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-slate-800"
                >
                    <div class="flex items-center gap-2">
                        <span
                            v-if="activeAdvancedCount > 0"
                            class="rounded-full bg-indigo-500/10 px-2.5 py-1 text-xs font-bold text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300"
                        >
                            {{
                                t('search.active_filters', {
                                    count: activeAdvancedCount,
                                })
                            }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="clearAll"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 transition-colors hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                            {{ t('search.clear_all') }}
                        </button>
                        <button
                            type="submit"
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-indigo-600 px-6 py-2.5 text-xs font-bold text-white shadow-sm transition-colors hover:bg-indigo-500 disabled:opacity-60"
                            :disabled="loading"
                        >
                            <Search class="h-4 w-4" />
                            {{ t('search.submit') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Error State -->
        <div
            v-if="errorMessage"
            class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700 dark:border-rose-800/50 dark:bg-rose-950/30 dark:text-rose-300"
        >
            {{ errorMessage }}
        </div>

        <!-- Results Toolbar -->
        <div
            v-if="hasSearched && !loading"
            class="flex flex-col items-start justify-between gap-3 px-1 sm:flex-row sm:items-center"
        >
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="font-semibold text-slate-700 dark:text-slate-200">
                    {{
                        t('search.results_summary', {
                            total: meta.total,
                            ms: meta.query_time_ms,
                        })
                    }}
                </span>
                <span
                    v-if="meta.total > 0"
                    class="text-slate-400 dark:text-slate-500"
                >
                    •
                    {{
                        t('common.showing_range', {
                            from: (meta.page - 1) * meta.limit + 1,
                            to: (meta.page - 1) * meta.limit + results.length,
                            total: meta.total,
                        })
                    }}
                </span>
            </div>

            <div class="flex items-center gap-2 text-xs">
                <label class="font-semibold text-slate-500 dark:text-slate-400">
                    {{ t('search.sort_label') }}
                </label>
                <select
                    v-model="sortBy"
                    @change="onSortChange"
                    class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 focus:border-indigo-500 focus:outline-hidden dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    <option value="relevance">
                        {{ t('search.sort_relevance') }}
                    </option>
                    <option value="name_asc">
                        {{ t('search.sort_name_asc') }}
                    </option>
                    <option value="name_desc">
                        {{ t('search.sort_name_desc') }}
                    </option>
                    <option value="birth_asc">
                        {{ t('search.sort_birth_asc') }}
                    </option>
                    <option value="birth_desc">
                        {{ t('search.sort_birth_desc') }}
                    </option>
                    <option value="death_desc">
                        {{ t('search.sort_death_desc') }}
                    </option>
                </select>
            </div>
        </div>

        <!-- Initial Idle State -->
        <div
            v-if="!hasSearched && !loading"
            class="rounded-2xl border border-dashed border-slate-300 bg-white/70 p-12 text-center dark:border-slate-700 dark:bg-slate-900/60"
        >
            <div
                class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400"
            >
                <Search class="h-6 w-6" />
            </div>
            <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                {{ t('search.idle_title') }}
            </h3>
            <p
                class="mx-auto mt-1 max-w-md text-xs leading-relaxed text-slate-500 dark:text-slate-400"
            >
                {{ t('search.idle_desc') }}
            </p>
        </div>

        <!-- Loading Skeletons -->
        <div v-else-if="loading" class="space-y-3">
            <div
                v-for="i in 5"
                :key="i"
                class="h-28 animate-pulse rounded-2xl bg-slate-200/70 dark:bg-slate-800/60"
            ></div>
        </div>

        <!-- Empty State -->
        <div
            v-else-if="results.length === 0"
            class="rounded-2xl border border-slate-200 bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
        >
            <User
                class="mx-auto mb-3 h-12 w-12 text-slate-300 dark:text-slate-600"
            />
            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                {{ t('search.no_results_title') }}
            </h3>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                {{ t('search.no_results_desc') }}
            </p>
            <button
                type="button"
                @click="clearAll"
                class="mt-4 cursor-pointer rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white hover:bg-indigo-500"
            >
                {{ t('search.clear_all') }}
            </button>
        </div>

        <!-- Search Results List -->
        <div v-else class="space-y-3">
            <div
                v-for="person in results"
                :key="person.id"
                @click="emit('select-person', person.id)"
                class="group cursor-pointer rounded-2xl border border-slate-200 bg-white p-4 shadow-xs transition-all hover:border-indigo-300 hover:bg-indigo-50/30 hover:shadow-md dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-600/50 dark:hover:bg-slate-800/80"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <!-- Portrait -->
                    <img
                        v-if="person.portrait_url || person.primary_media?.url"
                        :src="
                            person.portrait_url ||
                            person.primary_media?.portrait_url ||
                            person.primary_media?.url
                        "
                        :alt="person.name"
                        class="h-14 w-14 shrink-0 rounded-xl border border-slate-200 bg-slate-100 object-cover dark:border-slate-700 dark:bg-slate-800"
                    />
                    <div
                        v-else
                        class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-slate-100 text-slate-400 dark:border-slate-700 dark:bg-slate-800"
                    >
                        <User class="h-7 w-7" />
                    </div>

                    <!-- Content -->
                    <div class="min-w-0 flex-1 space-y-2">
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div>
                                <h4
                                    class="text-sm font-extrabold text-slate-900 transition-colors group-hover:text-indigo-600 dark:text-white dark:group-hover:text-indigo-400"
                                >
                                    <template
                                        v-for="(seg, idx) in highlightSegments(
                                            person.name,
                                            meta.highlight_terms,
                                        )"
                                        :key="idx"
                                    >
                                        <mark
                                            v-if="seg.highlight"
                                            class="rounded-sm bg-amber-200/80 px-0.5 text-slate-900 dark:bg-amber-500/30 dark:text-amber-100"
                                            >{{ seg.text }}</mark
                                        >
                                        <template v-else>{{
                                            seg.text
                                        }}</template>
                                    </template>
                                </h4>

                                <div
                                    class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Calendar
                                            class="h-3.5 w-3.5 text-indigo-500"
                                        />
                                        {{ person.birth_year || '?' }} –
                                        {{
                                            person.death_year ||
                                            t('common.present')
                                        }}
                                    </span>
                                    <span
                                        v-if="person.birth_place"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <MapPin
                                            class="h-3.5 w-3.5 text-emerald-500"
                                        />
                                        {{ person.birth_place }}
                                    </span>
                                    <span
                                        v-if="person.occupation"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Briefcase
                                            class="h-3.5 w-3.5 text-amber-500"
                                        />
                                        {{ person.occupation }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2">
                                <span
                                    class="rounded-md px-2 py-0.5 text-[10px] font-bold uppercase"
                                    :class="
                                        person.sex === 'M'
                                            ? 'bg-blue-500/10 text-blue-600 dark:text-blue-400'
                                            : person.sex === 'F'
                                              ? 'bg-pink-500/10 text-pink-600 dark:text-pink-400'
                                              : 'bg-slate-500/10 text-slate-500'
                                    "
                                >
                                    {{ genderLabel(person.sex) }}
                                </span>
                                <button
                                    type="button"
                                    @click.stop="
                                        emit('open-in-tree', person.id)
                                    "
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition-colors hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:border-indigo-500/40 dark:hover:text-indigo-300"
                                >
                                    <GitBranch class="h-3 w-3" />
                                    {{ t('search.open_in_tree') }}
                                </button>
                            </div>
                        </div>

                        <!-- Matched Snippets -->
                        <div
                            v-if="person.snippets.length > 0"
                            class="space-y-1.5 rounded-xl border border-slate-100 bg-slate-50/80 p-2.5 text-xs dark:border-slate-800 dark:bg-slate-950/50"
                        >
                            <div
                                v-for="(snippet, sIdx) in person.snippets"
                                :key="sIdx"
                                class="flex items-start gap-2 leading-relaxed text-slate-600 dark:text-slate-300"
                            >
                                <span
                                    class="mt-0.5 shrink-0 rounded-md border px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                    :class="scopeBadgeClass(snippet.field)"
                                >
                                    {{ snippet.label }}
                                </span>
                                <span class="min-w-0 break-words">
                                    <template
                                        v-for="(seg, idx) in highlightSegments(
                                            snippet.text,
                                            meta.highlight_terms,
                                        )"
                                        :key="idx"
                                    >
                                        <mark
                                            v-if="seg.highlight"
                                            class="rounded-sm bg-amber-200/80 px-0.5 font-semibold text-slate-900 dark:bg-amber-500/30 dark:text-amber-100"
                                            >{{ seg.text }}</mark
                                        >
                                        <template v-else>{{
                                            seg.text
                                        }}</template>
                                    </template>
                                </span>
                            </div>
                        </div>

                        <!-- Bottom Metadata Row -->
                        <div class="flex flex-wrap items-center gap-2 pt-0.5">
                            <template v-if="person.matched_fields.length > 0">
                                <span
                                    class="text-[10px] font-semibold text-slate-400 dark:text-slate-500"
                                >
                                    {{ t('search.matched_in') }}
                                </span>
                                <span
                                    v-for="field in person.matched_fields"
                                    :key="field"
                                    class="rounded-md border px-1.5 py-0.5 text-[10px] font-bold"
                                    :class="scopeBadgeClass(field)"
                                >
                                    {{ scopeLabel(field) }}
                                </span>
                            </template>

                            <span
                                v-if="person.media_count > 0"
                                class="ml-auto inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 dark:text-indigo-400"
                            >
                                <ImageIcon class="h-3 w-3" />
                                {{ person.media_count }}
                            </span>
                            <span
                                v-if="person.notes_count > 0"
                                class="inline-flex items-center gap-1 text-[11px] font-semibold text-purple-600 dark:text-purple-400"
                                :class="
                                    person.media_count === 0 ? 'ml-auto' : ''
                                "
                            >
                                <FileText class="h-3 w-3" />
                                {{ person.notes_count }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="hasSearched && !loading && meta.last_page > 1"
            class="flex items-center justify-center gap-2 pt-4"
        >
            <button
                type="button"
                @click="runSearch(meta.page - 1)"
                :disabled="meta.page <= 1"
                class="cursor-pointer rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                <ChevronLeft class="h-4 w-4" />
            </button>
            <span
                class="px-3 text-xs font-semibold text-slate-700 dark:text-slate-300"
            >
                {{
                    t('common.page_of', {
                        page: meta.page,
                        last: meta.last_page,
                    })
                }}
            </span>
            <button
                type="button"
                @click="runSearch(meta.page + 1)"
                :disabled="meta.page >= meta.last_page"
                class="cursor-pointer rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                <ChevronRight class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
