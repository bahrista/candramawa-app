<script setup>
import { computed, ref, watch } from 'vue';
import { parseDriveLink } from '../../lib/drive';

// "Add media" dialog: upload photos (stored where Media Storage says) or paste Google Drive links.
// Emits the chosen values: '/content-media/…' paths for uploads, Drive URLs for links.
const props = defineProps({
    open: Boolean,
    multiple: Boolean,
    max: { type: Number, default: 1 }, // how many values may still be added
    maxMb: { type: Number, default: 2 },
});
const emit = defineEmits(['close', 'pick']);

const tab = ref('upload');
const drive = ref('');
const busy = ref(false);
const error = ref('');

watch(() => props.open, (v) => {
    if (v) {
        tab.value = 'upload';
        drive.value = '';
        error.value = '';
    }
});

const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');

async function onFiles(e) {
    const files = [...e.target.files].slice(0, props.max);
    e.target.value = '';
    if (!files.length) return;
    busy.value = true;
    error.value = '';
    const urls = [];
    for (const file of files) {
        const body = new FormData();
        body.append('image', file);
        try {
            const res = await fetch('/content-media', { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                error.value = data?.errors?.image?.[0] ?? data?.message ?? `Upload failed (${res.status}).`;
                break;
            }
            urls.push(data.url);
        } catch {
            error.value = 'Upload failed. Check your connection and try again.';
            break;
        }
    }
    busy.value = false;
    if (urls.length) emit('pick', urls);
}

const driveLines = computed(() => drive.value.split(/\s+/).map((s) => s.trim()).filter(Boolean));
function useDrive() {
    const lines = driveLines.value.slice(0, props.max);
    if (!lines.length) return (error.value = 'Paste a Google Drive link first.');
    if (lines.some((l) => !parseDriveLink(l) || parseDriveLink(l).kind === 'upload')) return (error.value = 'One of the links is not a Google Drive file or folder link.');
    emit('pick', lines);
}
</script>

<template>
    <div v-if="open" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4" @click.self="emit('close')" @keydown.esc="emit('close')">
        <div role="dialog" aria-modal="true" aria-label="Add media" class="flex max-h-[90vh] w-full max-w-xl flex-col overflow-hidden rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 pt-4">
                <h2 class="pb-3 text-lg font-semibold">Add media</h2>
                <button type="button" class="mb-3 rounded px-2 text-2xl leading-none text-slate-500 hover:text-slate-900" aria-label="Close" @click="emit('close')">×</button>
            </div>
            <div class="flex gap-1 border-b border-slate-200 px-5" role="tablist">
                <button v-for="t in [['upload', 'Upload photo'], ['drive', 'Google Drive link']]" :key="t[0]" type="button" role="tab" :aria-selected="tab === t[0]" class="-mb-px border-b-2 px-3 py-2 text-sm font-medium" :class="tab === t[0] ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="tab = t[0]; error = ''">{{ t[1] }}</button>
            </div>
            <div class="min-h-[240px] space-y-3 overflow-auto px-5 py-4">
                <p v-if="error" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

                <div v-if="tab === 'upload'" class="grid place-items-center gap-3 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-10 text-center">
                    <p class="text-sm text-slate-700">{{ multiple && max > 1 ? `Choose up to ${max} photos from your computer.` : 'Choose a photo from your computer.' }}</p>
                    <label class="inline-flex cursor-pointer items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700" :class="busy && 'pointer-events-none opacity-60'">
                        Select {{ multiple && max > 1 ? 'files' : 'file' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :multiple="multiple && max > 1" @change="onFiles" />
                    </label>
                    <p class="text-xs text-slate-500">JPG, PNG or WebP, up to {{ maxMb }} MB each. For video, use a Google Drive link.</p>
                    <p v-if="busy" role="status" class="text-sm font-medium text-slate-700">Uploading…</p>
                </div>

                <div v-else class="space-y-3">
                    <div class="rounded-md bg-slate-50 px-3 py-2 text-xs leading-relaxed text-slate-600">In Google Drive open the file, choose <b>Share</b> and set access to <b>Anyone with the link</b>, then paste the link here. Use this for videos and large files.</div>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700">{{ multiple && max > 1 ? 'Google Drive links (one per line)' : 'Google Drive link' }}</span>
                        <textarea v-model="drive" :rows="multiple && max > 1 ? 4 : 2" placeholder="https://drive.google.com/file/d/…/view" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"></textarea>
                    </label>
                    <button type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700" @click="useDrive">Use link</button>
                </div>
            </div>
        </div>
    </div>
</template>
