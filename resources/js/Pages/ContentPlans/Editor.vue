<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import ApprovalView from '../../Components/ContentPlan/ApprovalView.vue';
import BriefTab from '../../Components/ContentPlan/BriefTab.vue';
import PostDetailTab from '../../Components/ContentPlan/PostDetailTab.vue';
import PreviewPane from '../../Components/ContentPlan/PreviewPane.vue';
import PublishKit from '../../Components/ContentPlan/PublishKit.vue';
import CommentsTab from '../../Components/ContentPlan/CommentsTab.vue';
import ShareMenu from '../../Components/ContentPlan/ShareMenu.vue';
import { flattenTypes, orderKeys } from '../../lib/contentTypes';
import { isBlank } from '../../lib/forms';

const props = defineProps({
    plan: { type: Object, default: null },
    brands: Array,
    prefillBrandId: { type: Number, default: null },
    category: { type: String, default: null },
    showPillar: { type: Boolean, default: true },
    contentManager: Object,
    contentTypes: Array, // the tree: platforms with their content types
    abilities: Object,
    view: { type: String, default: null }, // production | approval | publisher, from a share link
    limits: Object,
    timezone: Object,
    deadlineHours: Number,
});

const page = usePage();
// The approval link gets its own, simpler page: preview and decisions only.
const approvalMode = computed(() => props.view === 'approval' && !!props.plan);
const flat = computed(() => flattenTypes(props.contentTypes));

// ---- form state -------------------------------------------------------------------------
const posts = {};
for (const key of Object.keys(flat.value)) {
    const saved = props.plan?.posts?.[key];
    posts[key] = saved
        ? { media_links: saved.media_links.length ? [...saved.media_links] : [''], caption: saved.caption, tags: [...saved.tags], note: saved.note, thread: (saved.thread ?? []).map((t) => ({ caption: t.caption ?? '', media_links: [...(t.media_links ?? [])] })), variants: [...(saved.variants ?? [])] }
        : { media_links: [''], caption: '', tags: [], note: '', thread: [], variants: [] };
}

const form = useForm({
    brand_id: props.plan?.brand_id ?? props.prefillBrandId ?? (props.brands.length === 1 ? props.brands[0].id : null),
    title: props.plan?.title ?? '',
    content_pillar_ids: [...(props.plan?.content_pillar_ids ?? (props.plan?.content_pillar_id ? [props.plan.content_pillar_id] : []))],
    content_types: [...(props.plan?.content_types ?? [])],
    publish_at: props.plan?.publish_at ?? '',
    deadline_mode: props.plan?.deadline_mode ?? 'auto',
    deadline_at: props.plan?.deadline_at ?? '',
    content_manager_id: props.plan?.content_manager_id ?? props.contentManager?.id ?? null,
    multimedia_creator_id: props.plan?.multimedia_creator_id ?? null,
    copywriter_id: props.plan?.copywriter_id ?? null,
    publisher_id: props.plan?.publisher_id ?? null,
    brief: props.plan?.brief ?? '',
    brief_references: (props.plan?.brief_references ?? []).map((r) => ({ ...r })),
    posts,
});

const canChangeManager = computed(() => (props.plan ? !!props.abilities.editContentManager : !!brand.value?.can_assign_manager));
const createTitle = computed(() =>
    props.category === 'flyer_banner'
        ? 'Add Flyer & Banner'
        : props.category === 'social'
          ? 'Add Social Content'
          : 'Add Content Plan',
);
const brand = computed(() => props.brands.find((b) => b.id === form.brand_id) ?? null);
const selectedTypes = computed(() => form.content_types.map((k) => flat.value[k]).filter(Boolean));

// ---- brand-dependent defaults -----------------------------------------------------------
const ROLES = [
    ['multimedia_creator_id', 'multimedia_creator'],
    ['copywriter_id', 'copywriter'],
    ['publisher_id', 'publisher'],
];

