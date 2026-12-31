<script setup>
import { computed, onMounted, reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import ContentCalendar from '../../Components/ContentPlan/ContentCalendar.vue';
import PlatformIcon from '../../Components/ContentPlan/PlatformIcon.vue';
import { flattenTypes } from '../../lib/contentTypes';

const props = defineProps({
    plans: { type: Object, default: null }, // paginated, only in the list view
    calendar: { type: Object, default: null }, // one month, only in the calendar view
    filters: Object,
    counts: Object,
    statuses: Array,
    contentTypes: Array,
    brands: Array,
    pillars: { type: Array, default: () => [] },
});

const f = reactive({
    search: props.filters.search,
    brand: props.filters.brand ?? '',
    pillar: props.filters.pillar ?? '',
    content_type: props.filters.content_type ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    mine: props.filters.mine,
});
watch(
    () => props.filters,
    (n) => Object.assign(f, { search: n.search, brand: n.brand ?? '', pillar: n.pillar ?? '', content_type: n.content_type ?? '', from: n.from ?? '', to: n.to ?? '', mine: n.mine }),
);

const isCalendar = computed(() => props.filters.view === 'calendar');
const VIEW_KEY = 'content-plans-view';

function setView(view) {
    try {
        localStorage.setItem(VIEW_KEY, view);
    } catch {
        /* the choice just is not remembered */
    }
    visit(view === 'calendar' ? { view: 'calendar', month: props.filters.month } : { view: undefined, month: undefined });
}
// Reopening All Content shows the view you used last
onMounted(() => {
    if (new URLSearchParams(window.location.search).has('view')) return;
    try {
        if (localStorage.getItem(VIEW_KEY) === 'calendar') visit({ view: 'calendar', month: props.filters.month });
    } catch {
        /* storage may be unavailable */
    }
});

function visit(extra = {}) {
    const params = { ...f, status: props.filters.status, sort: props.filters.sort, dir: props.filters.dir, ...(isCalendar.value ? { view: 'calendar', month: props.filters.month } : {}), ...extra };
    const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false));
    router.get('/content-plans', clean, { preserveState: true, preserveScroll: true, replace: true });
}

let timer;
const searchLater = () => {
    clearTimeout(timer);
    timer = setTimeout(() => visit(), 350);
};

const sortBy = (key) => visit({ sort: key, dir: props.filters.sort === key && props.filters.dir === 'asc' ? 'desc' : key === 'title' ? 'asc' : props.filters.sort === key ? 'asc' : 'desc' });
const arrow = (key) => (props.filters.sort === key ? (props.filters.dir === 'asc' ? ' ▲' : ' ▼') : '');

const hasFilters = () => f.search || f.brand || f.pillar || f.content_type || (!isCalendar.value && (f.from || f.to)) || f.mine || props.filters.status;

const filteredPillars = computed(() => (f.brand ? props.pillars.filter((p) => Number(p.brand_id) === Number(f.brand)) : props.pillars));
const groupPillarsByBrand = computed(() => !f.brand && props.brands.length > 1);
const pillarGroups = computed(() => {
    const groups = new Map();
    for (const p of filteredPillars.value) {
        if (!groups.has(p.brand_id)) {
            groups.set(p.brand_id, { brandId: p.brand_id, brandName: p.brand_name || 'Brand', items: [] });
        }
        groups.get(p.brand_id).items.push(p);
    }
    return [...groups.values()];
});
const pillarLabel = (p) => (p.archived ? `${p.name} (Archived)` : p.name);

function onBrandChange() {
    if (f.pillar && f.brand && !props.pillars.some((p) => Number(p.id) === Number(f.pillar) && Number(p.brand_id) === Number(f.brand))) {
        f.pillar = '';
    }
    visit();
}

const remove = (plan) => {
    if (window.confirm(`Delete the draft "${plan.title}"? This cannot be undone.`)) router.delete(`/content-plans/${plan.id}`, { preserveScroll: true });
};

// "Sat, 5 Dec 2026 · 19:30" -> date on one line, time under it.
const split = (label) => (label ? label.split(' · ') : []);

const flat = flattenTypes(props.contentTypes);
const typeOf = (key) => flat[key];

