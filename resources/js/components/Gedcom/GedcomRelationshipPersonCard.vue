<script setup lang="ts">
import { Calendar, User } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

import { useLocale } from '@/composables/useLocale';

export interface RelationshipPerson {
    id: string;
    name: string;
    given_name?: string;
    surname?: string;
    sex?: string;
    birth_date?: string | null;
    birth_year?: number | null;
    birth_place?: string | null;
    death_date?: string | null;
    death_year?: number | null;
    death_place?: string | null;
    primary_media?: {
        url?: string;
        portrait_url?: string;
    } | null;
    portrait_url?: string | null;
}

const props = withDefaults(
    defineProps<{
        person: RelationshipPerson;
        role?: 'ancestor' | 'personA' | 'personB' | 'normal';
        badge?: string | null;
        relationLabel?: string | null;
    }>(),
    {
        role: 'normal',
        badge: null,
        relationLabel: null,
    },
);

const emit = defineEmits<{
    (e: 'select', id: string): void;
}>();

const { t } = useLocale();
const imageFailed = ref(false);

const avatarUrl = computed(
    () =>
        props.person.portrait_url ||
        props.person.primary_media?.portrait_url ||
        props.person.primary_media?.url ||
        null,
);

watch(avatarUrl, () => {
    imageFailed.value = false;
});

const birthText = computed(() => {
    if (props.person.birth_date) {
        return props.person.birth_date;
    }

    if (props.person.birth_year) {
        return String(props.person.birth_year);
    }

    return '?';
});

const deathText = computed(() => {
    if (props.person.death_date) {
        return props.person.death_date;
    }

    if (props.person.death_year) {
        return String(props.person.death_year);
    }

    return null;
});

const cardClasses = computed(() => {
    switch (props.role) {
        case 'ancestor':
            return 'border-amber-400/80 bg-amber-50/90 shadow-md ring-2 ring-amber-400/20 hover:border-amber-500 dark:border-amber-500/60 dark:bg-amber-950/30';
        case 'personA':
            return 'border-indigo-500 bg-indigo-50/90 shadow-md ring-2 ring-indigo-500/20 hover:border-indigo-600 dark:border-indigo-500/70 dark:bg-indigo-950/40';
        case 'personB':
            return 'border-emerald-500 bg-emerald-50/90 shadow-md ring-2 ring-emerald-500/20 hover:border-emerald-600 dark:border-emerald-500/70 dark:bg-emerald-950/40';
        default:
            return 'border-slate-200 bg-white shadow-xs hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-800/90 dark:hover:border-indigo-600/60';
    }
});

const avatarBorderClasses = computed(() => {
    if (props.role === 'ancestor') {
        return 'border-amber-400 dark:border-amber-500';
    }

    if (props.role === 'personA') {
        return 'border-indigo-500';
    }

    if (props.role === 'personB') {
        return 'border-emerald-500';
    }

    if (props.person.sex === 'M') {
        return 'border-blue-400/70 dark:border-blue-500/60';
    }

    if (props.person.sex === 'F') {
        return 'border-pink-400/70 dark:border-pink-500/60';
    }

    return 'border-slate-300 dark:border-slate-600';
});

const badgeClasses = computed(() => {
    switch (props.role) {
        case 'ancestor':
            return 'bg-amber-500 text-white';
        case 'personA':
            return 'bg-indigo-600 text-white';
        case 'personB':
            return 'bg-emerald-600 text-white';
        default:
            return 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200';
    }
});
</script>

<template>
    <button
        type="button"
        @click="emit('select', person.id)"
        class="group relative flex w-full max-w-xs cursor-pointer items-center gap-3 rounded-2xl border p-3 text-left transition-all duration-150 hover:-translate-y-0.5 hover:shadow-lg"
        :class="cardClasses"
    >
        <span
            v-if="badge"
            class="absolute -top-2.5 left-3 rounded-full px-2 py-0.5 text-[9px] font-extrabold tracking-wider uppercase shadow-xs"
            :class="badgeClasses"
        >
            {{ badge }}
        </span>

        <!-- Profile Picture -->
        <div class="relative shrink-0">
            <img
                v-if="avatarUrl && !imageFailed"
                :src="avatarUrl"
                :alt="person.name"
                @error="imageFailed = true"
                class="h-14 w-14 rounded-full border-2 bg-slate-100 object-cover shadow-xs dark:bg-slate-900"
                :class="avatarBorderClasses"
            />
            <div
                v-else
                class="flex h-14 w-14 items-center justify-center rounded-full border-2 bg-slate-100 text-slate-400 shadow-xs dark:bg-slate-900 dark:text-slate-500"
                :class="avatarBorderClasses"
            >
                <User class="h-7 w-7" />
            </div>
        </div>

        <!-- Name & Vital Dates -->
        <div class="min-w-0 flex-1">
            <p
                class="truncate text-sm font-extrabold text-slate-900 transition-colors group-hover:text-indigo-600 dark:text-white dark:group-hover:text-indigo-300"
            >
                {{ person.name }}
            </p>
            <div
                class="mt-1 flex items-start gap-1 text-[11px] leading-snug text-slate-600 dark:text-slate-300"
            >
                <Calendar
                    class="mt-0.5 h-3 w-3 shrink-0 text-slate-400 dark:text-slate-500"
                />
                <div class="min-w-0">
                    <span class="block truncate"
                        ><span
                            class="font-semibold text-slate-500 dark:text-slate-400"
                            >{{ t('common.born_short') }}</span
                        >
                        {{ birthText }}</span
                    >
                    <span class="block truncate"
                        ><span
                            class="font-semibold text-slate-500 dark:text-slate-400"
                            >{{ t('common.died_short') }}</span
                        >
                        {{ deathText || '—' }}</span
                    >
                </div>
            </div>
            <p
                v-if="relationLabel"
                class="mt-1 text-[10px] font-bold tracking-wide text-indigo-600 uppercase dark:text-indigo-400"
            >
                {{ relationLabel }}
            </p>
        </div>
    </button>
</template>