// Pillars and the team belong to the brand: drop what does not fit, and pre-fill a role that has exactly one person.
function applyBrandDefaults(b) {
    if (!b) return;
    const allowed = new Set(b.pillars.map((p) => p.id));
    form.content_pillar_ids = form.content_pillar_ids.filter((id) => allowed.has(id));

    for (const [field, role] of ROLES) {
        const team = b.team[role];
        if (form[field] && !team.some((u) => u.id === form[field])) form[field] = null;
        if (!form[field] && team.length === 1) form[field] = team[0].id;
    }

    if (!props.plan) {
        const managers = b.team.content_manager ?? [];
        if (form.content_manager_id && !managers.some((u) => u.id === form.content_manager_id)) {
            form.content_manager_id = managers.some((u) => u.id === props.contentManager?.id)
                ? props.contentManager.id
                : (managers[0]?.id ?? props.contentManager?.id ?? null);
        }
    }
}
watch(
    () => form.brand_id,
    (id) => {
        // knowledge base entries and products belong to the old brand; plain links stay
        form.brief_references = form.brief_references.filter((r) => r.kind === 'link');
        applyBrandDefaults(props.brands.find((b) => b.id === id));
    },
);
if (!props.plan) applyBrandDefaults(brand.value); // a brand chosen by the link, or the only one
watch(
    () => props.prefillBrandId,
    (id) => {
        if (!props.plan && id && form.brand_id !== id) form.brand_id = id;
    },
);
watch(
    () => props.category,
    () => {
        for (const key of Object.keys(flat.value)) {
            if (!form.posts[key]) form.posts[key] = { media_links: [''], caption: '', tags: [], note: '', thread: [], variants: [] };
        }
        if (!props.plan) {
            form.content_types = form.content_types.filter((k) => Boolean(flat.value[k]));
            if (!props.showPillar) form.content_pillar_ids = [];
        }
    },
);

// ---- tabs & layout ---------------------------------------------------------------------
const VIEW_TAB = { production: 'brief', approval: 'detail', publisher: 'kit', comment: 'comment' };
const storedTab = () => {
    try {
        return sessionStorage.getItem('content-plan-tab');
    } catch {
        return null;
    }
};
// A shared link opens the tab that suits its audience; a new plan starts on The brief; an
// existing one reopens on the tab you used last.
const initialTab = () => {
    if (!props.plan) return 'brief';
    if (props.view) return VIEW_TAB[props.view];
    return ['brief', 'detail', 'kit', 'comment'].includes(storedTab()) ? storedTab() : 'brief';
};
const tab = ref(initialTab());
watch(tab, (value) => {
    try {
        if (value !== 'preview') sessionStorage.setItem('content-plan-tab', value);
    } catch {
        /* storage may be unavailable; the tab just won't be remembered */
    }
});

const media = window.matchMedia('(min-width: 1280px)');
const isWide = ref(media.matches);
const onMedia = (e) => {
    isWide.value = e.matches;
    if (e.matches && tab.value === 'preview') tab.value = 'brief';
};
if (isWide.value && tab.value === 'preview') tab.value = 'brief';

const activeType = ref(form.content_types[0] ?? null);
watch(
    () => form.content_types.slice(),
    (types) => {
        if (!types.includes(activeType.value)) activeType.value = types[0] ?? null;
    },
);

const hasContent = (p) => p.media_links.some((m) => !isBlank(m)) || !isBlank(p.caption) || p.tags.length > 0 || !isBlank(p.note) || p.variants.some((v) => !isBlank(v)) || p.thread.some((t) => !isBlank(t.caption) || t.media_links.some((m) => !isBlank(m)));

// Ticking or unticking content types; unticking one that has content asks first.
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

// ---- submitting --------------------------------------------------------------------------
const CONFIRM = {
    production: 'Submit to production? The people you assigned will be able to see this plan and fill in the post details.',
    review: 'Submit to review? The production team will no longer be able to edit the post details.',
    revise: 'Return this plan to production? The production team will be able to edit the post details again.',
};

const errorKeys = computed(() => Object.keys(form.errors));
const briefErrors = computed(() => errorKeys.value.filter((k) => !k.startsWith('posts.')));
const postErrors = computed(() => errorKeys.value.filter((k) => k.startsWith('posts.')));

