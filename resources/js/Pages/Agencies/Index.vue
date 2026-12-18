<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({ agencies: Array });
const destroy = (a) => {
    if (window.confirm(`Delete agency "${a.name}"? Its brands are kept, they just no longer belong to an agency.`)) router.delete(`/agencies/${a.id}`);
};
</script>

<template>
    <Head title="Agencies" />
    <AppLayout>
        <div class="mb-4 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">Agencies</h1>
                <p class="text-sm text-stone-text">An agency manages several brands. Its members see and manage every brand of the agency and the team performance across all of them.</p>
            </div>
            <Link href="/agencies/create" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">New agency</Link>
        </div>

        <div v-if="agencies.length" class="overflow-hidden rounded-lg border border-line bg-surface">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-stone-text">
                    <tr><th class="px-4 py-2">Agency</th><th class="px-3 py-2">Brands</th><th class="px-3 py-2">Members</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-line-soft">
                    <tr v-for="a in agencies" :key="a.id">
                        <td class="px-4 py-2.5"><div class="font-medium">{{ a.name }}</div><div v-if="a.description" class="text-xs text-stone-text">{{ a.description }}</div></td>
                        <td class="px-3 py-2.5">{{ a.brands_count }}</td>
                        <td class="px-3 py-2.5">{{ a.members_count }}</td>
                        <td class="px-3 py-2.5 text-right">
                            <Link :href="`/reports/team?agency=${a.id}`" class="mr-3 text-indigo-600 hover:underline">Team performance</Link>
                            <Link :href="`/agencies/${a.id}/edit`" class="mr-3 text-indigo-600 hover:underline">Edit</Link>
                            <button type="button" class="text-red-600 hover:underline" @click="destroy(a)">Delete</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="rounded-lg border border-dashed border-slate-300 bg-surface px-4 py-10 text-center text-stone-text">No agencies yet.</div>
    </AppLayout>
</template>
