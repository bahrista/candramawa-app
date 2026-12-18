<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';

const props = defineProps({ entries: Object, type: String, types: Object });
const filter = (e) => router.get('/settings/activity', { type: e.target.value || undefined }, { preserveState: true, replace: true });
</script>

<template>
    <Head title="Settings · Activity log" />
    <SettingsLayout>
        <div class="mb-4 flex items-center gap-3">
            <label class="text-sm text-slate-600" for="type">Show</label>
            <select id="type" :value="props.type ?? ''" class="rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm" @change="filter">
                <option value="">Everything</option>
                <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
            </select>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-surface">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500">
                    <tr><th class="px-4 py-2">When</th><th class="px-4 py-2">Who</th><th class="px-4 py-2">What</th><th class="px-4 py-2">IP</th></tr>
                </thead>
                <tbody>
                    <tr v-for="e in entries.data" :key="e.id" class="border-t border-slate-100">
                        <td class="whitespace-nowrap px-4 py-2 text-slate-600">{{ e.when }}</td>
                        <td class="px-4 py-2">{{ e.user ?? 'Guest / system' }}</td>
                        <td class="px-4 py-2">{{ e.description }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-slate-500">{{ e.ip }}</td>
                    </tr>
                    <tr v-if="!entries.data.length"><td colspan="4" class="px-4 py-6 text-center text-slate-500">Nothing recorded yet.</td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="entries.last_page > 1" class="mt-4 flex flex-wrap gap-1">
            <template v-for="l in entries.links" :key="l.label">
                <Link v-if="l.url" :href="l.url" v-html="l.label" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-surface'" />
                <span v-else v-html="l.label" class="rounded border border-slate-200 px-3 py-1 text-sm text-slate-400" />
            </template>
        </div>
    </SettingsLayout>
</template>
