<script setup>
import { ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import Avatar from '../../Components/Avatar.vue';

const props = defineProps({ users: Object, filters: Object });
const me = usePage().props.auth.user;
const errors = usePage().props.errors;
const search = ref(props.filters.search);

const find = () => router.get('/users', { search: search.value }, { preserveState: true, replace: true });
const toggle = (u) => {
    const verb = u.is_active ? 'Deactivate' : 'Activate';
    if (confirm(`${verb} ${u.username}?`)) router.patch(`/users/${u.id}/active`, {}, { preserveScroll: true });
};
const approve = (u) => router.patch(`/users/${u.id}/approve`, {}, { preserveScroll: true });
const reject = (u) => {
    if (confirm(`Reject and delete the registration of ${u.username}?`)) router.delete(`/users/${u.id}/reject`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Users" />
    <SettingsLayout>
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-lg font-semibold">User Management</h2>
            <Link href="/users/create" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">New user</Link>
        </div>
        <div v-if="errors.user" class="mb-4 rounded-md bg-red-50 px-4 py-2 text-sm text-red-700">{{ errors.user }}</div>
        <form class="mb-4" @submit.prevent="find">
            <input v-model="search" placeholder="Search name, username or email" class="w-full max-w-sm rounded-md border border-slate-300 px-3 py-2 text-sm" />
        </form>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500">
                    <tr><th class="px-4 py-2">Name</th><th class="px-4 py-2">Username</th><th class="px-4 py-2">Role</th><th class="px-4 py-2">Status</th><th class="px-4 py-2"></th></tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id" class="border-t border-slate-100">
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-3">
                                <Avatar :name="u.name" :url="u.avatar_url" :size="36" />
                                <div>
                                    {{ u.name }}
                                    <div class="text-xs text-slate-500">{{ [u.job_title, u.email].filter(Boolean).join(' · ') }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-2 font-mono">{{ u.username }}</td>
                        <td class="px-4 py-2 capitalize">{{ u.role }}</td>
                        <td class="px-4 py-2">
                            <span v-if="u.approval_status === 'pending'" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">Pending approval</span>
                            <span v-else :class="u.is_active ? 'bg-green-100 text-green-800' : 'bg-slate-200 text-slate-600'" class="rounded-full px-2 py-0.5 text-xs">
                                {{ u.is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="space-x-3 px-4 py-2 text-right">
                            <template v-if="u.approval_status === 'pending'">
                                <button class="text-green-700 hover:underline" @click="approve(u)">Approve</button>
                                <button class="text-red-600 hover:underline" @click="reject(u)">Reject</button>
                            </template>
                            <template v-else>
                            <Link :href="`/users/${u.id}/edit`" class="text-indigo-600 hover:underline">Edit</Link>
                            <button v-if="u.id !== me.id" class="text-slate-600 hover:underline" @click="toggle(u)">
                                {{ u.is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                            </template>
                        </td>
                    </tr>
                    <tr v-if="!users.data.length"><td colspan="5" class="px-4 py-6 text-center text-slate-500">No users found.</td></tr>
                </tbody>
            </table>
        </div>
        <div v-if="users.last_page > 1" class="mt-4 flex flex-wrap gap-1">
            <template v-for="l in users.links" :key="l.label">
                <Link v-if="l.url" :href="l.url" v-html="l.label" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 bg-white'" />
                <span v-else v-html="l.label" class="rounded border border-slate-200 px-3 py-1 text-sm text-slate-400" />
            </template>
        </div>
    </SettingsLayout>
</template>
