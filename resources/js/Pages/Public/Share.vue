<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import BrandLogo from '../../Components/BrandLogo.vue';
import CopyButton from '../../Components/CopyButton.vue';
import ContentPreview from '../../Components/ContentPlan/ContentPreview.vue';
import PlatformIcon from '../../Components/ContentPlan/PlatformIcon.vue';
import TypeIcon from '../../Components/ContentPlan/TypeIcon.vue';
import { captionWithTags, tagsText } from '../../lib/captions';
import { parseDriveLink } from '../../lib/drive';
import { isBlank } from '../../lib/forms';

// Public, read-only page (no login): live preview, download media, copy caption.
const props = defineProps({
    title: String,
    brand: Object,
    publishLabel: { type: String, default: null },
    publishAt: { type: String, default: '' },
    types: { type: Array, default: () => [] },
    posts: { type: Object, default: () => ({}) },
});

const activeKey = ref(props.types[0]?.key ?? null);
const active = computed(() => props.types.find((t) => t.key === activeKey.value) ?? null);
const post = computed(() => (active.value ? props.posts[active.value.key] : null));

const platforms = computed(() => {
    const seen = new Map();
    for (const t of props.types) if (!seen.has(t.platform)) seen.set(t.platform, { key: t.platform, label: t.platform_label });
    return [...seen.values()];
});
const ofPlatform = computed(() => props.types.filter((t) => t.platform === active.value?.platform));
const pickPlatform = (key) => (activeKey.value = props.types.find((t) => t.platform === key).key);

const toFile = (url) => ({ url, link: parseDriveLink(url) });
const downloadHref = (f) => (f.link?.kind === 'upload' ? `${f.url}?download=1` : f.link?.downloadUrl ?? null);
const files = computed(() => (post.value?.media_links ?? []).filter((m) => !isBlank(m)).map(toFile));
const threadFiles = computed(() => (post.value?.thread ?? []).flatMap((e) => (e.media_links ?? []).filter((m) => !isBlank(m)).map(toFile)));
const allFiles = computed(() => [...files.value, ...threadFiles.value]);
const downloadable = computed(() => allFiles.value.filter((f) => downloadHref(f)));
const variants = computed(() => (post.value?.variants ?? []).filter((v) => !isBlank(v)));
const withHashtags = (text) => captionWithTags({ caption: text, tags: post.value?.tags ?? [] });
const hasCaption = computed(() => !isBlank(post.value?.caption) || (post.value?.tags ?? []).length > 0);

