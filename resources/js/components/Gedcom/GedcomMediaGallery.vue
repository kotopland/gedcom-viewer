<script setup lang="ts">
import {
    Search,
    Image as ImageIcon,
    FileCode,
    Music,
    Volume2,
    FileText,
    ExternalLink,
    X,
    ChevronLeft,
    ChevronRight,
    Users,
} from '@lucide/vue';
import { ref, watch, onMounted } from 'vue';

import GedcomZoomableImage from '@/components/Gedcom/GedcomZoomableImage.vue';
import { useLocale } from '@/composables/useLocale';

const { t } = useLocale();

const emit = defineEmits<{
    (e: 'select-person', id: string): void;
}>();

const loading = ref(false);
const activeCategory = ref<'all' | 'photo' | 'document' | 'audio'>('all');
const searchInput = ref('');

const mediaItems = ref<any[]>([]);
const meta = ref({
    total: 0,
    page: 1,
    limit: 24,
    last_page: 1,
});

const activePreviewItem = ref<any>(null);
const activeMediaNote = ref<any>(null);
const failedThumbnails = ref<Record<string, boolean>>({});

const markThumbnailFailed = (id: string) => {
    failedThumbnails.value = { ...failedThumbnails.value, [id]: true };
};

const hasThumbnail = (item: any): boolean => {
    if (!item?.thumbnail_url || failedThumbnails.value[item.id]) {
        return false;
    }

    return item.category !== 'audio';
};

const getMediaNoteText = (item: any): string => {
    if (!item) {
        return '';
    }

    if (typeof item.note === 'string' && item.note.trim()) {
        return item.note.trim();
    }

    if (Array.isArray(item.notes) && item.notes.length > 0) {
        return item.notes
            .map((n: unknown) => String(n ?? '').trim())
            .filter(Boolean)
            .join('\n\n');
    }

    return '';
};
let debounceTimer: any = null;

const fetchMedia = async (page = 1) => {
    loading.value = true;

    try {
        const params = new URLSearchParams();

        if (activeCategory.value !== 'all') {
            params.append('type', activeCategory.value);
        }

        if (searchInput.value) {
            params.append('q', searchInput.value);
        }

        params.append('page', page.toString());
        params.append('limit', '24');

        const res = await fetch(`/api/gedcom/media?${params.toString()}`);

        if (res.ok) {
            const data = await res.json();
            mediaItems.value = data.data;
            meta.value = data.meta;
        }
    } catch (e) {
        console.error('Failed to fetch media:', e);
    } finally {
        loading.value = false;
    }
};

const onSearchInput = () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
        fetchMedia(1);
    }, 250);
};

watch(activeCategory, () => {
    fetchMedia(1);
});

onMounted(() => {
    fetchMedia(1);
});
</script>

