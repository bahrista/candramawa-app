<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import Icon from '../../Components/Icon.vue';
import PlatformIcon from '../../Components/ContentPlan/PlatformIcon.vue';
import { flattenTypes } from '../../lib/contentTypes';

const props = defineProps({
    ideas: Object,
    filters: Object,
    counts: Object,
    statuses: Array,
    contentTypes: Array,
    brands: Array,
});

const f = reactive({
    search: props.filters.search,
    brand: props.filters.brand ?? '',
    content_type: props.filters.content_type ?? '',
    mine: props.filters.mine,
});

watch(
    () => props.filters,
    (n) => Object.assign(f, { search: n.search, brand: n.brand ?? '', content_type: n.content_type ?? '', mine: n.mine }),
);

function visit(extra = {}) {
    const params = { ...f, status: props.filters.status, ...extra };
    const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false));
    router.get('/ideas', clean, { preserveState: true, preserveScroll: true, replace: true });
}

let timer;
const searchLater = () => {
    clearTimeout(timer);
    timer = setTimeout(() => visit(), 350);
};

const hasFilters = () => f.search || f.brand || f.content_type || f.mine || props.filters.status;

const convertIdea = (idea) => {
    if (window.confirm(`Convert idea "${idea.title}" to a draft Content Plan?`)) {
        router.post(`/ideas/${idea.id}/convert`);
    }
};

const remove = (idea) => {
    if (window.confirm(`Delete idea "${idea.title}"? This cannot be undone.`)) {
        router.delete(`/ideas/${idea.id}`, { preserveScroll: true });
    }
};

const statusBadge = {
    draft: 'bg-slate-500/15 text-stone-text border-line',
    ready: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
    converted: 'bg-indigo-500/15 text-indigo-400 border-indigo-500/30',
    archived: 'bg-zinc-500/15 text-stone-text border-line',
};

const flat = flattenTypes(props.contentTypes);
const field = 'rounded-xl border border-line bg-mist px-3 py-2 text-xs text-ink outline-none focus:border-indigo-500';
</script>

