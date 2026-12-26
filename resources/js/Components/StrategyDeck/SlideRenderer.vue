<script setup>
import { computed } from 'vue';
import BrandLogo from '../BrandLogo.vue';
import RichContent from '../RichContent.vue';
import { parseEmbed } from '../../lib/embed';

const props = defineProps({
    slide: { type: Object, required: true },
    deck: { type: Object, required: true },
    brand: { type: Object, default: null },
    brandData: { type: Object, default: () => ({ ideas: {}, contentPlans: {}, knowledge: {}, products: {}, pillars: {} }) },
    periodLabel: { type: String, default: '' },
    slideNumber: { type: Number, default: 1 },
    totalSlides: { type: Number, default: 1 },
});

const accent = computed(() => props.deck.theme_color || props.brand?.color || '#f6821f');
const isCover = computed(() => props.slide.kind === 'cover');
const layout = computed(() => props.slide.layout || 'single');

const columns = computed(() => {
    const widgets = props.slide.widgets || [];
    if (layout.value === 'two_col') {
        return [
            widgets.filter((w) => (w.col || 0) === 0),
            widgets.filter((w) => (w.col || 0) >= 1),
        ];
    }
    if (layout.value === 'three_col') {
        return [
            widgets.filter((w) => (w.col || 0) === 0),
            widgets.filter((w) => (w.col || 0) === 1),
            widgets.filter((w) => (w.col || 0) >= 2),
        ];
    }
    return [widgets];
});

const headingClass = {
    h1: 'text-3xl font-bold tracking-tight',
    h2: 'text-2xl font-bold tracking-tight',
    h3: 'text-xl font-semibold',
    h4: 'text-lg font-semibold',
    h5: 'text-base font-semibold',
};

const calloutTone = {
    accent: 'border-indigo-500/40 bg-indigo-500/10',
    info: 'border-sky-500/40 bg-sky-500/10',
    success: 'border-emerald-500/40 bg-emerald-500/10',
    warning: 'border-amber-500/40 bg-amber-500/10',
};

const reqBadge = {
    needed: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
    in_progress: 'bg-sky-500/15 text-sky-400 border-sky-500/30',
    ready: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
};
const reqLabel = { needed: 'Needed', in_progress: 'In Progress', ready: 'Ready' };

const sumPct = (items) => (items || []).reduce((s, i) => s + (Number(i.percentage) || 0), 0);
</script>

