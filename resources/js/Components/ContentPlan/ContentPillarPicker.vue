<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    pillars: { type: Array, default: () => [] },
    modelValue: { type: Array, default: () => [] },
    brandSelected: Boolean,
    disabled: Boolean,
    error: String,
});
const emit = defineEmits(['update:modelValue']);

const root = ref(null);
const trigger = ref(null);
const menu = ref(null);
const open = ref(false);
const query = ref('');
const menuStyle = ref({});

const selectedSet = computed(() => new Set(props.modelValue.map(Number)));
const selectedPillars = computed(() => {
    const byId = new Map(props.pillars.map((p) => [Number(p.id), p]));
    return props.modelValue.map((id) => byId.get(Number(id))).filter(Boolean);
});
const visiblePillars = computed(() => {
    const q = query.value.trim().toLowerCase();
    return q ? props.pillars.filter((p) => p.name.toLowerCase().includes(q)) : props.pillars;
});

function positionMenu() {
    const el = trigger.value;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const spaceBelow = window.innerHeight - rect.bottom - 12;
    const spaceAbove = rect.top - 12;
    const openBelow = spaceBelow >= 220 || spaceBelow >= spaceAbove;

    menuStyle.value = {
        left: `${Math.round(rect.left)}px`,
        width: `${Math.round(rect.width)}px`,
        backgroundColor: 'var(--color-surface)',
        ...(openBelow
            ? { top: `${Math.round(rect.bottom + 4)}px`, maxHeight: `${Math.max(180, Math.min(340, spaceBelow))}px` }
            : { bottom: `${Math.round(window.innerHeight - rect.top + 4)}px`, maxHeight: `${Math.max(180, Math.min(340, spaceAbove))}px` }),
    };
}

function toggle(id) {
    if (props.disabled) return;
    const numId = Number(id);
    const next = selectedSet.value.has(numId)
        ? props.modelValue.filter((v) => Number(v) !== numId)
        : [...props.modelValue, numId];
    emit('update:modelValue', next);
}

function clear() {
    if (!props.disabled) emit('update:modelValue', []);
}

function onDocMouseDown(e) {
    if (open.value && !root.value?.contains(e.target) && !menu.value?.contains(e.target)) {
        open.value = false;
    }
}

function onDocKeyDown(e) {
    if (open.value && e.key === 'Escape') {
        open.value = false;
    }
}

function onViewportChange() {
    if (open.value) positionMenu();
}

watch(open, (isOpen) => {
    if (isOpen) nextTick(positionMenu);
});

watch(
    () => [props.disabled, props.brandSelected],
    ([disabled, brandSelected]) => {
        if (disabled || !brandSelected) open.value = false;
    },
);

onMounted(() => {
    document.addEventListener('mousedown', onDocMouseDown);
    document.addEventListener('keydown', onDocKeyDown);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);
});

onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocMouseDown);
    document.removeEventListener('keydown', onDocKeyDown);
    window.removeEventListener('resize', onViewportChange);
    window.removeEventListener('scroll', onViewportChange, true);
});
</script>

<template>
    <div ref="root" class="relative">
        <span class="mb-1 block text-sm font-medium text-slate-700">
            Content pillar <span class="font-normal text-slate-400">(optional)</span>
        </span>

        <button
            ref="trigger"
            type="button"
            :disabled="disabled || !brandSelected"
            :aria-expanded="open"
            aria-haspopup="listbox"
            class="flex min-h-[38px] w-full items-center justify-between gap-2 rounded-md border bg-surface px-3 py-1.5 text-left text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500"
            :class="error ? 'border-red-400' : 'border-slate-300'"
            @click="open = !open"
        >
            <span class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                <span v-if="!brandSelected" class="text-slate-500">Choose a brand first</span>
                <span v-else-if="!selectedPillars.length" class="text-slate-500">Choose content pillars</span>
                <span
                    v-for="p in selectedPillars"
                    :key="p.id"
                    class="inline-flex items-center gap-1 rounded-full bg-indigo-50 py-0.5 pl-2 pr-1 text-xs font-medium text-indigo-700"
                >
                    <span>{{ p.archived ? `${p.name} (archived)` : p.name }}</span>
                    <span
                        v-if="!disabled"
                        role="button"
                        tabindex="0"
                        class="inline-flex h-4 w-4 items-center justify-center rounded-full text-indigo-400 hover:bg-indigo-100 hover:text-indigo-700"
                        :aria-label="`Remove ${p.name}`"
                        @click.stop="toggle(p.id)"
                        @keydown.enter.stop.prevent="toggle(p.id)"
                        @keydown.space.stop.prevent="toggle(p.id)"
                    >×</span>
                </span>
            </span>

            <svg
                class="h-4 w-4 shrink-0 text-slate-400 transition-transform"
                :class="open ? 'rotate-180' : ''"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                viewBox="0 0 24 24"
                aria-hidden="true"
            >
                <path d="M6 9l6 6 6-6" />
            </svg>
        </button>

        <Teleport to="body">
            <div
                v-if="open && brandSelected && !disabled"
                ref="menu"
                :style="menuStyle"
                class="fixed z-[80] flex flex-col overflow-hidden rounded-lg border border-line shadow-2xl"
                role="listbox"
                aria-multiselectable="true"
            >
                <div v-if="pillars.length > 5" class="border-b border-line-soft p-2">
                    <input
                        v-model="query"
                        type="search"
                        placeholder="Search content pillars…"
                        aria-label="Search content pillars"
                        class="w-full rounded border border-slate-200 px-2.5 py-1.5 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    />
                </div>

                <div v-if="visiblePillars.length" class="min-h-0 flex-1 overflow-y-auto py-1">
                    <label
                        v-for="p in visiblePillars"
                        :key="p.id"
                        class="flex cursor-pointer items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
                        :class="selectedSet.has(Number(p.id)) ? 'bg-indigo-50/50 font-medium text-indigo-700' : ''"
                    >
                        <input
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300 accent-indigo-600"
                            :checked="selectedSet.has(Number(p.id))"
                            @change="toggle(p.id)"
                        />
                        <span class="min-w-0 flex-1 truncate">{{ p.archived ? `${p.name} (archived)` : p.name }}</span>
                    </label>
                </div>
                <p v-else class="px-3 py-4 text-center text-sm text-slate-500">
                    <template v-if="pillars.length">No content pillar matches “{{ query }}”.</template>
                    <template v-else>No content pillars available.</template>
                </p>

                <div class="flex items-center justify-between border-t border-line-soft bg-slate-50 px-3 py-1.5 text-xs">
                    <span class="text-slate-500">{{ selectedPillars.length }} selected</span>
                    <div class="flex items-center gap-3">
                        <button v-if="selectedPillars.length" type="button" class="text-slate-600 hover:text-slate-900 hover:underline" @click="clear">Clear</button>
                        <button type="button" class="font-medium text-indigo-600 hover:underline" @click="open = false">Done</button>
                    </div>
                </div>
            </div>
        </Teleport>

        <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
    </div>
</template>
