<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { CircleAlert, FileUp, Pause, Play, Trash2, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ProgressBar from '@/components/ProgressBar.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    discardUpload,
    formatBytes,
    formatDuration,
    useChunkedUpload,
} from '@/composables/useChunkedUpload';
import { store as startUpload } from '@/routes/manage/modules/material-uploads';

// Uploads one PDF or video into a module with the resumable chunked upload
// (ADR-0009). The file is attached as soon as the last chunk arrives; a
// video then gets transcoded in the background.
const props = defineProps<{
    moduleId: number;
    maxSize: number;
    unfinishedUploads: {
        id: string;
        filename: string;
        size: number;
        received_percent: number;
    }[];
}>();

const ACCEPTED = /\.(pdf|mp4|m4v|mov)$/i;

const {
    phase,
    file,
    upload,
    error,
    notice,
    bytesDone,
    bytesTotal,
    uploadPercent,
    speed,
    secondsLeft,
    isBusy,
    choose,
    start,
    pause,
    discard,
    reset,
} = useChunkedUpload({
    startUrl: () => startUpload.url(props.moduleId),
    accept: (selected) =>
        ACCEPTED.test(selected.name)
            ? selected.size > props.maxSize
                ? `A fájl legfeljebb ${formatBytes(props.maxSize)} lehet.`
                : null
            : 'Csak PDF- vagy videófájl (MP4, M4V, MOV) tölthető fel.',
    missingFileMessage: 'Először válasszon ki egy PDF- vagy videófájlt.',
});

const dragging = ref(false);
const canChoose = computed(() => !isBusy.value && phase.value !== 'paused');

function pick(selected: File | null): void {
    if (!selected || !canChoose.value) {
        return;
    }

    reset();
    choose(selected);

    // Start right away: picking the file is the user's intent to upload it.
    if (file.value) {
        start();
    }
}

function onFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    pick(target.files?.[0] ?? null);
    target.value = '';
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    pick(event.dataTransfer?.files[0] ?? null);
}

async function cancel(): Promise<void> {
    await discard();
    router.reload({ only: ['unfinishedUploads'] });
}

async function discardOld(id: string): Promise<void> {
    try {
        await discardUpload(id);
    } finally {
        router.reload({ only: ['unfinishedUploads'] });
    }
}

watch(phase, (value) => {
    if (value === 'completed') {
        toast.success(
            `${upload.value?.material?.title ?? 'A tananyag'} feltöltve.`,
        );
        reset();
        router.reload({ only: ['materials', 'unfinishedUploads'] });
    }
});

const statusText = computed(() => {
    switch (phase.value) {
        case 'starting':
            return 'Feltöltés előkészítése…';
        case 'uploading':
            return 'Feltöltés folyamatban';
        case 'paused':
            return error.value
                ? 'A feltöltés megszakadt'
                : 'A feltöltés szüneteltetve';
        case 'finalizing':
        case 'processing':
            return 'Tananyag hozzáadása…';
        case 'failed':
            return 'A feltöltés sikertelen';
        default:
            return '';
    }
});

const detail = computed(() => {
    const parts = [
        `${formatBytes(bytesDone.value)} / ${formatBytes(bytesTotal.value)}`,
    ];

    if (phase.value === 'uploading' && speed.value > 0) {
        parts.push(`${formatBytes(speed.value)}/s`);
    }

    if (phase.value === 'uploading' && secondsLeft.value !== null) {
        parts.push(`még kb. ${formatDuration(secondsLeft.value)}`);
    }

    return parts.join(' · ');
});
</script>

