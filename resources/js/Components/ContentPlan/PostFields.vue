<script setup>
import CopyButton from '../CopyButton.vue';
import TagInput from '../TagInput.vue';
import TextAreaField from '../TextAreaField.vue';
import MediaField from './MediaField.vue';
import ThreadEntry from './ThreadEntry.vue';
import TypeIcon from './TypeIcon.vue';
import { captionWithTags, tagsText } from '../../lib/captions';
import { longLabel } from '../../lib/dates';
import { cleanedEntryIndex, cleanedIndex } from '../../lib/forms';

// The details of ONE content type. Each type gets its own instance (keyed by the type) that holds on to
// that type's own `post`, so a late event (such as a field losing focus while you switch types) can
// never write into another type's data.
const props = defineProps({
    type: { type: Object, required: true }, // an entry of the content type tree
    post: { type: Object, required: true }, // { media_links, caption, tags, note }
    form: { type: Object, required: true }, // for errors and the publish date
    limits: Object,
    timezone: Object,
    disabled: Boolean,
    showSchedule: { type: Boolean, default: true },
    canCopyAll: Boolean, // more than one content type is chosen
});
const emit = defineEmits(['focus-media', 'go-brief', 'copy-all']);

const err = (suffix) => props.form.errors[`posts.${props.type.key}.${suffix}`];
const linkError = (i) => err(`media_links.${cleanedIndex(props.post.media_links, i)}`);

// Threads and Twitter: more entries after the main post, each with its own text and media.
const canThread = props.type.thread_max > 0;
const addEntry = () => props.post.thread.push({ caption: '', media_links: [] });
const removeEntry = (i) => props.post.thread.splice(i, 1);
const moveEntry = (i, step) => {
    const list = props.post.thread;
    const j = i + step;
    if (j < 0 || j >= list.length) return;
    [list[i], list[j]] = [list[j], list[i]];
};
// Meta Ads: more caption texts to choose from (the preview can switch between them).
const canVariants = props.type.variants_max > 0;
const addVariant = () => props.post.variants.push('');
const removeVariant = (i) => props.post.variants.splice(i, 1);
const variantError = (i) => err(`variants.${i}`);

const entryPrefix = (i) => `posts.${props.type.key}.thread.${cleanedEntryIndex(props.post.thread, i)}`;

</script>

