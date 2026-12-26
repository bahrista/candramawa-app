<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import SelectField from '../../Components/SelectField.vue';
import TextField from '../../Components/TextField.vue';
import ContentTypePicker from '../../Components/ContentPlan/ContentTypePicker.vue';
import RichEditor from '../../Components/RichEditor.vue';
import ReferencePicker from '../../Components/ContentPlan/ReferencePicker.vue';
import PostDetailTab from '../../Components/ContentPlan/PostDetailTab.vue';
import PreviewPane from '../../Components/ContentPlan/PreviewPane.vue';
import { flattenTypes, orderKeys } from '../../lib/contentTypes';
import { isBlank } from '../../lib/forms';

const props = defineProps({
    idea: { type: Object, default: null },
    brands: Array,
    prefillBrandId: { type: Number, default: null },
    contentTypes: Array,
    statuses: Array,
    abilities: Object,
    limits: Object,
    timezone: Object,
});

const flat = computed(() => flattenTypes(props.contentTypes));

const posts = {};
for (const key of Object.keys(flat.value)) {
    const saved = props.idea?.posts?.[key];
    posts[key] = saved
        ? {
            media_links: saved.media_links?.length ? [...saved.media_links] : [''],
            caption: saved.caption ?? '',
            tags: [...(saved.tags ?? [])],
            note: saved.note ?? '',
            thread: (saved.thread ?? []).map((t) => ({ caption: t.caption ?? '', media_links: [...(t.media_links ?? [])] })),
            variants: [...(saved.variants ?? [])],
        }
        : { media_links: [''], caption: '', tags: [], note: '', thread: [], variants: [] };
}

const form = useForm({
    brand_id: props.idea?.brand_id ?? props.prefillBrandId ?? (props.brands.length === 1 ? props.brands[0].id : null),
    title: props.idea?.title ?? '',
    status: props.idea?.status ?? 'draft',
    content_pillar_id: props.idea?.content_pillar_id ?? null,
    content_types: [...(props.idea?.content_types ?? [])],
    brief: props.idea?.brief ?? '',
    brief_references: (props.idea?.brief_references ?? []).map((r) => ({ ...r })),
    posts,
});

const brand = computed(() => props.brands.find((b) => b.id === form.brand_id) ?? null);
const brandOptions = computed(() => props.brands.map((b) => ({ value: b.id, label: b.name })));
const pillarOptions = computed(() => (brand.value?.pillars ?? []).map((p) => ({ value: p.id, label: p.archived ? `${p.name} (archived)` : p.name })));
const selectedTypes = computed(() => form.content_types.map((k) => flat.value[k]).filter(Boolean));
const disabled = computed(() => !props.abilities?.canEdit);

watch(
    () => form.brand_id,
    (id) => {
        const b = props.brands.find((x) => x.id === id);
        if (b && !b.pillars.some((p) => p.id === form.content_pillar_id)) {
            form.content_pillar_id = null;
        }
        form.brief_references = form.brief_references.filter((r) => r.kind === 'link');
    },
);

const tab = ref('brief');
const media = window.matchMedia('(min-width: 1280px)');
const isWide = ref(media.matches);
const onMedia = (e) => {
    isWide.value = e.matches;
    if (e.matches && tab.value === 'preview') tab.value = 'brief';
};
onMounted(() => media.addEventListener('change', onMedia));
onBeforeUnmount(() => media.removeEventListener('change', onMedia));

const activeType = ref(form.content_types[0] ?? null);
watch(
    () => form.content_types.slice(),
    (types) => {
        if (!types.includes(activeType.value)) activeType.value = types[0] ?? null;
    },
);

const hasContent = (p) =>
    p.media_links.some((m) => !isBlank(m)) ||
    !isBlank(p.caption) ||
    p.tags.length > 0 ||
    !isBlank(p.note) ||
    p.variants.some((v) => !isBlank(v)) ||
    p.thread.some((t) => !isBlank(t.caption) || t.media_links.some((m) => !isBlank(m)));

