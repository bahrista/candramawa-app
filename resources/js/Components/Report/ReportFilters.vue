<script setup>
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';

// Brand + publish date range. Presets fill the dates in; everything is sent as query parameters.
const props = defineProps({ url: String, filters: Object, brands: Array, agencies: { type: Array, default: () => [] } });
const f = reactive({ agency: props.filters.agency ?? '', brand: props.filters.brand ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });

const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const apply = () => router.get(props.url, Object.fromEntries(Object.entries(f).filter(([, v]) => v !== '' && v !== null)), { preserveState: true, preserveScroll: true, replace: true });

const preset = (kind) => {
    const now = new Date();
    if (kind === 'all') [f.from, f.to] = ['', ''];
    if (kind === 'month') [f.from, f.to] = [ymd(new Date(now.getFullYear(), now.getMonth(), 1)), ymd(new Date(now.getFullYear(), now.getMonth() + 1, 0))];
    if (kind === '90') [f.from, f.to] = [ymd(new Date(now.getTime() - 89 * 864e5)), ymd(now)];
    if (kind === 'year') [f.from, f.to] = [`${now.getFullYear()}-01-01`, `${now.getFullYear()}-12-31`];
    apply();
};
</script>

<template>
    <form class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-line bg-surface p-3" @submit.prevent="apply">
        <label v-if="agencies.length" class="text-xs text-stone-text">Agency
            <select v-model="f.agency" class="mt-1 block rounded-md border border-slate-300 bg-surface px-2 py-1.5 text-sm text-ink" @change="apply">
                <option value="">All agencies</option>
                <option v-for="a in agencies" :key="a.id" :value="a.id">{{ a.name }}</option>
            </select>
        </label>
        <label class="text-xs text-stone-text">Brand
            <select v-model="f.brand" class="mt-1 block rounded-md border border-slate-300 bg-surface px-2 py-1.5 text-sm text-ink" @change="apply">
                <option value="">All brands</option>
                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
        </label>
        <label class="text-xs text-stone-text">Publish from<input v-model="f.from" type="date" class="mt-1 block rounded-md border border-slate-300 px-2 py-1.5 text-sm text-ink" @change="apply" /></label>
        <label class="text-xs text-stone-text">to<input v-model="f.to" type="date" class="mt-1 block rounded-md border border-slate-300 px-2 py-1.5 text-sm text-ink" @change="apply" /></label>
        <div class="flex flex-wrap gap-1.5 text-xs">
            <button v-for="p in [['month', 'This month'], ['90', 'Last 90 days'], ['year', 'This year'], ['all', 'All time']]" :key="p[0]" type="button" class="rounded-full border border-slate-300 px-2.5 py-1 hover:bg-slate-50" @click="preset(p[0])">{{ p[1] }}</button>
        </div>
    </form>
</template>
