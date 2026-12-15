<script setup>
import { computed, ref } from 'vue';
import MediaPicker from './MediaPicker.vue';
import TextAreaField from '../TextAreaField.vue';
import { parseDriveLink } from '../../lib/drive';
import { addPickedMedia, cleanedIndex, isBlank } from '../../lib/forms';

// One entry added to a thread (Threads, Twitter): its own text and its own media.
const props = defineProps({
    entry: { type: Object, required: true }, // { caption, media_links }
    number: { type: Number, required: true }, // 2 for the first entry after the main post
    type: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) }, // form errors
    prefix: { type: String, required: true }, // e.g. "posts.threads_post.thread.0" (index in the cleaned list)
    first: Boolean,
    last: Boolean,
    disabled: Boolean,
    maxMb: { type: Number, default: 2 },
});
const emit = defineEmits(['remove', 'move', 'focus-media']);

const info = (v) => (String(v ?? '').trim() === '' ? null : (parseDriveLink(v) ?? 'invalid'));
const picking = ref(false);
const room = computed(() => Math.max(props.type.max_media - props.entry.media_links.filter((m) => !isBlank(m)).length, 1));
const onPick = (values) => {
    addPickedMedia(props.entry.media_links, values, props.type.max_media);
    picking.value = false;
    emit('focus-media');
};
const addLink = () => props.entry.media_links.push('');
const removeLink = (i) => props.entry.media_links.splice(i, 1);
const linkError = (i) => props.errors[`${props.prefix}.media_links.${cleanedIndex(props.entry.media_links, i)}`];
</script>

<template>
    <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
        <div class="mb-2 flex items-center justify-between">
            <span class="text-sm font-medium text-slate-700">Thread entry {{ number }}</span>
            <div v-if="!disabled" class="flex items-center gap-1">
                <button type="button" class="rounded px-1.5 py-1 text-slate-500 hover:bg-white disabled:opacity-30" :disabled="first" aria-label="Move up" @click="emit('move', -1)">↑</button>
                <button type="button" class="rounded px-1.5 py-1 text-slate-500 hover:bg-white disabled:opacity-30" :disabled="last" aria-label="Move down" @click="emit('move', 1)">↓</button>
                <button type="button" class="rounded px-1.5 py-1 text-sm text-slate-500 hover:bg-red-50 hover:text-red-600" @click="emit('remove')">Remove</button>
            </div>
        </div>

        <TextAreaField v-model="entry.caption" :rows="3" :maxlength="type.caption_limit" counter :disabled="disabled" placeholder="Text for this part of the thread" :error="errors[`${prefix}.caption`]" />

        <div class="mt-2">
            <div v-for="(link, i) in entry.media_links" :key="i" class="mb-1.5">
                <div class="flex items-center gap-2">
                    <input v-model="entry.media_links[i]" type="text" placeholder="https://drive.google.com/file/d/…" :disabled="disabled" :aria-label="`Media link ${i + 1} of thread entry ${number}`" class="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 disabled:bg-slate-100" :class="{ 'border-red-400': info(link) === 'invalid' || linkError(i) }" @focus="emit('focus-media')" />
                    <button v-if="!disabled" type="button" class="rounded px-1.5 py-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Remove link" @click="removeLink(i)">✕</button>
                </div>
                <p v-if="linkError(i)" class="mt-1 text-xs text-red-600">{{ linkError(i) }}</p>
                <p v-else-if="info(link) === 'invalid'" class="mt-1 text-xs text-red-600">This is not an uploaded photo or a Google Drive file or folder link.</p>
            </div>
            <div v-if="!disabled" class="mb-1 flex flex-wrap items-center gap-3">
                <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="picking = true">Upload / choose media</button>
            </div>
            <MediaPicker :open="picking" multiple :max="room" :max-mb="maxMb" @close="picking = false" @pick="onPick" />
            <button v-if="!disabled && entry.media_links.length < type.max_media" type="button" class="text-sm text-indigo-600 hover:underline" @click="addLink">+ Add media link<span class="text-slate-400"> (up to {{ type.max_media }})</span></button>
            <p v-if="errors[`${prefix}.media_links`]" class="mt-1 text-xs text-red-600">{{ errors[`${prefix}.media_links`] }}</p>
        </div>
    </div>
</template>
