<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Icon from './Icon.vue';

const props = defineProps({ entries: Array, modelValue: Boolean });
const emit = defineEmits(['update:modelValue']);

const q = ref('');
const active = ref(0);
const input = ref(null);

const results = computed(() => {
    const term = q.value.trim().toLowerCase();
    return props.entries.filter((e) => !term || `${e.label} ${e.group ?? ''}`.toLowerCase().includes(term));
});

const close = () => emit('update:modelValue', false);
const go = () => {
    const entry = results.value[active.value];
    if (!entry) return;
    close();
    router.visit(entry.href);
};
const move = (d) => {
    if (!results.value.length) return;
    active.value = (active.value + d + results.value.length) % results.value.length;
};

watch(() => props.modelValue, async (open) => {
    if (open) {
        q.value = '';
        active.value = 0;
        await nextTick();
        input.value?.focus();
    }
});
watch(q, () => (active.value = 0));

const onKey = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        emit('update:modelValue', !props.modelValue);
    }
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <div v-if="modelValue" class="palette-overlay" @click.self="close" @keydown.esc.prevent.stop="close">
        <div class="palette" role="dialog" aria-modal="true" aria-label="Search pages">
            <input
                ref="input"
                v-model="q"
                type="search"
                class="palette-input"
                placeholder="Search pages…"
                aria-label="Search pages"
                autocomplete="off"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="go"
            />
            <ul class="palette-list" role="listbox">
                <li v-for="(e, i) in results" :key="e.href" role="presentation">
                    <a :href="e.href" class="palette-row" :class="{ 'is-on': i === active }" role="option" :aria-selected="i === active" tabindex="-1" @click.prevent="active = i; go()" @mousemove="active = i">
                        <Icon :name="e.icon" />
                        <span>{{ e.label }}</span>
                        <small v-if="e.group" class="palette-group">{{ e.group }}</small>
                    </a>
                </li>
            </ul>
            <p v-if="!results.length" class="palette-empty">No pages found.</p>
            <div class="palette-foot" aria-hidden="true">
                <span><kbd class="kbd">↑</kbd> <kbd class="kbd">↓</kbd> move</span>
                <span><kbd class="kbd">Enter</kbd> open</span>
                <span><kbd class="kbd">Esc</kbd> close</span>
            </div>
        </div>
    </div>
</template>
