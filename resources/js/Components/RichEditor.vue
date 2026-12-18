<script setup>
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import Placeholder from '@tiptap/extension-placeholder';

// A small text editor: bold, italic, underline, headings, lists, quote, link and pictures.
// The value is HTML; the server cleans it again before saving (App\Support\RichText).
const props = defineProps({
    modelValue: { type: String, default: '' },
    label: String,
    star: Boolean,
    maxChars: Number,
    error: String,
    hint: String,
    disabled: Boolean,
    placeholder: String,
    minHeight: { type: String, default: '12rem' },
    images: { type: Boolean, default: true },
});
const emit = defineEmits(['update:modelValue']);

const uid = useId();
const count = ref(0);
const uploading = ref(false);
const uploadError = ref('');
const fileInput = ref(null);

const html = (editor) => (editor.isEmpty ? '' : editor.getHTML());
const countOf = (editor) => editor.getText({ blockSeparator: '\n' }).trim().length;

const extensions = [
    StarterKit.configure({
        heading: { levels: [2, 3] },
        code: false,
        codeBlock: false,
        link: { openOnClick: false, autolink: true, protocols: ['mailto'], HTMLAttributes: { target: '_blank', rel: 'noopener noreferrer nofollow' } },
    }),
    Placeholder.configure({ placeholder: props.placeholder ?? '' }),
];
if (props.images) extensions.push(Image.configure({ inline: false, allowBase64: false }));

const editor = useEditor({
    content: props.modelValue || '',
    editable: !props.disabled,
    extensions,
    editorProps: { attributes: { 'aria-labelledby': `${uid}-label`, role: 'textbox', 'aria-multiline': 'true' } },
    onCreate: ({ editor }) => (count.value = countOf(editor)),
    onUpdate: ({ editor }) => {
        count.value = countOf(editor);
        emit('update:modelValue', html(editor));
    },
});

watch(
    () => props.modelValue,
    (value) => {
        if (editor.value && (value || '') !== html(editor.value)) {
            editor.value.commands.setContent(value || '', { emitUpdate: false });
            count.value = countOf(editor.value);
        }
    },
);
watch(() => props.disabled, (d) => editor.value?.setEditable(!d));
onBeforeUnmount(() => editor.value?.destroy());

const active = (name, attrs) => !!editor.value?.isActive(name, attrs);
const run = (fn) => fn(editor.value.chain().focus()).run();

function setLink() {
    const previous = editor.value.getAttributes('link').href ?? '';
    const url = window.prompt('Link address (starts with https://)', previous);
    if (url === null) return;
    if (url.trim() === '') return run((c) => c.extendMarkRange('link').unsetLink());
    if (!/^(https?:\/\/|mailto:)/i.test(url.trim())) {
        uploadError.value = 'A link must start with https://, http:// or mailto:';
        return;
    }
    uploadError.value = '';
    run((c) => c.extendMarkRange('link').setLink({ href: url.trim() }));
}

const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');

async function upload(e) {
    const file = e.target.files[0];
    e.target.value = '';
    if (!file) return;
    uploading.value = true;
    uploadError.value = '';
    try {
        const body = new FormData();
        body.append('image', file);
        const res = await fetch('/editor-images', { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.errors?.image?.[0] ?? json.message ?? 'The picture could not be uploaded.');
        run((c) => c.setImage({ src: json.url, alt: file.name.replace(/\.[^.]+$/, '') }));
    } catch (err) {
        uploadError.value = err.message;
    } finally {
        uploading.value = false;
    }
}

const buttons = computed(() => [
    { key: 'bold', label: 'B', title: 'Bold', cls: 'font-bold', on: () => run((c) => c.toggleBold()), is: () => active('bold') },
    { key: 'italic', label: 'I', title: 'Italic', cls: 'italic', on: () => run((c) => c.toggleItalic()), is: () => active('italic') },
    { key: 'underline', label: 'U', title: 'Underline', cls: 'underline', on: () => run((c) => c.toggleUnderline()), is: () => active('underline') },
    { key: 'h2', label: 'H2', title: 'Heading', cls: 'font-semibold', on: () => run((c) => c.toggleHeading({ level: 2 })), is: () => active('heading', { level: 2 }) },
    { key: 'h3', label: 'H3', title: 'Subheading', cls: 'font-semibold', on: () => run((c) => c.toggleHeading({ level: 3 })), is: () => active('heading', { level: 3 }) },
    { key: 'ul', label: '• List', title: 'Bulleted list', on: () => run((c) => c.toggleBulletList()), is: () => active('bulletList') },
    { key: 'ol', label: '1. List', title: 'Numbered list', on: () => run((c) => c.toggleOrderedList()), is: () => active('orderedList') },
    { key: 'quote', label: '“ Quote', title: 'Quote', on: () => run((c) => c.toggleBlockquote()), is: () => active('blockquote') },
    { key: 'link', label: 'Link', title: 'Add or edit a link', on: setLink, is: () => active('link') },
]);
</script>

<template>
    <div>
        <div v-if="label" class="mb-1 flex items-center justify-between text-sm font-medium text-slate-700">
            <span :id="`${uid}-label`">{{ label }}<span v-if="star" class="text-red-500" aria-hidden="true"> *</span></span>
            <span v-if="maxChars" class="text-xs font-normal" :class="count > maxChars ? 'text-red-600' : count > maxChars * 0.95 ? 'text-amber-600' : 'text-slate-400'">{{ count }}/{{ maxChars }}</span>
        </div>

        <div class="overflow-hidden rounded-md border bg-surface shadow-sm focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500" :class="error ? 'border-red-400' : 'border-slate-300'">
            <div v-if="!disabled" class="flex flex-wrap items-center gap-1 border-b border-slate-200 bg-slate-50 px-2 py-1.5" role="toolbar" :aria-label="`${label ?? 'Text'} formatting`">
                <button v-for="b in buttons" :key="b.key" type="button" :title="b.title" :aria-label="b.title" :aria-pressed="b.is()" class="rounded px-2 py-1 text-sm text-slate-700 hover:bg-surface" :class="[b.cls, b.is() ? 'bg-surface shadow-sm ring-1 ring-slate-300' : '']" @mousedown.prevent @click="b.on">{{ b.label }}</button>
                <button v-if="images" type="button" title="Insert a picture" aria-label="Insert a picture" class="rounded px-2 py-1 text-sm text-slate-700 hover:bg-surface disabled:opacity-50" :disabled="uploading" @mousedown.prevent @click="fileInput.click()">{{ uploading ? 'Uploading…' : 'Picture' }}</button>
                <span class="ml-auto flex gap-1">
                    <button type="button" title="Undo" aria-label="Undo" class="rounded px-2 py-1 text-sm text-slate-600 hover:bg-surface disabled:opacity-30" :disabled="!editor?.can().undo()" @mousedown.prevent @click="run((c) => c.undo())">↶</button>
                    <button type="button" title="Redo" aria-label="Redo" class="rounded px-2 py-1 text-sm text-slate-600 hover:bg-surface disabled:opacity-30" :disabled="!editor?.can().redo()" @mousedown.prevent @click="run((c) => c.redo())">↷</button>
                </span>
                <input v-if="images" ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="upload" />
            </div>
            <EditorContent :editor="editor" class="rich-content px-3 py-2.5 text-sm text-slate-900" :style="{ minHeight }" />
        </div>

        <p v-if="uploadError" class="mt-1 text-xs text-red-600" role="alert">{{ uploadError }}</p>
        <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
    </div>
</template>