function changeContentTypes({ add, remove }) {
    const lost = remove.filter((k) => form.posts[k] && hasContent(form.posts[k]));
    if (lost.length) {
        const names = lost.map((k) => flat.value[k].full_label).join(', ');
        if (!window.confirm(`Remove ${names}? Its media, caption, tags, note and thread will be discarded when you save.`)) return;
    }
    const next = new Set([...form.content_types, ...add]);
    remove.forEach((k) => next.delete(k));
    form.content_types = orderKeys(props.contentTypes, [...next]);
}

const errorKeys = computed(() => Object.keys(form.errors));
const briefErrors = computed(() => errorKeys.value.filter((k) => !k.startsWith('posts.')));
const postErrors = computed(() => errorKeys.value.filter((k) => k.startsWith('posts.')));

function onErrors() {
    if (briefErrors.value.length) tab.value = 'brief';
    else if (postErrors.value.length) {
        tab.value = 'detail';
        const key = Object.keys(flat.value).find((k) => postErrors.value.some((e) => e.startsWith(`posts.${k}.`)));
        if (key) activeType.value = key;
    }
    nextTick(() => document.getElementById('error-summary')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
}

function save() {
    form.transform((data) => ({
        ...data,
        brief_references: data.brief_references
            .filter((r) => r.kind !== 'link' || !isBlank(r.url))
            .map((r) => (r.kind === 'link' ? { kind: 'link', url: r.url.trim() } : { kind: r.kind, id: r.id })),
        posts: Object.fromEntries(
            data.content_types.map((k) => [
                k,
                {
                    ...data.posts[k],
                    media_links: data.posts[k].media_links.filter((m) => !isBlank(m)),
                    variants: data.posts[k].variants.filter((v) => !isBlank(v)),
                    thread: data.posts[k].thread.map((t) => ({ ...t, media_links: t.media_links.filter((m) => !isBlank(m)) })),
                },
            ]),
        ),
    }));

    const options = { preserveScroll: true, preserveState: 'errors', onError: onErrors };
    if (props.idea) form.put(`/ideas/${props.idea.id}`, options);
    else form.post('/ideas', options);
}

function convertToContent() {
    if (form.isDirty && !window.confirm('You have unsaved changes. Convert using the last saved version?')) return;
    if (window.confirm(`Convert "${props.idea.title}" to a draft Content Plan?`)) {
        router.post(`/ideas/${props.idea.id}/convert`);
    }
}

function destroy() {
    if (window.confirm(`Delete idea "${props.idea.title}"? This cannot be undone.`)) {
        router.delete(`/ideas/${props.idea.id}`);
    }
}

const tabs = computed(() => [
    { key: 'brief', label: 'The brief', errors: briefErrors.value.length },
    { key: 'detail', label: 'Post detail', errors: postErrors.value.length },
    ...(!isWide.value ? [{ key: 'preview', label: 'Preview' }] : []),
]);
const tabClass = (name) => (tab.value === name ? 'border-indigo-500 text-indigo-400' : 'border-transparent text-stone-text hover:text-ink');
const err = (key) => form.errors[key];
const panel = 'rounded-lg border border-line bg-surface p-5';
</script>

<template>
    <Head :title="idea ? idea.title : 'Add Idea'" />
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight">{{ idea ? 'Content Idea' : 'Add Idea' }}</h1>
                <span v-if="idea" class="rounded-full border border-line bg-mist px-2.5 py-0.5 text-xs font-medium text-stone-text">
                    {{ idea.status_label }}
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link v-if="idea?.converted_content_plan" :href="`/content-plans/${idea.converted_content_plan.id}`" class="rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3.5 py-2 text-xs font-semibold text-indigo-400 hover:bg-indigo-500/20">
                    Open Content Plan →
                </Link>
                <button
                    v-else-if="abilities?.canConvert"
                    type="button"
                    class="rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3.5 py-2 text-xs font-semibold text-indigo-400 hover:bg-indigo-500/20"
                    @click="convertToContent"
                >
                    Convert to Social Content
                </button>
                <button v-if="abilities?.canDelete" type="button" class="rounded-xl border border-red-400/30 px-3 py-2 text-xs font-medium text-red-400 hover:bg-red-500/10" @click="destroy">
                    Delete
                </button>
            </div>
        </div>

        <div v-if="errorKeys.length" id="error-summary" role="alert" class="mb-5 rounded-lg border border-red-400/40 bg-red-500/10 px-4 py-3 text-xs text-red-300">
            Please fix {{ errorKeys.length }} validation error{{ errorKeys.length === 1 ? '' : 's' }} before saving.
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div class="min-w-0">
                <div class="mb-5 flex gap-6 border-b border-line text-sm font-medium">
                    <button v-for="t in tabs" :key="t.key" type="button" class="-mb-px border-b-2 pb-2.5 transition" :class="tabClass(t.key)" @click="tab = t.key">
                        {{ t.label }}
                        <span v-if="t.errors" class="ml-1 rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] text-white">{{ t.errors }}</span>
                    </button>
                </div>

                <!-- Tab 1: Brief (no Schedule, no Team) -->
                <div v-show="tab === 'brief'" class="space-y-6">
                    <section :class="panel">
                        <h2 class="mb-4 font-medium">Content</h2>
                        <div class="space-y-4">
                            <div v-if="!brands.length" class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                                You can’t create ideas for any brand yet. Ask a Superadmin to add you to a brand’s team.
                            </div>
                            <SelectField v-else v-model="form.brand_id" label="Brand" star :options="brandOptions" placeholder="Choose a brand" :disabled="disabled" :error="err('brand_id')" />

                            <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_180px]">
                                <TextField v-model="form.title" label="Title" star :disabled="disabled" maxlength="255" :error="err('title')" />
                                <SelectField
                                    v-if="form.status !== 'converted'"
                                    v-model="form.status"
                                    label="Status"
                                    :options="statuses"
                                    :disabled="disabled"
                                    :error="err('status')"
                                />
                            </div>

                            <SelectField v-model="form.content_pillar_id" label="Content pillar" :options="pillarOptions" :placeholder="brand ? 'Choose a pillar (optional)' : 'Choose a brand first'" :disabled="disabled || !brand" :error="err('content_pillar_id')" />

                            <ContentTypePicker :tree="contentTypes" :model-value="form.content_types" :disabled="disabled" :error="err('content_types') || err('content_types.0')" @change="changeContentTypes" />
                        </div>
                    </section>

                    <section :class="panel">
                        <h2 class="mb-4 font-medium">Brief</h2>
                        <div class="space-y-5">
                            <RichEditor v-model="form.brief" label="Brief &amp; Concept" :max-chars="10000" min-height="10rem" placeholder="Tulis ide konten, hook, key message, angle, atau catatan referensi…" :disabled="disabled" :error="err('brief')" />

                            <div>
                                <span class="mb-1 block text-sm font-medium text-slate-700">Reference <span class="font-normal text-slate-400">(optional)</span></span>
                                <ReferencePicker v-model="form.brief_references" :brand="brand" :limit="limits.references" :errors="form.errors" :disabled="disabled" />
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Tab 2: Post detail (without Schedule) -->
                <div v-show="tab === 'detail'">
                    <PostDetailTab
                        v-model:active-type="activeType"
                        :form="form"
                        :content-types="contentTypes"
                        :limits="limits"
                        :timezone="timezone"
                        :disabled="disabled"
                        :show-schedule="false"
                        @go-brief="tab = 'brief'"
                    />
                </div>

                <!-- Mobile Preview Tab -->
                <div v-if="!isWide && tab === 'preview'">
                    <PreviewPane v-model:active-type="activeType" :brand="brand" :types="selectedTypes" :posts="form.posts" />
                </div>

                <!-- Action Bar -->
                <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-4 py-3">
                    <Link href="/ideas" class="text-xs font-medium text-stone-text hover:text-ink">← All Idea</Link>
                    <div class="flex items-center gap-3">
                        <span v-if="form.isDirty" class="text-xs text-amber-500">Unsaved changes</span>
                        <button
                            v-if="abilities?.canEdit"
                            type="button"
                            class="rounded-xl bg-indigo-500 px-5 py-2 text-xs font-semibold text-white hover:brightness-110 disabled:opacity-50"
                            :disabled="form.processing"
                            @click="save"
                        >
                            {{ form.processing ? 'Saving…' : (idea ? 'Save Changes' : 'Save Idea') }}
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="isWide" class="xl:sticky xl:top-20 xl:self-start">
                <PreviewPane v-model:active-type="activeType" :brand="brand" :types="selectedTypes" :posts="form.posts" />
            </div>
        </div>
    </AppLayout>
</template>
