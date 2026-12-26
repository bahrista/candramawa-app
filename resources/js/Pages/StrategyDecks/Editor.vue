<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Icon from '../../Components/Icon.vue';
import SectionEditor from '../../Components/StrategyDeck/SectionEditor.vue';
import SlideRenderer from '../../Components/StrategyDeck/SlideRenderer.vue';
import { uid } from '../../lib/deckWidgets';

const props = defineProps({
    deck: { type: Object, default: null },
    brands: Array,
    prefillBrandId: { type: Number, default: null },
    starterTemplates: Array,
    knowledgeCategories: { type: Array, default: () => [] },
    statuses: Array,
    periodTypes: Array,
    abilities: Object,
});

const clone = (v) => JSON.parse(JSON.stringify(v));

const form = useForm({
    brand_id: props.deck?.brand_id ?? props.prefillBrandId ?? (props.brands.length === 1 ? props.brands[0].id : null),
    title: props.deck?.title ?? '',
    subtitle: props.deck?.subtitle ?? '',
    status: props.deck?.status ?? 'draft',
    theme_color: props.deck?.theme_color ?? '',
    period_type: props.deck?.period_type ?? 'monthly',
    period_start: props.deck?.period_start ?? '',
    period_end: props.deck?.period_end ?? '',
    // Starts at 0 sections for a brand new deck!
    sections: clone(props.deck?.sections ?? []),
});

const disabled = computed(() => !props.abilities?.canEdit);
const brand = computed(() => props.brands.find((b) => b.id === form.brand_id) ?? null);
const activeSlide = ref('cover');
const previewMode = ref(false);
const templateMenuOpen = ref(false);

watch(
    () => form.brand_id,
    () => {
        const b = brand.value;
        const ideaIds = new Set((b?.ideas || []).map((i) => i.id));
        const planIds = new Set((b?.content_plans || []).map((i) => i.id));
        const kbIds = new Set((b?.knowledge || []).map((i) => i.id));
        const prodIds = new Set((b?.products || []).map((i) => i.id));
        for (const s of form.sections) {
            for (const w of s.widgets || []) {
                if (w.type === 'content_idea') {
                    w.data.idea_ids = (w.data.idea_ids || []).filter((id) => ideaIds.has(id));
                    w.data.content_plan_ids = (w.data.content_plan_ids || []).filter((id) => planIds.has(id));
                } else if (w.type === 'knowledge_base') {
                    w.data.knowledge_ids = (w.data.knowledge_ids || []).filter((id) => kbIds.has(id));
                } else if (w.type === 'product_service') {
                    w.data.product_ids = (w.data.product_ids || []).filter((id) => prodIds.has(id));
                }
            }
        }
    },
);

const activeSection = computed(() => form.sections.find((s) => s.id === activeSlide.value) ?? null);
const enabledSections = computed(() => form.sections.filter((s) => s.enabled));
const totalSlides = computed(() => 1 + enabledSections.value.length);

const currentSlideNumber = computed(() => {
    if (activeSlide.value === 'cover') return 1;
    const idx = enabledSections.value.findIndex((s) => s.id === activeSlide.value);
    return idx >= 0 ? idx + 2 : 1;
});

const toMap = (arr) => Object.fromEntries((arr || []).map((x) => [x.id, x]));
const brandData = computed(() => ({
    ideas: toMap(brand.value?.ideas),
    contentPlans: toMap(brand.value?.content_plans),
    knowledge: toMap(brand.value?.knowledge),
    products: toMap(brand.value?.products),
    pillars: toMap(brand.value?.pillars),
}));

const periodLabel = computed(() => {
    const type = props.periodTypes.find((p) => p.value === form.period_type)?.label || form.period_type;
    if (form.period_start && form.period_end) return `${type} · ${form.period_start} – ${form.period_end}`;
    if (form.period_start) return `${type} · ${form.period_start}`;
    return type;
});

function addBlankSection() {
    templateMenuOpen.value = false;
    const sec = {
        id: uid('sec'),
        title: `Section ${form.sections.length + 1}`,
        subtitle: '',
        layout: 'single',
        enabled: true,
        widgets: [],
    };
    form.sections.push(sec);
    activeSlide.value = sec.id;
}

