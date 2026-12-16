<script setup>
import { computed } from 'vue';

// Horizontal bars: one row per item ({ label, total, approved? }). The longest bar fills the width.
const props = defineProps({ items: Array, color: { type: String, default: 'bg-slate-800' } });
const max = computed(() => Math.max(1, ...props.items.map((i) => i.total)));
</script>

<template>
    <ul v-if="items.length" class="space-y-2 text-sm">
        <li v-for="i in items" :key="i.label">
            <div class="mb-0.5 flex justify-between gap-2"><span class="truncate">{{ i.label }}</span><b>{{ i.total }}</b></div>
            <div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :class="color" :style="{ width: (i.total / max) * 100 + '%' }"></div></div>
        </li>
    </ul>
    <p v-else class="text-sm text-stone-text">No data for this selection.</p>
</template>
