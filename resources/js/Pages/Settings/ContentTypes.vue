<script setup>
import { ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';

defineProps({ types: Array });
const errors = usePage().props.errors;

const editingId = ref(null);
const form = useForm({ label: '', has_text: true, max_media: 10 });
const start = (t) => { editingId.value = t.id; form.clearErrors(); form.label = t.label; form.has_text = t.has_text; form.max_media = t.max_media; };
const cancel = () => { editingId.value = null; form.reset(); form.clearErrors(); };
const save = () => {
    const opts = { preserveScroll: true, onSuccess: cancel };
    editingId.value ? form.put(`/settings/content-types/${editingId.value}`, opts) : form.post('/settings/content-types', opts);
};
const remove = (t) => { if (window.confirm(`Delete the content type "${t.label}"?`)) router.delete(`/settings/content-types/${t.id}`, { preserveScroll: true }); };
const input = 'rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500';
</script>

<template>
    <Head title="Settings · Content Types" />
    <SettingsLayout>
        <div class="max-w-3xl space-y-5">
            <p class="text-sm text-slate-600">
                Add your own content types. They appear under <b>Other</b> when planning content, next to Flyer and Sales Kit.
                Use them for anything that is not a social media post, e.g. Brochure, Banner, Newsletter.
            </p>
            <p v-if="errors.type" class="border-l-4 border-red-500 bg-surface px-4 py-2 text-sm shadow-sm" role="alert">{{ errors.type }}</p>

            <form class="space-y-3 rounded-lg border border-line bg-surface p-5" @submit.prevent="save">
                <h2 class="font-medium">{{ editingId ? 'Edit content type' : 'Add a content type' }}</h2>
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-[12rem] flex-1">
                        <input v-model="form.label" type="text" maxlength="60" placeholder="Name, e.g. Brochure" aria-label="Name" :class="[input, 'w-full', form.errors.label && 'border-red-400']" />
                        <p v-if="form.errors.label" class="mt-1 text-xs text-red-600">{{ form.errors.label }}</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">Max media
                        <input v-model.number="form.max_media" type="number" min="1" max="50" :class="[input, 'w-20']" />
                    </label>
                    <label class="flex items-center gap-2 py-2 text-sm"><input v-model="form.has_text" type="checkbox" class="rounded border-slate-300" /> Has caption / text</label>
                </div>
                <div class="flex gap-3">
                    <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">{{ editingId ? 'Save' : 'Add' }}</button>
                    <button v-if="editingId" type="button" class="text-sm text-slate-500 hover:underline" @click="cancel">Cancel</button>
                </div>
            </form>

            <div class="overflow-x-auto rounded-lg border border-line bg-surface">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-2.5">Name</th><th class="px-4 py-2.5">Caption</th><th class="px-4 py-2.5">Max media</th><th class="px-4 py-2.5"></th></tr></thead>
                    <tbody>
                        <tr v-for="t in types" :key="t.id" class="border-t border-line-soft">
                            <td class="px-4 py-3 font-medium">{{ t.label }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ t.has_text ? 'Yes' : 'No (media + note only)' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ t.max_media }}</td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                <button type="button" class="text-indigo-600 hover:underline" @click="start(t)">Edit</button>
                                <button v-if="!t.in_use" type="button" class="text-red-600 hover:underline" @click="remove(t)">Delete</button>
                            </td>
                        </tr>
                        <tr v-if="!types.length"><td colspan="4" class="px-4 py-10 text-center text-slate-500">No custom content types yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </SettingsLayout>
</template>
