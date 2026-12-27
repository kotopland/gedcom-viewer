<script setup lang="ts">
import { Form, Head, useForm } from '@inertiajs/vue3';
import { Key, Mail, ShieldCheck } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useLocale } from '@/composables/useLocale';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

const { t } = useLocale();

defineOptions({
    layout: {
        title: 'auth.login_layout_title',
        description: 'auth.login_layout_desc',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const mode = ref<'magic' | 'password'>('magic');

const magicForm = useForm({
    email: '',
    remember: true,
});

const sendMagicLink = () => {
    magicForm.post('/login/magic-link', {
        onSuccess: () => {
            magicForm.reset('email');
        },
    });
};
</script>

<template>
    <Head :title="t('auth.sign_in')" />

    <div class="space-y-6">
        <div class="flex justify-end">
            <LocaleSwitcher />
        </div>
        <!-- Status Flash Banner -->
        <div
            v-if="status"
            class="animate-in rounded-2xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-center text-xs font-semibold text-emerald-600 fade-in dark:text-emerald-400"
        >
            {{ status }}
        </div>

        <!-- Mode Toggle Pill -->
        <div
            class="flex items-center rounded-2xl border border-slate-200 bg-slate-100 p-1 text-xs font-bold dark:border-slate-700 dark:bg-slate-800"
        >
            <button
                type="button"
                @click="mode = 'magic'"
                class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl py-2 transition-all"
                :class="
                    mode === 'magic'
                        ? 'bg-indigo-600 text-white shadow-md'
                        : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                "
            >
                <Mail class="h-4 w-4" />
                <span>{{ t('auth.send_magic_link') }}</span>
            </button>
            <button
                type="button"
                @click="mode = 'password'"
                class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl py-2 transition-all"
                :class="
                    mode === 'password'
                        ? 'bg-indigo-600 text-white shadow-md'
                        : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'
                "
            >
                <Key class="h-4 w-4" />
                <span>{{ t('auth.superuser_password_tab') }}</span>
            </button>
        </div>

        <!-- Magic Link Form (Default for Normal Users) -->
        <form
            v-if="mode === 'magic'"
            @submit.prevent="sendMagicLink"
            class="animate-in space-y-4 duration-150 fade-in"
        >
            <div class="space-y-1.5">
                <Label for="magic-email">{{ t('auth.email') }}</Label>
                <Input
                    id="magic-email"
                    v-model="magicForm.email"
                    type="email"
                    required
                    autofocus
                    autocomplete="email"
                    :placeholder="t('auth.email_placeholder')"
                />
                <InputError :message="magicForm.errors.email" />
            </div>

            <div class="flex items-center justify-between py-1">
                <Label
                    for="magic-remember"
                    class="flex cursor-pointer items-center space-x-2.5 text-xs font-semibold text-slate-700 dark:text-slate-300"
                >
                    <Checkbox
                        id="magic-remember"
                        v-model:checked="magicForm.remember"
                    />
                    <span>{{ t('auth.remember_me') }}</span>
                </Label>
            </div>

            <p
                class="text-[11px] leading-relaxed text-slate-500 dark:text-slate-400"
            >
                {{ t('auth.magic_link_desc') }}
            </p>

            <Button
                type="submit"
                class="w-full cursor-pointer font-bold"
                :disabled="magicForm.processing"
            >
                <Spinner v-if="magicForm.processing" />
                <Mail class="mr-2 h-4 w-4" />
                {{ t('auth.send_magic_link_btn') }}
            </Button>
        </form>

        <!-- Superuser Password Form -->
        <div v-else class="animate-in space-y-6 duration-150 fade-in">
            <PasskeyVerify />

            <Form
                v-bind="store.form()"
                :reset-on-success="['password']"
                v-slot="{ errors, processing }"
                class="flex flex-col gap-6"
            >
                <div class="grid gap-6">
                    <div class="grid gap-2">
                        <Label for="email">{{
                            t('auth.superuser_email')
                        }}</Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autofocus
                            :tabindex="1"
                            autocomplete="email"
                            :placeholder="t('auth.admin_email_placeholder')"
                        />
                        <InputError :message="errors.email" />
                    </div>

                    <div class="grid gap-2">
                        <div class="flex items-center justify-between">
                            <Label for="password">{{
                                t('auth.password')
                            }}</Label>
                            <TextLink
                                v-if="canResetPassword"
                                :href="request()"
                                class="text-sm"
                                :tabindex="5"
                            >
                                {{ t('auth.forgot_password') }}
                            </TextLink>
                        </div>
                        <PasswordInput
                            id="password"
                            name="password"
                            required
                            :tabindex="2"
                            autocomplete="current-password"
                            :placeholder="t('auth.password')"
                        />
                        <InputError :message="errors.password" />
                    </div>

                    <div class="flex items-center justify-between">
                        <Label
                            for="remember"
                            class="flex items-center space-x-3"
                        >
                            <Checkbox
                                id="remember"
                                name="remember"
                                :tabindex="3"
                            />
                            <span>{{ t('auth.remember_me') }}</span>
                        </Label>
                    </div>

                    <Button
                        type="submit"
                        class="mt-2 w-full"
                        :tabindex="4"
                        :disabled="processing"
                    >
                        <Spinner v-if="processing" />
                        <ShieldCheck class="mr-2 h-4 w-4" />
                        {{ t('auth.sign_in_as_superuser') }}
                    </Button>
                </div>
            </Form>
        </div>

        <div
            class="border-t border-slate-200 pt-4 text-center text-sm text-slate-500 dark:border-slate-800 dark:text-slate-400"
        >
            {{ t('auth.no_account') }}
            <TextLink :href="register()" :tabindex="5">{{
                t('auth.sign_up')
            }}</TextLink>
        </div>
    </div>
</template>
