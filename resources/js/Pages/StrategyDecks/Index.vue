<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import Icon from '../../Components/Icon.vue';

const props = defineProps({
    decks: Object,
    filters: Object,
    counts: Object,
    statuses: Array,
    periodTypes: Array,
    brands: Array,
});

const f = reactive({
    search: props.filters.search,
    brand: props.filters.brand ?? '',
    period_type: props.filters.period_type ?? '',
});

watch(
    () => props.filters,
    (n) => Object.assign(f, { search: n.search, brand: n.brand ?? '', period_type: n.period_type ?? '' }),
);

function visit(extra = {}) {
    const params = { ...f, status: props.filters.status, ...extra };
    const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined));
    router.get('/strategy-decks', clean, { preserveState: true, preserveScroll: true, replace: true });
}

let timer;
const searchLater = () => {
    clearTimeout(timer);
    timer = setTimeout(() => visit(), 350);
};

const hasFilters = () => f.search || f.brand || f.period_type || props.filters.status;

const duplicateDeck = (deck) => {
    router.post(`/strategy-decks/${deck.id}/duplicate`);
};

const remove = (deck) => {
    if (window.confirm(`Delete strategy deck "${deck.title}"? This cannot be undone.`)) {
        router.delete(`/strategy-decks/${deck.id}`, { preserveScroll: true });
    }
};

const statusBadge = {
    draft: 'bg-slate-500/15 text-stone-text border-line',
    final: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
    archived: 'bg-zinc-500/15 text-stone-text border-line',
};
const field = 'rounded-xl border border-line bg-mist px-3 py-2 text-xs text-ink outline-none focus:border-indigo-500';
</script>

<template>
    <Head title="All Plan &amp; Strategy" />
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">All Plan &amp; Strategy</h1>
                <p class="mt-0.5 text-xs text-stone-text">Deck presentasi strategi marketing &amp; campaign yang tersusun per section.</p>
            </div>
            <Link href="/strategy-decks/create" class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-500 px-3.5 py-2 text-xs font-semibold text-white hover:brightness-110">
                <Icon name="plus" class="h-3.5 w-3.5" /> Add Plan &amp; Strategy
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
            <input v-model="f.search" type="search" placeholder="Cari judul deck atau brand…" :class="[field, 'min-w-[200px] flex-1']" @input="searchLater" />
            <select v-model="f.brand" :class="field" @change="visit()">
                <option value="">All brands</option>
                <option v-for="b in brands" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <select v-model="f.period_type" :class="field" @change="visit()">
                <option value="">All periods</option>
                <option v-for="p in periodTypes" :key="p.value" :value="p.value">{{ p.label }}</option>
            </select>
            <button v-if="hasFilters()" type="button" class="text-xs font-medium text-indigo-400 hover:underline" @click="Object.assign(f, { search: '', brand: '', period_type: '' }); visit({ status: undefined })">
                Reset
            </button>
        </div>

        <!-- Empty -->
        <div v-if="!decks.data.length" class="rounded-2xl border border-line bg-surface p-10 text-center">
            <p class="text-sm font-medium text-ink">Belum ada Strategy Deck.</p>
            <p class="mt-1 text-xs text-stone-text">Buat deck presentasi lengkap mulai dari Tentang Brand, STP, Channel, Content Pilar, Calendar Plan, hingga KPI.</p>
            <Link href="/strategy-decks/create" class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-indigo-500 px-4 py-2 text-xs font-semibold text-white hover:brightness-110">
                <Icon name="plus" class="h-3.5 w-3.5" /> Add Plan &amp; Strategy
            </Link>
        </div>

        <!-- Card Grid -->
        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <article v-for="deck in decks.data" :key="deck.id" class="flex flex-col overflow-hidden rounded-2xl border border-line bg-surface transition hover:border-line-strong">
                <div class="h-1.5 w-full" :style="{ backgroundColor: deck.theme_color }" />
                <div class="flex flex-1 flex-col p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <BrandLogo :name="deck.brand.name" :url="deck.brand.logo_url" :color="deck.brand.color" :size="24" />
                            <span class="text-xs font-medium text-stone-text">{{ deck.brand.name }}</span>
                        </div>
                        <span class="rounded-full border px-2 py-0.5 text-[11px] font-medium" :class="statusBadge[deck.status] || statusBadge.draft">
                            {{ deck.status_label }}
                        </span>
                    </div>

                    <Link :href="`/strategy-decks/${deck.id}`" class="mt-3 text-base font-bold text-ink hover:text-indigo-400 hover:underline">
                        {{ deck.title }}
                    </Link>
                    <p v-if="deck.subtitle" class="mt-1 line-clamp-2 text-xs text-stone-text">{{ deck.subtitle }}</p>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-stone-text">
                        <span class="rounded-md border border-line bg-mist px-2 py-0.5">{{ deck.period_label }}</span>
                        <span class="rounded-md border border-line bg-mist px-2 py-0.5">{{ deck.slides_count }} slides</span>
                    </div>

                    <div class="mt-auto flex items-center justify-between gap-2 border-t border-line pt-3 mt-4 text-xs">
                        <div v-if="deck.creator" class="flex items-center gap-2 min-w-0">
                            <Avatar :name="deck.creator.name" :url="deck.creator.avatar_url" :size="22" />
                            <span class="truncate text-[11px] text-stone-text">{{ deck.updated_label }}</span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <Link :href="`/strategy-decks/${deck.id}/present`" class="rounded-lg bg-indigo-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:brightness-110">
                                Present
                            </Link>
                            <Link :href="`/strategy-decks/${deck.id}`" class="rounded-lg border border-line bg-mist px-2.5 py-1 text-[11px] font-medium text-ink hover:bg-row-hover">
                                Edit
                            </Link>
                            <button v-if="deck.can_edit" type="button" title="Duplicate" class="rounded-lg border border-line bg-mist p-1.5 text-stone-text hover:text-ink" @click="duplicateDeck(deck)">
                                <Icon name="copy" class="h-3.5 w-3.5" />
                            </button>
                            <button v-if="deck.can_delete" type="button" title="Delete" class="rounded-lg border border-red-400/30 p-1.5 text-red-400 hover:bg-red-500/10" @click="remove(deck)">
                                <Icon name="trash" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        </div>

        <!-- Pagination -->
        <div v-if="decks.links?.length > 3" class="mt-5 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-surface px-4 py-3 text-xs">
            <span class="text-stone-text">Showing {{ decks.from }}–{{ decks.to }} of {{ decks.total }}</span>
            <div class="flex flex-wrap gap-1">
                <Link
                    v-for="l in decks.links"
                    :key="l.label"
                    :href="l.url || ''"
                    class="rounded-lg border px-2.5 py-1"
                    :class="[l.active ? 'border-indigo-500 bg-indigo-500 text-white' : 'border-line bg-mist text-stone-text', !l.url ? 'pointer-events-none opacity-40' : 'hover:text-ink']"
                    v-html="l.label"
                />
            </div>
        </div>
    </AppLayout>
</template>
