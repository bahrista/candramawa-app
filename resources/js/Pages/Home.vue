<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import BrandLogo from '../Components/BrandLogo.vue';

const props = defineProps({
    stats: Object,
    upcoming: Array,
    admin: Object,
    brandOverview: { type: Object, default: null },
    agencyOverview: { type: Object, default: null },
});

const user = usePage().props.auth.user;

const statusTone = {
    draft: 'bg-slate-100 text-slate-700',
    in_production: 'bg-amber-100 text-amber-800',
    in_review: 'bg-violet-100 text-violet-800',
    approved: 'bg-green-bg text-green-tx',
    published: 'bg-sky-100 text-sky-800',
};
const statusBar = {
    draft: 'bg-slate-400',
    in_production: 'bg-amber-500',
    in_review: 'bg-violet-500',
    approved: 'bg-emerald-500',
    published: 'bg-sky-500',
};

const totalPlans = computed(() => Math.max(1, props.stats?.plans || 0));
const pct = (n) => Math.round((n / totalPlans.value) * 100);
const pickBrand = (id) => router.post('/workspace', { type: 'brand', id }, { preserveScroll: true });
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <div v-if="admin?.pending" class="flex items-center justify-between rounded-2xl border border-line bg-surface px-4 py-3 text-sm" style="border-left: 4px solid #b21e1e">
            <span><b>{{ admin.pending }}</b> registration{{ admin.pending === 1 ? '' : 's' }} waiting for approval.</span>
            <Link href="/users" class="font-semibold text-indigo-500 hover:underline">Review</Link>
        </div>

        <!-- Brand Workspace Hero + Brand Overview Cards -->
        <template v-if="brandOverview">
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-5">
                <div class="flex min-w-0 items-start gap-3.5">
                    <BrandLogo :name="brandOverview.name" :url="brandOverview.logo_url" :color="brandOverview.color" :size="48" />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="truncate text-xl font-bold tracking-tight">{{ brandOverview.name }}</h1>
                            <span class="rounded-full border border-line bg-mist px-2.5 py-0.5 text-xs text-stone-text">{{ brandOverview.agency || 'Direct Brand' }}</span>
                        </div>
                        <p class="mt-1 text-xs text-stone-text">{{ brandOverview.description || 'Workspace brand aktif.' }}</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="`/brands/${brandOverview.id}?tab=settings`" class="rounded-xl border border-line bg-mist px-3 py-2 text-xs font-medium text-stone-text hover:bg-row-hover">Digital Asset ({{ brandOverview.assets_count }})</Link>
                    <Link href="/content-plans" class="rounded-xl border border-line bg-mist px-3.5 py-2 text-xs font-medium text-ink hover:bg-row-hover">All Content</Link>
                </div>
            </section>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Link :href="`/brands/${brandOverview.id}?tab=settings`" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                    <div class="text-xs font-medium text-stone-text">Team Members</div>
                    <div class="mt-2 font-display text-3xl font-bold text-indigo-500">{{ brandOverview.team_count }}</div>
                    <div class="mt-1 text-xs text-stone-text">Kelola di Manage › Setting</div>
                </Link>
                <Link :href="`/brands/${brandOverview.id}?tab=pillars`" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                    <div class="text-xs font-medium text-stone-text">Content Pilar</div>
                    <div class="mt-2 font-display text-3xl font-bold">{{ brandOverview.pillars_count }}</div>
                    <div class="mt-1 text-xs text-stone-text">Pillar aktif brand ini</div>
                </Link>
                <Link :href="`/brands/${brandOverview.id}?tab=knowledge`" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                    <div class="text-xs font-medium text-stone-text">Knowledge Entries</div>
                    <div class="mt-2 font-display text-3xl font-bold text-amber-500">{{ brandOverview.knowledge_count }}</div>
                    <div class="mt-1 text-xs text-stone-text">Panduan &amp; tone of voice</div>
                </Link>
                <Link :href="`/brands/${brandOverview.id}?tab=products`" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                    <div class="text-xs font-medium text-stone-text">Products &amp; Services</div>
                    <div class="mt-2 font-display text-3xl font-bold text-sky-500">{{ brandOverview.products_count }}</div>
                    <div class="mt-1 text-xs text-stone-text">Katalog produk brand</div>
                </Link>
            </div>
        </template>

        <!-- Agency Workspace Hero -->
        <template v-else-if="agencyOverview">
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-5">
                <div class="flex min-w-0 items-start gap-3.5">
                    <BrandLogo :name="agencyOverview.name" :url="agencyOverview.logo_url" :color="agencyOverview.color" :size="48" />
                    <div class="min-w-0">
                        <h1 class="truncate text-xl font-bold tracking-tight">{{ agencyOverview.name }}</h1>
                        <p class="mt-1 text-xs text-stone-text">{{ agencyOverview.members_count }} anggota agency · {{ agencyOverview.brands_count }} brands · {{ stats.plans }} content plans.</p>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link href="/content-plans" class="rounded-xl border border-line bg-mist px-3.5 py-2 text-xs font-medium text-ink hover:bg-row-hover">All Content</Link>
                </div>
            </section>
        </template>

        <!-- All Workspaces Hero -->
        <template v-else>
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-line bg-surface p-5">
                <div>
                    <h1 class="text-xl font-bold tracking-tight">Welcome, {{ user.name }}</h1>
                    <p class="mt-1 text-xs text-stone-text">Ringkasan global untuk <b>All Workspaces</b> ({{ stats.brands }} brands · {{ stats.plans }} content plans).</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link href="/content-plans" class="rounded-xl border border-line bg-mist px-3.5 py-2 text-xs font-medium text-ink hover:bg-row-hover">All Content</Link>
                </div>
            </section>
        </template>

        <!-- Scoped Content KPIs -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Link :href="agencyOverview ? '/brands' : '/content-plans'" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs font-medium text-stone-text">{{ agencyOverview ? 'Brands in Agency' : 'Brands' }}</div>
                <div class="mt-2 font-display text-3xl font-bold text-indigo-500">{{ stats.brands }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs font-medium text-stone-text">Content plans</div>
                <div class="mt-2 font-display text-3xl font-bold">{{ stats.plans }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-2xl border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs font-medium text-stone-text">Publishing in 7 days</div>
                <div class="mt-2 font-display text-3xl font-bold text-sky-500">{{ stats.this_week }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-2xl border bg-surface p-4 hover:bg-row-hover" :class="stats.overdue ? 'border-crimson' : 'border-line'">
                <div class="text-xs font-medium text-stone-text">Past deadline</div>
                <div class="mt-2 font-display text-3xl font-bold" :class="stats.overdue ? 'text-crimson' : ''">{{ stats.overdue }}</div>
            </Link>
        </div>

        <!-- Agency Brands Quick Switch Grid -->
        <section v-if="agencyOverview?.brands?.length" class="rounded-2xl border border-line bg-surface p-5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold">Brands in {{ agencyOverview.name }}</h2>
                <span class="text-xs text-stone-text">Klik brand untuk pindah workspace</span>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <button
                    v-for="b in agencyOverview.brands"
                    :key="b.id"
                    type="button"
                    class="flex items-center gap-2.5 rounded-xl border border-line bg-mist p-3.5 text-left transition hover:border-indigo-500/60"
                    @click="pickBrand(b.id)"
                >
                    <BrandLogo :name="b.name" :url="b.logo_url" :color="b.color" :size="32" />
                    <div class="min-w-0">
                        <div class="truncate text-xs font-semibold">{{ b.name }}</div>
                        <div class="text-xs text-stone-text">{{ b.plans_count }} content plans</div>
                    </div>
                </button>
            </div>
        </section>

        <!-- Content Pipeline -->
        <section class="rounded-2xl border border-line bg-surface p-5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-semibold">Content by status</h2>
                <span class="text-xs text-stone-text">{{ stats.plans }} plans</span>
            </div>
            <div class="flex h-3 w-full overflow-hidden rounded-full bg-mist">
                <div
                    v-for="s in stats.by_status"
                    v-show="s.total"
                    :key="s.value"
                    :style="{ width: pct(s.total) + '%' }"
                    :class="statusBar[s.value]"
                    :title="`${s.label}: ${s.total}`"
                />
            </div>
            <div class="mt-3 flex flex-wrap gap-3 text-xs">
                <Link
                    v-for="s in stats.by_status"
                    :key="s.value"
                    :href="`/content-plans?status=${s.value}`"
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-medium hover:underline"
                    :class="statusTone[s.value]"
                >
                    {{ s.label }} ({{ s.total }})
                </Link>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-2xl border border-line bg-surface p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold">Next to publish</h2>
                    <Link href="/content-plans" class="text-xs font-medium text-indigo-500 hover:underline">All →</Link>
                </div>
                <ul v-if="upcoming.length" class="divide-y divide-line-soft text-sm">
                    <li v-for="p in upcoming" :key="p.id" class="py-2.5">
                        <Link :href="`/content-plans/${p.id}`" class="font-medium hover:underline">{{ p.title }}</Link>
                        <div class="text-xs text-stone-text">{{ p.publish_label }} · {{ p.brand?.name }} · {{ p.status_label }}</div>
                    </li>
                </ul>
                <p v-else class="text-sm text-stone-text">Nothing scheduled. <Link href="/content-plans/create" class="text-indigo-500 hover:underline">Add a content plan</Link>.</p>
            </section>

            <section v-if="admin" class="rounded-2xl border border-line bg-surface p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold">Recent activity</h2>
                    <Link href="/settings/activity" class="text-xs font-medium text-indigo-500 hover:underline">See all</Link>
                </div>
                <ul v-if="admin.recent.length" class="divide-y divide-line-soft text-sm">
                    <li v-for="a in admin.recent" :key="a.id" class="flex justify-between gap-4 py-2.5">
                        <span>{{ a.description }} <span class="text-stone-text">· {{ a.user ?? 'Guest / system' }}</span></span>
                        <span class="shrink-0 text-xs text-stone-text">{{ a.when }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-stone-text">Nothing recorded yet.</p>
            </section>
        </div>
    </AppLayout>
</template>
