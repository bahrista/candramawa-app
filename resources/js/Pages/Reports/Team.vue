<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import ReportFilters from '../../Components/Report/ReportFilters.vue';

const props = defineProps({ filters: Object, brands: Array, agencies: Array, report: Object });
const fmt = (v, unit = '') => (v === null || v === undefined ? '–' : `${v}${unit}`);
const s = computed(() => props.report.summary);
// shade of a count cell: the larger the share of the type's plans, the darker
const heat = (n, total) => (n / total >= 0.5 ? 'bg-btn text-white' : n / total >= 0.2 ? 'bg-slate-300 text-slate-900' : 'bg-slate-100 text-slate-700');
const maxInvolved = computed(() => Math.max(1, ...props.report.people.map((p) => p.involved)));
const rateTone = (v, goodAbove) => (v === null ? '' : (goodAbove ? v >= 80 : v <= 25) ? 'text-green-700' : (goodAbove ? v < 50 : v > 50) ? 'text-crimson' : '');
</script>

<template>
    <Head title="Team Performance" />
    <AppLayout>
        <h1 class="mb-1 text-2xl font-semibold">Team Performance</h1>
        <p class="mb-4 text-sm text-stone-text">Based on the content plans of the brands you manage. Pick an agency to see the performance of its whole team across all its brands. A plan counts for every person on it (owner, multimedia, copywriter or publisher).</p>
        <ReportFilters url="/reports/team" :filters="filters" :brands="brands" :agencies="agencies" />

        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-lg border border-line bg-surface p-4"><div class="text-xs text-stone-text">People</div><div class="mt-1 font-display text-2xl font-semibold">{{ s.people }}</div></div>
            <div class="rounded-lg border border-line bg-surface p-4"><div class="text-xs text-stone-text">Avg. plans per person</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.avg_per_person) }}</div></div>
            <div class="rounded-lg border border-line bg-surface p-4"><div class="text-xs text-stone-text">Team revision rate</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.revision_rate, '%') }}</div></div>
            <div class="rounded-lg border border-line bg-surface p-4"><div class="text-xs text-stone-text">Team on-time submission</div><div class="mt-1 font-display text-2xl font-semibold">{{ fmt(s.on_time_rate, '%') }}</div><div v-if="s.busiest" class="mt-0.5 text-[11px] text-stone-text">Most in progress: {{ s.busiest }}</div></div>
        </div>

        <div v-if="report.people.length" class="overflow-x-auto rounded-lg border border-line bg-surface">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-stone-text">
                    <tr>
                        <th class="px-4 py-2">Person</th><th class="px-3 py-2">Plans</th><th class="px-3 py-2">Owner</th><th class="px-3 py-2">Multimedia</th><th class="px-3 py-2">Copy</th><th class="px-3 py-2">Publisher</th>
                        <th class="px-3 py-2">Approved</th><th class="px-3 py-2" title="Plans where this person is the publisher and the plan is marked Published">Published</th><th class="px-3 py-2">In progress</th><th class="px-3 py-2" title="Reviewed plans that were sent back at least once">Revision rate</th><th class="px-3 py-2" title="Sent to review before the deadline">On time</th><th class="px-3 py-2" title="Production start to review, for multimedia work">Avg. days to submit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="p in report.people" :key="p.id">
                        <td class="px-4 py-2.5"><div class="font-medium">{{ p.name }}</div><div v-if="p.job_title" class="text-xs text-stone-text">{{ p.job_title }}</div></td>
                        <td class="px-3 py-2.5"><div class="flex items-center gap-2"><b class="w-6">{{ p.involved }}</b><div class="h-1.5 w-20 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-btn" :style="{ width: (p.involved / maxInvolved) * 100 + '%' }"></div></div></div></td>
                        <td class="px-3 py-2.5">{{ p.owner || '–' }}</td><td class="px-3 py-2.5">{{ p.creator || '–' }}</td><td class="px-3 py-2.5">{{ p.copy || '–' }}</td><td class="px-3 py-2.5">{{ p.publisher || '–' }}</td>
                        <td class="px-3 py-2.5">{{ p.approved }}</td><td class="px-3 py-2.5">{{ p.published || '–' }}</td><td class="px-3 py-2.5">{{ p.in_progress }}</td>
                        <td class="px-3 py-2.5 font-medium" :class="rateTone(p.revision_rate, false)">{{ fmt(p.revision_rate, '%') }}</td>
                        <td class="px-3 py-2.5 font-medium" :class="rateTone(p.on_time_rate, true)">{{ fmt(p.on_time_rate, '%') }}</td>
                        <td class="px-3 py-2.5">{{ fmt(p.avg_submit_days) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="rounded-lg border border-dashed border-slate-300 bg-surface px-4 py-10 text-center text-stone-text">No content plans for this selection.</div>

        <section v-if="report.people.length && report.types.length" class="mt-6">
            <h2 class="mb-1 text-base font-semibold">Breakdown by content type</h2>
            <p class="mb-3 text-sm text-stone-text">How many plans of each content type every person is on (any role). A plan counts for every content type it has a post for.</p>
            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-left text-sm" :style="{ minWidth: 160 + report.types.length * 96 + 'px' }">
                    <thead class="bg-slate-50 text-xs text-stone-text">
                        <tr>
                            <th class="sticky left-0 bg-slate-50 px-4 py-2 uppercase">Person</th>
                            <th v-for="t in report.types" :key="t.key" class="px-3 py-2 text-center font-medium">{{ t.label }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line-soft">
                        <tr v-for="p in report.people" :key="p.id">
                            <td class="sticky left-0 bg-surface px-4 py-2.5 font-medium">{{ p.name }}</td>
                            <td v-for="t in report.types" :key="t.key" class="px-3 py-2.5 text-center">
                                <span v-if="p.by_type[t.key]" class="inline-block min-w-8 rounded-full px-2 py-0.5 text-xs font-semibold" :class="heat(p.by_type[t.key], t.total)">{{ p.by_type[t.key] }}</span>
                                <span v-else class="text-slate-300">–</span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t border-line bg-slate-50 text-xs font-semibold">
                        <tr><td class="sticky left-0 bg-slate-50 px-4 py-2">All plans</td><td v-for="t in report.types" :key="t.key" class="px-3 py-2 text-center">{{ t.total }}</td></tr>
                    </tfoot>
                </table>
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-stone-text">
                <span class="font-medium">Cell colour = share of that type's plans:</span>
                <span class="flex items-center gap-1.5"><span class="inline-block h-3.5 w-6 rounded-full bg-btn"></span>50% or more</span>
                <span class="flex items-center gap-1.5"><span class="inline-block h-3.5 w-6 rounded-full bg-slate-300"></span>20–50%</span>
                <span class="flex items-center gap-1.5"><span class="inline-block h-3.5 w-6 rounded-full bg-slate-100 ring-1 ring-slate-200"></span>under 20%</span>
                <span class="flex items-center gap-1.5"><span class="text-slate-400">–</span>not involved</span>
                <span>A plan has several people, so a column can add up to more than 100%.</span>
            </div>
        </section>
    </AppLayout>
</template>
