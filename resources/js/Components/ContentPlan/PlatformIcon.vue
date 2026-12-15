<script setup>
defineProps({ platform: String, size: { type: Number, default: 20 } });
</script>

<template>
    <svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <template v-if="platform === 'instagram'">
            <rect x="3" y="3" width="18" height="18" rx="5" />
            <circle cx="12" cy="12" r="4" />
            <circle cx="17.2" cy="6.8" r=".8" fill="currentColor" stroke="none" />
        </template>
        <template v-else-if="platform === 'facebook'">
            <circle cx="12" cy="12" r="9" />
            <path d="M14.5 8H13a1.5 1.5 0 00-1.5 1.5V21M9 13h5.5" />
        </template>
        <template v-else-if="platform === 'tiktok'">
            <path d="M14 4v10.5a3.5 3.5 0 11-3.5-3.5" />
            <path d="M14 4c.3 2.3 1.8 3.8 4 4" />
        </template>
        <template v-else-if="platform === 'threads'">
            <path d="M17.5 9.5C16.8 6.8 14.8 5.5 12 5.5 8.4 5.5 6 8 6 12s2.4 6.5 6.2 6.5c2.8 0 4.8-1.4 4.8-3.6 0-2.3-2.2-3.2-4.6-3.2-1.7 0-2.7.7-2.7 1.8 0 1 .9 1.7 2.1 1.7 1.9 0 3.1-1.3 3.1-4" />
        </template>
        <template v-else-if="platform === 'twitter'">
            <path d="M4 4l16 16M20 4L4 20" />
        </template>
        <template v-else-if="platform === 'youtube'">
            <rect x="2.5" y="5.5" width="19" height="13" rx="4" />
            <path d="M10 9.2v5.6l4.8-2.8z" />
        </template>
        <template v-else>
            <rect x="4" y="4" width="7" height="7" rx="1.5" />
            <rect x="13" y="4" width="7" height="7" rx="1.5" />
            <rect x="4" y="13" width="7" height="7" rx="1.5" />
            <rect x="13" y="13" width="7" height="7" rx="1.5" />
        </template>
    </svg>
</template>
