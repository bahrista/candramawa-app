<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';

defineProps({ brands: Array });

const restore = (b) => router.post(`/brands/${b.id}/restore`);
const remove = (b) => {
    if (window.confirm(`Delete "${b.name}" permanently? Its ${b.plans} content plan(s), team, products and files are removed for good. This cannot be undone.`)) router.delete(`/brands/${b.id}/permanent`);
};
</script>

<template>
    <Head title="Deleted brands" />
    <AppLayout>
        <div class="mb-4 flex items-center justify-between">
            <h1 class="text-2xl font-semibold">Deleted brands</h1>
            <Link href="/brands" class="text-sm text-slate-600 hover:underline">← Back to brands</Link>
        </div>
        <p class="mb-4 max-w-2xl text-sm text-slate-600">Deleted brands and their content plans are hidden everywhere. Restore a brand to bring everything back.</p>

        <div v-if="brands.length" class="overflow-hidden rounded-lg border border-[#dcdcde] bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr><th class="px-4 py-2">Brand</th><th class="px-4 py-2">Content plans</th><th class="px-4 py-2">Deleted</th><th class="px-4 py-2 text-right">Actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="b in brands" :key="b.id">
                        <td class="px-4 py-3"><div class="flex items-center gap-3"><BrandLogo :name="b.name" :url="b.logo_url" :color="b.color" :size="36" /><span class="font-medium">{{ b.name }}</span></div></td>
                        <td class="px-4 py-3">{{ b.plans }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ b.deleted_at }}<span v-if="b.deleted_by"> by {{ b.deleted_by }}</span></td>
                        <td class="px-4 py-3 text-right">
                            <button type="button" class="mr-3 text-indigo-600 hover:underline" @click="restore(b)">Restore</button>
                            <button v-if="b.can_force_delete" type="button" class="text-red-600 hover:underline" @click="remove(b)">Delete permanently</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-slate-500">No deleted brands.</div>
    </AppLayout>
</template>
