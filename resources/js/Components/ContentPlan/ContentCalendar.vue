<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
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
// Phone view: the tapped day (today, or the first day with content, until you tap one)
const picked = ref(null);
const selected = computed(() => {
    const keys = weeks.value.flat().filter((d) => d.inMonth).map((d) => d.key);
    if (picked.value && weeks.value.flat().some((d) => d.key === picked.value)) return picked.value;
    if (keys.includes(props.calendar.today)) return props.calendar.today;
    return Object.keys(byDay.value).sort()[0] ?? keys[0];
});
const pick = (key) => (picked.value = key);
const selectedPlans = computed(() => byDay.value[selected.value] ?? []);
const selectedLabel = computed(() => {
    const [y, m, d] = selected.value.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
});
watch(() => props.calendar.month, () => {
    picked.value = null;
    hidePopup();
});

const popup = reactive({ show: false, plan: null, left: 0, top: 0, below: false });
const showPopup = (e, plan) => {
    const rect = e.currentTarget.getBoundingClientRect();
    const maxLeft = Math.max(12, window.innerWidth - 284);
    popup.plan = plan;
    popup.left = Math.round(Math.min(Math.max(12, rect.left), maxLeft));
    popup.below = rect.top < 170;
    popup.top = Math.round(popup.below ? rect.bottom + 8 : rect.top - 8);
    popup.show = true;
};
const hidePopup = () => {
    popup.show = false;
};
const typeLabels = (p) => p.content_types.map((k) => props.typeOf(k)?.full_label ?? k);

