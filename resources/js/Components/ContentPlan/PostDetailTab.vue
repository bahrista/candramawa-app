<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import SelectField from '../SelectField.vue';
import PostFields from './PostFields.vue';
import { isBlank } from '../../lib/forms';

const props = defineProps({
    form: Object,
    contentTypes: Array, // the tree
    activeType: { type: String, default: null },
    limits: Object,
    timezone: Object,
    disabled: Boolean,
    showSchedule: { type: Boolean, default: true },
});
const emit = defineEmits(['update:activeType', 'go-brief']);

const selected = computed(() => props.contentTypes.flatMap((p) => p.types).filter((t) => props.form.content_types.includes(t.key)));
const type = computed(() => selected.value.find((t) => t.key === props.activeType) ?? null);
const post = computed(() => (type.value ? props.form.posts[type.value.key] : null));

const complete = (t) => {
    const p = props.form.posts[t.key];
    return p.media_links.filter((m) => !isBlank(m)).length >= t.min_media && (!t.caption_required || !isBlank(p.caption));
};
// one <optgroup> per platform keeps a long list tidy
const groups = computed(() =>
    props.contentTypes
        .map((p) => ({
            label: p.label,
            options: selected.value.filter((t) => t.platform === p.key).map((t) => ({ value: t.key, label: `${t.label}${complete(t) ? '  ✓' : ''}` })),
        }))
        .filter((g) => g.options.length),
);

// Copy this type's media, caption or tags onto every other chosen content type, so they all match.
const notice = ref('');
let noticeTimer;
onBeforeUnmount(() => clearTimeout(noticeTimer));

const WHAT = { media: 'media', caption: 'caption', tags: 'tags' };
function copyToAll(kind) {
    const from = type.value;
    const src = post.value;
    const targets = selected.value.filter((t) => t.key !== from.key);
    if (!from || !targets.length) return;
    if (!window.confirm(`Copy the ${WHAT[kind]} of ${from.full_label} to ${targets.length} other content type${targets.length === 1 ? '' : 's'}? This replaces what they have now.`)) return;

    let done = 0;
    const notes = [];
    for (const t of targets) {
        const dest = props.form.posts[t.key];
        if (kind === 'media') {
            const links = src.media_links.filter((m) => !isBlank(m));
            dest.media_links = links.slice(0, t.max_media);
            if (links.length > t.max_media) notes.push(`${t.label} keeps only its first ${t.max_media}`);
        } else if (!t.has_text) {
            notes.push(`${t.label} has no text`);
            continue;
        } else if (kind === 'caption') {
            if (src.caption.length > t.caption_limit) {
                notes.push(`${t.label} skipped (limit ${t.caption_limit})`);
                continue;
            }
            dest.caption = src.caption;
        } else {
            dest.tags = [...src.tags].slice(0, props.limits.tags);
        }
        done++;
    }
    clearTimeout(noticeTimer);
    notice.value = `Copied ${WHAT[kind]} to ${done} content type${done === 1 ? '' : 's'}.${notes.length ? ` ${notes.join('; ')}.` : ''}`;
    noticeTimer = setTimeout(() => (notice.value = ''), 8000);
}

const panel = 'rounded-lg border border-line bg-surface p-5';
</script>

<template>
    <div class="space-y-6">
        <div v-if="!selected.length" :class="panel" class="text-center text-sm text-slate-500">
            Choose at least one content type in <button type="button" class="font-medium text-indigo-600 underline" @click="emit('go-brief')">The brief</button> first.
        </div>

        <template v-else>
            <section :class="panel">
                <SelectField :model-value="activeType" label="Content type" :groups="groups" @update:model-value="emit('update:activeType', $event)" />
                <p class="mt-1 text-xs text-slate-500">One set of details per content type. A ✓ means media and caption are ready.</p>
            </section>

            <p v-if="notice" role="status" class="rounded-md border border-green-700/40 bg-green-50 px-3 py-2 text-sm text-green-800">{{ notice }}</p>

            <PostFields
                v-if="type && post"
                :key="type.key"
                :type="type"
                :post="post"
                :form="form"
                :limits="limits"
                :timezone="timezone"
                :disabled="disabled"
                :show-schedule="showSchedule"
                :can-copy-all="selected.length > 1"
                @copy-all="copyToAll"
                @focus-media="emit('update:activeType', type.key)"
                @go-brief="emit('go-brief')"
            />
        </template>
    </div>
</template>