function addFromTemplate(tpl) {
    templateMenuOpen.value = false;
    const sec = clone(tpl);
    sec.id = uid('sec');
    sec.widgets = (sec.widgets || []).map((w) => ({ ...w, id: uid('w') }));
    form.sections.push(sec);
    activeSlide.value = sec.id;
}

function moveSection(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= form.sections.length) return;
    const [item] = form.sections.splice(index, 1);
    form.sections.splice(target, 0, item);
}

function removeSection(index) {
    const removed = form.sections[index];
    form.sections.splice(index, 1);
    if (activeSlide.value === removed.id) {
        activeSlide.value = form.sections[Math.max(0, index - 1)]?.id || 'cover';
    }
}

function onPromoted({ kind, item }) {
    if (!brand.value || !item) return;
    if (kind === 'idea') brand.value.ideas.unshift(item);
    else if (kind === 'knowledge') brand.value.knowledge.push(item);
    else if (kind === 'product') brand.value.products.push(item);
    else if (kind === 'pillar') brand.value.pillars.push(item);
}

function save() {
    const options = { preserveScroll: true, preserveState: 'errors' };
    if (props.deck) form.put(`/strategy-decks/${props.deck.id}`, options);
    else form.post('/strategy-decks', options);
}

function destroy() {
    if (window.confirm(`Delete strategy deck "${props.deck.title}"? This cannot be undone.`)) {
        router.delete(`/strategy-decks/${props.deck.id}`);
    }
}

const field = 'w-full rounded-xl border border-line bg-mist px-3 py-2 text-xs text-ink outline-none focus:border-indigo-500 disabled:opacity-60';
</script>