<template>
    <div class="grid gap-3">
        <label
            :for="`material-file-${moduleId}`"
            :class="[
                'flex min-h-28 flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed px-6 py-6 text-center transition-colors',
                canChoose
                    ? 'cursor-pointer hover:border-primary hover:bg-primary-subtle'
                    : 'cursor-not-allowed opacity-60',
                dragging
                    ? 'border-primary bg-primary-subtle'
                    : 'border-border-strong',
            ]"
            @dragenter.prevent="dragging = canChoose"
            @dragover.prevent="dragging = canChoose"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <FileUp class="size-6 text-subtle" aria-hidden="true" />
            <span class="text-sm font-medium"
                >Húzzon ide egy PDF- vagy videófájlt, vagy kattintson a
                tallózáshoz</span
            >
            <span class="text-xs text-muted-foreground"
                >PDF, MP4, M4V vagy MOV, legfeljebb {{ formatBytes(maxSize) }}.
                A tananyag a modul végére kerül.</span
            >
            <input
                :id="`material-file-${moduleId}`"
                type="file"
                accept=".pdf,.mp4,.m4v,.mov,application/pdf,video/mp4,video/quicktime"
                class="sr-only"
                :disabled="!canChoose"
                @change="onFileChange"
            />
        </label>

        <Alert v-if="error && phase === 'idle'" variant="destructive">
            <CircleAlert />
            <AlertDescription>{{ error }}</AlertDescription>
        </Alert>

        <div
            v-if="phase !== 'idle' && file"
            class="grid gap-2 rounded-md border border-border bg-bg-subtle p-4"
        >
            <div
                class="flex flex-wrap items-baseline justify-between gap-2"
                aria-live="polite"
            >
                <p class="min-w-0 truncate text-sm font-semibold">
                    {{ file.name }}
                </p>
                <p class="text-sm tabular-nums">
                    {{ statusText }} ·
                    {{
                        uploadPercent.toLocaleString('hu-HU', {
                            maximumFractionDigits: 1,
                        })
                    }}
                    %
                </p>
            </div>
            <ProgressBar
                :value="uploadPercent"
                :label="`${file.name} feltöltése`"
                :tone="
                    phase === 'failed'
                        ? 'danger'
                        : phase === 'paused'
                          ? 'warning'
                          : 'primary'
                "
            />
            <p class="text-xs text-muted-foreground tabular-nums">
                {{ detail }}
            </p>
            <p v-if="notice" class="text-xs text-muted-foreground">
                {{ notice }}
            </p>
            <Alert
                v-if="error"
                :variant="phase === 'paused' ? 'warning' : 'destructive'"
            >
                <CircleAlert />
                <AlertDescription>
                    {{ error }}
                    <template v-if="phase === 'paused'">
                        A már feltöltött részek megmaradnak.</template
                    >
                </AlertDescription>
            </Alert>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="phase === 'uploading'"
                    variant="outline"
                    size="sm"
                    @click="pause"
                    ><Pause /> Feltöltés szüneteltetése</Button
                >
                <Button v-if="phase === 'paused'" size="sm" @click="start()"
                    ><Play /> Feltöltés folytatása</Button
                >
                <Button
                    v-if="['uploading', 'paused'].includes(phase)"
                    variant="ghost"
                    size="sm"
                    @click="cancel"
                    ><X /> Feltöltés megszakítása</Button
                >
                <Button
                    v-if="phase === 'failed'"
                    variant="outline"
                    size="sm"
                    @click="reset"
                    >Másik fájl választása</Button
                >
            </div>
        </div>

        <div
            v-if="unfinishedUploads.length > 0 && phase === 'idle'"
            class="grid gap-2 rounded-md border border-border p-3"
        >
            <p class="text-sm font-medium">Félbehagyott feltöltések</p>
            <p class="text-xs text-muted-foreground">
                A folytatáshoz válassza ki újra ugyanazt a fájlt: csak a hiányzó
                részek mennek fel.
            </p>
            <ul class="grid gap-1">
                <li
                    v-for="pending in unfinishedUploads"
                    :key="pending.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
                >
                    <span class="min-w-0 flex-1 truncate">{{
                        pending.filename
                    }}</span>
                    <span class="text-xs text-muted-foreground tabular-nums"
                        >{{ formatBytes(pending.size) }},
                        {{ pending.received_percent }} % feltöltve</span
                    >
                    <Button
                        variant="ghost"
                        size="sm"
                        @click="discardOld(pending.id)"
                        ><Trash2 /> Eldobás</Button
                    >
                </li>
            </ul>
        </div>
    </div>
</template>