<template>
    <section class="space-y-5 rounded-lg border border-line bg-surface p-5">
        <h2 class="flex items-center gap-2 font-medium"><TypeIcon :icon="type.icon" :size="20" /> {{ type.full_label }}</h2>

        <div v-if="showSchedule">
            <span class="mb-1 block text-sm font-medium text-slate-700">Publish date</span>
            <div class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">
                <template v-if="form.publish_at">{{ longLabel(form.publish_at, timezone.abbr) }}</template>
                <span v-else class="text-slate-500">Not set yet. Set it in <button type="button" class="font-medium text-indigo-600 underline" @click="emit('go-brief')">The brief</button>.</span>
            </div>
            <span class="mt-1 block text-xs text-slate-500">Follows the date in The brief.</span>
        </div>

        <div>
            <span class="mb-1 block text-sm font-medium text-slate-700">
                Media <span class="font-normal text-slate-400">({{ type.min_media === 0 ? `upload or Google Drive link, optional, up to ${type.max_media}` : type.multiple ? `upload or Google Drive link, ${type.min_media} to ${type.max_media}` : 'upload or Google Drive link' }})</span>
            </span>

            <div v-if="canCopyAll && !disabled" class="mb-2"><button type="button" class="text-sm text-indigo-600 hover:underline" @click="emit('copy-all', 'media')">Copy media to all Content Types</button></div>
            <MediaField :brand-id="form.brand_id" :list="post.media_links" :max="type.max_media" :max-mb="limits.media_mb" :disabled="disabled" :error-at="linkError" @changed="emit('focus-media')" />
            <p v-if="err('media_links')" class="mt-1 text-xs text-red-600">{{ err('media_links') }}</p>
        </div>

        <template v-if="type.has_text">
        <div>
            <TextAreaField v-model="post.caption" label="Caption" :rows="6" :maxlength="type.caption_limit" counter :star="type.caption_required" :disabled="disabled" :error="err('caption')" :hint="type.caption_required ? '' : 'Optional for this content type.'" />
            <div v-if="post.caption.trim() || post.tags.length || (canCopyAll && !disabled)" class="mt-1 flex flex-wrap items-center gap-4 text-sm">
                <CopyButton v-if="post.caption.trim() || post.tags.length" :text="() => captionWithTags(post)" label="Copy caption" variant="link" />
                <button v-if="canCopyAll && !disabled" type="button" class="text-indigo-600 hover:underline" @click="emit('copy-all', 'caption')">Copy caption to all Content Types</button>
            </div>
        </div>

        </template>

        <div v-if="canVariants && type.has_text" class="space-y-3">
            <span class="block text-sm font-medium text-slate-700">Text options <span class="font-normal text-slate-400">(optional, up to {{ type.variants_max }} texts including the caption above)</span></span>
            <div v-for="(v, i) in post.variants" :key="`variant-${i}`" class="rounded-md border border-slate-200 bg-slate-50 p-3">
                <div class="mb-2 flex items-center justify-between">
                    <span class="text-sm font-medium text-slate-700">Text {{ i + 2 }}</span>
                    <button v-if="!disabled" type="button" class="rounded px-1.5 py-1 text-sm text-slate-500 hover:bg-red-50 hover:text-red-600" @click="removeVariant(i)">Remove</button>
                </div>
                <TextAreaField v-model="post.variants[i]" :rows="4" :maxlength="type.caption_limit" counter :disabled="disabled" placeholder="Another version of the caption" :error="variantError(i)" />
                <CopyButton v-if="v.trim()" class="mt-1" :text="v" label="Copy text" variant="link" />
            </div>
            <p v-if="err('variants')" class="text-xs text-red-600">{{ err('variants') }}</p>
            <button v-if="!disabled && post.variants.length < type.variants_max - 1" type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="addVariant">+ Add text option</button>
        </div>

        <div v-if="canThread && type.has_text" class="space-y-3">
            <span class="block text-sm font-medium text-slate-700">Thread <span class="font-normal text-slate-400">(optional, up to {{ type.thread_max }} entries including the post above)</span></span>
            <ThreadEntry
                v-for="(entry, i) in post.thread"
                :key="`thread-${i}`"
                :entry="entry"
                :number="i + 2"
                :type="type"
                :errors="form.errors"
                :prefix="entryPrefix(i)"
                :brand-id="form.brand_id"
                :first="i === 0"
                :last="i === post.thread.length - 1"
                :disabled="disabled"
                :max-mb="limits.media_mb"
                @remove="removeEntry(i)"
                @move="moveEntry(i, $event)"
                @focus-media="emit('focus-media')"
            />
            <p v-if="err('thread')" class="text-xs text-red-600">{{ err('thread') }}</p>
            <button v-if="!disabled && post.thread.length < type.thread_max - 1" type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="addEntry">+ Add to thread</button>
        </div>

        <div v-if="type.has_text">
            <TagInput v-model="post.tags" label="Tag" :max="limits.tags" :disabled="disabled" :error="err('tags') || err('tags.0')" hint="Hashtags (#) and accounts to tag (@). Press Enter or space after each. Hashtags appear under the caption in the preview." />
            <div v-if="post.tags.length || (canCopyAll && !disabled)" class="mt-1 flex flex-wrap items-center gap-4 text-sm">
                <CopyButton v-if="post.tags.length" :text="() => tagsText(post)" label="Copy tags" variant="link" />
                <button v-if="canCopyAll && !disabled" type="button" class="text-indigo-600 hover:underline" @click="emit('copy-all', 'tags')">Copy tags to all Content Types</button>
            </div>
        </div>

        <TextAreaField v-model="post.note" label="Note" :rows="3" maxlength="2000" placeholder="Anything the team or reviewer should know about this post." :disabled="disabled" :error="err('note')" />
    </section>
</template>