<template>
    <Head :title="deck ? deck.title : 'Add Plan &amp; Strategy'" />
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight">{{ deck ? deck.title : 'Add Plan & Strategy' }}</h1>
                <span class="rounded-full border border-line bg-mist px-2.5 py-0.5 text-xs font-medium text-stone-text">
                    {{ totalSlides }} slide{{ totalSlides === 1 ? '' : 's' }}
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-medium text-ink hover:bg-row-hover"
                    @click="previewMode = !previewMode"
                >
                    {{ previewMode ? 'Back to Editor' : 'Preview Slide' }}
                </button>
                <Link
                    v-if="deck"
                    :href="`/strategy-decks/${deck.id}/present`"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 px-3.5 py-2 text-xs font-semibold text-indigo-400 hover:bg-indigo-500/20"
                >
                    <Icon name="play" class="h-3.5 w-3.5" /> Present Deck
                </Link>
                <button
                    v-if="abilities?.canEdit"
                    type="button"
                    class="rounded-xl bg-indigo-500 px-4 py-2 text-xs font-semibold text-white hover:brightness-110 disabled:opacity-50"
                    :disabled="form.processing"
                    @click="save"
                >
                    {{ form.processing ? 'Saving…' : (deck ? 'Save Deck' : 'Create Deck') }}
                </button>
                <button
                    v-if="abilities?.canDelete"
                    type="button"
                    class="rounded-xl border border-red-400/30 px-3 py-2 text-xs font-medium text-red-400 hover:bg-red-500/10"
                    @click="destroy"
                >
                    Delete
                </button>
            </div>
        </div>

        <div v-if="Object.keys(form.errors).length" role="alert" class="mb-4 rounded-xl border border-red-400/40 bg-red-500/10 px-4 py-3 text-xs text-red-300">
            <div v-for="(msg, k) in form.errors" :key="k">{{ msg }}</div>
        </div>

        <div class="grid gap-5 lg:grid-cols-[290px_minmax(0,1fr)]">
            <!-- Left Slide Outline Rail -->
            <aside class="space-y-2 rounded-2xl border border-line bg-surface p-3 lg:sticky lg:top-20 lg:self-start">
                <div class="flex items-center justify-between px-1.5 pb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-stone-text">Deck Outline</span>
                    <span v-if="form.isDirty" class="text-[10px] font-medium text-amber-400">Unsaved</span>
                </div>

                <!-- Cover -->
                <button
                    type="button"
                    class="flex w-full items-center gap-2.5 rounded-xl border px-3 py-2.5 text-left text-xs transition"
                    :class="activeSlide === 'cover' ? 'border-indigo-500 bg-indigo-500/10 text-ink' : 'border-line bg-mist text-stone-text hover:text-ink'"
                    @click="activeSlide = 'cover'"
                >
                    <span class="grid h-5 w-5 shrink-0 place-items-center rounded-md bg-indigo-500 text-[10px] font-bold text-white">C</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold truncate">Cover &amp; Deck Info</div>
                        <div class="text-[10px] text-stone-text truncate">{{ form.title || 'Judul deck' }}</div>
                    </div>
                </button>

                <!-- 0-section empty hint -->
                <p v-if="!form.sections.length" class="rounded-xl border border-dashed border-line bg-mist px-3 py-3 text-center text-[11px] text-stone-text">
                    Belum ada section (0). Klik <b>+ Blank Section</b> atau pilih template di bawah.
                </p>

                <!-- Section list -->
                <div v-else class="max-h-[54vh] space-y-1.5 overflow-y-auto pr-0.5">
                    <div
                        v-for="(sec, idx) in form.sections"
                        :key="sec.id"
                        class="group flex items-center gap-1.5 rounded-xl border px-2.5 py-2 text-xs transition"
                        :class="[
                            activeSlide === sec.id ? 'border-indigo-500 bg-indigo-500/10 text-ink' : 'border-line bg-mist text-stone-text hover:text-ink',
                            !sec.enabled ? 'opacity-50' : '',
                        ]"
                    >
                        <input v-model="sec.enabled" type="checkbox" title="Include slide" :disabled="disabled" class="rounded border-line" />
                        <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" @click="activeSlide = sec.id">
                            <span class="w-4 shrink-0 text-[11px] font-mono text-stone-text">{{ idx + 1 }}</span>
                            <span class="truncate font-medium">{{ sec.title }}</span>
                        </button>
                        <div v-if="!disabled" class="flex shrink-0 items-center gap-0.5 opacity-70 group-hover:opacity-100">
                            <button type="button" title="Move up" class="rounded p-1 hover:bg-row-hover disabled:opacity-30" :disabled="idx === 0" @click="moveSection(idx, -1)">
                                <Icon name="arrowUp" class="h-3 w-3" />
                            </button>
                            <button type="button" title="Move down" class="rounded p-1 hover:bg-row-hover disabled:opacity-30" :disabled="idx === form.sections.length - 1" @click="moveSection(idx, 1)">
                                <Icon name="arrowDown" class="h-3 w-3" />
                            </button>
                            <button type="button" title="Remove" class="rounded p-1 text-red-400 hover:bg-red-500/10" @click="removeSection(idx)">×</button>
                        </div>
                    </div>
                </div>

                <!-- Add Blank Section / Starter Template -->
                <div v-if="!disabled" class="space-y-1.5 pt-1">
                    <button
                        type="button"
                        class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-indigo-500 px-3 py-2 text-xs font-semibold text-white hover:brightness-110"
                        @click="addBlankSection"
                    >
                        <Icon name="plus" class="h-3.5 w-3.5" /> Blank Section
                    </button>
                    <button
                        type="button"
                        class="flex w-full items-center justify-center gap-1.5 rounded-xl border border-line bg-mist px-3 py-1.5 text-xs font-medium text-ink hover:bg-row-hover"
                        @click="templateMenuOpen = !templateMenuOpen"
                    >
                        + From Starter Template
                    </button>
                    <div v-if="templateMenuOpen" class="max-h-56 space-y-0.5 overflow-y-auto rounded-xl border border-line bg-surface p-1.5 text-xs shadow-lg">
                        <button
                            v-for="tpl in starterTemplates"
                            :key="tpl.id"
                            type="button"
                            class="block w-full rounded-lg px-2.5 py-1.5 text-left text-ink hover:bg-mist"
                            @click="addFromTemplate(tpl)"
                        >
                            + {{ tpl.title }}
                        </button>
                    </div>
                </div>

                <div class="border-t border-line pt-2 text-center">
                    <Link href="/strategy-decks" class="text-[11px] font-medium text-stone-text hover:text-ink">← Back to All Plan &amp; Strategy</Link>
                </div>
            </aside>

            <!-- Main Pane -->
            <div class="min-w-0">
                <SlideRenderer
                    v-if="previewMode"
                    :slide="activeSlide === 'cover' || !activeSection ? { kind: 'cover' } : activeSection"
                    :deck="form"
                    :brand="brand"
                    :brand-data="brandData"
                    :period-label="periodLabel"
                    :slide-number="currentSlideNumber"
                    :total-slides="totalSlides"
                />

                <!-- Cover Editor -->
                <div v-else-if="activeSlide === 'cover' || !activeSection" class="space-y-4 rounded-2xl border border-line bg-surface p-5">
                    <div>
                        <h2 class="text-sm font-semibold">Cover Slide &amp; Deck Info</h2>
                        <p class="text-xs text-stone-text">Atur brand, judul presentasi, periode strategi, dan warna aksen deck. Mulai tambahkan section dari panel kiri.</p>
                    </div>

                    <div v-if="!brands.length" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                        Anda belum memiliki akses membuat Plan &amp; Strategy untuk brand manapun.
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-stone-text">Brand *</span>
                            <select v-model="form.brand_id" :disabled="disabled" :class="field">
                                <option :value="null" disabled>Pilih brand…</option>
                                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-stone-text">Status</span>
                            <select v-model="form.status" :disabled="disabled" :class="field">
                                <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                            </select>
                        </label>
                    </div>

                    <label class="block space-y-1">
                        <span class="text-xs font-medium text-stone-text">Judul Deck Presentasi *</span>
                        <input v-model="form.title" type="text" maxlength="255" placeholder="Contoh: Social Media & Campaign Strategy Q1 2027" :disabled="disabled" :class="field" />
                    </label>

                    <label class="block space-y-1">
                        <span class="text-xs font-medium text-stone-text">Subtitle / Deskripsi Cover</span>
                        <input v-model="form.subtitle" type="text" maxlength="255" placeholder="Contoh: Growth Roadmap, Content Pillar & Creative Execution" :disabled="disabled" :class="field" />
                    </label>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-stone-text">Periode</span>
                            <select v-model="form.period_type" :disabled="disabled" :class="field">
                                <option v-for="p in periodTypes" :key="p.value" :value="p.value">{{ p.label }}</option>
                            </select>
                        </label>
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-stone-text">Start Date</span>
                            <input v-model="form.period_start" type="date" :disabled="disabled" :class="field" />
                        </label>
                        <label class="space-y-1">
                            <span class="text-xs font-medium text-stone-text">End Date</span>
                            <input v-model="form.period_end" type="date" :disabled="disabled" :class="field" />
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <label class="flex items-center gap-2 rounded-xl border border-line bg-mist px-3 py-2 text-xs text-stone-text cursor-pointer">
                            <input
                                type="color"
                                :value="form.theme_color || brand?.color || '#f6821f'"
                                :disabled="disabled"
                                class="h-6 w-6 cursor-pointer rounded border-0 bg-transparent p-0"
                                @input="form.theme_color = $event.target.value"
                            />
                            <span>Deck Accent Color: <b class="font-mono text-ink">{{ form.theme_color || 'Brand default' }}</b></span>
                        </label>
                        <button v-if="form.theme_color && !disabled" type="button" class="text-xs text-stone-text hover:text-ink" @click="form.theme_color = ''">
                            Reset to brand color
                        </button>
                    </div>
                </div>

                <!-- Widget Section Editor -->
                <SectionEditor
                    v-else
                    :key="activeSection.id"
                    :section="activeSection"
                    :brand="brand"
                    :knowledge-categories="knowledgeCategories"
                    :disabled="disabled"
                    @promoted="onPromoted"
                />
            </div>
        </div>
    </AppLayout>
</template>
