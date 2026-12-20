<script setup>
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CopyButton from '../CopyButton.vue';
import StatusBadge from '../StatusBadge.vue';
import DriveMedia from './DriveMedia.vue';
import TypeIcon from './TypeIcon.vue';
import { captionWithTags, hashtagsOf, tagsText } from '../../lib/captions';
import { parseDriveLink } from '../../lib/drive';
import { isBlank } from '../../lib/forms';

// Everything the publisher needs in one place, read-only: copy the caption, download the files, post on time.
const props = defineProps({
    plan: { type: Object, required: true },
    brand: { type: Object, default: null },
    types: { type: Array, default: () => [] }, // chosen content types (registry entries)
    posts: { type: Object, default: () => ({}) },
    publisher: { type: Object, default: null },
    canEditLinks: { type: Boolean, default: false },
});

// Link to the live post per content type (filled in by the publisher after posting).
const urlOf = (key) => props.posts[key]?.published_url ?? props.plan.posts?.[key]?.published_url ?? '';
const links = reactive(Object.fromEntries(props.types.map((t) => [t.key, urlOf(t.key)])));
const linkErrors = reactive({});
const saving = ref(false);
const savingLinks = saving;
function saveLinks() {
    saving.value = true;
    router.put(`/content-plans/${props.plan.id}/published-links`, { links: { ...links } }, {
        preserveScroll: true,
        onError: (errs) => Object.assign(linkErrors, errs),
        onSuccess: () => Object.keys(linkErrors).forEach((k) => delete linkErrors[k]),
        onFinish: () => (saving.value = false),
    });
}

const filesOf = (key) => (props.posts[key]?.media_links ?? []).filter((m) => !isBlank(m)).map((url) => ({ url, link: parseDriveLink(url) }));

const hasCaption = (key) => !isBlank(props.posts[key]?.caption) || (props.posts[key]?.tags ?? []).length > 0;
const tagsOf = (key) => props.posts[key]?.tags ?? [];
const threadOf = (key) => (props.posts[key]?.thread ?? []).filter((e) => !isBlank(e.caption) || (e.media_links ?? []).some((m) => !isBlank(m)));
const entryFiles = (e) => (e.media_links ?? []).filter((m) => !isBlank(m)).map((url) => ({ url, link: parseDriveLink(url) }));
const variantsOf = (key) => (props.posts[key]?.variants ?? []).filter((v) => !isBlank(v));
const captionLength = (key) => (props.posts[key]?.caption ?? '').length;

// Opens every downloadable file. Browsers may allow only the first window: they then offer to allow pop-ups.
function downloadAll(key) {
    filesOf(key)
        .filter((f) => f.link?.downloadUrl)
        .forEach((f) => {
            const a = document.createElement('a');
            a.href = f.link.downloadUrl;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            document.body.appendChild(a);
            a.click();
            a.remove();
        });
}

// One content type at a time keeps the page short: a tab per type.
const current = ref(props.types[0]?.key ?? null);
const currentKey = computed(() => (props.types.some((t) => t.key === current.value) ? current.value : props.types[0]?.key ?? null));

const downloadable = computed(() => Object.fromEntries(props.types.map((t) => [t.key, filesOf(t.key).filter((f) => f.link?.downloadUrl).length])));
</script>

