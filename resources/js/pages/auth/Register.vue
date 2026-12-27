<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Sparkles, Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/composables/useLocale';
import { login } from '@/routes';
import { store } from '@/routes/register';

const { t } = useLocale();

defineOptions({
    layout: {
        title: 'auth.register_layout_title',
        description: 'auth.register_layout_desc',
    },
});
</script>

<template>
    <Head :title="t('auth.register_title')" />

    <Form
        v-bind="store.form()"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <!-- Informational Banner -->
            <div
                class="flex items-start gap-2.5 rounded-2xl border border-indigo-500/20 bg-indigo-500/10 p-3 text-xs font-semibold text-indigo-600 dark:text-indigo-400"
            >
                <Sparkles class="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" />
                <span class="leading-relaxed">
                    {{ t('auth.register_banner') }}
                </span>
            </div>

            <div class="grid gap-2">
                <Label for="name">{{ t('auth.full_name') }}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    :placeholder="t('auth.full_name')"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ t('auth.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    :placeholder="t('auth.email_placeholder')"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full cursor-pointer font-bold"
                tabindex="3"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                <Mail class="mr-2 h-4 w-4" />
                {{ t('auth.create_passwordless') }}
            </Button>
        </div>

        <div
            class="border-t border-slate-200 pt-4 text-center text-sm text-muted-foreground dark:border-slate-800"
        >
            {{ t('auth.already_registered') }}
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="4"
            >
                {{ t('auth.sign_in') }}
            </TextLink>
        </div>
    </Form>
</template>