onMounted(() => window.addEventListener('scroll', hidePopup, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('scroll', hidePopup));
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-semibold">{{ calendar.label }}</h2>
            <div class="flex items-center gap-1.5">
                <button type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm hover:bg-slate-50" aria-label="Previous month" @click="emit('go', calendar.prev)">‹</button>
                <button type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium hover:bg-slate-50 disabled:opacity-50" :disabled="calendar.month === calendar.current" @click="emit('go', calendar.current)">Today</button>
                <button type="button" class="rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm hover:bg-slate-50" aria-label="Next month" @click="emit('go', calendar.next)">›</button>
            </div>
        </div>

        <!-- Phone: a month grid like Google Calendar; tap a day to see its content below -->
        <div class="md:hidden">
            <div class="overflow-hidden rounded-lg border border-line bg-surface">
                <div class="grid grid-cols-7 border-b border-line bg-slate-50 text-center text-[11px] font-semibold uppercase text-slate-500">
                    <div v-for="d in WEEKDAYS" :key="d" class="py-1.5">{{ d.slice(0, 1) }}</div>
                </div>
                <div v-for="(week, wi) in weeks" :key="wi" class="grid grid-cols-7" :class="wi ? 'border-t border-line-soft' : ''">
                    <button
                        v-for="d in week"
                        :key="d.key"
                        type="button"
                        class="flex h-14 flex-col items-center gap-1 pt-1.5"
                        :class="[d.inMonth ? '' : 'opacity-40', selected === d.key ? 'bg-slate-100' : '']"
                        :aria-label="`${d.key}${byDay[d.key] ? `, ${byDay[d.key].length} content` : ''}`"
                        :aria-pressed="selected === d.key"
                        @click="pick(d.key)"
                    >
                        <span class="flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs" :class="d.key === calendar.today ? 'bg-btn-strong font-semibold text-white' : 'text-slate-700'">{{ d.day }}</span>
                        <span v-if="byDay[d.key]" class="flex items-center gap-0.5">
                            <span v-for="(p, i) in byDay[d.key].slice(0, 3)" :key="i" class="h-1.5 w-1.5 rounded-full" :class="dot[p.status] ?? dot.draft" />
                            <span v-if="byDay[d.key].length > 3" class="text-[9px] leading-none text-slate-500">+</span>
                        </span>
                    </button>
                </div>
            </div>

            <section class="mt-3 overflow-hidden rounded-lg border border-line bg-surface">
                <div class="border-b border-line-soft bg-slate-50 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ selectedLabel }}</div>
                <ul v-if="selectedPlans.length" class="divide-y divide-line-soft">
                    <li v-for="p in selectedPlans" :key="p.id">
                        <Link :href="`/content-plans/${p.id}`" class="flex items-center gap-2 px-3 py-2.5 text-sm hover:bg-slate-50">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="dot[p.status] ?? dot.draft" />
                            <span class="w-11 shrink-0 tabular-nums text-xs text-slate-500">{{ p.publish_time }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium text-slate-800">{{ p.title }}</span>
                                <span class="block truncate text-xs text-slate-500">{{ p.brand?.name }} · {{ p.status_label }}<template v-if="p.needs_revision"> · Revision</template></span>
                            </span>
                            <span class="flex shrink-0 text-slate-400"><PlatformIcon v-for="k in platforms(p).slice(0, 2)" :key="k" :platform="k" :size="14" /></span>
                        </Link>
                    </li>
                </ul>
                <p v-else class="px-3 py-4 text-sm text-slate-500">Nothing scheduled this day.</p>
            </section>
        </div>

        <div class="hidden overflow-x-auto rounded-lg border border-line bg-surface md:block">
            <div class="min-w-[760px]">
                <div class="grid grid-cols-7 border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <div v-for="d in WEEKDAYS" :key="d" class="px-2 py-2">{{ d }}</div>
                </div>
                <div v-for="(week, wi) in weeks" :key="wi" class="grid grid-cols-7" :class="wi ? 'border-t border-line-soft' : ''">
                    <div v-for="d in week" :key="d.key" class="min-h-[7.5rem] border-l border-line-soft px-1.5 py-1.5 first:border-l-0" :class="d.inMonth ? 'bg-surface' : 'bg-slate-50/70'">
                        <div class="mb-1 flex justify-end">
                            <span class="flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-xs" :class="d.key === calendar.today ? 'bg-btn-strong font-semibold text-white' : d.inMonth ? 'text-slate-700' : 'text-slate-400'">{{ d.day }}</span>
                        </div>
                        <ul v-if="byDay[d.key]" class="space-y-1">
                            <li v-for="p in visible(d)" :key="p.id">
                                <Link
                                    :href="`/content-plans/${p.id}`"
                                    class="flex items-center gap-1.5 rounded border border-slate-200 bg-surface px-1.5 py-1 text-xs leading-tight hover:border-slate-400 hover:bg-slate-50"
                                    @mouseenter="showPopup($event, p)"
                                    @mouseleave="hidePopup"
                                    @focus="showPopup($event, p)"
                                    @blur="hidePopup"
                                >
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

        <section v-if="calendar.undated.length" class="rounded-lg border border-line bg-surface p-4">
            <h3 class="mb-2 text-sm font-medium text-slate-700">No publish date yet <span class="font-normal text-slate-400">({{ calendar.undated.length }})</span></h3>
            <ul class="flex flex-wrap gap-2">
                <li v-for="p in calendar.undated" :key="p.id">
                    <Link
                        :href="`/content-plans/${p.id}`"
                        class="flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs hover:border-slate-400"
                        @mouseenter="showPopup($event, p)"
                        @mouseleave="hidePopup"
                        @focus="showPopup($event, p)"
                        @blur="hidePopup"
                    >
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

        <Teleport to="body">
            <div
                v-if="popup.show && popup.plan"
                class="rail-flyout pointer-events-none !w-[272px] p-3 text-xs"
                role="tooltip"
                :style="{ left: popup.left + 'px', top: popup.top + 'px', transform: popup.below ? 'none' : 'translateY(-100%)' }"
            >
                <div class="mb-1.5 flex items-start gap-2 border-b border-line-soft pb-2">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full" :class="dot[popup.plan.status] ?? dot.draft" />
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold leading-snug text-ink">{{ popup.plan.title }}</div>
                        <div class="mt-0.5 text-[11px] text-stone-text">
                            {{ popup.plan.brand?.name }}<template v-if="popup.plan.content_pillar"> · {{ popup.plan.content_pillar }}</template>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <StatusBadge :status="popup.plan.status" />
                    <span v-if="popup.plan.needs_revision" class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-500">Revision</span>
                    <span v-if="popup.plan.is_overdue" class="rounded-full bg-red-500/15 px-2 py-0.5 text-[10px] font-semibold text-red-500">Overdue</span>
                    <span v-if="popup.plan.publish_label" class="ml-auto text-[11px] text-stone-text">{{ popup.plan.publish_label }}</span>
                </div>
                <div v-if="typeLabels(popup.plan).length" class="mt-2 flex flex-wrap items-center gap-1.5 border-t border-line-soft pt-2 text-[11px] text-stone-text">
                    <PlatformIcon v-for="k in platforms(popup.plan)" :key="k" :platform="k" :size="12" />
                    <span class="truncate">{{ typeLabels(popup.plan).join(', ') }}</span>
                </div>
            </div>
        </Teleport>
    </div>
</template>
