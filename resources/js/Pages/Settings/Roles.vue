<script setup>
import { ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import TextField from '../../Components/TextField.vue';

defineProps({ roles: Array, permissions: Array });
const errors = usePage().props.errors;

const editingId = ref(null);
const form = useForm({ name: '', description: '', permissions: [] });

const startNew = () => { editingId.value = 'new'; form.reset(); form.clearErrors(); };
const startEdit = (r) => {
    editingId.value = r.id;
    form.name = r.name; form.description = r.description ?? ''; form.permissions = [...r.permissions];
    form.clearErrors();
};
const cancel = () => { editingId.value = null; form.reset(); };
const save = () => {
    const opts = { preserveScroll: true, onSuccess: cancel };
    if (editingId.value === 'new') form.post('/settings/roles', opts);
    else form.put(`/settings/roles/${editingId.value}`, opts);
};
const remove = (r) => {
    if (confirm(`Delete role ${r.name}?`)) router.delete(`/settings/roles/${r.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Settings · Roles" />
    <SettingsLayout>
        <div class="mb-4 flex items-center justify-between">
            <p class="text-sm text-slate-600">A role decides which admin areas a person can open. Brand and content access still follows each brand's team.</p>
            <button class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700" @click="startNew">New role</button>
        </div>
        <div v-if="errors.role" class="mb-4 rounded-md bg-red-50 px-4 py-2 text-sm text-red-700">{{ errors.role }}</div>

        <form v-if="editingId" class="mb-6 max-w-xl space-y-4 rounded-lg border border-slate-200 bg-surface p-5" @submit.prevent="save">
            <TextField v-model="form.name" label="Role name" required :error="form.errors.name" />
            <TextField v-model="form.description" label="Description (optional)" :error="form.errors.description" />
            <fieldset>
                <legend class="mb-1 text-sm font-medium text-slate-700">Permissions</legend>
                <label v-for="p in permissions" :key="p.key" class="flex items-center gap-2 py-1 text-sm">
                    <input v-model="form.permissions" type="checkbox" :value="p.key" class="rounded border-slate-300" /> {{ p.label }}
                </label>
            </fieldset>
            <div class="flex gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
                <button type="button" class="px-3 py-2 text-sm text-slate-600" @click="cancel">Close</button>
            </div>
        </form>

        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-surface">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500">
                    <tr><th class="px-4 py-2">Role</th><th class="px-4 py-2">Permissions</th><th class="px-4 py-2">Users</th><th class="px-4 py-2" /></tr>
                </thead>
                <tbody>
                    <tr v-for="r in roles" :key="r.id" class="border-t border-slate-100 align-top">
                        <td class="px-4 py-2">
                            <b>{{ r.name }}</b><span v-if="r.is_system" class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">built-in</span>
                            <div class="text-xs text-slate-500">{{ r.description }}</div>
                        </td>
                        <td class="px-4 py-2 text-slate-600">
                            <template v-if="r.permissions.length">{{ permissions.filter((p) => r.permissions.includes(p.key)).map((p) => p.label.split(' (')[0]).join(', ') }}</template>
                            <span v-else class="text-slate-400">No admin areas</span>
                        </td>
                        <td class="px-4 py-2">{{ r.users }}</td>
                        <td class="space-x-3 px-4 py-2 text-right">
                            <template v-if="!r.is_system">
                                <button class="text-indigo-600 hover:underline" @click="startEdit(r)">Edit</button>
                                <button class="text-red-600 hover:underline" @click="remove(r)">Delete</button>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </SettingsLayout>
</template>
