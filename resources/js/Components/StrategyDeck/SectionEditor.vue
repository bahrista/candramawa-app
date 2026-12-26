<script setup>
import { ref } from 'vue';
import Icon from '../Icon.vue';
import WidgetEditor from './WidgetEditor.vue';
import { createWidget, WIDGET_GROUPS } from '../../lib/deckWidgets';

const props = defineProps({
    section: { type: Object, required: true },
    brand: { type: Object, default: null },
    knowledgeCategories: { type: Array, default: () => [] },
    disabled: Boolean,
});

const emit = defineEmits(['promoted']);
const pickerOpen = ref(false);

function addWidget(type) {
    props.section.widgets.push(createWidget(type, 0));
    pickerOpen.value = false;
}

function moveWidget(idx, delta) {
    const target = idx + delta;
    if (target < 0 || target >= props.section.widgets.length) return;
    const [w] = props.section.widgets.splice(idx, 1);
    props.section.widgets.splice(target, 0, w);
}

function duplicateWidget(idx) {
    const src = props.section.widgets[idx];
    const copy = JSON.parse(JSON.stringify(src));
    copy.id = `w_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 6)}`;
    props.section.widgets.splice(idx + 1, 0, copy);
}

const field = 'w-full rounded-xl border border-line bg-mist px-3 py-2 text-xs text-ink outline-none focus:border-indigo-500 disabled:opacity-60';
</script>

<template>
    <div class="space-y-4">
        <!-- Section Meta & Layout -->
        <div class="rounded-2xl border border-line bg-surface p-4 space-y-3">
            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                <label class="space-y-1">
                    <span class="text-[11px] font-semibold uppercase tracking-wide text-stone-text">Section Title</span>
                    <input v-model="section.title" type="text" maxlength="150" :disabled="disabled" :class="field" />
                </label>
                <label class="space-y-1">
                    <span class="text-[11px] font-semibold uppercase tracking-wide text-stone-text">Subtitle</span>
                    <input v-model="section.subtitle" type="text" maxlength="255" placeholder="Opsional…" :disabled="disabled" :class="field" />
                </label>
                <div class="space-y-1">
                    <span class="block text-[11px] font-semibold uppercase tracking-wide text-stone-text">Layout</span>
                    <div class="inline-flex rounded-xl border border-line bg-mist p-1 text-xs">
                        <button
                            v-for="l in [
                                { v: 'single', l: '1 Col' },
                                { v: 'two_col', l: '2 Col' },
                                { v: 'three_col', l: '3 Col' },
                            ]"
                            :key="l.v"
                            type="button"
                            :disabled="disabled"
                            class="rounded-lg px-2.5 py-1 font-medium transition"
                            :class="section.layout === l.v ? 'bg-indigo-500 text-white' : 'text-stone-text hover:text-ink'"
                            @click="section.layout = l.v"
                        >
                            {{ l.l }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Empty widgets hint -->
        <div v-if="!section.widgets?.length" class="rounded-2xl border border-dashed border-line bg-surface p-8 text-center">
            <p class="text-sm font-medium text-ink">Section ini masih kosong (Blank Section).</p>
            <p class="mt-1 text-xs text-stone-text">Tambahkan widget seperti Title, Text, Table, Image, Embed, Idea, Knowledge Base, Product, Content Pilar, KPI, atau Calendar Plan.</p>
        </div>

        <!-- Widgets List -->
        <WidgetEditor
            v-for="(w, idx) in section.widgets"
            :key="w.id"
            :widget="w"
            :brand="brand"
            :layout="section.layout"
            :knowledge-categories="knowledgeCategories"
            :index="idx"
            :total="section.widgets.length"
            :disabled="disabled"
            @move-up="moveWidget(idx, -1)"
            @move-down="moveWidget(idx, 1)"
            @duplicate="duplicateWidget(idx)"
            @remove="section.widgets.splice(idx, 1)"
            @promoted="emit('promoted', $event)"
        />

        <!-- Add Widget Picker -->
        <div v-if="!disabled" class="space-y-3">
            <button
                type="button"
                class="flex w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-indigo-500/50 bg-indigo-500/5 px-4 py-3 text-xs font-semibold text-indigo-400 hover:bg-indigo-500/10"
                @click="pickerOpen = !pickerOpen"
            >
                <Icon name="plus" class="h-4 w-4" /> {{ pickerOpen ? 'Tutup Pilihan Widget' : '+ Add Widget' }}
            </button>

            <div v-if="pickerOpen" class="space-y-4 rounded-2xl border border-line bg-surface p-4 shadow-lg">
                <div v-for="grp in WIDGET_GROUPS" :key="grp.label" class="space-y-2">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-stone-text">{{ grp.label }}</div>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="item in grp.items"
                            :key="item.type"
                            type="button"
                            class="rounded-xl border border-line bg-mist p-3 text-left transition hover:border-indigo-500 hover:bg-row-hover"
                            @click="addWidget(item.type)"
                        >
                            <div class="text-xs font-semibold text-ink">{{ item.label }}</div>
                            <div class="mt-0.5 text-[11px] text-stone-text">{{ item.desc }}</div>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
