<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import Placeholder from '@tiptap/extension-placeholder';
import TextAlign from '@tiptap/extension-text-align';
import { Color, TextStyle } from '@tiptap/extension-text-style';
import Highlight from '@tiptap/extension-highlight';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';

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
const toolbarRoot = ref(null);
const openMenu = ref(null); // 'color' | 'highlight' | 'link' | 'table' | null
const linkUrl = ref('');

const TEXT_COLORS = ['#f4f4f5', '#a1a1aa', '#111827', '#ef4444', '#f6821f', '#eab308', '#22c55e', '#3b82f6', '#8b5cf6'];
const HIGHLIGHT_COLORS = ['#fef08a', '#fed7aa', '#bbf7d0', '#bae6fd', '#e9d5ff', '#fecaca'];

const html = (editor) => (editor.isEmpty ? '' : editor.getHTML());
const countOf = (editor) => editor.getText({ blockSeparator: '\n' }).trim().length;

const extensions = [
    StarterKit.configure({
        heading: { levels: [2, 3, 4] },
        code: false,
        codeBlock: false,
        link: {
            openOnClick: false,
            autolink: true,
            protocols: ['mailto'],
            HTMLAttributes: { target: '_blank', rel: 'noopener noreferrer nofollow' },
        },
    }),
    TextAlign.configure({ types: ['heading', 'paragraph'] }),
    TextStyle,
    Color,
    Highlight.configure({ multicolor: true }),
    Table.configure({ resizable: false }),
    TableRow,
    TableHeader,
    TableCell,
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

const closeMenu = () => { openMenu.value = null; };
const onDocClick = (e) => {
    if (toolbarRoot.value && !toolbarRoot.value.contains(e.target)) closeMenu();
};
const onEsc = (e) => { if (e.key === 'Escape') closeMenu(); };
onMounted(() => {
    document.addEventListener('click', onDocClick);
    document.addEventListener('keydown', onEsc);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onDocClick);
    document.removeEventListener('keydown', onEsc);
    editor.value?.destroy();
});

const active = (name, attrs) => !!editor.value?.isActive(name, attrs);
const run = (fn) => editor.value && fn(editor.value.chain().focus()).run();

const currentBlock = computed(() => {
    if (active('heading', { level: 2 })) return 'h2';
    if (active('heading', { level: 3 })) return 'h3';
    if (active('heading', { level: 4 })) return 'h4';
    return 'p';
});

const setBlock = (e) => {
    const val = e.target.value;
    if (val === 'p') run((c) => c.setParagraph());
    else run((c) => c.setHeading({ level: Number(val.slice(1)) }));
};

const toggleMenu = (name) => {
    if (name === 'link') {
        linkUrl.value = editor.value?.getAttributes('link').href ?? '';
        uploadError.value = '';
    }
    openMenu.value = openMenu.value === name ? null : name;
};

const applyLink = () => {
    const url = linkUrl.value.trim();
    if (!url) {
        run((c) => c.extendMarkRange('link').unsetLink());
        closeMenu();
        return;
    }
    if (!/^(https?:\/\/|mailto:)/i.test(url)) {
        uploadError.value = 'Link harus diawali https://, http://, atau mailto:';
        return;
    }
    uploadError.value = '';
    run((c) => c.extendMarkRange('link').setLink({ href: url }));
    closeMenu();
};

const removeLink = () => {
    run((c) => c.extendMarkRange('link').unsetLink());
    closeMenu();
};

const clearFormatting = () => {
    run((c) => c.unsetAllMarks().clearNodes());
    closeMenu();
};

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

const toolBtn = (isOn = false) =>
    `inline-flex h-7 w-7 items-center justify-center rounded-md text-xs transition ${
        isOn
            ? 'bg-surface text-ink shadow-xs ring-1 ring-line-strong font-semibold'
            : 'text-stone-text hover:bg-row-hover hover:text-ink'
    }`;
</script>

