import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name.startsWith('Gedcom/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will set the active UI locale on page load...
initializeLocale();

// This will listen for flash toast data from the server...
initializeFlashToast();

router.on('navigate', (event: any) => {
    const newVersion = event.detail.page.version;
    const cachedVersion = localStorage.getItem('app_asset_version');

    if (newVersion && cachedVersion && cachedVersion !== newVersion) {
        localStorage.setItem('app_asset_version', newVersion);
        window.location.reload();
    } else if (newVersion) {
        localStorage.setItem('app_asset_version', newVersion);
    }
});
