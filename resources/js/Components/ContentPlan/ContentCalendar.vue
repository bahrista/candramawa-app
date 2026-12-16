<script setup>
import { computed, reactive } from 'vue';
import { Link } from '@inertiajs/vue3';
import PlatformIcon from './PlatformIcon.vue';
import StatusBadge from '../StatusBadge.vue';

// A month of content, Monday first. Plans sit on their publish day (content time zone).
const props = defineProps({
    calendar: { type: Object, required: true }, // { month, label, prev, next, current, today, plans, undated }
    typeOf: { type: Function, required: true }, // content type key -> registry entry
});
const emit = defineEmits(['go']);

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const SHOWN = 3;
const open = reactive({});

const pad = (n) => String(n).padStart(2, '0');

// 6 weeks never cut a month short; trailing empty weeks are dropped
const weeks = computed(() => {
    const [y, m] = props.calendar.month.split('-').map(Number);
    const first = new Date(Date.UTC(y, m - 1, 1));
    const offset = (first.getUTCDay() + 6) % 7; // Monday = 0
    const days = [];
    for (let i = 0; i < 42; i++) {
        const d = new Date(Date.UTC(y, m - 1, 1 - offset + i));
        const key = `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
        days.push({ key, day: d.getUTCDate(), inMonth: d.getUTCMonth() === m - 1 });
    }
    const rows = [];
    for (let i = 0; i < 42; i += 7) rows.push(days.slice(i, i + 7));
    return rows.filter((row) => row.some((d) => d.inMonth));
});

const byDay = computed(() => {
    const map = {};
    for (const p of props.calendar.plans) (map[p.publish_date] ??= []).push(p);
    return map;
});

const dot = { draft: 'bg-slate-400', in_production: 'bg-amber-500', in_review: 'bg-violet-500', approved: 'bg-green-600', published: 'bg-sky-500' };
const platforms = (p) => [...new Set(p.content_types.map((k) => props.typeOf(k)?.platform).filter(Boolean))];
const visible = (day) => (open[day.key] ? byDay.value[day.key] : byDay.value[day.key].slice(0, SHOWN));
// Phone view: only the days that have plans, as an agenda
const agenda = computed(() => Object.keys(byDay.value).sort().map((key) => {
    const [y, m, d] = key.split('-').map(Number);
    const label = new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
    return { key, label, plans: byDay.value[key] };
}));
const tip = (p) => `${p.title} · ${p.brand?.name ?? ''} · ${p.status_label}${p.publish_time ? ' · ' + p.publish_time : ''}`;
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">{{ calendar.label }}</h2>
            <div class="flex items-center gap-1.5">
                <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm hover:bg-slate-50" aria-label="Previous month" @click="emit('go', calendar.prev)">‹</button>
                <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-slate-50 disabled:opacity-50" :disabled="calendar.month === calendar.current" @click="emit('go', calendar.current)">Today</button>
                <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm hover:bg-slate-50" aria-label="Next month" @click="emit('go', calendar.next)">›</button>
            </div>
        </div>

        <ol v-if="agenda.length" class="space-y-3 md:hidden">
            <li v-for="day in agenda" :key="day.key" class="overflow-hidden rounded-lg border border-[#dcdcde] bg-white">
                <div class="flex items-center gap-2 border-b border-[#f0f0f1] bg-slate-50 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide" :class="day.key === calendar.today ? 'text-slate-900' : 'text-slate-500'">
                    {{ day.label }}<span v-if="day.key === calendar.today" class="rounded-full bg-slate-900 px-1.5 py-0.5 text-[10px] normal-case tracking-normal text-white">Today</span>
                </div>
                <ul class="divide-y divide-[#f0f0f1]">
                    <li v-for="p in day.plans" :key="p.id">
                        <Link :href="`/content-plans/${p.id}`" class="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="dot[p.status] ?? dot.draft" />
                            <span class="w-11 shrink-0 tabular-nums text-xs text-slate-500">{{ p.publish_time }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-slate-800">{{ p.title }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ p.brand?.name }} · {{ p.status_label }}</span>
                            </span>
                            <span class="flex shrink-0 text-slate-400"><PlatformIcon v-for="k in platforms(p).slice(0, 2)" :key="k" :platform="k" :size="14" /></span>
                        </Link>
                    </li>
                </ul>
            </li>
        </ol>

        <div class="hidden overflow-x-auto rounded-lg border border-[#dcdcde] bg-white md:block">
            <div class="min-w-[760px]">
                <div class="grid grid-cols-7 border-b border-[#dcdcde] bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <div v-for="d in WEEKDAYS" :key="d" class="px-2 py-2">{{ d }}</div>
                </div>
                <div v-for="(week, wi) in weeks" :key="wi" class="grid grid-cols-7" :class="wi ? 'border-t border-[#f0f0f1]' : ''">
                    <div v-for="d in week" :key="d.key" class="min-h-[7.5rem] border-l border-[#f0f0f1] px-1.5 py-1.5 first:border-l-0" :class="d.inMonth ? 'bg-white' : 'bg-slate-50/70'">
                        <div class="mb-1 flex justify-end">
                            <span class="flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs" :class="d.key === calendar.today ? 'bg-slate-900 font-semibold text-white' : d.inMonth ? 'text-slate-700' : 'text-slate-400'">{{ d.day }}</span>
                        </div>
                        <ul v-if="byDay[d.key]" class="space-y-1">
                            <li v-for="p in visible(d)" :key="p.id">
                                <Link :href="`/content-plans/${p.id}`" :title="tip(p)" class="flex items-center gap-1.5 rounded border border-slate-200 bg-white px-1.5 py-1 text-xs leading-tight hover:border-slate-400 hover:bg-slate-50">
                                    <span class="h-2 w-2 shrink-0 rounded-full" :class="dot[p.status] ?? dot.draft" />
                                    <span class="shrink-0 tabular-nums text-slate-500">{{ p.publish_time }}</span>
                                    <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ p.title }}</span>
                                    <span class="flex shrink-0 text-slate-400"><PlatformIcon v-for="k in platforms(p).slice(0, 2)" :key="k" :platform="k" :size="12" /></span>
                                </Link>
                            </li>
                            <li v-if="byDay[d.key].length > SHOWN">
                                <button type="button" class="px-1 text-xs font-medium text-indigo-600 hover:underline" @click="open[d.key] = !open[d.key]">{{ open[d.key] ? 'Show less' : `+${byDay[d.key].length - SHOWN} more` }}</button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <p v-if="!calendar.plans.length" class="text-sm text-slate-500">Nothing is scheduled in {{ calendar.label }}.</p>

        <section v-if="calendar.undated.length" class="rounded-lg border border-[#dcdcde] bg-white p-4">
            <h3 class="mb-2 text-sm font-medium text-slate-700">No publish date yet <span class="font-normal text-slate-400">({{ calendar.undated.length }})</span></h3>
            <ul class="flex flex-wrap gap-2">
                <li v-for="p in calendar.undated" :key="p.id">
                    <Link :href="`/content-plans/${p.id}`" :title="tip(p)" class="flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs hover:border-slate-400">
                        <span class="h-2 w-2 shrink-0 rounded-full" :class="dot[p.status] ?? dot.draft" />
                        <span class="max-w-[14rem] truncate font-medium text-slate-800">{{ p.title }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <ul class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-slate-400" /> Draft</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-500" /> In Production</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-violet-500" /> In Review</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-green-600" /> Approved</li>
            <li class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-sky-500" /> Published</li>
        </ul>
    </div>
</template>
