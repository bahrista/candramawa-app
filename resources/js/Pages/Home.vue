<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';

defineProps({ stats: Object, upcoming: Array, admin: Object });
const user = usePage().props.auth.user;

const statusTone = { draft: 'bg-slate-100 text-slate-700', in_production: 'bg-amber-100 text-amber-800', in_review: 'bg-violet-100 text-violet-800', approved: 'bg-green-bg text-green-tx', published: 'bg-sky-100 text-sky-800' };
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <h1 class="text-2xl font-semibold">Welcome, {{ user.name }}</h1>

        <div v-if="admin?.pending" class="flex items-center justify-between rounded-lg border border-line bg-surface px-4 py-3 text-sm" style="border-left: 4px solid #b21e1e">
            <span><b>{{ admin.pending }}</b> registration{{ admin.pending === 1 ? '' : 's' }} waiting for approval.</span>
            <Link href="/users" class="font-semibold text-indigo-600 hover:underline">Review</Link>
        </div>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Link href="/brands" class="rounded-lg border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs text-stone-text">Brands</div>
                <div class="mt-1 font-display text-3xl font-semibold">{{ stats.brands }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-lg border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs text-stone-text">Content plans</div>
                <div class="mt-1 font-display text-3xl font-semibold">{{ stats.plans }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-lg border border-line bg-surface p-4 hover:bg-row-hover">
                <div class="text-xs text-stone-text">Publishing in 7 days</div>
                <div class="mt-1 font-display text-3xl font-semibold">{{ stats.this_week }}</div>
            </Link>
            <Link href="/content-plans" class="rounded-lg border bg-surface p-4 hover:bg-row-hover" :class="stats.overdue ? 'border-crimson' : 'border-line'">
                <div class="text-xs text-stone-text">Past deadline</div>
                <div class="mt-1 font-display text-3xl font-semibold" :class="stats.overdue ? 'text-crimson' : ''">{{ stats.overdue }}</div>
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-lg border border-line bg-surface p-4">
                <h2 class="mb-3 text-base font-semibold">Content by status</h2>
                <ul class="space-y-2 text-sm">
                    <li v-for="s in stats.by_status" :key="s.value" class="flex items-center justify-between">
                        <span class="rounded-full px-2 py-0.5 text-xs" :class="statusTone[s.value]">{{ s.label }}</span>
                        <b>{{ s.total }}</b>
                    </li>
                </ul>
            </section>

            <section class="rounded-lg border border-line bg-surface p-4">
                <h2 class="mb-3 text-base font-semibold">Next to publish</h2>
                <ul v-if="upcoming.length" class="divide-y divide-line-soft text-sm">
                    <li v-for="p in upcoming" :key="p.id" class="py-2">
                        <Link :href="`/content-plans/${p.id}`" class="font-medium hover:underline">{{ p.title }}</Link>
                        <div class="text-xs text-stone-text">{{ p.publish_label }} · {{ p.brand?.name }} · {{ p.status_label }}</div>
                    </li>
                </ul>
                <p v-else class="text-sm text-stone-text">Nothing scheduled. <Link href="/content-plans/create" class="text-indigo-600 hover:underline">Add a content plan</Link>.</p>
            </section>
        </div>

        <section v-if="admin" class="rounded-lg border border-line bg-surface p-4">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold">Recent activity</h2>
                <Link href="/settings/activity" class="text-sm text-indigo-600 hover:underline">See all</Link>
            </div>
            <ul v-if="admin.recent.length" class="divide-y divide-line-soft text-sm">
                <li v-for="a in admin.recent" :key="a.id" class="flex justify-between gap-4 py-2">
                    <span>{{ a.description }} <span class="text-stone-text">· {{ a.user ?? 'Guest / system' }}</span></span>
                    <span class="shrink-0 text-xs text-stone-text">{{ a.when }}</span>
                </li>
            </ul>
            <p v-else class="text-sm text-stone-text">Nothing recorded yet.</p>
        </section>
    </AppLayout>
</template>
