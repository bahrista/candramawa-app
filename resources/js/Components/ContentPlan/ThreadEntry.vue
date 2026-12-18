<script setup>
import MediaField from './MediaField.vue';
import TextAreaField from '../TextAreaField.vue';
import { cleanedIndex } from '../../lib/forms';

// One entry added to a thread (Threads, Twitter): its own text and its own media.
const props = defineProps({
    entry: { type: Object, required: true }, // { caption, media_links }
    number: { type: Number, required: true }, // 2 for the first entry after the main post
    type: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) }, // form errors
    prefix: { type: String, required: true }, // e.g. "posts.threads_post.thread.0" (index in the cleaned list)
    first: Boolean,
    brandId: { type: Number, default: null },
    last: Boolean,
    disabled: Boolean,
    maxMb: { type: Number, default: 2 },
});
const emit = defineEmits(['remove', 'move', 'focus-media']);

const linkError = (i) => props.errors[`${props.prefix}.media_links.${cleanedIndex(props.entry.media_links, i)}`];
</script>

<template>
    <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
        <div class="mb-2 flex items-center justify-between">
            <span class="text-sm font-medium text-slate-700">Thread entry {{ number }}</span>
            <div v-if="!disabled" class="flex items-center gap-1">
                <button type="button" class="rounded px-1.5 py-1 text-slate-500 hover:bg-surface disabled:opacity-30" :disabled="first" aria-label="Move up" @click="emit('move', -1)">↑</button>
                <button type="button" class="rounded px-1.5 py-1 text-slate-500 hover:bg-surface disabled:opacity-30" :disabled="last" aria-label="Move down" @click="emit('move', 1)">↓</button>
                <button type="button" class="rounded px-1.5 py-1 text-sm text-slate-500 hover:bg-red-50 hover:text-red-600" @click="emit('remove')">Remove</button>
            </div>
        </div>

        <TextAreaField v-model="entry.caption" :rows="3" :maxlength="type.caption_limit" counter :disabled="disabled" placeholder="Text for this part of the thread" :error="errors[`${prefix}.caption`]" />

        <div class="mt-2">
            <MediaField :brand-id="brandId" :list="entry.media_links" :max="type.max_media" :max-mb="maxMb" :disabled="disabled" :error-at="linkError" @changed="emit('focus-media')" />
            <p v-if="errors[`${prefix}.media_links`]" class="mt-1 text-xs text-red-600">{{ errors[`${prefix}.media_links`] }}</p>
        </div>
    </div>
</template>
