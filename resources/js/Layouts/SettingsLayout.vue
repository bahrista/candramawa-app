<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLayout from './AppLayout.vue';

// The settings pages are listed in the sidebar (System group). This only gives the page its title.
const page = usePage();
const TITLES = { '/settings/general': 'Branding & General', '/settings/email': 'Email', '/settings/media': 'Media Storage', '/settings/content-types': 'Content Types', '/users': 'User Management', '/settings/roles': 'Roles', '/settings/activity': 'Activity log' };
const title = computed(() => {
    const url = page.url.split('?')[0];
    return Object.entries(TITLES).find(([href]) => url === href || url.startsWith(href + '/'))?.[1] ?? 'Settings';
});
</script>

<template>
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">{{ title }}</h1>
        <slot />
    </AppLayout>
</template>