// Opens every downloadable file. Browsers may allow only the first window: they then offer to allow pop-ups.
function downloadAll() {
    downloadable.value.forEach((f) => {
        const a = document.createElement('a');
        a.href = downloadHref(f);
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        a.download = '';
        document.body.appendChild(a);
        a.click();
        a.remove();
    });
}
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen">
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-4">
                <BrandLogo :name="brand.name" :color="brand.color" :size="40" round />
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-semibold">{{ title }}</h1>
                    <p class="truncate text-sm text-slate-500">{{ brand.name }}<template v-if="publishLabel"> · Publish {{ publishLabel }}</template></p>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-6">
            <p v-if="!active" class="rounded-lg border border-dashed border-slate-300 bg-surface px-4 py-10 text-center text-sm text-slate-500">Nothing to show yet.</p>

            <template v-else>
                <div v-if="platforms.length > 1" role="tablist" aria-label="Platform" class="mb-2 flex flex-wrap gap-1.5">
                    <button v-for="p in platforms" :key="p.key" type="button" role="tab" :aria-selected="active.platform === p.key" class="flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold transition" :class="active.platform === p.key ? 'bg-btn text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'" @click="pickPlatform(p.key)">
                        <PlatformIcon :platform="p.key" :size="14" /> {{ p.label }}
                    </button>
                </div>
                <div role="tablist" aria-label="Content type" class="mb-5 flex flex-wrap gap-1.5">
                    <button v-for="t in ofPlatform" :key="t.key" type="button" role="tab" :aria-selected="activeKey === t.key" class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition" :class="activeKey === t.key ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-surface text-slate-600 hover:bg-slate-50'" @click="activeKey = t.key">
                        <TypeIcon :icon="t.icon" :size="14" /> {{ t.label }}
                    </button>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="rounded-lg border border-line bg-surface p-4">
                        <h2 class="mb-3 font-medium">Live preview</h2>
                        <ContentPreview :key="active.key" :type="active" :brand="brand" :media="post?.media_links ?? []" :caption="post?.caption ?? ''" :tags="post?.tags ?? []" :variants="post?.variants ?? []" :thread="post?.thread ?? []" :publish-at="publishAt" />
                    </section>

                    <div class="space-y-6">
                        <section class="rounded-lg border border-line bg-surface p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="font-medium">Media <span class="font-normal text-slate-400">({{ allFiles.length }})</span></h2>
                                <button v-if="downloadable.length > 1" type="button" class="rounded-md border border-slate-300 bg-surface px-2.5 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="downloadAll">Download all ({{ downloadable.length }})</button>
                            </div>
                            <ul v-if="allFiles.length" class="space-y-2">
                                <li v-for="(f, i) in allFiles" :key="i" class="flex items-center justify-between gap-3 rounded-md border border-slate-200 p-2 text-sm">
                                    <span class="font-medium">{{ allFiles.length > 1 ? `File ${i + 1}` : 'File' }}<span v-if="f.link?.kind === 'folder'" class="ml-1 text-xs font-normal text-slate-500">(folder)</span></span>
                                    <span class="flex flex-wrap gap-2">
                                        <a v-if="downloadHref(f)" :href="downloadHref(f)" target="_blank" rel="noopener noreferrer" class="rounded-md bg-btn-strong px-3 py-1 font-medium text-white hover:bg-btn">Download</a>
                                        <a v-if="f.link && f.link.kind !== 'upload'" :href="f.link.openUrl" target="_blank" rel="noopener noreferrer" class="rounded-md border border-slate-300 px-3 py-1 font-medium text-slate-700 hover:bg-slate-50">{{ f.link.kind === 'folder' ? 'Open folder' : 'Open in Drive' }}</a>
                                        <span v-if="!f.link" class="text-xs text-red-600">Not a supported link</span>
                                    </span>
                                </li>
                            </ul>
                            <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">No media yet.</p>
                        </section>

                        <section v-if="active.has_text" class="rounded-lg border border-line bg-surface p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="font-medium">Caption<span v-if="variants.length" class="font-normal text-slate-400"> · Text 1</span></h2>
                                <CopyButton v-if="hasCaption" :text="() => captionWithTags(post)" label="Copy caption" />
                            </div>
                            <p v-if="!isBlank(post?.caption)" class="whitespace-pre-wrap break-words rounded-md border border-slate-200 bg-slate-50 p-3 text-sm">{{ post.caption }}</p>
                            <p v-else class="rounded-md border border-dashed border-slate-300 px-3 py-4 text-center text-sm text-slate-500">No caption yet.</p>
                            <div v-for="(v, n) in variants" :key="n" class="mt-3">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <span class="text-sm font-medium text-slate-700">Text {{ n + 2 }}</span>
                                    <CopyButton :text="() => withHashtags(v)" label="Copy caption" />
                                </div>
                                <p class="whitespace-pre-wrap break-words rounded-md border border-slate-200 bg-slate-50 p-3 text-sm">{{ v }}</p>
                            </div>
                            <div v-if="(post?.tags ?? []).length" class="mt-3">
                                <ul class="flex flex-wrap gap-1.5">
                                    <li v-for="tag in post.tags" :key="tag" class="rounded-full px-2.5 py-0.5 text-sm" :class="tag.startsWith('@') ? 'bg-violet-50 text-violet-700' : 'bg-blue-50 text-blue-700'">{{ tag }}</li>
                                </ul>
                                <p class="mt-2 text-xs text-slate-500">Copy caption also adds the hashtags.</p>
                                <CopyButton class="mt-1" :text="() => tagsText(post)" label="Copy tags" variant="link" />
                            </div>
                        </section>
                    </div>
                </div>
            </template>
        </main>
        <footer class="py-6 text-center text-xs text-slate-500">{{ $page.props.appName }}</footer>
    </div>
</template>
