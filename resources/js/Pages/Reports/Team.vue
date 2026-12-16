<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import ReportFilters from '../../Components/Report/ReportFilters.vue';

const props = defineProps({ filters: Object, brands: Array, report: Object });
const fmt = (v, unit = '') => (v === null || v === undefined ? '–' : `${v}${unit}`);
const s = computed(() => props.report.summary);
const maxInvolved = computed(() => Math.max(1, ...props.report.people.map((p) => p.involved)));
const rateTone = (v, goodAbove) => (v === null ? '' : (goodAbove ? v >= 80 : v <= 25) ? 'text-green-700' : (goodAbove ? v < 50 : v > 50) ? 'text-crimson' : '');
</script>

<template>
    <Head title="Team Performance" />
    <AppLayout>
        <h1 class="mb-1 text-2xl font-semibold">Team Performance</h1>
        <p class="mb-4 text-sm text-stone-text">Based on the content plans of the brands you manage. A plan counts for every person on it (owner, multimedia, copywriter or publisher).</p>
        <ReportFilters url="/reports/team" :filters="filters" :brands="brands" />

        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-lg border border-line bg-white p-4"><div class="text-xs text-stone-text">People</div><div class="mt-1 font-display text-2xl font-semibold">{{ s.people }}</div></div>
            <div class="rounded-lg border border-line bg-white p-4"><div class="text-xs text-stone-text">Avg. plans per person</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.avg_per_person) }}</div></div>
            <div class="rounded-lg border border-line bg-white p-4"><div class="text-xs text-stone-text">Team revision rate</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.revision_rate, '%') }}</div></div>
            <div class="rounded-lg border border-line bg-white p-4"><div class="text-xs text-stone-text">Team on-time submission</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.on_time_rate, '%') }}</div><div v-if="s.busiest" class="mt-0.5 text-[11px] text-stone-text">Most in progress: {{ s.busiest }}</div></div>
        </div>

        <div v-if="report.people.length" class="overflow-x-auto rounded-lg border border-line bg-white">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-stone-text">
                    <tr>
                        <th class="px-4 py-2">Person</th><th class="px-3 py-2">Plans</th><th class="px-3 py-2">Owner</th><th class="px-3 py-2">Multimedia</th><th class="px-3 py-2">Copy</th><th class="px-3 py-2">Publisher</th>
                        <th class="px-3 py-2">Approved</th><th class="px-3 py-2">In progress</th><th class="px-3 py-2" title="Reviewed plans that were sent back at least once">Revision rate</th><th class="px-3 py-2" title="Sent to review before the deadline">On time</th><th class="px-3 py-2" title="Production start to review, for multimedia work">Avg. days to submit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="p in report.people" :key="p.id">
                        <td class="px-4 py-2.5"><div class="font-medium">{{ p.name }}</div><div v-if="p.job_title" class="text-xs text-stone-text">{{ p.job_title }}</div></td>
                        <td class="px-3 py-2.5"><div class="flex items-center gap-2"><b class="w-6">{{ p.involved }}</b><div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-slate-800" :style="{ width: (p.involved / maxInvolved) * 100 + '%' }"></div></div></div></td>
                        <td class="px-3 py-2.5">{{ p.owner || '–' }}</td><td class="px-3 py-2.5">{{ p.creator || '–' }}</td><td class="px-3 py-2.5">{{ p.copy || '–' }}</td><td class="px-3 py-2.5">{{ p.publisher || '–' }}</td>
                        <td class="px-3 py-2.5">{{ p.approved }}</td><td class="px-3 py-2.5">{{ p.in_progress }}</td>
                        <td class="px-3 py-2.5 font-medium" :class="rateTone(p.revision_rate, false)">{{ fmt(p.revision_rate, '%') }}</td>
                        <td class="px-3 py-2.5 font-medium" :class="rateTone(p.on_time_rate, true)">{{ fmt(p.on_time_rate, '%') }}</td>
                        <td class="px-3 py-2.5">{{ fmt(p.avg_submit_days) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-stone-text">No content plans for this selection.</div>
    </AppLayout>
</template>