<template>
    <div class="space-y-6">
        <section class="rounded-lg border border-line bg-surface p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-medium">Publish kit</h2>
                    <p class="mt-1 text-sm text-slate-600">Everything needed to publish: copy the caption, download the files, then post at the scheduled time.</p>
                </div>
                <StatusBadge :status="plan.status" :label="plan.status_label" />
            </div>
            <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">Content</dt><dd class="font-medium">{{ plan.title }}<span v-if="brand" class="font-normal text-slate-500"> · {{ brand.name }}</span></dd></div>
                <div><dt class="text-slate-500">Publish at</dt><dd class="text-base font-semibold">{{ plan.publish_label ?? 'Not set' }}</dd></div>
                <div><dt class="text-slate-500">Publisher</dt><dd class="font-medium">{{ publisher?.name ?? 'Not assigned' }}</dd></div>
            </dl>
        </section>

        <p v-if="!types.length" class="rounded-lg border border-dashed border-slate-300 bg-surface px-4 py-10 text-center text-sm text-slate-500">No content types chosen yet.</p>

        <div v-if="types.length > 1" role="tablist" aria-label="Content type" class="flex flex-wrap gap-1.5">
            <button v-for="t in types" :key="t.key" type="button" role="tab" :aria-selected="currentKey === t.key" class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium transition" :class="currentKey === t.key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-surface text-slate-600 hover:bg-slate-50'" @click="current = t.key">
                <TypeIcon :icon="t.icon" :size="14" /> {{ t.full_label }}
            </button>
        </div>

        <section v-for="t in types" v-show="currentKey === t.key" :key="t.key" class="rounded-lg border border-line bg-surface p-5">
            <h3 class="mb-4 flex flex-wrap items-center gap-2 font-medium">
                <TypeIcon :icon="t.icon" :size="20" /> {{ t.full_label }}
                <span v-if="plan.publish_label" class="text-sm font-normal text-slate-500">· {{ plan.publish_label }}</span>
            </h3>

            <!-- files -->
            <div class="mb-5">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-medium text-slate-700">Files <span class="font-normal text-slate-400">({{ filesOf(t.key).length }})</span></span>
                    <button v-if="downloadable[t.key] > 1" type="button" class="rounded-md border border-slate-300 bg-surface px-2.5 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="downloadAll(t.key)">Download all ({{ downloadable[t.key] }})</button>
                </div>
                <ul v-if="filesOf(t.key).length" class="grid gap-3 sm:grid-cols-2">
                    <li v-for="(f, i) in filesOf(t.key)" :key="i" class="flex items-center gap-3 rounded-md border border-slate-200 p-2">
                        <div class="h-20 w-16 shrink-0 overflow-hidden rounded bg-slate-100">
                            <DriveMedia :url="f.url" :frame-fallback="false" />
                        </div>
                        <div class="min-w-0 flex-1 text-sm">
                            <div class="font-medium">{{ filesOf(t.key).length > 1 ? `File ${i + 1}` : 'File' }}<span v-if="f.link?.kind === 'folder'" class="ml-1 text-xs font-normal text-slate-500">(folder)</span></div>
                            <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
                                <a v-if="f.link?.downloadUrl" :href="f.link.downloadUrl" target="_blank" rel="noopener noreferrer" class="font-medium text-indigo-600 hover:underline">Download</a>
                                <a v-if="f.link" :href="f.link.openUrl" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline">{{ f.link.kind === 'folder' ? 'Open folder' : 'Open in Drive' }} ↗</a>
                                <span v-else class="text-xs text-red-600">Not a Google Drive link</span>
                            </div>
                        </div>
                    </li>
                </ul>
                <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">No files added yet.</p>
            </div>

            <template v-if="t.has_text">
            <!-- caption -->
            <div>
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-medium text-slate-700">Caption <span v-if="captionLength(t.key)" class="font-normal text-slate-400">({{ captionLength(t.key) }}/{{ t.caption_limit }})</span></span>
                    <CopyButton v-if="hasCaption(t.key)" :text="() => captionWithTags(posts[t.key])" label="Copy caption" />
                </div>
                <div v-if="!isBlank(posts[t.key]?.caption)" class="rounded-md border border-slate-200 bg-slate-50 p-3 text-sm">
                    <p class="whitespace-pre-wrap break-words">{{ posts[t.key].caption }}</p>
                </div>
                <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">{{ t.caption_required ? 'No caption yet.' : 'No caption (optional for this content type).' }}</p>
                <p v-if="hashtagsOf(posts[t.key]?.tags).length" class="mt-1 text-xs text-slate-500">Copy caption also adds the hashtags below.</p>
            </div>

            <!-- more caption texts to choose from (Meta Ads) -->
            <div v-if="variantsOf(t.key).length" class="mt-5">
                <span class="mb-2 block text-sm font-medium text-slate-700">Text options <span class="font-normal text-slate-400">({{ variantsOf(t.key).length }} more besides the caption)</span></span>
                <ol class="space-y-3">
                    <li v-for="(v, n) in variantsOf(t.key)" :key="n" class="rounded-md border border-slate-200 p-3 text-sm">
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium text-slate-700">Text {{ n + 2 }}</span>
                            <CopyButton :text="() => [v.trim(), hashtagsOf(tagsOf(t.key)).join(' ')].filter(Boolean).join('\n\n')" label="Copy text" />
                        </div>
                        <p class="whitespace-pre-wrap break-words">{{ v }}</p>
                    </li>
                </ol>
            </div>

            <!-- thread: the entries after the first post -->
            <div v-if="threadOf(t.key).length" class="mt-5">
                <span class="mb-2 block text-sm font-medium text-slate-700">Thread <span class="font-normal text-slate-400">({{ threadOf(t.key).length }} more after the first post)</span></span>
                <ol class="space-y-3">
                    <li v-for="(e, n) in threadOf(t.key)" :key="n" class="rounded-md border border-slate-200 p-3 text-sm">
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium text-slate-700">{{ n + 2 }}/{{ threadOf(t.key).length + 1 }}</span>
                            <CopyButton v-if="!isBlank(e.caption)" :text="() => e.caption" label="Copy text" />
                        </div>
                        <p v-if="!isBlank(e.caption)" class="whitespace-pre-wrap break-words">{{ e.caption }}</p>
                        <ul v-if="entryFiles(e).length" class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                            <li v-for="(f, i) in entryFiles(e)" :key="i" class="flex gap-2">
                                <span class="text-slate-500">File {{ i + 1 }}</span>
                                <a v-if="f.link?.downloadUrl" :href="f.link.downloadUrl" target="_blank" rel="noopener noreferrer" class="font-medium text-indigo-600 hover:underline">Download</a>
                                <a v-if="f.link" :href="f.link.openUrl" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline">Open in Drive ↗</a>
                                <span v-else class="text-xs text-red-600">Not a Google Drive link</span>
                            </li>
                        </ul>
                    </li>
                </ol>
            </div>

            <!-- hashtags and accounts to tag -->
            <div class="mt-5">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-medium text-slate-700">Hashtags &amp; tags <span class="font-normal text-slate-400">({{ tagsOf(t.key).length }})</span></span>
                    <div v-if="tagsOf(t.key).length" class="flex gap-2">
                        <CopyButton v-if="hashtagsOf(tagsOf(t.key)).length" :text="() => hashtagsOf(tagsOf(t.key)).join(' ')" label="Copy hashtags" />
                        <CopyButton :text="() => tagsText(posts[t.key])" label="Copy all tags" />
                    </div>
                </div>
                <ul v-if="tagsOf(t.key).length" class="flex flex-wrap gap-1.5 rounded-md border border-slate-200 bg-slate-50 p-3">
                    <li v-for="tag in tagsOf(t.key)" :key="tag" class="rounded-full px-2.5 py-0.5 text-sm" :class="tag.startsWith('@') ? 'bg-violet-50 text-violet-700' : 'bg-blue-50 text-blue-700'">{{ tag }}</li>
                </ul>
                <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">No hashtags or accounts to tag yet.</p>
            </div>

            </template>

            <!-- link to the live post -->
            <div v-if="canEditLinks || urlOf(t.key)" class="mt-5">
                <label class="mb-2 block text-sm font-medium text-slate-700" :for="`pub-${t.key}`">Published link</label>
                <template v-if="canEditLinks">
                    <input :id="`pub-${t.key}`" v-model="links[t.key]" type="url" inputmode="url" placeholder="https://…" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" />
                    <p v-if="linkErrors[`links.${t.key}`]" class="mt-1 text-xs text-red-600">{{ linkErrors[`links.${t.key}`] }}</p>
                </template>
                <a v-else :href="urlOf(t.key)" target="_blank" rel="noopener noreferrer" class="break-all text-sm font-medium text-indigo-600 hover:underline">{{ urlOf(t.key) }} ↗</a>
            </div>

            <!-- note -->
            <div class="mt-5">
                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-medium text-slate-700">Note</span>
                    <CopyButton v-if="!isBlank(posts[t.key]?.note)" :text="() => posts[t.key].note" label="Copy note" />
                </div>
                <p v-if="!isBlank(posts[t.key]?.note)" class="whitespace-pre-wrap break-words rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ posts[t.key].note }}</p>
                <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">No note.</p>
            </div>
        </section>

        <div v-if="canEditLinks && types.length" class="flex justify-end">
            <button type="button" class="rounded-md bg-btn-strong px-4 py-2 text-sm font-medium text-white hover:bg-btn disabled:opacity-50" :disabled="savingLinks" @click="saveLinks">Save published links</button>
        </div>
    </div>
</template>
