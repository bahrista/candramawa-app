<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CopyButton from '../CopyButton.vue';
import { absoluteUrl } from '../../lib/clipboard';

// One link per audience. They all open the same plan, on the tab that suits that audience,
// and everyone still has to log in and be on the brand's team (or assigned) to see it.
const props = defineProps({
    plan: { type: Object, required: true }, // { id, title, status, publish_label, deadline_label }
    brandName: { type: String, default: '' },
    people: { type: Object, default: () => ({}) }, // names per audience: { production: [...], approval: [...], publisher: [...] }
});

const open = ref(false);
const root = ref(null);
const isDraft = computed(() => props.plan.status === 'draft');

const url = (view) => absoluteUrl(`/content-plans/${props.plan.id}?view=${view}`);
const when = computed(() => props.plan.publish_label ?? 'a date to be set');

const audiences = computed(() => [
    {
        view: 'production',
        title: 'Production team',
        who: 'Multimedia Creator, Copy Writer',
        hint: 'Opens the brief so they can add media, captions and tags.',
        message: `Hi! Please work on “${props.plan.title}” for ${props.brandName}. Publish: ${when.value}. Deadline: ${props.plan.deadline_label ?? 'to be set'}. Brief and details: ${url('production')}`,
    },
    {
        view: 'approval',
        title: 'Approval',
        who: 'Content Manager, Brand Owner',
        hint: 'Opens the caption and preview, ready to review.',
        message: `Hi! “${props.plan.title}” for ${props.brandName} is ready for your review (publish: ${when.value}). Please check it here: ${url('approval')}`,
    },
    {
        view: 'publisher',
        title: 'Publisher',
        who: 'Publisher',
        hint: 'Opens the publish kit with copy and download buttons.',
        message: `Hi! “${props.plan.title}” for ${props.brandName} is ready to publish on ${when.value}. Caption and files are here: ${url('publisher')}`,
    },
]);

const publicUrl = computed(() => props.plan.public_url ?? null);
const busy = ref(false);
const togglePublic = () => {
    if (publicUrl.value && !window.confirm('Turn off the public link? Anyone who has it will lose access.')) return;
    busy.value = true;
    router.visit(`/content-plans/${props.plan.id}/public-link`, { method: publicUrl.value ? 'delete' : 'post', preserveScroll: true, preserveState: true, onFinish: () => (busy.value = false) });
};
const publicMessage = computed(() => `Hi! Here is “${props.plan.title}” for ${props.brandName}: preview, media download and caption. No login needed: ${publicUrl.value}`);

const whatsapp = (message) => `https://wa.me/?text=${encodeURIComponent(message)}`;

const outside = (e) => {
    if (root.value && !root.value.contains(e.target)) open.value = false;
};
const esc = (e) => e.key === 'Escape' && (open.value = false);
onMounted(() => {
    document.addEventListener('click', outside);
    document.addEventListener('keydown', esc);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', outside);
    document.removeEventListener('keydown', esc);
});
</script>

<template>
    <div ref="root" class="relative">
        <button type="button" class="flex items-center gap-1.5 rounded-md border border-slate-300 bg-surface px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" :aria-expanded="open" @click="open = !open">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1" /></svg>
            Share
        </button>

        <!-- Phone: a sheet that slides up from the bottom and scrolls; larger screens: a dropdown -->
        <div v-if="open" class="fixed inset-0 z-20 bg-black/50 sm:hidden" aria-hidden="true" @click="open = false" />
        <div v-if="open" class="share-sheet fixed inset-x-0 bottom-0 z-30 max-h-[85vh] overflow-y-auto overscroll-contain rounded-t-2xl border border-line bg-surface p-4 pb-6 shadow-lg sm:absolute sm:inset-x-auto sm:bottom-auto sm:right-0 sm:mt-2 sm:max-h-[calc(100vh-8rem)] sm:w-[22rem] sm:rounded-lg sm:pb-4" role="dialog" aria-label="Share this content plan">
            <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-slate-300 sm:hidden" aria-hidden="true" />
            <div v-if="isDraft" class="text-sm text-slate-600">
                <p class="font-medium text-slate-800">Drafts are private</p>
                <p class="mt-1">Only you can see a draft. Submit it to production first, then share the link with the team.</p>
            </div>

            <template v-else>
                <p class="mb-3 text-xs text-slate-500">Pick who it is for. People must log in and be on the brand’s team (or assigned to this plan) to open it.</p>
                <ul class="space-y-3">
                    <li v-for="a in audiences" :key="a.view" class="rounded-md border border-slate-200 p-3">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="font-medium">{{ a.title }}</span>
                            <span class="truncate text-xs text-slate-500">{{ (people[a.view] ?? []).join(', ') || a.who }}</span>
                        </div>
                        <p class="mb-2 mt-0.5 text-xs text-slate-500">{{ a.hint }}</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <CopyButton :text="() => url(a.view)" label="Copy link" />
                            <a :href="whatsapp(a.message)" target="_blank" rel="noopener noreferrer" class="rounded-md border border-green-600 bg-surface px-2.5 py-1 text-sm font-medium text-green-700 hover:bg-green-50">WhatsApp</a>
                            <CopyButton :text="a.message" label="Copy message" variant="link" />
                        </div>
                    </li>
                </ul>

                <div class="mt-3 rounded-md border border-slate-200 p-3">
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="font-medium">Public link</span>
                        <span class="text-xs text-slate-500">Anyone, no login</span>
                    </div>
                    <p class="mb-2 mt-0.5 text-xs text-slate-500">A view-only page with the live preview, a Download media button and a Copy caption button. Anyone who has the link can open it.</p>
                    <div v-if="publicUrl" class="flex flex-wrap items-center gap-2">
                        <CopyButton :text="() => publicUrl" label="Copy link" />
                        <a :href="whatsapp(publicMessage)" target="_blank" rel="noopener noreferrer" class="rounded-md border border-green-600 bg-surface px-2.5 py-1 text-sm font-medium text-green-700 hover:bg-green-50">WhatsApp</a>
                        <a :href="publicUrl" target="_blank" rel="noopener noreferrer" class="text-sm text-indigo-600 hover:underline">Open ↗</a>
                        <button type="button" class="text-sm text-red-600 hover:underline disabled:opacity-50" :disabled="busy" @click="togglePublic">Turn off</button>
                    </div>
                    <button v-else type="button" class="rounded-md bg-btn-strong px-3 py-1 text-sm font-medium text-white hover:bg-btn disabled:opacity-50" :disabled="busy" @click="togglePublic">Create public link</button>
                </div>
            </template>
        </div>
    </div>
</template>

<style scoped>
@media (max-width: 639px) {
    .share-sheet {
        animation: share-up 0.2s ease-out;
    }
}
@keyframes share-up {
    from {
        transform: translateY(100%);
    }
    to {
        transform: translateY(0);
    }
}
</style>
