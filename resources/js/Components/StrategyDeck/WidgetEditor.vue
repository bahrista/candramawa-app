<script setup>
import { computed, ref } from 'vue';
import RichEditor from '../RichEditor.vue';
import Icon from '../Icon.vue';
import { WIDGET_LABELS } from '../../lib/deckWidgets';
import { parseEmbed } from '../../lib/embed';

const props = defineProps({
    widget: { type: Object, required: true },
    brand: { type: Object, default: null },
    layout: { type: String, default: 'single' },
    knowledgeCategories: { type: Array, default: () => [] },
    index: Number,
    total: Number,
    disabled: Boolean,
});

const emit = defineEmits(['move-up', 'move-down', 'duplicate', 'remove', 'promoted']);

const uploading = ref(false);
const uploadError = ref('');
const imageFileInput = ref(null);
const promotingKey = ref(null);
const promoteError = ref('');
const pickerSearch = ref('');

const xsrf = () => decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');

const colCount = computed(() => (props.layout === 'three_col' ? 3 : props.layout === 'two_col' ? 2 : 1));
const field = 'w-full rounded-xl border border-line bg-mist px-3 py-2 text-xs text-ink outline-none focus:border-indigo-500 disabled:opacity-60';
const btnSubtle = 'inline-flex items-center gap-1 rounded-lg border border-line bg-mist px-2.5 py-1 text-[11px] font-medium text-ink hover:bg-row-hover disabled:opacity-50';

// Image upload
async function uploadImage(e) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    uploading.value = true;
    uploadError.value = '';
    try {
        const body = new FormData();
        body.append('image', file);
        const res = await fetch('/editor-images', {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.errors?.image?.[0] ?? json.message ?? 'Upload failed.');
        props.widget.data.url = json.url;
    } catch (err) {
        uploadError.value = err.message;
    } finally {
        uploading.value = false;
    }
}

// Embed preview
const embedInfo = computed(() => parseEmbed(props.widget.data?.url));

// Table helpers
function addTableCol() {
    const headers = props.widget.data.headers || [];
    if (headers.length >= 12) return;
    headers.push(`Col ${headers.length + 1}`);
    for (const row of props.widget.data.rows || []) row.push('');
}
function removeTableCol(ci) {
    const headers = props.widget.data.headers || [];
    if (headers.length <= 1) return;
    headers.splice(ci, 1);
    for (const row of props.widget.data.rows || []) row.splice(ci, 1);
}
function addTableRow() {
    const cols = (props.widget.data.headers || []).length || 1;
    props.widget.data.rows.push(Array.from({ length: cols }, () => ''));
}

// Toggle ID in array
function toggleId(arrKey, id) {
    const list = props.widget.data[arrKey] || [];
    const idx = list.indexOf(id);
    if (idx >= 0) list.splice(idx, 1);
    else list.push(id);
    props.widget.data[arrKey] = [...list];
}

// Filtered brand items
const filteredIdeas = computed(() => {
    const q = pickerSearch.value.trim().toLowerCase();
    const list = props.brand?.ideas || [];
    return q ? list.filter((i) => `${i.title} ${i.pillar || ''}`.toLowerCase().includes(q)) : list;
});
const filteredPlans = computed(() => {
    const q = pickerSearch.value.trim().toLowerCase();
    const list = props.brand?.content_plans || [];
    return q ? list.filter((i) => `${i.title} ${i.pillar || ''}`.toLowerCase().includes(q)) : list;
});
const filteredKnowledge = computed(() => {
    const q = pickerSearch.value.trim().toLowerCase();
    const list = props.brand?.knowledge || [];
    return q ? list.filter((k) => `${k.title} ${k.category || ''}`.toLowerCase().includes(q)) : list;
});
const filteredProducts = computed(() => {
    const q = pickerSearch.value.trim().toLowerCase();
    const list = props.brand?.products || [];
    return q ? list.filter((p) => `${p.name} ${p.type || ''}`.toLowerCase().includes(q)) : list;
});

// Promote draft to menu
async function promoteToMenu(kind, payload, key, onSuccess) {
    if (!props.brand) return;
    promotingKey.value = key;
    promoteError.value = '';
    try {
        const res = await fetch('/strategy-decks/promote', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrf(),
            },
            body: JSON.stringify({ brand_id: props.brand.id, kind, payload }),
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) {
            const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
            throw new Error(firstErr || json.message || 'Gagal menyimpan ke menu.');
        }
        onSuccess(json);
        emit('promoted', { kind, item: json.item });
    } catch (err) {
        promoteError.value = err.message;
    } finally {
        promotingKey.value = null;
    }
}

