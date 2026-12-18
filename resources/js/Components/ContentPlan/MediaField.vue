<script setup>
import { computed, ref } from 'vue';
import DriveMedia from './DriveMedia.vue';
import MediaPicker from './MediaPicker.vue';
import { parseDriveLink } from '../../lib/drive';
import { addPickedMedia, isBlank } from '../../lib/forms';

// The media of one post (or thread entry) as thumbnails. `list` is the form's media_links array
// (it may hold blank placeholders; they are not shown). Media is added through the picker dialog.
const props = defineProps({
    list: { type: Array, required: true },
    max: { type: Number, default: 1 },
    maxMb: { type: Number, default: 2 },
    disabled: Boolean,
    errorAt: { type: Function, default: () => '' }, // (index in `list`) => message
    label: { type: String, default: 'media' },
    brandId: { type: Number, default: null },
});
const emit = defineEmits(['changed']);

const picking = ref(false);
const items = computed(() => props.list.map((value, index) => ({ value, index, link: parseDriveLink(value) })).filter((x) => !isBlank(x.value)));
const multiple = computed(() => props.max > 1);
const room = computed(() => Math.max(props.max - items.value.length, 1));
const full = computed(() => multiple.value && items.value.length >= props.max);

function onPick(values) {
    addPickedMedia(props.list, values, props.max);
    picking.value = false;
    emit('changed');
}
function remove(index) {
    props.list.splice(index, 1);
    emit('changed');
}
function move(pos, step) {
    const a = items.value[pos];
    const b = items.value[pos + step];
    if (!b) return;
    [props.list[a.index], props.list[b.index]] = [props.list[b.index], props.list[a.index]];
    emit('changed');
}
</script>

<template>
    <div>
        <ul v-if="items.length" class="mb-2 flex flex-wrap gap-3">
            <li v-for="(it, pos) in items" :key="`${it.index}-${it.value}`" class="w-28">
                <div class="relative aspect-square overflow-hidden rounded-lg border" :class="errorAt(it.index) || !it.link ? 'border-red-400' : 'border-slate-200'">
                    <div v-if="!it.link" class="grid h-full place-items-center bg-red-50 px-1 text-center text-[11px] text-red-700">Not a photo or Google Drive link</div>
                    <div v-else-if="it.link.kind === 'folder'" class="grid h-full place-items-center bg-slate-100 px-1 text-center text-xs text-slate-600">Google Drive folder</div>
                    <DriveMedia v-else :url="it.value" :frame-fallback="false" />
                    <span v-if="multiple" class="absolute left-1.5 top-1.5 grid size-5 place-items-center rounded-full bg-black/65 text-[11px] text-white">{{ pos + 1 }}</span>
                    <button v-if="!disabled" type="button" class="absolute right-1.5 top-1.5 grid size-6 place-items-center rounded-full bg-surface/95 text-slate-600 shadow hover:bg-red-50 hover:text-red-600" :aria-label="`Remove ${label} ${pos + 1}`" @click="remove(it.index)">✕</button>
                </div>
                <div class="mt-1 flex items-center justify-between text-xs text-slate-500">
                    <span class="flex gap-1" v-if="multiple && !disabled">
                        <button type="button" class="rounded px-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="pos === 0" aria-label="Move earlier" @click="move(pos, -1)">←</button>
                        <button type="button" class="rounded px-1.5 hover:bg-slate-100 disabled:opacity-30" :disabled="pos === items.length - 1" aria-label="Move later" @click="move(pos, 1)">→</button>
                    </span>
                    <a v-if="it.link?.downloadUrl" :href="it.link.downloadUrl" target="_blank" rel="noopener noreferrer" class="ml-auto hover:text-slate-800 hover:underline">Download</a>
                </div>
                <p v-if="errorAt(it.index)" class="mt-0.5 text-xs text-red-600">{{ errorAt(it.index) }}</p>
            </li>
        </ul>

        <button v-if="!disabled && !full" type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="picking = true">
            {{ items.length ? (multiple ? 'Add more media' : 'Change media') : 'Add media' }}
        </button>
        <MediaPicker :brand-id="brandId" :open="picking" :multiple="multiple" :max="room" :max-mb="maxMb" @close="picking = false" @pick="onPick" />
    </div>
</template>