<template>
    <Head title="All Idea" />
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">All Idea</h1>
                <p class="mt-0.5 text-xs text-stone-text">Bank ide konten sosial tanpa jadwal &amp; tim. Siap dikonversi menjadi Content Plan kapan saja.</p>
            </div>
            <Link href="/ideas/create" class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white hover:brightness-110">
                <Icon name="plus" class="h-3.5 w-3.5" /> Add Idea
            </Link>
        </div>

        <!-- Status tabs -->
        <div class="mb-4 flex flex-wrap items-center gap-1.5 text-xs">
            <button
                type="button"
                class="rounded-xl border px-3 py-1.5 font-medium transition"
                :class="!filters.status ? 'border-indigo-500 bg-indigo-500 text-white' : 'border-line bg-surface text-stone-text hover:text-ink'"
                @click="visit({ status: undefined })"
            >
                All ({{ counts.all }})
            </button>
            <button
                v-for="s in statuses"
                :key="s.value"
                type="button"
                class="rounded-xl border px-3 py-1.5 font-medium transition"
                :class="filters.status === s.value ? 'border-indigo-500 bg-indigo-500 text-white' : 'border-line bg-surface text-stone-text hover:text-ink'"
                @click="visit({ status: s.value })"
            >
                {{ s.label }} ({{ counts[s.value] ?? 0 }})
            </button>
        </div>

        <!-- Filters -->
        <div class="mb-5 flex flex-wrap items-center gap-2.5 rounded-2xl border border-line bg-surface p-3.5">
            <input v-model="f.search" type="search" placeholder="Cari judul atau brand…" :class="[field, 'min-w-[200px] flex-1']" @input="searchLater" />
            <select v-model="f.brand" :class="field" @change="visit()">
                <option value="">All brands</option>
                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <select v-model="f.content_type" :class="field" @change="visit()">
                <option value="">All content types</option>
                <optgroup v-for="p in contentTypes" :key="p.key" :label="p.label">
                    <option v-for="t in p.types" :key="t.key" :value="t.key">{{ t.full_label }}</option>
                </optgroup>
            </select>
            <label class="flex items-center gap-2 rounded-xl border border-line bg-mist px-3 py-2 text-xs text-stone-text cursor-pointer">
                <input v-model="f.mine" type="checkbox" class="rounded border-line" @change="visit()" />
                <span>My ideas</span>
            </label>
            <button v-if="hasFilters()" type="button" class="text-xs font-medium text-indigo-400 hover:underline" @click="Object.assign(f, { search: '', brand: '', content_type: '', mine: false }); visit({ status: undefined })">
                Reset
            </button>
        </div>

        <!-- List -->
        <div v-if="!ideas.data.length" class="rounded-2xl border border-line bg-surface p-10 text-center">
            <p class="text-sm font-medium text-ink">Belum ada ide konten.</p>
            <p class="mt-1 text-xs text-stone-text">Mulai kumpulkan konsep konten sosial untuk brand Anda.</p>
            <Link href="/ideas/create" class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-indigo-500 px-4 py-2 text-xs font-semibold text-white hover:brightness-110">
                <Icon name="plus" class="h-3.5 w-3.5" /> Add Idea
            </Link>
        </div>

        <div v-else class="overflow-hidden rounded-2xl border border-line bg-surface">
            <table class="w-full text-left text-xs">
                <thead class="border-b border-line bg-mist text-[11px] uppercase tracking-wide text-stone-text">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Idea</th>
                        <th class="px-4 py-3 font-semibold">Brand &amp; Pillar</th>
                        <th class="px-4 py-3 font-semibold">Content Types</th>
                        <th class="px-4 py-3 font-semibold">Status</th>
                        <th class="px-4 py-3 font-semibold">Creator</th>
                        <th class="px-4 py-3 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="idea in ideas.data" :key="idea.id" class="hover:bg-row-hover">
                        <td class="px-4 py-3.5 align-top">
                            <Link :href="`/ideas/${idea.id}`" class="font-semibold text-ink hover:text-indigo-400 hover:underline">{{ idea.title }}</Link>
                            <p v-if="idea.excerpt" class="mt-1 line-clamp-2 max-w-md text-[11px] text-stone-text">{{ idea.excerpt }}</p>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <div class="flex items-center gap-2">
                                <BrandLogo :name="idea.brand.name" :url="idea.brand.logo_url" :color="idea.brand.color" :size="20" />
                                <span class="font-medium text-ink">{{ idea.brand.name }}</span>
                            </div>
                            <div v-if="idea.content_pillar" class="mt-1 text-[11px] text-stone-text">{{ idea.content_pillar }}</div>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <div v-if="idea.content_types.length" class="flex flex-wrap gap-1.5">
                                <span v-for="k in idea.content_types" :key="k" class="inline-flex items-center gap-1 rounded-md border border-line bg-mist px-2 py-0.5 text-[11px]">
                                    <PlatformIcon v-if="flat[k]" :platform="flat[k].platform" :size="12" />
                                    <span>{{ flat[k]?.label ?? k }}</span>
                                </span>
                            </div>
                            <span v-else class="text-stone-text">—</span>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-medium" :class="statusBadge[idea.status] || statusBadge.draft">
                                {{ idea.status_label }}
                            </span>
                            <div v-if="idea.converted_content_plan_id" class="mt-1">
                                <Link :href="`/content-plans/${idea.converted_content_plan_id}`" class="text-[11px] text-indigo-400 hover:underline">Open Plan →</Link>
                            </div>
                        </td>
                        <td class="px-4 py-3.5 align-top">
                            <div v-if="idea.creator" class="flex items-center gap-2">
                                <Avatar :name="idea.creator.name" :url="idea.creator.avatar_url" :size="22" />
                                <div>
                                    <div class="font-medium text-ink">{{ idea.creator.name }}</div>
                                    <div class="text-[11px] text-stone-text">{{ idea.updated_label }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3.5 text-right align-top">
                            <div class="inline-flex items-center gap-2">
                                <Link :href="`/ideas/${idea.id}`" class="rounded-lg border border-line bg-mist px-2.5 py-1 font-medium text-ink hover:bg-row-hover">Open</Link>
                                <button
                                    v-if="idea.can_edit && !idea.converted_content_plan_id"
                                    type="button"
                                    class="rounded-lg border border-indigo-500/40 px-2.5 py-1 font-medium text-indigo-400 hover:bg-indigo-500/10"
                                    @click="convertIdea(idea)"
                                >
                                    Convert
                                </button>
                                <button
                                    v-if="idea.can_delete"
                                    type="button"
                                    class="rounded-lg border border-red-400/30 px-2.5 py-1 font-medium text-red-400 hover:bg-red-500/10"
                                    @click="remove(idea)"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Pagination -->
            <div v-if="ideas.links?.length > 3" class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-3 text-xs">
                <span class="text-stone-text">Showing {{ ideas.from }}–{{ ideas.to }} of {{ ideas.total }}</span>
                <div class="flex flex-wrap gap-1">
                    <Link
                        v-for="l in ideas.links"
                        :key="l.label"
                        :href="l.url || ''"
                        class="rounded-lg border px-2.5 py-1"
                        :class="[l.active ? 'border-indigo-500 bg-indigo-500 text-white' : 'border-line bg-mist text-stone-text', !l.url ? 'pointer-events-none opacity-40' : 'hover:text-ink']"
                        v-html="l.label"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
