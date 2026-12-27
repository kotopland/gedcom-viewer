<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    RefreshCw,
    FolderArchive,
    Users,
    ShieldCheck,
    CheckCircle2,
    AlertCircle,
    UploadCloud,
    FileText,
    Sparkles,
    Download,
    Terminal,
    ChevronDown,
    ChevronUp,
    Copy,
    Check,
} from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';

const { t } = useLocale();

defineOptions({
    layout: AppLayout,
});

const isReimporting = ref(false);
const isUploading = ref(false);
const selectedFile = ref<File | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);

const isUploadingFaces = ref(false);
const selectedFacesFile = ref<File | null>(null);
const facesFileInputRef = ref<HTMLInputElement | null>(null);
const showFacesInstructions = ref(false);
const copySuccess = ref(false);

const statusMessage = ref<string | null>(null);
const errorMessage = ref<string | null>(null);

const onFileChange = (e: Event) => {
    const target = e.target as HTMLInputElement;

    if (target.files && target.files.length > 0) {
        selectedFile.value = target.files[0];
    } else {
        selectedFile.value = null;
    }
};

const onFacesFileChange = (e: Event) => {
    const target = e.target as HTMLInputElement;

    if (target.files && target.files.length > 0) {
        selectedFacesFile.value = target.files[0];
    } else {
        selectedFacesFile.value = null;
    }
};

const uploadGedcomFile = async () => {
    if (!selectedFile.value) {
        errorMessage.value = t('dashboard.err_select_ged');

        return;
    }

    isUploading.value = true;
    statusMessage.value = null;
    errorMessage.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);

        const res = await fetch('/api/gedcom/upload', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
        });

        if (res.status === 413) {
            errorMessage.value = t('dashboard.err_413');

            return;
        }

        const contentType = res.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {
            errorMessage.value = t('dashboard.err_server', {
                status: res.status,
                statusText: res.statusText,
            });

            return;
        }

        const json = await res.json();

        if (res.ok) {
            statusMessage.value = json.message || t('dashboard.ged_success');
            selectedFile.value = null;

            if (fileInputRef.value) {
                fileInputRef.value.value = '';
            }
        } else {
            errorMessage.value =
                json.message || json.error || t('dashboard.ged_failed');
        }
    } catch (e: any) {
        console.error('GEDCOM upload failed:', e);
        errorMessage.value = e.message || t('dashboard.ged_unexpected');
    } finally {
        isUploading.value = false;
    }
};

const uploadFacesFile = async () => {
    if (!selectedFacesFile.value) {
        errorMessage.value = t('dashboard.err_select_faces');

        return;
    }

    isUploadingFaces.value = true;
    statusMessage.value = null;
    errorMessage.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFacesFile.value);

        const res = await fetch('/api/gedcom/upload-faces', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
        });

        const json = await res.json();

        if (res.ok) {
            statusMessage.value = json.message || t('dashboard.faces_success');
            selectedFacesFile.value = null;

            if (facesFileInputRef.value) {
                facesFileInputRef.value.value = '';
            }
        } else {
            errorMessage.value =
                json.message || json.error || t('dashboard.faces_failed');
        }
    } catch (e: any) {
        console.error('Faces upload failed:', e);
        errorMessage.value = e.message || t('dashboard.faces_unexpected');
    } finally {
        isUploadingFaces.value = false;
    }
};

const copyCommand = (cmd: string) => {
    navigator.clipboard.writeText(cmd);
    copySuccess.value = true;
    setTimeout(() => {
        copySuccess.value = false;
    }, 2000);
};

const reimportArchive = async () => {
    if (!confirm(t('dashboard.reimport_confirm'))) {
        return;
    }

    isReimporting.value = true;
    statusMessage.value = null;
    errorMessage.value = null;

    try {
        const res = await fetch('/api/gedcom/reimport', { method: 'POST' });
        const json = await res.json();

        if (res.ok) {
            statusMessage.value =
                json.message || t('dashboard.reimport_success');
        } else {
            errorMessage.value = json.error || t('dashboard.reimport_failed');
        }
    } catch (e: any) {
        console.error('Reimport failed:', e);
        errorMessage.value = e.message || t('dashboard.reimport_unexpected');
    } finally {
        isReimporting.value = false;
    }
};
</script>