<template>
    <div>
        <div v-if="label" class="mb-1 flex items-center justify-between text-sm font-medium text-ink">
            <span :id="`${uid}-label`">{{ label }}<span v-if="star" class="text-red-500" aria-hidden="true"> *</span></span>
            <span v-if="maxChars" class="text-xs font-normal" :class="count > maxChars ? 'text-red-500' : count > maxChars * 0.95 ? 'text-amber-500' : 'text-stone-text'">{{ count }}/{{ maxChars }}</span>
        </div>

        <div class="overflow-visible rounded-xl border bg-surface shadow-xs focus-within:border-indigo-500" :class="error ? 'border-red-400' : 'border-line'">
            <div v-if="!disabled" ref="toolbarRoot" class="space-y-1 border-b border-line bg-mist/60 px-2.5 py-2 rounded-t-xl" role="toolbar" :aria-label="`${label ?? 'Text'} formatting`">
                <!-- Row 1: Undo/Redo, Block style, Marks/Colors, Alignment, Lists & Quote -->
                <div class="flex flex-wrap items-center gap-0.5">
                    <button type="button" title="Undo" aria-label="Undo" :class="toolBtn()" class="disabled:opacity-30" :disabled="!editor?.can().undo()" @mousedown.prevent @click="run((c) => c.undo())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 010 11H11"/></svg>
                    </button>
                    <button type="button" title="Redo" aria-label="Redo" :class="toolBtn()" class="disabled:opacity-30" :disabled="!editor?.can().redo()" @mousedown.prevent @click="run((c) => c.redo())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 000 11H13"/></svg>
                    </button>

                    <span class="mx-1 h-4 w-px bg-line" />

                    <select :value="currentBlock" aria-label="Block style" class="h-7 rounded-md border border-line bg-surface px-2 text-xs font-medium text-ink outline-none focus:border-indigo-500" @change="setBlock">
                        <option value="p">Paragraph</option>
                        <option value="h2">Heading 2</option>
                        <option value="h3">Heading 3</option>
                        <option value="h4">Heading 4</option>
                    </select>

                    <span class="mx-1 h-4 w-px bg-line" />

                    <button type="button" title="Bold" aria-label="Bold" :aria-pressed="active('bold')" :class="toolBtn(active('bold'))" class="font-bold" @mousedown.prevent @click="run((c) => c.toggleBold())">B</button>
                    <button type="button" title="Italic" aria-label="Italic" :aria-pressed="active('italic')" :class="toolBtn(active('italic'))" class="italic font-serif" @mousedown.prevent @click="run((c) => c.toggleItalic())">I</button>
                    <button type="button" title="Underline" aria-label="Underline" :aria-pressed="active('underline')" :class="toolBtn(active('underline'))" class="underline" @mousedown.prevent @click="run((c) => c.toggleUnderline())">U</button>
                    <button type="button" title="Strikethrough" aria-label="Strikethrough" :aria-pressed="active('strike')" :class="toolBtn(active('strike'))" class="line-through" @mousedown.prevent @click="run((c) => c.toggleStrike())">S</button>

                    <!-- Text Color -->
                    <div class="relative">
                        <button type="button" title="Text color" aria-label="Text color" :class="toolBtn(openMenu === 'color')" @mousedown.prevent @click="toggleMenu('color')">
                            <span class="font-semibold leading-none" :style="{ borderBottom: `2px solid ${editor?.getAttributes('textStyle').color || 'var(--color-indigo-500)'}` }">A</span>
                        </button>
                        <div v-if="openMenu === 'color'" class="absolute left-0 top-[calc(100%+6px)] z-30 w-44 rounded-xl border border-line bg-surface p-2 shadow-lg">
                            <div class="mb-1.5 flex items-center justify-between text-[11px] text-stone-text">
                                <span>Text color</span>
                                <button type="button" class="text-indigo-500 hover:underline" @mousedown.prevent @click="run((c) => c.unsetColor()); closeMenu()">Reset</button>
                            </div>
                            <div class="grid grid-cols-5 gap-1.5">
                                <button v-for="clr in TEXT_COLORS" :key="clr" type="button" class="h-6 w-6 rounded-md border border-line" :style="{ backgroundColor: clr }" @mousedown.prevent @click="run((c) => c.setColor(clr)); closeMenu()" />
                            </div>
                        </div>
                    </div>

                    <!-- Highlight Color -->
                    <div class="relative">
                        <button type="button" title="Highlight" aria-label="Highlight" :class="toolBtn(active('highlight') || openMenu === 'highlight')" @mousedown.prevent @click="toggleMenu('highlight')">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l-6 6v3h9l3-3"/><path d="M22 12l-4.6 4.6a2 2 0 01-2.8 0l-5.2-5.2a2 2 0 010-2.8L14 4"/></svg>
                        </button>
                        <div v-if="openMenu === 'highlight'" class="absolute left-0 top-[calc(100%+6px)] z-30 w-44 rounded-xl border border-line bg-surface p-2 shadow-lg">
                            <div class="mb-1.5 flex items-center justify-between text-[11px] text-stone-text">
                                <span>Highlight</span>
                                <button type="button" class="text-indigo-500 hover:underline" @mousedown.prevent @click="run((c) => c.unsetHighlight()); closeMenu()">Clear</button>
                            </div>
                            <div class="grid grid-cols-6 gap-1.5">
                                <button v-for="clr in HIGHLIGHT_COLORS" :key="clr" type="button" class="h-5 w-5 rounded-md border border-line" :style="{ backgroundColor: clr }" @mousedown.prevent @click="run((c) => c.toggleHighlight({ color: clr })); closeMenu()" />
                            </div>
                        </div>
                    </div>

                    <span class="mx-1 h-4 w-px bg-line" />

                    <!-- Alignment -->
                    <button type="button" title="Align left" aria-label="Align left" :class="toolBtn(active({ textAlign: 'left' }))" @mousedown.prevent @click="run((c) => c.setTextAlign('left'))">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 10H3M21 6H3M21 14H3M17 18H3"/></svg>
                    </button>
                    <button type="button" title="Align center" aria-label="Align center" :class="toolBtn(active({ textAlign: 'center' }))" @mousedown.prevent @click="run((c) => c.setTextAlign('center'))">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 10H6M21 6H3M21 14H3M18 18H6"/></svg>
                    </button>
                    <button type="button" title="Align right" aria-label="Align right" :class="toolBtn(active({ textAlign: 'right' }))" @mousedown.prevent @click="run((c) => c.setTextAlign('right'))">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10H7M21 6H3M21 14H3M21 18H7"/></svg>
                    </button>
                    <button type="button" title="Justify" aria-label="Justify" :class="toolBtn(active({ textAlign: 'justify' }))" @mousedown.prevent @click="run((c) => c.setTextAlign('justify'))">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10H3M21 6H3M21 14H3M21 18H3"/></svg>
                    </button>

                    <span class="mx-1 h-4 w-px bg-line" />

                    <!-- Lists & Quote -->
                    <button type="button" title="Bulleted list" aria-label="Bulleted list" :aria-pressed="active('bulletList')" :class="toolBtn(active('bulletList'))" @mousedown.prevent @click="run((c) => c.toggleBulletList())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/></svg>
                    </button>
                    <button type="button" title="Numbered list" aria-label="Numbered list" :aria-pressed="active('orderedList')" :class="toolBtn(active('orderedList'))" @mousedown.prevent @click="run((c) => c.toggleOrderedList())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="10" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="10" y1="18" x2="21" y2="18"/><path d="M4 6h1v4M4 10h2M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/></svg>
                    </button>
                    <button type="button" title="Blockquote" aria-label="Blockquote" :aria-pressed="active('blockquote')" :class="toolBtn(active('blockquote'))" @mousedown.prevent @click="run((c) => c.toggleBlockquote())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"/><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2h.75c0 2.25.25 4-2.75 4v3c0 1 0 1 1 1z"/></svg>
                    </button>
                </div>

                <!-- Row 2: Link, Image, Table, Divider, Clear Formatting -->
                <div class="flex flex-wrap items-center gap-0.5 pt-0.5">
                    <div class="relative">
                        <button type="button" title="Link" aria-label="Add or edit a link" :aria-pressed="active('link')" :class="toolBtn(active('link') || openMenu === 'link')" @mousedown.prevent @click="toggleMenu('link')">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>
                        </button>
                        <div v-if="openMenu === 'link'" class="absolute left-0 top-[calc(100%+6px)] z-30 w-72 space-y-2 rounded-xl border border-line bg-surface p-2.5 shadow-lg">
                            <input v-model="linkUrl" type="url" placeholder="https://…" class="w-full rounded-lg border border-line bg-mist px-2.5 py-1.5 text-xs text-ink outline-none focus:border-indigo-500" @keydown.enter.prevent="applyLink" />
                            <div class="flex justify-between gap-2 text-xs">
                                <button v-if="active('link')" type="button" class="text-red-500 hover:underline" @mousedown.prevent @click="removeLink">Remove</button>
                                <span v-else />
                                <div class="flex gap-1.5">
                                    <button type="button" class="rounded-lg border border-line px-2.5 py-1 hover:bg-row-hover" @mousedown.prevent @click="closeMenu">Cancel</button>
                                    <button type="button" class="rounded-lg bg-indigo-500 px-2.5 py-1 font-medium text-white hover:brightness-110" @mousedown.prevent @click="applyLink">Apply</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <button v-if="images" type="button" title="Insert image" aria-label="Insert a picture" :class="toolBtn()" class="disabled:opacity-50" :disabled="uploading" @mousedown.prevent @click="fileInput.click()">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    </button>

                    <!-- Table Controls -->
                    <div class="relative">
                        <button type="button" title="Table" aria-label="Table" :class="toolBtn(active('table') || openMenu === 'table')" @mousedown.prevent @click="toggleMenu('table')">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18M15 3v18"/></svg>
                        </button>
                        <div v-if="openMenu === 'table'" class="absolute left-0 top-[calc(100%+6px)] z-30 w-44 space-y-0.5 rounded-xl border border-line bg-surface p-1.5 text-xs shadow-lg">
                            <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.insertTable({ rows: 3, cols: 3, withHeaderRow: true })); closeMenu()">Insert 3×3 table</button>
                            <template v-if="active('table')">
                                <div class="my-1 border-t border-line-soft" />
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.addRowBefore()); closeMenu()">+ Row above</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.addRowAfter()); closeMenu()">+ Row below</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.deleteRow()); closeMenu()">Delete row</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.addColumnBefore()); closeMenu()">+ Col before</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.addColumnAfter()); closeMenu()">+ Col after</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.deleteColumn()); closeMenu()">Delete col</button>
                                <button type="button" class="block w-full rounded-lg px-2.5 py-1.5 text-left text-red-500 hover:bg-row-hover" @mousedown.prevent @click="run((c) => c.deleteTable()); closeMenu()">Delete table</button>
                            </template>
                        </div>
                    </div>

                    <button type="button" title="Horizontal rule" aria-label="Horizontal rule" :class="toolBtn()" @mousedown.prevent @click="run((c) => c.setHorizontalRule())">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/></svg>
                    </button>

                    <button type="button" title="Clear formatting" aria-label="Clear formatting" :class="toolBtn()" @mousedown.prevent @click="clearFormatting">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7V4h16v3M9 20h6M12 4l-3 16M18 15l4 4M22 15l-4 4"/></svg>
                    </button>

                    <span v-if="uploading" class="ml-2 text-xs text-stone-text">Uploading…</span>
                </div>

                <input v-if="images" ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="upload" />
            </div>

            <EditorContent :editor="editor" class="rich-content px-3.5 py-3 text-sm text-ink" :style="{ minHeight }" />
        </div>

        <p v-if="uploadError" class="mt-1 text-xs text-red-500" role="alert">{{ uploadError }}</p>
        <p v-if="error" class="mt-1 text-xs text-red-500">{{ error }}</p>
        <p v-else-if="hint" class="mt-1 text-xs text-stone-text">{{ hint }}</p>
    </div>
</template>