// One pill per platform: its icon, and the type's name (or how many types when there are several).
// The tooltip lists them, so the column stays short however many content types there are.
function byPlatform(keys) {
    const groups = new Map();
    for (const key of keys) {
        const t = typeOf(key);
        if (!t) continue;
        if (!groups.has(t.platform)) groups.set(t.platform, { platform: t.platform, label: t.platform_label, types: [] });
        groups.get(t.platform).types.push(t);
    }
    return [...groups.values()];
}
const input = 'rounded-md border border-slate-300 bg-surface px-2.5 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500';
</script>

<template>
    <Head title="All Content" />
    <AppLayout>
        <div class="mb-3 flex items-center justify-between gap-2">
            <h1 class="text-xl font-semibold sm:text-2xl">All Content</h1>
            <div class="flex items-center gap-2 sm:gap-3">
                <div class="inline-flex overflow-hidden rounded-md border border-slate-300 bg-surface text-sm" role="group" aria-label="View">
                    <button type="button" class="px-3 py-2 font-medium" :class="!isCalendar ? 'bg-btn-strong text-white' : 'text-slate-700 hover:bg-slate-50'" :aria-pressed="!isCalendar" @click="setView('list')">List</button>
                    <button type="button" class="border-l border-slate-300 px-3 py-2 font-medium" :class="isCalendar ? 'bg-btn-strong text-white' : 'text-slate-700 hover:bg-slate-50'" :aria-pressed="isCalendar" @click="setView('calendar')">Calendar</button>
                </div>
                <Link href="/content-plans/create" class="whitespace-nowrap rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700"><span class="sm:hidden">+ Add</span><span class="hidden sm:inline">Add Content Plan</span></Link>
            </div>
        </div>

        <!-- Status links, WordPress style -->
        <ul class="mb-4 flex flex-wrap items-center gap-x-1 text-sm">
            <li>
                <button type="button" :class="!filters.status ? 'font-semibold text-slate-900' : 'text-indigo-600 hover:underline'" @click="visit({ status: '' })">
                    All <span class="font-normal text-slate-500">({{ counts.all }})</span>
                </button>
            </li>
            <li v-for="s in statuses" :key="s.value" class="flex items-center gap-1">
                <span class="text-slate-300">|</span>
                <button type="button" :class="filters.status === s.value ? 'font-semibold text-slate-900' : 'text-indigo-600 hover:underline'" @click="visit({ status: s.value })">
                    {{ s.label }} <span class="font-normal text-slate-500">({{ counts[s.value] }})</span>
                </button>
            </li>
        </ul>

        <!-- Filters -->
        <div class="mb-4 grid grid-cols-2 items-center gap-2 sm:flex sm:flex-wrap">
            <input v-model="f.search" type="search" placeholder="Search title or brand" :class="[input, 'col-span-2 w-full sm:w-56']" @input="searchLater" @keydown.enter="visit()" />
            <select v-model="f.brand" :class="[input, 'w-full sm:w-auto']" aria-label="Brand" @change="onBrandChange">
                <option value="">All brands</option>
                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <select v-model="f.pillar" :class="[input, 'w-full sm:w-auto']" aria-label="Content pillar" @change="visit()">
                <option value="">All content pillars</option>
                <template v-if="groupPillarsByBrand">
                    <optgroup v-for="g in pillarGroups" :key="g.brandId" :label="g.brandName">
                        <option v-for="p in g.items" :key="p.id" :value="p.id">{{ pillarLabel(p) }}</option>
                    </optgroup>
                </template>
                <template v-else>
                    <option v-for="p in filteredPillars" :key="p.id" :value="p.id">{{ pillarLabel(p) }}</option>
                </template>
            </select>
            <select v-model="f.content_type" :class="[input, 'w-full sm:w-auto']" aria-label="Content type" @change="visit()">
                <option value="">All content types</option>
                <optgroup v-for="p in contentTypes" :key="p.key" :label="p.label">
                    <option :value="`platform:${p.key}`">All {{ p.label }}</option>
                    <option v-for="t in p.types" :key="t.key" :value="t.key">{{ t.full_label }}</option>
                </optgroup>
            </select>
            <label v-if="!isCalendar" class="flex min-w-0 flex-col gap-0.5 text-xs text-slate-600 sm:flex-row sm:items-center sm:gap-1.5 sm:text-sm">
                Publish from <input v-model="f.from" type="date" :class="[input, 'w-full min-w-0']" @change="visit()" />
            </label>
            <label v-if="!isCalendar" class="flex min-w-0 flex-col gap-0.5 text-xs text-slate-600 sm:flex-row sm:items-center sm:gap-1.5 sm:text-sm">
                to <input v-model="f.to" type="date" :class="[input, 'w-full min-w-0']" @change="visit()" />
            </label>
            <label class="flex items-center gap-1.5 text-sm text-slate-700">
                <input v-model="f.mine" type="checkbox" @change="visit()" /> Assigned to me
            </label>
            <Link v-if="hasFilters()" :href="isCalendar ? `/content-plans?view=calendar&month=${filters.month}` : '/content-plans'" class="text-sm text-indigo-600 hover:underline">Reset</Link>
        </div>

        <ContentCalendar v-if="isCalendar && calendar" :calendar="calendar" :type-of="typeOf" @go="(month) => visit({ month })" />

        <template v-else-if="plans">
        <!-- Phone: compact cards, no sideways scrolling -->
        <ul class="divide-y divide-line-soft overflow-hidden rounded-lg border border-line bg-surface md:hidden">
            <li v-for="p in plans.data" :key="p.id">
                <Link :href="`/content-plans/${p.id}`" class="block px-3 py-2.5 active:bg-paper">
                    <div class="flex items-start justify-between gap-2">
                        <span class="min-w-0 break-words text-sm font-medium text-indigo-600">{{ p.title }}</span>
                        <span class="flex shrink-0 flex-col items-end gap-1">
                            <StatusBadge :status="p.status" :label="p.status_label" />
                            <span v-if="p.needs_revision" class="rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-medium text-orange-800">Revision</span>
                        </span>
                    </div>
                    <div class="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                        <BrandLogo v-if="p.brand" :name="p.brand.name" :url="p.brand.logo_url" :color="p.brand.color" :size="16" />
                        <span class="min-w-0 truncate">{{ p.brand?.name }}<template v-if="p.content_pillar"> · {{ p.content_pillar }}</template></span>
                    </div>
                    <div class="mt-1.5 flex items-center justify-between gap-2 text-xs">
                        <span class="min-w-0 truncate text-slate-600">
                            <template v-if="p.publish_label">{{ p.publish_label }}</template><template v-else>No publish date</template>
                            <span v-if="p.is_overdue" class="ml-1 rounded bg-red-50 px-1 py-0.5 text-[10px] font-medium text-red-700">Overdue</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2">
                            <span class="flex text-slate-400"><PlatformIcon v-for="g in byPlatform(p.content_types).slice(0, 4)" :key="g.platform" :platform="g.platform" :size="14" /></span>
                            <span class="flex -space-x-1.5"><span v-for="(person, role) in p.team" :key="role" class="rounded-full ring-2 ring-surface"><Avatar :name="person.name" :url="person.avatar_url" :size="20" /></span></span>
                        </span>
                    </div>
                </Link>
            </li>
            <li v-if="!plans.data.length" class="px-4 py-10 text-center text-sm text-slate-500">
                <template v-if="hasFilters()">No content matches these filters.</template>
                <template v-else>No content yet. <Link href="/content-plans/create" class="text-indigo-600 hover:underline">Add your first content plan</Link>.</template>
            </li>
        </ul>

        <div class="hidden overflow-x-auto rounded-lg border border-line bg-surface md:block">
            <table class="w-full min-w-[980px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="min-w-[13rem] px-3 py-2.5"><button type="button" class="font-semibold uppercase hover:text-slate-800" @click="sortBy('title')">Content{{ arrow('title') }}</button></th>
                        <th class="px-3 py-2.5">Brand</th>
                        <th class="px-3 py-2.5">Content type</th>
                        <th class="px-3 py-2.5"><button type="button" class="font-semibold uppercase hover:text-slate-800" @click="sortBy('publish')">Publish{{ arrow('publish') }}</button></th>
                        <th class="px-3 py-2.5"><button type="button" class="font-semibold uppercase hover:text-slate-800" @click="sortBy('deadline')">Deadline{{ arrow('deadline') }}</button></th>
                        <th class="px-3 py-2.5">Status</th>
                        <th class="px-3 py-2.5">Team</th>
                        <th class="px-3 py-2.5"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in plans.data" :key="p.id" class="border-t border-line-soft align-top hover:bg-paper">
                        <td class="min-w-[13rem] px-3 py-3">
                            <Link :href="`/content-plans/${p.id}`" class="font-medium text-indigo-600 hover:underline">{{ p.title }}</Link>
                            <div v-if="p.content_pillars?.length" class="mt-1 flex flex-wrap gap-1">
                                <span v-for="pillar in p.content_pillars" :key="pillar" class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600">{{ pillar }}</span>
                            </div>
                            <div v-else-if="p.content_pillar" class="mt-0.5 text-xs text-slate-500">{{ p.content_pillar }}</div>
                        </td>
                        <td class="px-3 py-3">
                            <div v-if="p.brand" class="flex items-center gap-2">
                                <BrandLogo :name="p.brand.name" :url="p.brand.logo_url" :color="p.brand.color" :size="26" />
                                <span class="max-w-[7rem] truncate" :title="p.brand.name">{{ p.brand.name }}</span>
                            </div>
                        </td>
                        <td class="px-3 py-3">
                            <div v-if="p.content_types.length" class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="g in byPlatform(p.content_types)"
                                    :key="g.platform"
                                    type="button"
                                    :title="`${g.label}: ${g.types.map((t) => t.label).join(', ')}. Click to show all ${g.label} content.`"
                                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700 hover:bg-slate-200"
                                    @click="visit({ content_type: `platform:${g.platform}` })"
                                >
                                    <PlatformIcon :platform="g.platform" :size="14" />
                                    {{ g.types.length === 1 ? g.types[0].label : g.types.length }}
                                </button>
                            </div>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3">
                            <template v-if="p.publish_label"><div>{{ split(p.publish_label)[0] }}</div><div class="text-xs text-slate-500">{{ split(p.publish_label)[1] }}</div></template>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3">
                            <template v-if="p.deadline_label">
                                <div :class="p.is_overdue ? 'font-medium text-red-600' : ''">{{ split(p.deadline_label)[0] }}</div>
                                <div class="text-xs" :class="p.is_overdue ? 'text-red-600' : 'text-slate-500'">
                                    {{ split(p.deadline_label)[1] }}
                                    <span v-if="p.is_overdue" class="ml-1 rounded bg-red-50 px-1.5 py-0.5 text-[11px] font-medium text-red-700">Overdue</span>
                                </div>
                            </template>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-3 py-3"><StatusBadge :status="p.status" :label="p.status_label" /><div v-if="p.needs_revision" class="mt-1"><span class="rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-medium text-orange-800" title="The reviewer asked for changes">Revision</span></div></td>
                        <td class="px-3 py-3">
                            <div class="flex -space-x-1.5">
                                <span v-for="(person, role) in p.team" :key="role" :title="`${role}: ${person.name}`" class="rounded-full ring-2 ring-surface">
                                    <Avatar :name="person.name" :url="person.avatar_url" :size="28" />
                                </span>
                            </div>
                        </td>
                        <td class="space-x-3 whitespace-nowrap px-3 py-3 text-right">
                            <Link :href="`/content-plans/${p.id}`" class="text-indigo-600 hover:underline">Open</Link>
                            <button v-if="p.can_delete" type="button" class="text-red-600 hover:underline" @click="remove(p)">Delete</button>
                        </td>
                    </tr>
                    <tr v-if="!plans.data.length">
                        <td colspan="8" class="px-4 py-12 text-center text-slate-500">
                            <template v-if="hasFilters()">No content matches these filters.</template>
                            <template v-else>No content yet. <Link href="/content-plans/create" class="text-indigo-600 hover:underline">Add your first content plan</Link>.</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="plans.last_page > 1" class="mt-4 flex flex-wrap gap-1">
            <template v-for="l in plans.links" :key="l.label">
                <Link v-if="l.url" :href="l.url" v-html="l.label" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-surface'" />
                <span v-else v-html="l.label" class="rounded border border-slate-200 px-3 py-1 text-sm text-slate-400" />
            </template>
        </div>
        </template>
    </AppLayout>
</template>