<template>
    <div class="space-y-6">
        <!-- Search & Filter Bar -->
        <div
            class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900"
        >
            <div
                class="flex flex-col items-stretch justify-between gap-4 sm:flex-row sm:items-center"
            >
                <!-- Category Tabs -->
                <div
                    class="flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-100 p-1.5 text-xs font-semibold dark:border-slate-700/80 dark:bg-slate-800/80"
                >
                    <button
                        @click="activeCategory = 'all'"
                        class="flex items-center gap-1.5 rounded-lg px-3.5 py-2 transition-colors"
                        :class="
                            activeCategory === 'all'
                                ? 'bg-white text-indigo-600 shadow-2xs dark:bg-slate-700 dark:text-indigo-400'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                        "
                    >
                        <ImageIcon class="h-3.5 w-3.5" />
                        {{ t('media.all_types') }}
                    </button>
                    <button
                        @click="activeCategory = 'photo'"
                        class="flex items-center gap-1.5 rounded-lg px-3.5 py-2 transition-colors"
                        :class="
                            activeCategory === 'photo'
                                ? 'bg-white text-indigo-600 shadow-2xs dark:bg-slate-700 dark:text-indigo-400'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                        "
                    >
                        <ImageIcon class="h-3.5 w-3.5" />
                        {{ t('common.photos') }}
                    </button>
                    <button
                        @click="activeCategory = 'document'"
                        class="flex items-center gap-1.5 rounded-lg px-3.5 py-2 transition-colors"
                        :class="
                            activeCategory === 'document'
                                ? 'bg-white text-indigo-600 shadow-2xs dark:bg-slate-700 dark:text-indigo-400'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                        "
                    >
                        <FileCode class="h-3.5 w-3.5" />
                        {{ t('media.documents_pdfs') }}
                    </button>
                    <button
                        @click="activeCategory = 'audio'"
                        class="flex items-center gap-1.5 rounded-lg px-3.5 py-2 transition-colors"
                        :class="
                            activeCategory === 'audio'
                                ? 'bg-white text-indigo-600 shadow-2xs dark:bg-slate-700 dark:text-indigo-400'
                                : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                        "
                    >
                        <Music class="h-3.5 w-3.5" />
                        {{ t('media.audio_clips') }}
                    </button>
                </div>

                <!-- Search Input -->
                <div class="relative min-w-[240px]">
                    <Search
                        class="absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="searchInput"
                        @input="onSearchInput"
                        type="text"
                        :placeholder="t('media.search_placeholder')"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 py-2 pr-4 pl-10 text-xs text-slate-900 placeholder-slate-400 focus:ring-2 focus:ring-indigo-500/50 focus:outline-hidden dark:border-slate-700/80 dark:bg-slate-800/80 dark:text-white"
                    />
                </div>
            </div>
        </div>

        <!-- Meta info -->
        <div
            class="flex items-center justify-between px-1 text-xs text-slate-500 dark:text-slate-400"
        >
            <span>{{
                t('media.showing_count', {
                    shown: mediaItems.length,
                    total: meta.total,
                })
            }}</span>
            <span>{{
                t('common.page_of', { page: meta.page, last: meta.last_page })
            }}</span>
        </div>

        <!-- Loading -->
        <div
            v-if="loading"
            class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6"
        >
            <div
                v-for="i in 12"
                :key="i"
                class="h-48 animate-pulse rounded-2xl bg-slate-100 dark:bg-slate-800/60"
            ></div>
        </div>

        <!-- Empty -->
        <div
            v-else-if="mediaItems.length === 0"
            class="rounded-2xl border border-slate-200 bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
        >
            <ImageIcon
                class="mx-auto mb-3 h-12 w-12 text-slate-300 dark:text-slate-600"
            />
            <h3 class="text-base font-semibold text-slate-900 dark:text-white">
                {{ t('media.no_results') }}
            </h3>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                {{ t('media.no_results_desc') }}
            </p>
        </div>

        <!-- Media Grid -->
        <div
            v-else
            class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6"
        >
            <div
                v-for="item in mediaItems"
                :key="item.id"
                @click="activePreviewItem = item"
                class="group relative flex cursor-pointer flex-col justify-between overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs transition-all hover:shadow-lg dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="relative flex aspect-square w-full items-center justify-center overflow-hidden bg-slate-950"
                >
                    <img
                        v-if="hasThumbnail(item)"
                        :src="item.thumbnail_url"
                        :alt="item.title"
                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                        loading="lazy"
                        @error="markThumbnailFailed(item.id)"
                    />

                    <img
                        v-else-if="item.category === 'photo'"
                        :src="item.url"
                        :alt="item.title"
                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                        loading="lazy"
                    />

                    <div
                        v-else-if="item.category === 'document'"
                        class="flex h-full w-full flex-col items-center justify-center bg-red-950/30 p-4 text-red-400"
                    >
                        <FileCode class="mb-2 h-10 w-10" />
                        <span
                            class="rounded-sm bg-red-500/20 px-2 py-0.5 text-[10px] font-semibold tracking-wider uppercase"
                            >{{ t('media.pdf_badge') }}</span
                        >
                    </div>

                    <div
                        v-else-if="item.category === 'audio'"
                        class="flex h-full w-full flex-col items-center justify-center bg-amber-950/30 p-4 text-amber-400"
                    >
                        <Volume2 class="mb-2 h-10 w-10" />
                        <span
                            class="rounded-sm bg-amber-500/20 px-2 py-0.5 text-[10px] font-semibold tracking-wider uppercase"
                            >{{ t('common.audio') }}</span
                        >
                    </div>

                    <div
                        v-else
                        class="flex h-full w-full flex-col items-center justify-center bg-slate-800 p-4 text-slate-400"
                    >
                        <FileText class="mb-2 h-10 w-10" />
                    </div>

                    <!-- PDF corner badge when thumbnail is rendered -->
                    <span
                        v-if="
                            item.category === 'document' && hasThumbnail(item)
                        "
                        class="absolute top-2 left-2 rounded-md bg-red-600/90 px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase shadow-xs"
                    >
                        {{ t('media.pdf_badge') }}
                    </span>

                    <!-- Linked people count badge -->
                    <span
                        v-if="item.people && item.people.length > 0"
                        class="absolute top-2 right-2 flex items-center gap-1 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-semibold text-white shadow-xs backdrop-blur-xs"
                    >
                        <Users class="h-2.5 w-2.5" />
                        {{ item.people.length }}
                    </span>
                </div>

                <div
                    class="border-t border-slate-100 p-3 dark:border-slate-800/80"
                >
                    <div
                        class="truncate text-xs font-bold text-slate-900 group-hover:text-indigo-600 dark:text-white dark:group-hover:text-indigo-400"
                    >
                        {{ item.title }}
                    </div>
                    <div class="mt-0.5 truncate text-[10px] text-slate-400">
                        {{ item.date || item.file }}
                    </div>
                    <button
                        v-if="getMediaNoteText(item)"
                        type="button"
                        @click.stop="activeMediaNote = item"
                        class="mt-1 inline-flex cursor-pointer items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:text-indigo-500 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300"
                    >
                        <FileText class="h-3 w-3 shrink-0" />
                        <span>{{ t('modal.view_note') }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="meta.last_page > 1"
            class="flex items-center justify-center gap-2 pt-4"
        >
            <button
                @click="fetchMedia(meta.page - 1)"
                :disabled="meta.page <= 1"
                class="rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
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
                @click="fetchMedia(meta.page + 1)"
                :disabled="meta.page >= meta.last_page"
                class="rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                <ChevronRight class="h-4 w-4" />
            </button>
        </div>

        <!-- Preview Modal -->
        <div
            v-if="activePreviewItem"
            class="fixed inset-0 z-60 flex animate-in flex-col items-center justify-center bg-black/90 p-3 pt-[calc(0.75rem+env(safe-area-inset-top,0px))] pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] fade-in sm:p-6 sm:pt-[calc(1.5rem+env(safe-area-inset-top,0px))] sm:pb-[calc(1.5rem+env(safe-area-inset-bottom,0px))]"
        >
            <button
                @click="activePreviewItem = null"
                class="absolute top-[calc(1rem+env(safe-area-inset-top,0px))] right-[calc(1rem+env(safe-area-inset-right,0px))] z-10 cursor-pointer rounded-full bg-white/15 p-3 text-white transition-colors hover:bg-white/25 sm:top-[calc(1.5rem+env(safe-area-inset-top,0px))] sm:right-[calc(1.5rem+env(safe-area-inset-right,0px))]"
                :aria-label="t('common.close')"
            >
                <X class="h-6 w-6" />
            </button>

            <div
                class="flex max-h-[90dvh] w-full max-w-4xl flex-col items-center justify-center"
            >
                <GedcomZoomableImage
                    v-if="activePreviewItem.category === 'photo'"
                    :src="activePreviewItem.url"
                    :alt="activePreviewItem.title"
                    class="max-h-[65dvh] min-h-[45vh]"
                    img-class="max-h-[65dvh] max-w-full rounded-xl object-contain shadow-2xl"
                />

                <iframe
                    v-else-if="activePreviewItem.category === 'document'"
                    :src="activePreviewItem.url"
                    class="h-[65vh] w-full rounded-xl border border-slate-800 shadow-2xl"
                ></iframe>

                <div
                    v-else-if="activePreviewItem.category === 'audio'"
                    class="flex w-full max-w-md flex-col items-center gap-4 rounded-2xl border border-slate-800 bg-slate-900 p-8"
                >
                    <Music class="h-16 w-16 text-amber-400" />
                    <span class="text-center font-medium text-white">{{
                        activePreviewItem.title
                    }}</span>
                    <audio controls class="w-full">
                        <source :src="activePreviewItem.url" type="audio/mp4" />
                        {{ t('modal.audio_unsupported') }}
                    </audio>
                </div>

                <!-- Linked People Pill Bar -->
                <div
                    v-if="
                        activePreviewItem.people &&
                        activePreviewItem.people.length > 0
                    "
                    class="mt-4 flex max-w-2xl flex-wrap items-center justify-center gap-2"
                >
                    <span class="text-xs font-medium text-slate-400">{{
                        t('media.tagged_people')
                    }}</span>
                    <button
                        v-for="p in activePreviewItem.people"
                        :key="p.id"
                        @click="
                            activePreviewItem = null;
                            emit('select-person', p.id);
                        "
                        class="inline-flex items-center gap-1.5 rounded-full border border-indigo-500/50 bg-indigo-600/30 px-3 py-1 text-xs font-semibold text-indigo-200 transition-colors hover:bg-indigo-600 hover:text-white"
                    >
                        <img
                            v-if="p.portrait_url"
                            :src="p.portrait_url"
                            class="h-4 w-4 rounded-full border border-white/30 object-cover"
                        />
                        <span>{{ p.name }}</span>
                    </button>
                </div>

                <div
                    class="mt-4 flex w-full items-center justify-between gap-3 border-t border-white/10 pt-4 text-sm text-slate-300"
                >
                    <div class="min-w-0">
                        <div class="max-w-lg truncate font-medium">
                            {{ activePreviewItem.title }}
                        </div>
                        <div
                            v-if="activePreviewItem.date"
                            class="mt-0.5 text-xs text-slate-400"
                        >
                            {{ activePreviewItem.date }}
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            v-if="getMediaNoteText(activePreviewItem)"
                            type="button"
                            @click.stop="activeMediaNote = activePreviewItem"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-amber-400/40 bg-amber-500/20 px-3.5 py-2 text-xs font-semibold text-amber-200 transition-colors hover:bg-amber-500/30"
                        >
                            <FileText class="h-4 w-4" />
                            {{ t('modal.view_note') }}
                        </button>
                        <a
                            :href="activePreviewItem.url"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-indigo-500"
                        >
                            <ExternalLink class="h-4 w-4" />
                            {{ t('media.open_original_file') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Media Note Modal -->
        <div
            v-if="activeMediaNote"
            @click="activeMediaNote = null"
            class="fixed inset-0 z-70 flex animate-in items-center justify-center bg-black/75 p-4 pt-[calc(1rem+env(safe-area-inset-top,0px))] pb-[calc(1rem+env(safe-area-inset-bottom,0px))] backdrop-blur-xs fade-in"
        >
            <div
                @click.stop
                class="flex max-h-[80dvh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900"
            >
                <div
                    class="flex items-start justify-between gap-3 border-b border-slate-200 bg-slate-50 px-5 py-4 dark:border-slate-800 dark:bg-slate-800/60"
                >
                    <div class="min-w-0 flex-1">
                        <div
                            class="flex items-center gap-1.5 text-xs font-bold tracking-wider text-amber-600 uppercase dark:text-amber-400"
                        >
                            <FileText class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ t('modal.media_note_title') }}</span>
                        </div>
                        <h3
                            class="mt-1 truncate text-sm font-bold text-slate-900 dark:text-white"
                            :title="activeMediaNote.title"
                        >
                            {{ activeMediaNote.title }}
                        </h3>
                        <p
                            v-if="activeMediaNote.date"
                            class="mt-0.5 text-xs text-slate-500 dark:text-slate-400"
                        >
                            {{ activeMediaNote.date }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="activeMediaNote = null"
                        class="shrink-0 cursor-pointer rounded-lg p-1.5 text-slate-500 transition-colors hover:bg-slate-200 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-700 dark:hover:text-white"
                        :aria-label="t('common.close')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="overflow-y-auto px-5 py-4">
                    <p
                        class="text-sm leading-relaxed break-words whitespace-pre-line text-slate-700 dark:text-slate-200"
                    >
                        {{ getMediaNoteText(activeMediaNote) }}
                    </p>
                </div>

                <div
                    class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-800/40"
                >
                    <button
                        type="button"
                        @click="activeMediaNote = null"
                        class="cursor-pointer rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-indigo-600 dark:bg-indigo-600 dark:hover:bg-indigo-500"
                    >
                        {{ t('common.close') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