function promoteIdeaDraft(draft, idx) {
    promoteToMenu('idea', { title: draft.title, brief: draft.brief || draft.angle }, `idea-${idx}`, (res) => {
        draft.synced_idea_id = res.id;
        if (!props.widget.data.idea_ids.includes(res.id)) {
            props.widget.data.idea_ids.push(res.id);
        }
    });
}

function promoteKnowledgeDraft(draft, idx) {
    promoteToMenu('knowledge', { title: draft.title, category: draft.category, content: draft.content }, `kb-${idx}`, (res) => {
        draft.synced_id = res.id;
        if (!props.widget.data.knowledge_ids.includes(res.id)) {
            props.widget.data.knowledge_ids.push(res.id);
        }
    });
}

function promoteProductDraft(draft, idx) {
    promoteToMenu('product', { name: draft.name, type: draft.type, price: draft.price, usp: draft.usp, description: draft.description }, `prod-${idx}`, (res) => {
        draft.synced_id = res.id;
        if (!props.widget.data.product_ids.includes(res.id)) {
            props.widget.data.product_ids.push(res.id);
        }
    });
}

function promotePillarItem(item, idx) {
    promoteToMenu('pillar', { name: item.name, description: item.description }, `pil-${idx}`, (res) => {
        item.pillar_id = res.id;
    });
}

// Content Pillar helpers
function importPillars() {
    if (!props.brand?.pillars?.length) return;
    const existingIds = new Set((props.widget.data.items || []).map((i) => i.pillar_id).filter(Boolean));
    const pct = Math.floor(100 / props.brand.pillars.length);
    for (const p of props.brand.pillars) {
        if (existingIds.has(p.id)) continue;
        props.widget.data.items.push({ pillar_id: p.id, name: p.name, percentage: pct, description: p.description || '', sample_topics: '' });
    }
}
const totalPillarPct = computed(() => (props.widget.data.items || []).reduce((s, i) => s + (Number(i.percentage) || 0), 0));

// Calendar helpers
function generateCalendarRows(preset) {
    const labels =
        preset === 'quarters'
            ? ['Q1 (Jan–Mar)', 'Q2 (Apr–Jun)', 'Q3 (Jul–Sep)', 'Q4 (Oct–Des)']
            : preset === 'months'
                ? ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']
                : preset === 'weeks'
                    ? ['Week 1', 'Week 2', 'Week 3', 'Week 4']
                    : ['Hari 1', 'Hari 2', 'Hari 3', 'Hari 4', 'Hari 5', 'Hari 6', 'Hari 7'];

    for (const label of labels) {
        props.widget.data.items.push({ period_label: label, date_start: '', date_end: '', theme: '', pillar: '', channel: '', deliverable: '', notes: '' });
    }
}

// Matrix presets
function applyMatrixPreset(preset) {
    props.widget.data.preset = preset;
    if (preset === 'stp') {
        props.widget.data.cells = [
            { title: 'Segmenting', body: '' },
            { title: 'Targeting', body: '' },
            { title: 'Positioning', body: '' },
        ];
    } else if (preset === 'swot') {
        props.widget.data.cells = [
            { title: 'Strengths', body: '' },
            { title: 'Weaknesses', body: '' },
            { title: 'Opportunities', body: '' },
            { title: 'Threats', body: '' },
        ];
    } else if (preset === 'funnel') {
        props.widget.data.cells = [
            { title: 'TOFU (Awareness)', body: '' },
            { title: 'MOFU (Consideration)', body: '' },
            { title: 'BOFU (Conversion)', body: '' },
        ];
    }
}
</script>

