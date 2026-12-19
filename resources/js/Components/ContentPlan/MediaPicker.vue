<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { parseDriveLink } from '../../lib/drive';

// "Add media" dialog: upload photos (stored where Media Storage says) or paste Google Drive links.
// Emits the chosen values: '/content-media/…' paths for uploads, Drive URLs for links.
const props = defineProps({
    open: Boolean,
    multiple: Boolean,
    max: { type: Number, default: 1 }, // how many values may still be added
    maxMb: { type: Number, default: 2 },
    // 'url': results are stored paths/links (content media). 'file': the caller wants File objects (logo, avatar, photos)
    // that it uploads itself; there the Upload tab only chooses a file and Drive links are not offered.
    mode: { type: String, default: 'url' },
    // The brand whose storage receives uploaded photos (content media). Required to upload in 'url' mode.
    brandId: { type: Number, default: null },
});
const emit = defineEmits(['close', 'pick', 'files']);
const fileMode = computed(() => props.mode === 'file');
// A brand can be set to Google Drive links only (Edit brand > Storage): no upload, no library.
const driveOnly = computed(() => !fileMode.value && props.brandId !== null && (usePage().props.brands ?? []).find((b) => b.id === props.brandId)?.media_upload === false);
const tabs = computed(() => driveOnly.value ? [['drive', 'Google Drive link']] : [['upload', 'Upload photo'], ['library', 'Media library'], ...(fileMode.value ? [] : [['drive', 'Google Drive link']])]);

const tab = ref('upload');
const drive = ref('');
const busy = ref(false);
const error = ref('');

// Media Library: the person's earlier uploads.
const items = ref([]);
const next = ref(1);
const loading = ref(false);
const loaded = ref(false);
const selected = ref([]);
const confirmId = ref(null);

