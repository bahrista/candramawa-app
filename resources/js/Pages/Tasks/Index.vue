<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import StatusBadge from '../../Components/StatusBadge.vue';

defineProps({ sections: { type: Array, default: () => [] } });
</script>

<template>
    <Head title="Tasks" />
    <AppLayout>
        <h1 class="mb-1 text-xl font-semibold sm:text-2xl">Tasks</h1>
        <p class="mb-4 text-sm text-slate-500">Content that is waiting for you to act on.</p>

        <div v-if="!sections.length" class="rounded-lg border border-line bg-surface px-4 py-12 text-center text-sm text-slate-500">You're all caught up. Nothing is waiting on you.</div>

        <section v-for="s in sections" :key="s.kind" class="mb-6">
            <div class="mb-2 flex flex-wrap items-baseline gap-x-2">
                <h2 class="font-semibold">{{ s.title }} <span class="font-normal text-slate-500">({{ s.plans.length }})</span></h2>
                <span class="text-xs text-slate-500">{{ s.hint }}</span>
            </div>
            <ul class="divide-y divide-line-soft overflow-hidden rounded-lg border border-line bg-surface">
                <li v-for="p in s.plans" :key="p.id">
                    <Link :href="p.href" class="block px-3 py-2.5 hover:bg-paper">
                        <div class="flex items-start justify-between gap-2">
                            <span class="min-w-0 break-words text-sm font-medium text-indigo-600">{{ p.title }}</span>
                            <span class="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center">
                                <span v-if="p.needs_revision" class="rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-medium text-orange-800">Revision</span>
                                <StatusBadge :status="p.status" :label="p.status_label" />
                            </span>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-slate-500">
                            <span v-if="p.brand" class="flex items-center gap-1.5"><BrandLogo :name="p.brand.name" :url="p.brand.logo_url" :color="p.brand.color" :size="16" />{{ p.brand.name }}</span>
                            <span v-if="p.deadline_label" :class="p.is_overdue ? 'font-medium text-red-600' : ''">Deadline {{ p.deadline_label }}<template v-if="p.is_overdue"> · Overdue</template></span>
                            <span v-if="p.publish_label">Publish {{ p.publish_label }}</span>
                        </div>
                    </Link>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