<template>
    <div class="relative flex w-full flex-1 min-h-[520px] flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-lg">
        <div class="h-2 w-full shrink-0" :style="{ backgroundColor: accent }" />

        <!-- COVER SLIDE -->
        <div v-if="isCover" class="flex flex-1 flex-col justify-between p-8 sm:p-12">
            <div class="flex items-center justify-between gap-4">
                <div v-if="brand" class="flex items-center gap-3">
                    <BrandLogo :name="brand.name" :url="brand.logo_url" :color="brand.color" :size="40" />
                    <div>
                        <div class="text-sm font-bold text-ink">{{ brand.name }}</div>
                        <div class="text-xs text-stone-text">Plan &amp; Strategy Presentation</div>
                    </div>
                </div>
                <span v-if="periodLabel" class="rounded-full border border-line bg-mist px-3 py-1 text-xs font-medium text-ink">
                    {{ periodLabel }}
                </span>
            </div>

            <div class="my-auto py-8">
                <div class="mb-3 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold text-white" :style="{ backgroundColor: accent }">
                    Marketing &amp; Creative Strategy Deck
                </div>
                <h1 class="text-3xl font-bold tracking-tight text-ink sm:text-4xl">{{ deck.title || 'Untitled Strategy Deck' }}</h1>
                <p v-if="deck.subtitle" class="mt-3 max-w-2xl text-base text-stone-text">{{ deck.subtitle }}</p>
            </div>

            <div class="flex items-center justify-between border-t border-line pt-4 text-xs text-stone-text">
                <span>Prepared for {{ brand?.name || 'Brand' }}</span>
                <span>Slide {{ slideNumber }} / {{ totalSlides }}</span>
            </div>
        </div>

        <!-- WIDGET-BASED CONTENT SLIDE -->
        <div v-else class="flex flex-1 flex-col p-6 sm:p-8">
            <header class="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
                <div>
                    <div class="text-[11px] font-bold uppercase tracking-wider" :style="{ color: accent }">
                        Section {{ slideNumber - 1 }}
                    </div>
                    <h2 class="mt-0.5 text-xl font-bold text-ink sm:text-2xl">{{ slide.title }}</h2>
                    <p v-if="slide.subtitle" class="mt-0.5 text-xs text-stone-text">{{ slide.subtitle }}</p>
                </div>
                <div v-if="brand" class="flex items-center gap-2 text-xs text-stone-text">
                    <BrandLogo :name="brand.name" :url="brand.logo_url" :color="brand.color" :size="20" />
                    <span>{{ brand.name }}</span>
                </div>
            </header>

            <div
                class="grid flex-1 gap-5"
                :class="layout === 'three_col' ? 'lg:grid-cols-3' : layout === 'two_col' ? 'lg:grid-cols-2' : 'grid-cols-1'"
            >
                <div v-for="(colWidgets, ci) in columns" :key="ci" class="space-y-4 min-w-0">
                    <template v-for="w in colWidgets" :key="w.id">
                        <!-- 1. TITLE -->
                        <component
                            :is="w.data.level || 'h2'"
                            v-if="w.type === 'title'"
                            class="text-ink"
                            :class="[headingClass[w.data.level || 'h2'], w.data.align === 'center' ? 'text-center' : w.data.align === 'right' ? 'text-right' : 'text-left']"
                        >
                            {{ w.data.text }}
                        </component>

                        <!-- 2. TEXT -->
                        <RichContent v-else-if="w.type === 'text' && w.data.html" :html="w.data.html" />

                        <!-- 3. TABLE -->
                        <div v-else-if="w.type === 'table'" class="overflow-x-auto rounded-xl border border-line">
                            <table class="w-full text-left text-xs">
                                <thead class="border-b border-line bg-mist text-[11px] uppercase text-stone-text">
                                    <tr>
                                        <th v-for="(h, hi) in w.data.headers" :key="hi" class="px-3 py-2 font-semibold">{{ h }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr v-for="(row, ri) in w.data.rows" :key="ri">
                                        <td v-for="(cell, ci2) in row" :key="ci2" class="px-3 py-2 text-ink">{{ cell || '—' }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- 4. IMAGE -->
                        <figure v-else-if="w.type === 'image' && w.data.url" class="overflow-hidden rounded-xl border border-line bg-mist p-2">
                            <img
                                :src="w.data.url"
                                :alt="w.data.caption || 'Slide image'"
                                class="mx-auto rounded-lg object-contain"
                                :class="w.data.aspect === 'wide' ? 'aspect-video w-full object-cover' : w.data.aspect === 'square' ? 'aspect-square max-h-80 object-cover' : 'max-h-96 w-auto'"
                            />
                            <figcaption v-if="w.data.caption" class="mt-2 text-center text-xs text-stone-text">{{ w.data.caption }}</figcaption>
                        </figure>

                        <!-- 5. EMBED -->
                        <div v-else-if="w.type === 'embed' && w.data.url" class="overflow-hidden rounded-xl border border-line bg-mist p-3 space-y-2">
                            <div v-if="w.data.title" class="text-xs font-bold text-ink">{{ w.data.title }}</div>
                            <template v-for="info in [parseEmbed(w.data.url)]" :key="w.data.url">
                                <div v-if="info?.embedUrl" class="print:hidden overflow-hidden rounded-lg bg-black/20">
                                    <iframe
                                        :src="info.embedUrl"
                                        class="w-full border-0"
                                        :style="{ aspectRatio: info.aspect, maxHeight: '420px' }"
                                        allowfullscreen
                                        loading="lazy"
                                    />
                                </div>
                                <a :href="w.data.url" target="_blank" rel="noopener noreferrer" class="inline-block text-xs font-medium text-indigo-400 hover:underline break-all">
                                    {{ info?.provider || 'External' }} · {{ w.data.url }} ↗
                                </a>
                            </template>
                            <p v-if="w.data.notes" class="text-xs text-stone-text">{{ w.data.notes }}</p>
                        </div>

                        <!-- 6. CONTENT IDEA -->
                        <div v-else-if="w.type === 'content_idea'" class="grid gap-3 sm:grid-cols-2">
                            <div v-for="id in w.data.idea_ids" :key="'i' + id" class="rounded-xl border border-line bg-mist p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-xs text-ink">{{ brandData.ideas?.[id]?.title || `Idea #${id}` }}</span>
                                    <span class="rounded-md bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-400">Idea</span>
                                </div>
                                <p v-if="brandData.ideas?.[id]?.pillar" class="mt-1 text-[11px]" :style="{ color: accent }">{{ brandData.ideas[id].pillar }}</p>
                                <p v-if="brandData.ideas?.[id]?.excerpt" class="mt-1 text-xs text-stone-text">{{ brandData.ideas[id].excerpt }}</p>
                            </div>
                            <div v-for="id in w.data.content_plan_ids" :key="'p' + id" class="rounded-xl border border-line bg-mist p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-xs text-ink">{{ brandData.contentPlans?.[id]?.title || `Content #${id}` }}</span>
                                    <span class="rounded-md bg-indigo-500/15 px-2 py-0.5 text-[10px] font-semibold text-indigo-400">Content</span>
                                </div>
                                <p v-if="brandData.contentPlans?.[id]?.excerpt" class="mt-1 text-xs text-stone-text">{{ brandData.contentPlans[id].excerpt }}</p>
                            </div>
                            <div v-for="(d, di) in (w.data.drafts || []).filter((x) => !x.synced_idea_id)" :key="'d' + di" class="rounded-xl border border-line bg-mist p-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-xs text-ink">{{ d.title || 'Draft Idea' }}</span>
                                    <span v-if="d.format" class="rounded-md border border-line px-2 py-0.5 text-[10px] text-stone-text">{{ d.format }}</span>
                                </div>
                                <p v-if="d.angle" class="mt-1 text-xs font-medium" :style="{ color: accent }">{{ d.angle }}</p>
                                <RichContent v-if="d.brief" :html="d.brief" class="mt-1 text-xs" />
                            </div>
                        </div>

                        <!-- 7. KNOWLEDGE BASE -->
                        <div v-else-if="w.type === 'knowledge_base'" class="space-y-3">
                            <div v-for="id in w.data.knowledge_ids" :key="'k' + id" class="rounded-xl border border-line bg-mist p-4">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-ink">{{ brandData.knowledge?.[id]?.title || `Knowledge #${id}` }}</span>
                                    <span v-if="brandData.knowledge?.[id]?.category" class="rounded-full border border-line px-2.5 py-0.5 text-[10px] text-stone-text">{{ brandData.knowledge[id].category }}</span>
                                </div>
                                <RichContent v-if="brandData.knowledge?.[id]?.content" :html="brandData.knowledge[id].content" class="mt-2" />
                            </div>
                            <div v-for="(d, di) in (w.data.drafts || []).filter((x) => !x.synced_id)" :key="'kd' + di" class="rounded-xl border border-line bg-mist p-4">
                                <div class="font-bold text-sm text-ink">{{ d.title || 'Knowledge Draft' }}</div>
                                <RichContent v-if="d.content" :html="d.content" class="mt-2" />
                            </div>
                        </div>

                        <!-- 8. PRODUCT & SERVICES -->
                        <div v-else-if="w.type === 'product_service'" class="grid gap-3 sm:grid-cols-2">
                            <div v-for="id in w.data.product_ids" :key="'pr' + id" class="rounded-xl border border-line bg-mist p-4 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-ink">{{ brandData.products?.[id]?.name || `Product #${id}` }}</span>
                                    <span v-if="brandData.products?.[id]?.price" class="rounded-md px-2 py-0.5 text-xs font-semibold text-white" :style="{ backgroundColor: accent }">{{ brandData.products[id].price }}</span>
                                </div>
                                <p v-if="brandData.products?.[id]?.key_benefits" class="text-xs font-medium text-indigo-400">{{ brandData.products[id].key_benefits }}</p>
                                <p v-if="brandData.products?.[id]?.description" class="text-xs text-stone-text">{{ brandData.products[id].description }}</p>
                            </div>
                            <div v-for="(d, di) in (w.data.drafts || []).filter((x) => !x.synced_id)" :key="'prd' + di" class="rounded-xl border border-line bg-mist p-4 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-sm text-ink">{{ d.name || 'Product' }}</span>
                                    <span v-if="d.price" class="rounded-md px-2 py-0.5 text-xs font-semibold text-white" :style="{ backgroundColor: accent }">{{ d.price }}</span>
                                </div>
                                <p v-if="d.usp" class="text-xs font-medium text-indigo-400">{{ d.usp }}</p>
                                <p v-if="d.description" class="text-xs text-stone-text">{{ d.description }}</p>
                            </div>
                        </div>

                        <!-- 9. CONTENT PILAR -->
                        <div v-else-if="w.type === 'content_pillar' && w.data.items?.length" class="space-y-3">
                            <div class="flex h-3 w-full overflow-hidden rounded-full bg-mist">
                                <div
                                    v-for="(item, i) in w.data.items"
                                    :key="i"
                                    class="h-full border-r border-surface last:border-0"
                                    :style="{ width: `${sumPct(w.data.items) > 0 ? (Number(item.percentage || 0) / Math.max(sumPct(w.data.items), 100)) * 100 : 0}%`, backgroundColor: accent, opacity: 1 - (i * 0.14) }"
                                />
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div v-for="(item, i) in w.data.items" :key="i" class="rounded-xl border border-line bg-mist p-3.5">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-xs text-ink">{{ item.name || 'Pilar' }}</span>
                                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold text-white" :style="{ backgroundColor: accent }">{{ item.percentage }}%</span>
                                    </div>
                                    <p v-if="item.description" class="mt-1 text-xs text-stone-text">{{ item.description }}</p>
                                    <p v-if="item.sample_topics" class="mt-1 text-[11px] text-indigo-400">{{ item.sample_topics }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- 10. KPI -->
                        <div v-else-if="w.type === 'kpi' && w.data.items?.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div v-for="(item, i) in w.data.items" :key="i" class="rounded-xl border border-line bg-mist p-4">
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-text">{{ item.channel || 'Overall' }}</div>
                                <div class="mt-1 font-bold text-sm text-ink">{{ item.metric || 'Metric' }}</div>
                                <div class="mt-2 flex items-baseline gap-1.5">
                                    <span class="text-2xl font-bold" :style="{ color: accent }">{{ item.target || '—' }}</span>
                                    <span class="text-xs text-stone-text">{{ item.unit }}</span>
                                </div>
                                <div class="mt-1 text-[11px] text-stone-text">
                                    <span v-if="item.baseline">Baseline: {{ item.baseline }} · </span>
                                    <span v-if="item.period">{{ item.period }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 11. CALENDAR PLAN -->
                        <div v-else-if="w.type === 'calendar_plan'" class="space-y-2.5">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="rounded-full px-3 py-0.5 font-semibold uppercase text-white" :style="{ backgroundColor: accent }">{{ w.data.mode || 'monthly' }}</span>
                                <span v-if="w.data.start_date || w.data.end_date" class="text-stone-text">{{ w.data.start_date || '…' }} → {{ w.data.end_date || '…' }}</span>
                            </div>
                            <div v-if="w.data.items?.length" class="overflow-x-auto rounded-xl border border-line">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b border-line bg-mist text-[11px] uppercase text-stone-text">
                                        <tr>
                                            <th class="px-3 py-2">Periode</th>
                                            <th class="px-3 py-2">Tanggal</th>
                                            <th class="px-3 py-2">Tema</th>
                                            <th class="px-3 py-2">Pilar &amp; Channel</th>
                                            <th class="px-3 py-2">Deliverable</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-line">
                                        <tr v-for="(item, i) in w.data.items" :key="i">
                                            <td class="px-3 py-2 font-semibold text-ink">{{ item.period_label || '—' }}</td>
                                            <td class="px-3 py-2 text-stone-text whitespace-nowrap">{{ item.date_start || '—' }}{{ item.date_end ? ` – ${item.date_end}` : '' }}</td>
                                            <td class="px-3 py-2 text-ink">{{ item.theme || '—' }}</td>
                                            <td class="px-3 py-2 text-stone-text">{{ [item.pillar, item.channel].filter(Boolean).join(' · ') || '—' }}</td>
                                            <td class="px-3 py-2 font-medium" :style="{ color: accent }">{{ item.deliverable || '—' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- 12. CHECKLIST -->
                        <div v-else-if="w.type === 'checklist' && w.data.items?.length" class="overflow-x-auto rounded-xl border border-line">
                            <table class="w-full text-left text-xs">
                                <thead class="border-b border-line bg-mist text-[11px] uppercase text-stone-text">
                                    <tr>
                                        <th class="px-3 py-2">Kategori</th>
                                        <th class="px-3 py-2">Kebutuhan</th>
                                        <th class="px-3 py-2">PIC</th>
                                        <th class="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr v-for="(item, i) in w.data.items" :key="i">
                                        <td class="px-3 py-2 text-stone-text">{{ item.category || '—' }}</td>
                                        <td class="px-3 py-2 font-semibold text-ink">{{ item.item || '—' }}</td>
                                        <td class="px-3 py-2 text-stone-text">{{ item.pic || '—' }}</td>
                                        <td class="px-3 py-2">
                                            <span class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-semibold" :class="reqBadge[item.status] || reqBadge.needed">
                                                {{ reqLabel[item.status] || item.status }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- 13. MATRIX -->
                        <div v-else-if="w.type === 'matrix' && w.data.cells?.length" class="grid gap-3 sm:grid-cols-2">
                            <div v-for="(c, i) in w.data.cells" :key="i" class="rounded-xl border border-line bg-mist p-3.5">
                                <div class="text-xs font-bold uppercase tracking-wide" :style="{ color: accent }">{{ c.title }}</div>
                                <p class="mt-1.5 whitespace-pre-line text-xs text-ink">{{ c.body || '—' }}</p>
                            </div>
                        </div>

                        <!-- 14. ALLOCATION -->
                        <div v-else-if="w.type === 'allocation' && w.data.items?.length" class="rounded-xl border border-line bg-mist p-4 space-y-2.5">
                            <div v-if="w.data.title" class="text-xs font-bold text-ink">{{ w.data.title }}</div>
                            <div class="flex h-3 w-full overflow-hidden rounded-full bg-surface">
                                <div
                                    v-for="(item, i) in w.data.items"
                                    :key="i"
                                    class="h-full border-r border-surface last:border-0"
                                    :style="{ width: `${sumPct(w.data.items) > 0 ? (Number(item.percentage || 0) / Math.max(sumPct(w.data.items), 100)) * 100 : 0}%`, backgroundColor: accent, opacity: 1 - (i * 0.15) }"
                                />
                            </div>
                            <div class="flex flex-wrap gap-3 text-xs">
                                <span v-for="(item, i) in w.data.items" :key="i" class="text-ink">
                                    <b>{{ item.label }}</b>: {{ item.percentage }}%
                                </span>
                            </div>
                        </div>

                        <!-- 15. CALLOUT -->
                        <div v-else-if="w.type === 'callout'" class="rounded-xl border p-4" :class="calloutTone[w.data.tone || 'accent']">
                            <div v-if="w.data.label" class="text-[11px] font-bold uppercase tracking-wide" :style="{ color: accent }">{{ w.data.label }}</div>
                            <p class="mt-1 whitespace-pre-line text-sm font-medium text-ink">{{ w.data.text }}</p>
                        </div>

                        <!-- 16. LINK CARD -->
                        <div v-else-if="w.type === 'link_card' && w.data.items?.length" class="grid gap-2.5 sm:grid-cols-2">
                            <a
                                v-for="(item, i) in w.data.items"
                                :key="i"
                                :href="item.url || '#'"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="rounded-xl border border-line bg-mist p-3 text-xs hover:border-indigo-500"
                            >
                                <div class="font-bold text-indigo-400">{{ item.title || item.url }} ↗</div>
                                <p v-if="item.description" class="mt-0.5 text-stone-text">{{ item.description }}</p>
                            </a>
                        </div>

                        <!-- 17. DIVIDER -->
                        <hr v-else-if="w.type === 'divider' && w.data.style !== 'space'" class="border-line" />
                        <div v-else-if="w.type === 'divider'" class="h-4" />
                    </template>
                </div>
            </div>

            <footer class="mt-6 flex items-center justify-between border-t border-line pt-3 text-[11px] text-stone-text">
                <span>{{ deck.title }}</span>
                <span>Slide {{ slideNumber }} / {{ totalSlides }}</span>
            </footer>
        </div>
    </div>
</template>