async function loadLibrary(reset = false) {
    if (loading.value) return;
    if (reset) {
        items.value = [];
        next.value = 1;
        loaded.value = false;
    }
    if (!next.value) return;
    loading.value = true;
    try {
        const res = await fetch(`/content-media?page=${next.value}${props.brandId ? `&brand_id=${props.brandId}` : ''}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const data = await res.json();
        items.value.push(...data.items);
        next.value = data.next;
    } catch {
        error.value = 'The library could not be loaded.';
    }
    loading.value = false;
    loaded.value = true;
}

function setTab(t) {
    tab.value = t;
    error.value = '';
    if (t === 'library' && !loaded.value) loadLibrary(true);
}

const isSelected = (it) => selected.value.includes(it.url);
function choose(it) {
    if (isSelected(it)) selected.value = selected.value.filter((u) => u !== it.url);
    else if (props.multiple && props.max > 1) selected.value = [...selected.value, it.url].slice(0, props.max);
    else selected.value = [it.url];
}
async function useSelected() {
    if (!selected.value.length) return;
    if (!fileMode.value) return emit('pick', selected.value);
    // File mode: fetch the chosen library photos so the caller can upload them like a normal file.
    busy.value = true;
    try {
        const files = await Promise.all(selected.value.map(async (url) => {
            const blob = await (await fetch(url, { credentials: 'same-origin' })).blob();
            return new File([blob], url.split('/').pop(), { type: blob.type });
        }));
        emit('files', files);
    } catch {
        error.value = 'The photo could not be loaded.';
    }
    busy.value = false;
}

async function remove(it) {
    const res = await fetch(`/content-media/${it.id}`, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } });
    const data = await res.json().catch(() => ({}));
    confirmId.value = null;
    if (!res.ok) return (error.value = data.message ?? 'The photo could not be deleted.');
    items.value = items.value.filter((i) => i.id !== it.id);
    selected.value = selected.value.filter((u) => u !== it.url);
}

watch(() => props.open, (v) => {
    if (v) {
        tab.value = driveOnly.value ? 'drive' : 'upload';
        drive.value = '';
        error.value = '';
        selected.value = [];
        confirmId.value = null;
        loaded.value = false;
    }
});

const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');

async function onFiles(e) {
    const files = [...e.target.files].slice(0, props.max);
    e.target.value = '';
    if (!files.length) return;
    if (fileMode.value) return emit('files', files);
    if (!props.brandId) {
        error.value = 'Choose a brand first (Brief tab). Photos are stored in the brand\'s own storage.';
        return;
    }
    busy.value = true;
    error.value = '';
    const urls = [];
    for (const file of files) {
        const body = new FormData();
        body.append('image', file);
        body.append('brand_id', props.brandId);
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
        <div role="dialog" aria-modal="true" aria-label="Add media" class="flex max-h-[90vh] w-full max-w-xl flex-col overflow-hidden rounded-xl bg-surface shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 pt-4">
                <h2 class="pb-3 text-lg font-semibold">Add media</h2>
                <button type="button" class="mb-3 rounded px-2 text-2xl leading-none text-slate-500 hover:text-slate-900" aria-label="Close" @click="emit('close')">×</button>
            </div>
            <div class="flex gap-1 border-b border-slate-200 px-5" role="tablist">
                <button v-for="t in tabs" :key="t[0]" type="button" role="tab" :aria-selected="tab === t[0]" class="-mb-px border-b-2 px-3 py-2 text-sm font-medium" :class="tab === t[0] ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="setTab(t[0])">{{ t[1] }}</button>
            </div>
            <div class="min-h-[240px] space-y-3 overflow-auto px-5 py-4">
                <p v-if="error" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

                <div v-if="tab === 'upload'" class="grid place-items-center gap-3 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-10 text-center">
                    <p class="text-sm text-slate-700">{{ multiple && max > 1 ? `Choose up to ${max} photos from your computer.` : 'Choose a photo from your computer.' }}</p>
                    <label class="inline-flex cursor-pointer items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700" :class="busy && 'pointer-events-none opacity-60'">
                        Select {{ multiple && max > 1 ? 'files' : 'file' }}
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :multiple="multiple && max > 1" @change="onFiles" />
                    </label>
                    <p class="text-xs text-slate-500">JPG, PNG or WebP, up to {{ maxMb }} MB each.<template v-if="!fileMode"> For video, use a Google Drive link.</template></p>
                    <p v-if="busy" role="status" class="text-sm font-medium text-slate-700">Uploading…</p>
                </div>

                <div v-else-if="tab === 'library'">
                    <p v-if="loaded && !items.length" class="py-10 text-center text-sm text-slate-500">No photos yet. Photos you upload as content media appear here.</p>
                    <ul v-if="items.length" class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">
                        <li v-for="it in items" :key="it.id" class="group relative">
                            <button type="button" class="relative block aspect-square w-full overflow-hidden rounded-lg border-2 bg-slate-100" :class="isSelected(it) ? 'border-indigo-600 ring-2 ring-indigo-300' : 'border-slate-200 hover:border-slate-400'" :aria-pressed="isSelected(it)" :title="it.name" @click="choose(it)">
                                <img :src="it.url" alt="" class="size-full object-cover" loading="lazy" />
                                <span v-if="isSelected(it)" class="absolute right-1.5 top-1.5 grid size-5 place-items-center rounded-full bg-indigo-600 text-[11px] text-white">✓</span>
                            </button>
                            <button type="button" class="absolute bottom-1.5 left-1.5 rounded-full bg-surface/95 px-2 py-0.5 text-[11px] font-medium text-red-600 shadow hover:bg-red-50" @click.stop="confirmId = it.id">Delete</button>
                            <div v-if="confirmId === it.id" class="absolute inset-0 grid place-items-center rounded-lg bg-surface/95 p-2 text-center" role="alertdialog">
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold">Delete this photo?</p>
                                    <div class="flex justify-center gap-1.5">
                                        <button type="button" class="rounded-md bg-red-600 px-2.5 py-1 text-xs font-medium text-white" @click="remove(it)">Delete</button>
                                        <button type="button" class="rounded-md border border-slate-300 px-2.5 py-1 text-xs" @click="confirmId = null">Cancel</button>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ul>
                    <p v-if="loading" role="status" class="py-4 text-center text-sm text-slate-500">Loading…</p>
                    <div v-if="next && !loading" class="mt-3 text-center"><button type="button" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50" @click="loadLibrary()">Load more</button></div>
                    <div v-if="items.length" class="mt-4">
                        <button type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="!selected.length" @click="useSelected">Use selected{{ selected.length > 1 ? ` (${selected.length})` : '' }}</button>
                    </div>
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
