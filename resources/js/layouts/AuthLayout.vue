<script setup lang="ts">
import { useLocale } from '@/composables/useLocale';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

const { t } = useLocale();

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <AuthLayout :title="t(title)" :description="t(description)">
        <slot />
    </AuthLayout>
</template>