// An error disappears as soon as the person edits the field it belongs to.
function clearErrorsFor(...prefixes) {
    const stale = errorKeys.value.filter((k) => prefixes.some((p) => k === p || k.startsWith(`${p}.`)));
    if (stale.length) form.clearErrors(...stale);
}
for (const key of Object.keys(form.data())) {
    if (key === 'posts') continue;
    const related = key === 'publish_at' ? [key, 'deadline_at'] : key === 'brand_id' ? [key, 'content_pillar_ids', 'brief_references'] : [key];
    watch(() => form[key], () => clearErrorsFor(...related), { deep: true });
}
watch(
    () => form.posts,
    () => activeType.value && clearErrorsFor(`posts.${activeType.value}`),
    { deep: true },
);

function onErrors() {
    if (briefErrors.value.length) tab.value = 'brief';
    else if (postErrors.value.length) {
        tab.value = 'detail';
        const key = Object.keys(flat.value).find((k) => postErrors.value.some((e) => e.startsWith(`posts.${k}.`)));
        if (key) activeType.value = key;
    }
    nextTick(() => document.getElementById('error-summary')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
}

function submit(action) {
    if (CONFIRM[action] && !window.confirm(CONFIRM[action])) return;

    form.transform((data) => ({
        ...data,
        action,
        // blank link boxes are dropped; entries are sent by id only
        brief_references: data.brief_references
            .filter((r) => r.kind !== 'link' || !isBlank(r.url))
            .map((r) => (r.kind === 'link' ? { kind: 'link', url: r.url.trim() } : { kind: r.kind, id: r.id })),
        // only the ticked content types are sent
        posts: Object.fromEntries(
            data.content_types.map((k) => [k, { ...data.posts[k], media_links: data.posts[k].media_links.filter((m) => !isBlank(m)), variants: data.posts[k].variants.filter((v) => !isBlank(v)), thread: data.posts[k].thread.map((t) => ({ ...t, media_links: t.media_links.filter((m) => !isBlank(m)) })) }]),
        ),
    }));

    // 'errors': keep what was typed when validation fails, but start fresh from the server after a save.
    const options = { preserveScroll: true, preserveState: 'errors', onError: onErrors };
    if (props.plan) form.put(`/content-plans/${props.plan.id}`, options);
    else form.post('/content-plans', options);
}

function publish() {
    if (window.confirm('Mark this content as Published? Use it after the content is live on the platforms.')) router.post(`/content-plans/${props.plan.id}/publish`, {}, { preserveScroll: true });
}
function unpublish() {
    if (window.confirm('Undo the Published mark? The plan goes back to Approved.')) router.post(`/content-plans/${props.plan.id}/unpublish`, {}, { preserveScroll: true });
}

function destroy() {
    if (window.confirm(`Delete the draft "${props.plan.title}"? This cannot be undone.`)) router.delete(`/content-plans/${props.plan.id}`);
}

const buttons = computed(() => {
    const allowed = props.abilities.actions;
    const list = [];
    if (allowed.includes('save')) list.push({ action: 'save', label: status.value === 'draft' ? 'Save Draft' : 'Save Changes', style: 'secondary' });
    if (allowed.includes('revise')) list.push({ action: 'revise', label: 'Return to Production', style: 'secondary' });
    if (allowed.includes('production')) list.push({ action: 'production', label: 'Submit to Production', style: 'primary' });
    if (allowed.includes('review')) list.push({ action: 'review', label: 'Submit to Review', style: 'review' });
    return list;
});
const buttonStyle = {
    secondary: 'border border-slate-300 bg-surface text-slate-700 hover:bg-slate-50',
    primary: 'bg-indigo-600 text-white hover:bg-indigo-700',
    review: 'bg-btn text-white hover:bg-btn-strong',
};

const VIEW_BANNER = {
    production: 'Production view: read the brief, then add media, captions and tags in Post detail. Press Submit to Review when you’re done.',
    approval: 'Approval view: check the preview, caption and brief. Use Return to Production if something needs to change.',
    publisher: 'Publisher view: copy the caption, download the files, and post at the scheduled time.',
};
const banner = computed(() => {
    if (!props.plan) return null;
    if (props.view) return VIEW_BANNER[props.view];
    if (!props.abilities.editBrief && props.abilities.editPosts)
        return 'The brief was set by the content manager. Fill in the post details, then submit to review when everything is ready.';
    if (!props.abilities.editBrief && !props.abilities.editPosts) return 'You can view this plan, but it can’t be edited right now.';
    return null;
});

// who each share link is meant for (shown in the share menu)
const people = computed(() => {
    const a = props.plan?.assignees ?? {};
    const names = (list) => list.filter(Boolean).map((p) => p.name);
    return {
        production: names([a.multimedia_creator_id, a.copywriter_id]),
        approval: names([props.contentManager]),
        publisher: names([a.publisher_id]),
    };
});

// ---- leaving with unsaved changes -------------------------------------------------------
const stopGuard = router.on('before', (event) => {
    if (event.detail.visit.method === 'get' && form.isDirty && !window.confirm('You have unsaved changes. Leave this page?')) return false;
});
const warnOnUnload = (e) => {
    if (form.isDirty) {
        e.preventDefault();
        e.returnValue = '';
    }
};
onMounted(() => {
    media.addEventListener('change', onMedia);
    window.addEventListener('beforeunload', warnOnUnload);
});
onBeforeUnmount(() => {
    stopGuard();
    media.removeEventListener('change', onMedia);
    window.removeEventListener('beforeunload', warnOnUnload);
});

const tabs = computed(() => [
    { key: 'brief', label: 'The brief', errors: briefErrors.value.length },
    { key: 'detail', label: 'Post detail', errors: postErrors.value.length },
    ...(props.plan ? [{ key: 'kit', label: 'Publish kit' }, { key: 'comment', label: props.plan.comments?.length ? `Comment (${props.plan.comments.length})` : 'Comment' }] : []),
    ...(!isWide.value ? [{ key: 'preview', label: 'Preview' }] : []),
]);
const tabClass = (name) => (tab.value === name ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:text-slate-800');
</script>

<template>
    <Head :title="plan ? plan.title : createTitle" />
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-semibold">{{ plan ? 'Content Plan' : createTitle }}</h1>
                <StatusBadge :status="status" />
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <div v-if="plan" class="text-xs text-slate-500">
                    <span v-if="plan.production_started_label">Production started {{ plan.production_started_label }}</span>
                    <span v-if="plan.review_submitted_label"> · Submitted to review {{ plan.review_submitted_label }}</span>
                </div>
                <ShareMenu v-if="plan" :plan="plan" :brand-name="brand?.name ?? ''" :people="people" />
            </div>
        </div>

        <ApprovalView
            v-if="approvalMode"
            v-model:active-type="activeType"
            :plan="{ ...plan, title: form.title }"
            :brand="brand"
            :types="selectedTypes"
            :posts="form.posts"
            :abilities="abilities"
            :publish-at="form.publish_at"
            :publisher="plan.assignees.publisher_id"
            :errors="page.props.errors ?? {}"
        />

        <div v-if="banner && !approvalMode" class="mb-4 border-l-4 border-indigo-500 bg-surface px-4 py-3 text-sm shadow-sm">{{ banner }}</div>

        <div v-if="errorKeys.length && !approvalMode" id="error-summary" class="mb-4 border-l-4 border-red-500 bg-surface px-4 py-3 text-sm shadow-sm" role="alert">
            <b>Please fix {{ errorKeys.length }} {{ errorKeys.length === 1 ? 'field' : 'fields' }} before continuing.</b>
            <span v-if="briefErrors.length" class="ml-1">{{ briefErrors.length }} in The brief.</span>
            <span v-if="postErrors.length" class="ml-1">{{ postErrors.length }} in Post detail.</span>
        </div>

        <div v-if="!approvalMode" class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_400px]">
            <!-- Column 1: tabs -->
            <section class="min-w-0">
                <div role="tablist" class="mb-4 flex flex-wrap gap-1 border-b border-line">
                    <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" class="-mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium" :class="tabClass(t.key)" @click="tab = t.key">
                        {{ t.label }}
                        <span v-if="t.errors" class="rounded-full bg-red-600 px-1.5 text-[11px] leading-5 text-white">{{ t.errors }}</span>
                    </button>
                </div>

                <BriefTab
                    v-show="tab === 'brief'"
                    :form="form"
                    :brands="brands"
                    :content-types="contentTypes"
                    :content-manager="contentManager"
                    :assignees="plan?.assignees ?? {}"
                    :timezone="timezone"
                    :deadline-hours="deadlineHours"
                    :limits="limits"
                    :show-pillar="showPillar"
                    :can-edit-content-manager="canChangeManager"
                    :disabled="!abilities.editBrief"
                    @change-types="changeContentTypes"
                />
                <PostDetailTab
                    v-show="tab === 'detail'"
                    v-model:active-type="activeType"
                    :form="form"
                    :content-types="contentTypes"
                    :limits="limits"
                    :timezone="timezone"
                    :disabled="!abilities.editPosts"
                    @go-brief="tab = 'brief'"
                />
                <PublishKit v-if="plan && tab === 'kit'" :plan="{ ...plan, title: form.title }" :brand="brand" :types="selectedTypes" :posts="form.posts" :publisher="plan.assignees.publisher_id" :can-edit-links="!!abilities.canPublishLinks" />
                <CommentsTab v-if="plan && tab === 'comment'" :plan="plan" :errors="page.props.errors ?? {}" />
                <PreviewPane v-if="!isWide" v-show="tab === 'preview'" v-model:active-type="activeType" :brand="brand" :types="selectedTypes" :posts="form.posts" :publish-at="form.publish_at" />
            </section>

            <!-- Column 2: preview -->
            <aside v-if="isWide" class="sticky top-20 max-h-[calc(100vh-10rem)] overflow-y-auto rounded-lg">
                <PreviewPane v-model:active-type="activeType" :brand="brand" :types="selectedTypes" :posts="form.posts" :publish-at="form.publish_at" />
            </aside>
        </div>

        <!-- Actions -->
        <div v-if="!approvalMode" class="sticky bottom-0 z-10 -mx-4 mt-6 flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-line bg-surface/95 px-4 py-2.5 backdrop-blur lg:-mx-8 lg:px-8 lg:py-3">
            <Link href="/content-plans" class="hidden text-sm text-slate-600 hover:underline sm:inline">← All Content</Link>
            <button v-if="abilities.canDelete" type="button" class="text-sm text-red-600 hover:underline" @click="destroy">Delete draft</button>
            <span v-if="form.isDirty" class="text-xs text-amber-700">Unsaved changes</span>
            <div class="flex w-full flex-wrap justify-end gap-2 sm:ml-auto sm:w-auto">
                <span v-if="plan?.status === 'published'" class="self-center text-xs text-sky-800">Published{{ plan.published_by ? ` by ${plan.published_by.name}` : '' }}{{ plan.published_label ? ` · ${plan.published_label}` : '' }}</span>
                <button v-if="abilities.canPublish" type="button" class="flex-1 rounded-md bg-sky-600 px-3 py-2 text-[13px] font-medium text-white hover:bg-sky-700 sm:flex-none sm:px-4 sm:text-sm" @click="publish">Mark as Published</button>
                <button v-if="abilities.canUnpublish" type="button" class="flex-1 rounded-md border border-slate-300 px-3 py-2 text-[13px] font-medium hover:bg-slate-50 sm:flex-none sm:px-4 sm:text-sm" @click="unpublish">Undo Published</button>
                <button
                    v-for="b in buttons"
                    :key="b.action"
                    type="button"
                    class="flex-1 rounded-md px-3 py-2 text-[13px] font-medium disabled:opacity-50 sm:flex-none sm:px-4 sm:text-sm"
                    :class="buttonStyle[b.style]"
                    :disabled="form.processing"
                    @click="submit(b.action)"
                >
                    {{ b.label }}
                </button>
            </div>
        </div>
    </AppLayout>
</template>
