<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from './AppLayout.vue';

const page = usePage();
const tabs = [
    { label: 'Branding & General', href: '/settings/general' },
    { label: 'Email', href: '/settings/email' },
    { label: 'User Management', href: '/users' },
];
const isActive = (t) => page.url.split('?')[0].startsWith(t.href);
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
            >{{ t.label }}</Link>
        </nav>
        <slot />
    </AppLayout>
</template>
