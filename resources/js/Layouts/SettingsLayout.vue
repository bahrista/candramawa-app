<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from './AppLayout.vue';

const page = usePage();
const me = computed(() => page.props.auth.user);
const allTabs = [
    { label: 'Branding & General', href: '/settings/general', needs: 'settings.manage' },
    { label: 'Email', href: '/settings/email', needs: 'settings.manage' },
    { label: 'Media Storage', href: '/settings/media', needs: 'settings.manage' },
    { label: 'User Management', href: '/users', badge: true, needs: 'users.manage' },
    { label: 'Roles', href: '/settings/roles', needs: 'superadmin' },
    { label: 'Activity log', href: '/settings/activity', needs: 'activity.view' },
];
const tabs = allTabs.filter((t) => (t.needs === 'superadmin' ? me.value.is_superadmin : me.value.permissions.includes(t.needs)));
const isActive = (t) => page.url.split('?')[0].startsWith(t.href);
const pending = computed(() => page.props.pendingRegistrations || 0);
const current = computed(() => tabs.find(isActive)?.href);
</script>

<template>
    <AppLayout>
        <h1 class="mb-4 text-2xl font-semibold">Settings</h1>
        <nav class="mb-6 flex flex-wrap gap-1 border-b border-slate-200">
            <Link
                v-for="t in tabs"
                :key="t.href"
                :href="t.href"
                class="-mb-px border-b-2 px-4 py-2 text-sm"
                :class="current === t.href ? 'border-indigo-600 font-semibold text-indigo-700' : 'border-transparent text-slate-600 hover:text-indigo-600'"
            >{{ t.label }}<span v-if="t.badge && pending" class="ml-2 rounded-full bg-crimson px-1.5 py-0.5 text-[11px] font-bold text-white">{{ pending }}</span></Link>
        </nav>
        <slot />
    </AppLayout>
</template>
