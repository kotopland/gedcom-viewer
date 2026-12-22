<script setup lang="ts">
import { useLocale } from '@/composables/useLocale';

const { locale, setLocale, t } = useLocale();
</script>

<template>
    <div
        class="inline-flex items-center rounded-xl border border-slate-300/80 bg-slate-200/80 p-0.5 text-[11px] font-extrabold dark:border-slate-700/60 dark:bg-slate-800"
        role="group"
        :aria-label="t('common.language')"
    >
        <button
            type="button"
            @click="setLocale('nb')"
            class="cursor-pointer rounded-lg px-2 py-1 transition-colors"
            :class="
                locale === 'nb'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
            "
            title="Norsk (Bokmål)"
        >
            NO
        </button>
        <button
            type="button"
            @click="setLocale('en')"
            class="cursor-pointer rounded-lg px-2 py-1 transition-colors"
            :class="
                locale === 'en'
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
            "
            title="English"
        >
            EN
        </button>
    </div>
</template>
