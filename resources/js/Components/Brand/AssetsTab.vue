<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';

const props = defineProps({ brand: Object, assets: Array, platforms: Object, canManage: Boolean });

// Short badge + colour per platform (the "icon").
const BADGES = {
    instagram: ['IG', '#d6249f'], facebook: ['f', '#1877f2'], tiktok: ['TT', '#111111'], youtube: ['YT', '#ff0000'],
    twitter: ['X', '#1d9bf0'], threads: ['@', '#444444'], linkedin: ['in', '#0a66c2'], whatsapp: ['WA', '#25d366'],
    telegram: ['TG', '#229ed9'], pinterest: ['P', '#e60023'], website: ['www', '#0d9488'], other: ['•', '#64748b'],
};
const badge = (k) => BADGES[k] ?? BADGES.other;

const base = () => `/brands/${props.brand.id}/assets`;
const blank = { platform: 'instagram', username: '', url: '', note: '' };
const editingId = ref(null);
const form = useForm({ ...blank });
const open = ref(false);

const startAdd = () => { editingId.value = null; form.reset(); form.clearErrors(); Object.assign(form, blank); open.value = true; };
const startEdit = (a) => { editingId.value = a.id; form.clearErrors(); form.platform = a.platform; form.username = a.username ?? ''; form.url = a.url; form.note = a.note ?? ''; open.value = true; };
const close = () => { open.value = false; editingId.value = null; };
const save = () => {
    const opts = { preserveScroll: true, onSuccess: () => { close(); form.reset(); } };
    editingId.value ? form.put(`${base()}/${editingId.value}`, opts) : form.post(base(), opts);
};
const remove = (a) => { if (window.confirm('Delete this digital asset?')) router.delete(`${base()}/${a.id}`, { preserveScroll: true }); };
const input = 'w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500';
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">The brand’s social media accounts and other online addresses, kept in one place.</p>
            <button v-if="canManage" type="button" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700" @click="startAdd">Add digital asset</button>
        </div>

        <form v-if="open" class="space-y-3 rounded-lg border border-line bg-surface p-5" @submit.prevent="save">
            <h2 class="font-medium">{{ editingId ? 'Edit digital asset' : 'Add a digital asset' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm">Icon / platform
                    <select v-model="form.platform" :class="[input, 'mt-1']">
                        <option v-for="(label, key) in platforms" :key="key" :value="key">{{ label }}</option>
                    </select>
                </label>
                <label class="block text-sm">Username
                    <input v-model="form.username" type="text" maxlength="150" placeholder="@candramawa" :class="[input, 'mt-1']" />
                </label>
            </div>
            <label class="block text-sm">Link
                <input v-model="form.url" type="url" maxlength="500" placeholder="https://…" :class="[input, 'mt-1', form.errors.url && 'border-red-400']" />
                <span v-if="form.errors.url" class="text-xs text-red-600">{{ form.errors.url }}</span>
            </label>
            <label class="block text-sm">Note (optional)
                <input v-model="form.note" type="text" maxlength="500" placeholder="e.g. Main account, login held by Admin" :class="[input, 'mt-1']" />
            </label>
            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
                <button type="button" class="text-sm text-slate-500 hover:underline" @click="close">Cancel</button>
            </div>
        </form>

        <div class="overflow-x-auto rounded-lg border border-line bg-surface">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-2.5">Icon</th><th class="px-4 py-2.5">Username</th><th class="px-4 py-2.5">Link</th><th class="px-4 py-2.5">Note</th><th v-if="canManage" class="px-4 py-2.5"></th></tr>
                </thead>
                <tbody>
                    <tr v-for="a in assets" :key="a.id" class="border-t border-line-soft align-top">
                        <td class="px-4 py-3">
                            <span class="flex items-center gap-2">
                                <span class="grid h-8 w-8 place-items-center rounded-lg text-[11px] font-bold text-white" :style="{ background: badge(a.platform)[1] }">{{ badge(a.platform)[0] }}</span>
                                <span class="text-xs text-slate-500">{{ platforms[a.platform] ?? a.platform }}</span>
                            </span>
                        </td>
                        <td class="px-4 py-3 font-medium">{{ a.username || '—' }}</td>
                        <td class="max-w-[16rem] truncate px-4 py-3"><a :href="a.url" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline">{{ a.url }}</a></td>
                        <td class="px-4 py-3 text-slate-600">{{ a.note || '—' }}</td>
                        <td v-if="canManage" class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                            <button type="button" class="text-indigo-600 hover:underline" @click="startEdit(a)">Edit</button>
                            <button type="button" class="text-red-600 hover:underline" @click="remove(a)">Delete</button>
                        </td>
                    </tr>
                    <tr v-if="!assets.length"><td :colspan="canManage ? 5 : 4" class="px-4 py-10 text-center text-slate-500">No digital assets yet.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