<template>
    <Head :title="t('dashboard.title')" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
        <!-- Header Title Banner -->
        <div
            class="flex flex-col justify-between gap-4 rounded-2xl border border-indigo-500/20 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 p-6 text-white shadow-xl md:flex-row md:items-center"
        >
            <div class="space-y-1">
                <div
                    class="inline-flex items-center gap-1.5 rounded-full border border-purple-500/30 bg-purple-500/20 px-2.5 py-0.5 text-xs font-semibold text-purple-300"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    {{ t('dashboard.badge') }}
                </div>
                <h1 class="text-2xl font-bold tracking-tight">
                    {{ t('dashboard.heading') }}
                </h1>
                <p class="text-xs text-slate-300">
                    {{ t('dashboard.subtitle') }}
                </p>
            </div>

            <div class="flex items-center gap-3">
                <Link
                    href="/admin/users"
                    class="inline-flex items-center gap-2 rounded-xl bg-purple-600 px-4 py-2.5 text-xs font-bold text-white shadow-md transition-all hover:bg-purple-500 active:scale-95"
                >
                    <Users class="h-4 w-4" />
                    {{ t('dashboard.manage_users') }}
                </Link>
                <Link
                    href="/gedcom"
                    class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white shadow-md transition-all hover:bg-indigo-500 active:scale-95"
                >
                    <FolderArchive class="h-4 w-4" />
                    {{ t('dashboard.view_tree') }}
                </Link>
            </div>
        </div>

        <!-- Status Alerts -->
        <div
            v-if="statusMessage"
            class="flex items-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 p-4 text-xs font-semibold text-emerald-600 dark:text-emerald-400"
        >
            <CheckCircle2 class="h-4 w-4 shrink-0" />
            <span>{{ statusMessage }}</span>
        </div>

        <div
            v-if="errorMessage"
            class="flex items-center gap-2 rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-xs font-semibold text-rose-600 dark:text-rose-400"
        >
            <AlertCircle class="h-4 w-4 shrink-0" />
            <span>{{ errorMessage }}</span>
        </div>

        <!-- Admin Actions Grid -->
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
            <!-- Upload Standalone .ged File (Preserve Media Cache) -->
            <div
                class="flex flex-col justify-between space-y-4 rounded-2xl border border-sidebar-border/70 bg-card p-6 shadow-sm"
            >
                <div class="space-y-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-500/20 bg-emerald-500/10 text-emerald-500"
                    >
                        <UploadCloud class="h-5 w-5" />
                    </div>
                    <div class="space-y-1">
                        <h2 class="text-base font-bold text-foreground">
                            {{ t('dashboard.upload_gedcom_title') }}
                        </h2>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            {{ t('dashboard.upload_gedcom_desc') }}
                        </p>
                    </div>

                    <div class="space-y-2 pt-2">
                        <label
                            class="block text-xs font-medium text-muted-foreground"
                            >{{ t('dashboard.select_ged_label') }}</label
                        >
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept=".ged,.gedcom,.txt"
                            @change="onFileChange"
                            class="block w-full cursor-pointer rounded-lg border border-sidebar-border bg-background p-1 text-xs text-muted-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-500/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-emerald-600 hover:file:bg-emerald-500/20"
                        />
                    </div>
                </div>

                <div class="border-t border-sidebar-border/50 pt-3">
                    <Button
                        @click="uploadGedcomFile"
                        :disabled="isUploading || !selectedFile"
                        class="h-10 w-full gap-2 bg-emerald-600 text-xs font-bold text-white shadow-md transition-all hover:bg-emerald-500 active:scale-98 disabled:opacity-50"
                    >
                        <RefreshCw
                            v-if="isUploading"
                            class="h-4 w-4 animate-spin"
                        />
                        <FileText v-else class="h-4 w-4" />
                        {{
                            isUploading
                                ? t('dashboard.uploading_ged')
                                : t('dashboard.upload_ged_btn')
                        }}
                    </Button>
                </div>
            </div>

            <!-- MacFamilyTree 11 Face Tags & Crops Card -->
            <div
                class="flex flex-col justify-between space-y-4 rounded-2xl border border-sidebar-border/70 bg-card p-6 shadow-sm"
            >
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div
                            class="flex h-10 w-10 items-center justify-center rounded-xl border border-amber-500/20 bg-amber-500/10 text-amber-500"
                        >
                            <Sparkles class="h-5 w-5" />
                        </div>
                        <a
                            href="/api/gedcom/download-face-script"
                            download="mft11_export_faces.py"
                            class="inline-flex items-center gap-1 rounded-lg bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-600 transition-colors hover:bg-amber-500/20 dark:text-amber-400"
                            :title="t('dashboard.download_script_title')"
                        >
                            <Download class="h-3.5 w-3.5" />
                            {{ t('dashboard.download_script') }}
                        </a>
                    </div>
                    <div class="space-y-1">
                        <h2 class="text-base font-bold text-foreground">
                            {{ t('dashboard.faces_title') }}
                        </h2>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            {{ t('dashboard.faces_desc') }}
                        </p>
                    </div>

                    <button
                        type="button"
                        @click="showFacesInstructions = !showFacesInstructions"
                        class="inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-amber-600 hover:underline dark:text-amber-400"
                    >
                        <Terminal class="h-3.5 w-3.5" />
                        <span>{{
                            showFacesInstructions
                                ? t('dashboard.hide_instructions')
                                : t('dashboard.view_instructions')
                        }}</span>
                        <ChevronUp
                            v-if="showFacesInstructions"
                            class="h-3.5 w-3.5"
                        />
                        <ChevronDown v-else class="h-3.5 w-3.5" />
                    </button>

                    <div
                        v-if="showFacesInstructions"
                        class="space-y-2 rounded-xl border border-sidebar-border bg-muted/70 p-3.5 text-xs text-muted-foreground"
                    >
                        <div class="text-[11px] font-semibold text-foreground">
                            {{ t('dashboard.mft_how_to') }}
                        </div>
                        <ol
                            class="list-inside list-decimal space-y-1 text-[11px] leading-relaxed"
                        >
                            <li>{{ t('dashboard.mft_step1') }}</li>
                            <li>{{ t('dashboard.mft_step2') }}</li>
                            <li>{{ t('dashboard.mft_step3') }}</li>
                        </ol>
                        <div
                            class="relative overflow-x-auto rounded-lg bg-slate-950 p-2.5 pr-8 font-mono text-[10px] text-slate-200"
                        >
                            <code
                                >python3 scripts/mft11_export_faces.py
                                ~/Documents/*.mftpkg/Database.sqlite
                                faces.json</code
                            >
                            <button
                                @click="
                                    copyCommand(
                                        'python3 scripts/mft11_export_faces.py ~/Documents/*.mftpkg/Database.sqlite faces.json',
                                    )
                                "
                                class="absolute top-1.5 right-1.5 rounded bg-slate-800 p-1 text-slate-300 transition-colors hover:bg-slate-700"
                                :title="t('dashboard.copy_command')"
                            >
                                <Check
                                    v-if="copySuccess"
                                    class="h-3.5 w-3.5 text-emerald-400"
                                />
                                <Copy v-else class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <p class="text-[10px] text-muted-foreground">
                            {{ t('dashboard.mft_upload_hint') }}
                        </p>
                    </div>

                    <div class="space-y-2 pt-1">
                        <label
                            class="block text-xs font-medium text-muted-foreground"
                            >{{ t('dashboard.select_faces_label') }}</label
                        >
                        <input
                            ref="facesFileInputRef"
                            type="file"
                            accept=".json"
                            @change="onFacesFileChange"
                            class="block w-full cursor-pointer rounded-lg border border-sidebar-border bg-background p-1 text-xs text-muted-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-amber-500/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-amber-600 hover:file:bg-amber-500/20"
                        />
                    </div>
                </div>

                <div class="border-t border-sidebar-border/50 pt-3">
                    <Button
                        @click="uploadFacesFile"
                        :disabled="isUploadingFaces || !selectedFacesFile"
                        class="h-10 w-full gap-2 bg-amber-600 text-xs font-bold text-white shadow-md transition-all hover:bg-amber-500 active:scale-98 disabled:opacity-50"
                    >
                        <RefreshCw
                            v-if="isUploadingFaces"
                            class="h-4 w-4 animate-spin"
                        />
                        <Sparkles v-else class="h-4 w-4" />
                        {{
                            isUploadingFaces
                                ? t('dashboard.uploading_faces')
                                : t('dashboard.upload_faces_btn')
                        }}
                    </Button>
                </div>
            </div>

            <!-- GEDCOM ZIP Re-import Admin Card -->
            <div
                class="flex flex-col justify-between space-y-4 rounded-2xl border border-sidebar-border/70 bg-card p-6 shadow-sm"
            >
                <div class="space-y-2">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-indigo-500/20 bg-indigo-500/10 text-indigo-500"
                    >
                        <FolderArchive class="h-5 w-5" />
                    </div>
                    <h2 class="text-base font-bold text-foreground">
                        {{ t('dashboard.reimport_title') }}
                    </h2>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        {{ t('dashboard.reimport_desc') }}
                    </p>
                </div>

                <div class="border-t border-sidebar-border/50 pt-2">
                    <Button
                        @click="reimportArchive"
                        :disabled="isReimporting"
                        class="h-10 w-full gap-2 bg-indigo-600 text-xs font-bold text-white shadow-md transition-all hover:bg-indigo-500 active:scale-98"
                    >
                        <RefreshCw
                            class="h-4 w-4"
                            :class="{ 'animate-spin': isReimporting }"
                        />
                        {{
                            isReimporting
                                ? t('dashboard.reimporting')
                                : t('dashboard.reimport_btn')
                        }}
                    </Button>
                </div>
            </div>

            <!-- User Verification Quick Card -->
            <div
                class="flex flex-col justify-between space-y-4 rounded-2xl border border-sidebar-border/70 bg-card p-6 shadow-sm"
            >
                <div class="space-y-2">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-purple-500/20 bg-purple-500/10 text-purple-500"
                    >
                        <Users class="h-5 w-5" />
                    </div>
                    <h2 class="text-base font-bold text-foreground">
                        {{ t('dashboard.users_card_title') }}
                    </h2>
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        {{ t('dashboard.users_card_desc') }}
                    </p>
                </div>

                <div class="border-t border-sidebar-border/50 pt-2">
                    <Link
                        href="/admin/users"
                        class="inline-flex h-10 w-full items-center justify-center gap-2 rounded-md bg-purple-600 text-xs font-bold text-white shadow-md transition-all hover:bg-purple-500 active:scale-98"
                    >
                        <Users class="h-4 w-4" />
                        {{ t('dashboard.open_users') }}
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