<template>
    <div class="rounded-2xl border border-line bg-surface p-4 space-y-3">
        <!-- Widget Header Bar -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-2.5">
            <div class="flex items-center gap-2">
                <span class="rounded-md bg-indigo-500/15 px-2 py-0.5 text-[11px] font-semibold text-indigo-400">
                    {{ WIDGET_LABELS[widget.type] || widget.type }}
                </span>
                <select
                    v-if="colCount > 1 && !disabled"
                    v-model.number="widget.col"
                    class="rounded-lg border border-line bg-mist px-2 py-0.5 text-[11px] text-ink outline-none"
                    title="Kolom"
                >
                    <option v-for="c in colCount" :key="c" :value="c - 1">Kolom {{ c }}</option>
                </select>
            </div>

            <div v-if="!disabled" class="flex items-center gap-1">
                <button type="button" title="Move up" class="rounded-lg p-1 text-stone-text hover:bg-mist hover:text-ink disabled:opacity-30" :disabled="index === 0" @click="emit('move-up')">
                    <Icon name="arrowUp" class="h-3.5 w-3.5" />
                </button>
                <button type="button" title="Move down" class="rounded-lg p-1 text-stone-text hover:bg-mist hover:text-ink disabled:opacity-30" :disabled="index === total - 1" @click="emit('move-down')">
                    <Icon name="arrowDown" class="h-3.5 w-3.5" />
                </button>
                <button type="button" title="Duplicate widget" class="rounded-lg p-1 text-stone-text hover:bg-mist hover:text-ink" @click="emit('duplicate')">
                    <Icon name="copy" class="h-3.5 w-3.5" />
                </button>
                <button type="button" title="Remove widget" class="rounded-lg p-1 text-red-400 hover:bg-red-500/10" @click="emit('remove')">
                    <Icon name="trash" class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>

        <p v-if="promoteError" class="rounded-lg border border-red-400/30 bg-red-500/10 px-3 py-2 text-xs text-red-400">{{ promoteError }}</p>

        <!-- 1. TITLE (H1-H5) -->
        <div v-if="widget.type === 'title'" class="grid gap-2.5 sm:grid-cols-[100px_minmax(0,1fr)_110px]">
            <select v-model="widget.data.level" :disabled="disabled" :class="field">
                <option value="h1">H1</option>
                <option value="h2">H2</option>
                <option value="h3">H3</option>
                <option value="h4">H4</option>
                <option value="h5">H5</option>
            </select>
            <input v-model="widget.data.text" type="text" placeholder="Tulis judul / heading…" :disabled="disabled" :class="field" />
            <select v-model="widget.data.align" :disabled="disabled" :class="field">
                <option value="left">Left</option>
                <option value="center">Center</option>
                <option value="right">Right</option>
            </select>
        </div>

        <!-- 2. TEXT -->
        <div v-else-if="widget.type === 'text'">
            <RichEditor :key="widget.id + '-rich'" v-model="widget.data.html" min-height="8rem" placeholder="Tulis narasi, poin strategi, atau catatan…" :disabled="disabled" />
        </div>

        <!-- 3. TABLE -->
        <div v-else-if="widget.type === 'table'" class="space-y-2.5">
            <div v-if="!disabled" class="flex flex-wrap gap-1.5">
                <button type="button" :class="btnSubtle" @click="addTableCol">+ Add Column</button>
                <button type="button" :class="btnSubtle" @click="addTableRow">+ Add Row</button>
            </div>
            <div class="overflow-x-auto rounded-xl border border-line">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-line bg-mist">
                        <tr>
                            <th v-for="(h, ci) in widget.data.headers" :key="ci" class="p-1.5">
                                <div class="flex items-center gap-1">
                                    <input v-model="widget.data.headers[ci]" type="text" :disabled="disabled" :class="[field, '!py-1 font-semibold']" />
                                    <button v-if="!disabled && widget.data.headers.length > 1" type="button" class="text-red-400 px-1" @click="removeTableCol(ci)">×</button>
                                </div>
                            </th>
                            <th v-if="!disabled" class="w-8" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="(row, ri) in widget.data.rows" :key="ri">
                            <td v-for="(cell, ci) in row" :key="ci" class="p-1.5">
                                <input v-model="row[ci]" type="text" :disabled="disabled" :class="[field, '!py-1']" />
                            </td>
                            <td v-if="!disabled" class="p-1.5 text-center">
                                <button type="button" class="text-red-400 hover:underline" @click="widget.data.rows.splice(ri, 1)">×</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. IMAGE (Upload / URL) -->
        <div v-else-if="widget.type === 'image'" class="space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <input v-model="widget.data.url" type="text" placeholder="Tempel URL gambar (https://…) atau upload file" :disabled="disabled" :class="[field, 'min-w-[220px] flex-1']" />
                <button v-if="!disabled" type="button" :class="btnSubtle" :disabled="uploading" @click="imageFileInput.click()">
                    {{ uploading ? 'Uploading…' : 'Upload Image' }}
                </button>
                <select v-model="widget.data.aspect" :disabled="disabled" :class="[field, '!w-32']">
                    <option value="auto">Auto</option>
                    <option value="wide">16:9 Wide</option>
                    <option value="square">Square</option>
                </select>
                <input ref="imageFileInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="uploadImage" />
            </div>
            <p v-if="uploadError" class="text-xs text-red-400">{{ uploadError }}</p>
            <input v-model="widget.data.caption" type="text" placeholder="Caption gambar (opsional)…" :disabled="disabled" :class="field" />
            <div v-if="widget.data.url" class="overflow-hidden rounded-xl border border-line bg-mist p-2">
                <img :src="widget.data.url" alt="Preview" class="max-h-56 w-auto rounded-lg object-contain mx-auto" />
            </div>
        </div>

        <!-- 5. EMBED -->
        <div v-else-if="widget.type === 'embed'" class="space-y-2.5">
            <div class="grid gap-2 sm:grid-cols-2">
                <input v-model="widget.data.url" type="url" placeholder="Link TikTok, Instagram, YouTube, Figma, atau Google Slides…" :disabled="disabled" :class="field" />
                <input v-model="widget.data.title" type="text" placeholder="Judul embed (opsional)" :disabled="disabled" :class="field" />
            </div>
            <input v-model="widget.data.notes" type="text" placeholder="Catatan singkat…" :disabled="disabled" :class="field" />
            <div v-if="embedInfo" class="rounded-xl border border-line bg-mist p-3 text-xs">
                <span class="font-semibold text-indigo-400">{{ embedInfo.provider }}</span>
                <span class="ml-2 text-stone-text">{{ embedInfo.embedUrl ? 'Embed siap ditampilkan di slide presentasi.' : 'Ditampilkan sebagai kartu link eksternal.' }}</span>
            </div>
        </div>

        <!-- 6. CONTENT IDEA (from Idea/Content + Draft & Save to Menu) -->
        <div v-else-if="widget.type === 'content_idea'" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <input v-model="pickerSearch" type="search" placeholder="Cari Idea atau Content Plan…" :class="[field, '!w-64']" />
                <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.drafts.push({ title: '', format: '', angle: '', brief: '', synced_idea_id: null })">
                    + Draft Idea Baru
                </button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-text">Dari Menu All Idea ({{ filteredIdeas.length }})</div>
                    <div class="max-h-40 space-y-1 overflow-y-auto rounded-xl border border-line bg-mist p-2">
                        <label v-for="i in filteredIdeas" :key="i.id" class="flex items-start gap-2 rounded-lg p-1.5 text-xs hover:bg-surface cursor-pointer">
                            <input type="checkbox" :checked="widget.data.idea_ids.includes(i.id)" :disabled="disabled" class="mt-0.5 rounded border-line" @change="toggleId('idea_ids', i.id)" />
                            <span class="min-w-0 flex-1 truncate font-medium text-ink">{{ i.title }}</span>
                        </label>
                        <p v-if="!filteredIdeas.length" class="p-2 text-[11px] text-stone-text">Belum ada Idea.</p>
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-text">Dari All Content ({{ filteredPlans.length }})</div>
                    <div class="max-h-40 space-y-1 overflow-y-auto rounded-xl border border-line bg-mist p-2">
                        <label v-for="p in filteredPlans" :key="p.id" class="flex items-start gap-2 rounded-lg p-1.5 text-xs hover:bg-surface cursor-pointer">
                            <input type="checkbox" :checked="widget.data.content_plan_ids.includes(p.id)" :disabled="disabled" class="mt-0.5 rounded border-line" @change="toggleId('content_plan_ids', p.id)" />
                            <span class="min-w-0 flex-1 truncate font-medium text-ink">{{ p.title }}</span>
                        </label>
                        <p v-if="!filteredPlans.length" class="p-2 text-[11px] text-stone-text">Belum ada Content Plan.</p>
                    </div>
                </div>
            </div>

            <!-- Inline drafts -->
            <div v-for="(d, idx) in widget.data.drafts" :key="idx" class="space-y-2 rounded-xl border border-line bg-mist p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-stone-text">Draft Idea #{{ idx + 1 }}</span>
                    <div class="flex items-center gap-2">
                        <span v-if="d.synced_idea_id" class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-400">✓ Tersimpan di Menu Idea</span>
                        <button
                            v-else-if="brand && !disabled && d.title"
                            type="button"
                            :disabled="promotingKey === `idea-${idx}`"
                            class="rounded-lg bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:brightness-110 disabled:opacity-50"
                            @click="promoteIdeaDraft(d, idx)"
                        >
                            {{ promotingKey === `idea-${idx}` ? 'Menyimpan…' : 'Simpan ke Menu All Idea' }}
                        </button>
                        <button v-if="!disabled" type="button" class="text-xs text-red-400 px-1" @click="widget.data.drafts.splice(idx, 1)">×</button>
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-3">
                    <input v-model="d.title" type="text" placeholder="Judul ide…" :disabled="disabled" :class="field" />
                    <input v-model="d.format" type="text" placeholder="Format (Reels/Carousel)" :disabled="disabled" :class="field" />
                    <input v-model="d.angle" type="text" placeholder="Angle / Hook" :disabled="disabled" :class="field" />
                </div>
                <textarea v-model="d.brief" rows="2" placeholder="Ringkasan konsep…" :disabled="disabled" :class="field" />
            </div>
        </div>

        <!-- 7. KNOWLEDGE BASE -->
        <div v-else-if="widget.type === 'knowledge_base'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <input v-model="pickerSearch" type="search" placeholder="Cari Knowledge Base…" :class="[field, '!w-64']" />
                <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.drafts.push({ title: '', category: '', content: '', synced_id: null })">
                    + Knowledge Baru
                </button>
            </div>
            <div class="grid max-h-44 gap-1.5 overflow-y-auto rounded-xl border border-line bg-mist p-2 sm:grid-cols-2">
                <label v-for="k in filteredKnowledge" :key="k.id" class="flex items-start gap-2 rounded-lg p-2 text-xs hover:bg-surface cursor-pointer">
                    <input type="checkbox" :checked="widget.data.knowledge_ids.includes(k.id)" :disabled="disabled" class="mt-0.5 rounded border-line" @change="toggleId('knowledge_ids', k.id)" />
                    <div class="min-w-0">
                        <div class="font-medium text-ink truncate">{{ k.title }}</div>
                        <div v-if="k.category" class="text-[10px] text-stone-text">{{ k.category }}</div>
                    </div>
                </label>
                <p v-if="!filteredKnowledge.length" class="p-2 text-[11px] text-stone-text">Belum ada Knowledge Base.</p>
            </div>

            <div v-for="(d, idx) in widget.data.drafts" :key="idx" class="space-y-2 rounded-xl border border-line bg-mist p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-stone-text">Draft Knowledge #{{ idx + 1 }}</span>
                    <div class="flex items-center gap-2">
                        <span v-if="d.synced_id" class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-400">✓ Tersimpan di Knowledge Base</span>
                        <button
                            v-else-if="brand?.can_manage_assets && !disabled && d.title && d.content"
                            type="button"
                            :disabled="promotingKey === `kb-${idx}`"
                            class="rounded-lg bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:brightness-110 disabled:opacity-50"
                            @click="promoteKnowledgeDraft(d, idx)"
                        >
                            {{ promotingKey === `kb-${idx}` ? 'Menyimpan…' : 'Simpan ke Knowledge Base' }}
                        </button>
                        <button v-if="!disabled" type="button" class="text-xs text-red-400 px-1" @click="widget.data.drafts.splice(idx, 1)">×</button>
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <input v-model="d.title" type="text" placeholder="Judul Knowledge…" :disabled="disabled" :class="field" />
                    <input v-model="d.category" type="text" placeholder="Kategori (opsional)" :disabled="disabled" :class="field" />
                </div>
                <textarea v-model="d.content" rows="2" placeholder="Isi knowledge…" :disabled="disabled" :class="field" />
            </div>
        </div>

        <!-- 8. PRODUCT & SERVICES -->
        <div v-else-if="widget.type === 'product_service'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <input v-model="pickerSearch" type="search" placeholder="Cari Product & Services…" :class="[field, '!w-64']" />
                <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.drafts.push({ name: '', type: 'product', price: '', usp: '', description: '', synced_id: null })">
                    + Product / Service Baru
                </button>
            </div>
            <div class="grid max-h-44 gap-1.5 overflow-y-auto rounded-xl border border-line bg-mist p-2 sm:grid-cols-2">
                <label v-for="p in filteredProducts" :key="p.id" class="flex items-start gap-2 rounded-lg p-2 text-xs hover:bg-surface cursor-pointer">
                    <input type="checkbox" :checked="widget.data.product_ids.includes(p.id)" :disabled="disabled" class="mt-0.5 rounded border-line" @change="toggleId('product_ids', p.id)" />
                    <div class="min-w-0">
                        <div class="font-medium text-ink truncate">{{ p.name }}</div>
                        <div class="text-[10px] text-stone-text">{{ p.type }} {{ p.price ? `· ${p.price}` : '' }}</div>
                    </div>
                </label>
                <p v-if="!filteredProducts.length" class="p-2 text-[11px] text-stone-text">Belum ada Product &amp; Services.</p>
            </div>

            <div v-for="(d, idx) in widget.data.drafts" :key="idx" class="space-y-2 rounded-xl border border-line bg-mist p-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-stone-text">Draft Product #{{ idx + 1 }}</span>
                    <div class="flex items-center gap-2">
                        <span v-if="d.synced_id" class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-400">✓ Tersimpan di Product &amp; Services</span>
                        <button
                            v-else-if="brand?.can_manage_assets && !disabled && d.name"
                            type="button"
                            :disabled="promotingKey === `prod-${idx}`"
                            class="rounded-lg bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:brightness-110 disabled:opacity-50"
                            @click="promoteProductDraft(d, idx)"
                        >
                            {{ promotingKey === `prod-${idx}` ? 'Menyimpan…' : 'Simpan ke Product & Services' }}
                        </button>
                        <button v-if="!disabled" type="button" class="text-xs text-red-400 px-1" @click="widget.data.drafts.splice(idx, 1)">×</button>
                    </div>
                </div>
                <div class="grid gap-2 sm:grid-cols-3">
                    <input v-model="d.name" type="text" placeholder="Nama produk / jasa" :disabled="disabled" :class="field" />
                    <select v-model="d.type" :disabled="disabled" :class="field">
                        <option value="product">Product</option>
                        <option value="service">Service</option>
                    </select>
                    <input v-model="d.price" type="text" placeholder="Harga (opsional)" :disabled="disabled" :class="field" />
                </div>
                <input v-model="d.usp" type="text" placeholder="USP / Key Benefits…" :disabled="disabled" :class="field" />
                <textarea v-model="d.description" rows="2" placeholder="Deskripsi…" :disabled="disabled" :class="field" />
            </div>
        </div>

        <!-- 9. CONTENT PILAR -->
        <div v-else-if="widget.type === 'content_pillar'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-[11px]" :class="totalPillarPct === 100 ? 'text-emerald-400' : 'text-amber-400'">
                    Total Alokasi: <b>{{ totalPillarPct }}%</b>
                </span>
                <div v-if="!disabled" class="flex gap-1.5">
                    <button v-if="brand?.pillars?.length" type="button" :class="btnSubtle" @click="importPillars">Import dari Content Pilar</button>
                    <button type="button" :class="btnSubtle" @click="widget.data.items.push({ pillar_id: null, name: '', percentage: 0, description: '', sample_topics: '' })">+ Add Pilar</button>
                </div>
            </div>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="space-y-2 rounded-xl border border-line bg-mist p-3">
                <div class="flex flex-wrap items-center gap-2">
                    <input v-model="item.name" type="text" placeholder="Nama Content Pilar" :disabled="disabled" :class="[field, 'min-w-[160px] flex-1']" />
                    <div class="flex items-center gap-1 w-24">
                        <input v-model.number="item.percentage" type="number" min="0" max="100" :disabled="disabled" :class="field" />
                        <span class="text-xs text-stone-text">%</span>
                    </div>
                    <span v-if="item.pillar_id" class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-400">✓ Di Menu</span>
                    <button
                        v-else-if="brand?.can_manage_assets && !disabled && item.name"
                        type="button"
                        :disabled="promotingKey === `pil-${idx}`"
                        class="rounded-lg bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:brightness-110"
                        @click="promotePillarItem(item, idx)"
                    >
                        Simpan ke Menu
                    </button>
                    <button v-if="!disabled" type="button" class="text-xs text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
                </div>
                <input v-model="item.description" type="text" placeholder="Deskripsi pilar…" :disabled="disabled" :class="field" />
                <input v-model="item.sample_topics" type="text" placeholder="Contoh topik (pisahkan koma)…" :disabled="disabled" :class="field" />
            </div>
        </div>

        <!-- 10. KPI -->
        <div v-else-if="widget.type === 'kpi'" class="space-y-2.5">
            <div v-if="!disabled" class="flex flex-wrap gap-1.5">
                <button type="button" :class="btnSubtle" @click="widget.data.items.push({ channel: 'Instagram', metric: 'Reach', baseline: '', target: '', unit: 'views', period: 'Monthly', notes: '' })">+ Reach</button>
                <button type="button" :class="btnSubtle" @click="widget.data.items.push({ channel: 'Instagram', metric: 'Engagement Rate', baseline: '', target: '', unit: '%', period: 'Monthly', notes: '' })">+ ER</button>
                <button type="button" :class="btnSubtle" @click="widget.data.items.push({ channel: 'Meta Ads', metric: 'ROAS', baseline: '', target: '', unit: 'x', period: 'Campaign', notes: '' })">+ ROAS</button>
                <button type="button" :class="btnSubtle" @click="widget.data.items.push({ channel: '', metric: '', baseline: '', target: '', unit: '', period: '', notes: '' })">+ Custom KPI</button>
            </div>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="grid gap-2 rounded-xl border border-line bg-mist p-2.5 sm:grid-cols-6">
                <input v-model="item.channel" type="text" placeholder="Channel" :disabled="disabled" :class="field" />
                <input v-model="item.metric" type="text" placeholder="Metric" :disabled="disabled" :class="field" />
                <input v-model="item.baseline" type="text" placeholder="Baseline" :disabled="disabled" :class="field" />
                <input v-model="item.target" type="text" placeholder="Target" :disabled="disabled" :class="field" />
                <input v-model="item.unit" type="text" placeholder="Unit" :disabled="disabled" :class="field" />
                <div class="flex gap-1">
                    <input v-model="item.period" type="text" placeholder="Periode" :disabled="disabled" :class="field" />
                    <button v-if="!disabled" type="button" class="text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
                </div>
            </div>
        </div>

        <!-- 11. CALENDAR PLAN -->
        <div v-else-if="widget.type === 'calendar_plan'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="inline-flex rounded-xl border border-line bg-mist p-1 text-xs">
                    <button v-for="m in ['yearly', 'monthly', 'daily', 'custom']" :key="m" type="button" :disabled="disabled" class="rounded-lg px-2.5 py-1 capitalize font-medium" :class="widget.data.mode === m ? 'bg-indigo-500 text-white' : 'text-stone-text'" @click="widget.data.mode = m">
                        {{ m }}
                    </button>
                </div>
                <div class="flex gap-2">
                    <input v-model="widget.data.start_date" type="date" :disabled="disabled" :class="[field, '!w-36']" />
                    <input v-model="widget.data.end_date" type="date" :disabled="disabled" :class="[field, '!w-36']" />
                </div>
            </div>
            <div v-if="!disabled" class="flex flex-wrap gap-1.5">
                <button type="button" :class="btnSubtle" @click="generateCalendarRows('quarters')">+ Q1–Q4</button>
                <button type="button" :class="btnSubtle" @click="generateCalendarRows('months')">+ Jan–Des</button>
                <button type="button" :class="btnSubtle" @click="generateCalendarRows('weeks')">+ Week 1–4</button>
                <button type="button" :class="btnSubtle" @click="generateCalendarRows('days')">+ 7 Hari</button>
                <button type="button" :class="btnSubtle" @click="widget.data.items.push({ period_label: '', date_start: '', date_end: '', theme: '', pillar: '', channel: '', deliverable: '', notes: '' })">+ Row</button>
            </div>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="space-y-1.5 rounded-xl border border-line bg-mist p-2.5">
                <div class="grid gap-2 sm:grid-cols-[140px_130px_130px_minmax(0,1fr)_auto]">
                    <input v-model="item.period_label" type="text" placeholder="Label" :disabled="disabled" :class="field" />
                    <input v-model="item.date_start" type="date" :disabled="disabled" :class="field" />
                    <input v-model="item.date_end" type="date" :disabled="disabled" :class="field" />
                    <input v-model="item.theme" type="text" placeholder="Tema / Fokus" :disabled="disabled" :class="field" />
                    <button v-if="!disabled" type="button" class="text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
                </div>
                <div class="grid gap-2 sm:grid-cols-3">
                    <input v-model="item.pillar" type="text" placeholder="Content Pilar" :disabled="disabled" :class="field" />
                    <input v-model="item.channel" type="text" placeholder="Channel" :disabled="disabled" :class="field" />
                    <input v-model="item.deliverable" type="text" placeholder="Deliverable" :disabled="disabled" :class="field" />
                </div>
            </div>
        </div>

        <!-- 12. CHECKLIST / REQUIREMENT -->
        <div v-else-if="widget.type === 'checklist'" class="space-y-2.5">
            <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.items.push({ category: '', item: '', pic: '', status: 'needed', notes: '' })">+ Add Requirement</button>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="grid gap-2 rounded-xl border border-line bg-mist p-2.5 sm:grid-cols-[120px_minmax(0,1fr)_120px_130px_auto]">
                <input v-model="item.category" type="text" placeholder="Kategori" :disabled="disabled" :class="field" />
                <input v-model="item.item" type="text" placeholder="Kebutuhan…" :disabled="disabled" :class="field" />
                <input v-model="item.pic" type="text" placeholder="PIC" :disabled="disabled" :class="field" />
                <select v-model="item.status" :disabled="disabled" :class="field">
                    <option value="needed">Needed</option>
                    <option value="in_progress">In Progress</option>
                    <option value="ready">Ready</option>
                </select>
                <button v-if="!disabled" type="button" class="text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
            </div>
        </div>

        <!-- 13. MATRIX (STP / SWOT / Funnel) -->
        <div v-else-if="widget.type === 'matrix'" class="space-y-3">
            <div v-if="!disabled" class="flex flex-wrap items-center gap-1.5">
                <button v-for="p in [{ k: 'stp', l: 'STP' }, { k: 'swot', l: 'SWOT' }, { k: 'funnel', l: 'TOFU-MOFU-BOFU' }]" :key="p.k" type="button" :class="btnSubtle" @click="applyMatrixPreset(p.k)">Preset: {{ p.l }}</button>
                <button type="button" :class="btnSubtle" @click="widget.data.cells.push({ title: 'Box', body: '' })">+ Add Box</button>
            </div>
            <div class="grid gap-2.5 sm:grid-cols-2">
                <div v-for="(c, idx) in widget.data.cells" :key="idx" class="space-y-1.5 rounded-xl border border-line bg-mist p-3">
                    <div class="flex items-center gap-1.5">
                        <input v-model="c.title" type="text" placeholder="Judul kotak…" :disabled="disabled" :class="[field, 'font-semibold']" />
                        <button v-if="!disabled && widget.data.cells.length > 1" type="button" class="text-red-400 px-1" @click="widget.data.cells.splice(idx, 1)">×</button>
                    </div>
                    <textarea v-model="c.body" rows="3" placeholder="Isi poin-poin…" :disabled="disabled" :class="field" />
                </div>
            </div>
        </div>

        <!-- 14. ALLOCATION BAR -->
        <div v-else-if="widget.type === 'allocation'" class="space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <input v-model="widget.data.title" type="text" placeholder="Judul alokasi…" :disabled="disabled" :class="[field, 'max-w-xs']" />
                <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.items.push({ label: '', percentage: 0, notes: '' })">+ Add Item</button>
            </div>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="grid gap-2 rounded-xl border border-line bg-mist p-2.5 sm:grid-cols-[minmax(0,1fr)_90px_minmax(0,1fr)_auto]">
                <input v-model="item.label" type="text" placeholder="Label (e.g. Meta Ads)" :disabled="disabled" :class="field" />
                <input v-model.number="item.percentage" type="number" min="0" max="100" :disabled="disabled" :class="field" />
                <input v-model="item.notes" type="text" placeholder="Catatan" :disabled="disabled" :class="field" />
                <button v-if="!disabled" type="button" class="text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
            </div>
        </div>

        <!-- 15. CALLOUT -->
        <div v-else-if="widget.type === 'callout'" class="space-y-2">
            <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_140px]">
                <input v-model="widget.data.label" type="text" placeholder="Label (e.g. Big Idea)" :disabled="disabled" :class="field" />
                <select v-model="widget.data.tone" :disabled="disabled" :class="field">
                    <option value="accent">Brand Accent</option>
                    <option value="info">Info</option>
                    <option value="success">Success</option>
                    <option value="warning">Warning</option>
                </select>
            </div>
            <textarea v-model="widget.data.text" rows="2" placeholder="Isi sorotan / highlight…" :disabled="disabled" :class="field" />
        </div>

        <!-- 16. LINK CARD -->
        <div v-else-if="widget.type === 'link_card'" class="space-y-2">
            <button v-if="!disabled" type="button" :class="btnSubtle" @click="widget.data.items.push({ title: '', url: '', description: '' })">+ Add Link</button>
            <div v-for="(item, idx) in widget.data.items" :key="idx" class="grid gap-2 rounded-xl border border-line bg-mist p-2.5 sm:grid-cols-[180px_minmax(0,1fr)_minmax(0,1fr)_auto]">
                <input v-model="item.title" type="text" placeholder="Judul Link" :disabled="disabled" :class="field" />
                <input v-model="item.url" type="url" placeholder="https://…" :disabled="disabled" :class="field" />
                <input v-model="item.description" type="text" placeholder="Keterangan" :disabled="disabled" :class="field" />
                <button v-if="!disabled" type="button" class="text-red-400 px-1" @click="widget.data.items.splice(idx, 1)">×</button>
            </div>
        </div>

        <!-- 17. DIVIDER -->
        <div v-else-if="widget.type === 'divider'" class="flex items-center gap-3 text-xs">
            <span class="text-stone-text">Style:</span>
            <select v-model="widget.data.style" :disabled="disabled" :class="[field, '!w-40']">
                <option value="line">Horizontal Line</option>
                <option value="space">Blank Spacer</option>
            </select>
        </div>
    </div>
</template>
