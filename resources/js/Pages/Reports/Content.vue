<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BarList from '../../Components/Report/BarList.vue';
import ReportFilters from '../../Components/Report/ReportFilters.vue';

const props = defineProps({ filters: Object, brands: Array, agencies: Array, report: Object });

const tone = { draft: 'bg-slate-300', in_production: 'bg-amber-400', in_review: 'bg-violet-400', approved: 'bg-green-500', published: 'bg-sky-500' };
const k = computed(() => props.report.kpis);
const fmt = (v, unit = '') => (v === null || v === undefined ? '–' : `${v}${unit}`);
const maxMonth = computed(() => Math.max(1, ...props.report.months.map((m) => m.total)));

const cards = computed(() => [
    { label: 'Content plans', value: fmt(k.value.total) },
    { label: 'Approved', value: fmt(k.value.approved), sub: k.value.approval_rate === null ? '' : `${k.value.approval_rate}% of all plans` },
    { label: 'Published', value: fmt(k.value.published), sub: k.value.publish_rate === null ? '' : `${k.value.publish_rate}% of approved plans` },
    { label: 'Avg. production to approval', value: fmt(k.value.avg_cycle_days, ' days') },
    { label: 'Avg. review time', value: fmt(k.value.avg_review_hours, ' hours'), sub: 'submit to approve' },
    { label: 'Revision rate', value: fmt(k.value.revision_rate, '%'), sub: 'reviewed plans sent back' },
    { label: 'On-time submission', value: fmt(k.value.on_time_rate, '%'), sub: 'sent to review before deadline' },
    { label: 'Avg. approval to publish', value: fmt(k.value.avg_publish_hours, ' hours'), sub: 'approved to marked Published' },
    { label: 'Publishing in 7 days', value: fmt(k.value.next_7_days) },
    { label: 'Past deadline', value: fmt(k.value.overdue), alert: k.value.overdue > 0, sub: 'draft or in production' },
]);
</script>

<template>
    <Head title="Content Report" />
    <AppLayout>
        <h1 class="mb-4 text-2xl font-semibold">Content Report</h1>
        <ReportFilters url="/reports/content" :filters="filters" :brands="brands" :agencies="agencies" />

        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div v-for="c in cards" :key="c.label" class="rounded-lg border bg-surface p-4" :class="c.alert ? 'border-crimson' : 'border-line'">
                <div class="text-xs text-stone-text">{{ c.label }}</div>
                <div class="mt-1 font-display text-2xl font-semibold" :class="c.alert ? 'text-crimson' : ''">{{ c.value }}</div>
                <div v-if="c.sub" class="mt-0.5 text-[11px] text-stone-text">{{ c.sub }}</div>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <section class="rounded-lg border border-line bg-surface p-4 lg:col-span-2">
                <h2 class="mb-1 text-base font-semibold">Content by publish month</h2>
                <div class="mb-3 flex flex-wrap gap-3 text-xs text-stone-text"><span v-for="s in report.statuses" :key="s.value" class="flex items-center gap-1"><i class="inline-block size-2.5 rounded-sm" :class="tone[s.value]"></i>{{ s.label }}</span></div>
                <div v-if="report.months.length" class="flex h-48 items-end gap-2 overflow-x-auto pb-1">
                    <div v-for="m in report.months" :key="m.key" class="flex min-w-[44px] flex-1 flex-col items-center gap-1">
                        <span class="text-xs font-semibold">{{ m.total }}</span>
                        <div class="flex w-full flex-col-reverse overflow-hidden rounded-t" :style="{ height: (m.total / maxMonth) * 140 + 'px' }">
                            <div v-for="s in report.statuses" :key="s.value" :class="tone[s.value]" :style="{ height: (m[s.value] / m.total) * 100 + '%' }" :title="`${s.label}: ${m[s.value]}`"></div>
                        </div>
                        <span class="text-[11px] text-stone-text">{{ m.label }}</span>
                    </div>
                </div>
                <p v-else class="text-sm text-stone-text">No plans with a publish date for this selection.</p>
            </section>

            <section class="rounded-lg border border-line bg-surface p-4">
                <h2 class="mb-3 text-base font-semibold">Status</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="s in report.statuses" :key="s.value" class="flex items-center justify-between"><span class="flex items-center gap-2"><i class="inline-block size-2.5 rounded-sm" :class="tone[s.value]"></i>{{ s.label }}</span><b>{{ s.total }}</b></li>
                </ul>
            </section>

            <section class="rounded-lg border border-line bg-surface p-4"><h2 class="mb-3 text-base font-semibold">By content pillar</h2><BarList :items="report.pillars" color="bg-indigo-600" /><p class="mt-2 text-[11px] text-stone-text">A plan counts for every content pillar it belongs to.</p></section>
            <section class="rounded-lg border border-line bg-surface p-4"><h2 class="mb-3 text-base font-semibold">By platform</h2><BarList :items="report.platforms" color="bg-slate-700" /><p class="mt-2 text-[11px] text-stone-text">A plan counts for every platform it has a post for.</p></section>
            <section class="rounded-lg border border-line bg-surface p-4"><h2 class="mb-3 text-base font-semibold">By content type</h2><BarList :items="report.types" color="bg-sky-600" /><p class="mt-2 text-[11px] text-stone-text">A plan counts for every content type it has a post for.</p></section>
            <section class="rounded-lg border border-line bg-surface p-4"><h2 class="mb-3 text-base font-semibold">By brand</h2><BarList :items="report.brands" color="bg-emerald-600" /></section>
        </div>
    </AppLayout>
</template>
