<script setup>
import { computed, nextTick, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import RichContent from '../RichContent.vue';
import StatusBadge from '../StatusBadge.vue';
import PreviewPane from './PreviewPane.vue';
import PublishKit from './PublishKit.vue';

// The reviewer's page: look at the preview, then approve, read the details, or send it back with a comment.
const props = defineProps({
    plan: { type: Object, required: true },
    brand: { type: Object, default: null },
    types: { type: Array, default: () => [] },
    posts: { type: Object, default: () => ({}) },
    abilities: { type: Object, required: true },
    activeType: { type: String, default: null },
    publishAt: { type: String, default: '' },
    publisher: { type: Object, default: null },
    errors: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:activeType']);

const busy = ref(false);
const details = ref(false);
const revising = ref(false);
const comment = ref('');
const commentField = ref(null);

const finish = { preserveScroll: true, onFinish: () => (busy.value = false) };

function approve() {
    if (busy.value || !props.abilities.canApprove) return;
    if (!window.confirm('Approve this content? The publisher can then post it at the scheduled time.')) return;
    busy.value = true;
    router.post(`/content-plans/${props.plan.id}/approve`, {}, finish);
}

function openRevision() {
    comment.value = '';
    revising.value = true;
    nextTick(() => commentField.value?.focus());
}

function sendRevision() {
    if (busy.value) return;
    busy.value = true;
    router.post(`/content-plans/${props.plan.id}/revision`, { comment: comment.value }, {
        ...finish,
        onSuccess: () => (revising.value = false),
    });
}

const latest = computed(() => props.plan.revisions?.[0] ?? null);
const notice = computed(() => {
    const p = props.plan;
    if (p.status === 'published') return { tone: 'green', text: `Published${p.published_by ? ` by ${p.published_by.name}` : ''}${p.published_label ? ` · ${p.published_label}` : ''}.` };
    if (p.status === 'approved') return { tone: 'green', text: `Approved${p.approved_by ? ` by ${p.approved_by.name}` : ''}${p.approved_label ? ` · ${p.approved_label}` : ''}. The publisher can post it now.` };
    if (p.status === 'in_review') return props.abilities.canApprove ? null : { tone: 'slate', text: 'This content is waiting for approval. You can look at it, but only the content manager or a brand owner can approve it.' };
    if (p.status === 'in_production') return { tone: 'amber', text: 'The production team is working on this plan. It will come back for approval when they submit it to review.' };
    return { tone: 'slate', text: 'This plan is still a draft and has not been submitted for review.' };
});
const toneClass = { green: 'border-green-500', amber: 'border-amber-500', slate: 'border-slate-400' };
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-4 pb-4">
        <section class="rounded-lg border border-[#dcdcde] bg-white p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold">{{ plan.title }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        <span v-if="brand">{{ brand.name }} · </span>Publish at <b>{{ plan.publish_label ?? 'Not set' }}</b>
                    </p>
                </div>
                <StatusBadge :status="plan.status" :label="plan.status_label" />
            </div>
        </section>

        <div v-if="notice" class="border-l-4 bg-white px-4 py-3 text-sm shadow-sm" :class="toneClass[notice.tone]">{{ notice.text }}</div>

        <div v-if="latest && plan.status === 'in_production'" class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <b>Last revision request<span v-if="latest.by"> by {{ latest.by.name }}</span><span v-if="latest.at_label"> · {{ latest.at_label }}</span></b>
            <p class="mt-1 whitespace-pre-wrap break-words">{{ latest.comment }}</p>
        </div>

        <PreviewPane :active-type="activeType" :brand="brand" :types="types" :posts="posts" :publish-at="publishAt" @update:active-type="emit('update:activeType', $event)" />

        <!-- actions -->
        <div class="sticky bottom-0 z-10 -mx-4 mt-2 flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-[#dcdcde] bg-white/95 px-4 py-2.5 backdrop-blur lg:-mx-8 lg:px-8 lg:py-3">
            <Link href="/content-plans" class="hidden text-sm text-slate-600 hover:underline sm:inline">← All Content</Link>
            <div class="flex w-full flex-wrap justify-end gap-2 sm:ml-auto sm:w-auto">
                <button type="button" class="flex-1 rounded-md border border-slate-300 bg-white px-3 py-2 text-[13px] font-medium text-slate-700 hover:bg-slate-50 sm:flex-none sm:px-4 sm:text-sm" @click="details = true">View brief &amp; details</button>
                <button type="button" class="flex-1 rounded-md border border-amber-400 bg-white px-3 py-2 text-[13px] font-medium text-amber-800 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none sm:px-4 sm:text-sm" :disabled="busy || !abilities.canRequestRevision" :title="abilities.canRequestRevision ? '' : 'Only the content manager or a brand owner can send this back.'" @click="openRevision">Request revision</button>
                <button type="button" class="flex-1 rounded-md bg-green-700 px-3 py-2 text-[13px] font-medium text-white hover:bg-green-800 disabled:cursor-not-allowed disabled:opacity-40 sm:flex-none sm:px-4 sm:text-sm" :disabled="busy || !abilities.canApprove" :title="abilities.canApprove ? '' : 'Approving is only possible while the plan is in review, and only for the content manager or a brand owner.'" @click="approve">Approve</button>
            </div>
        </div>

        <!-- brief & details (read only) -->
        <div v-if="details" class="fixed inset-0 z-40 flex justify-end bg-black/40" @click.self="details = false" @keydown.esc="details = false">
            <aside role="dialog" aria-modal="true" aria-label="Brief and details" class="h-full w-full max-w-2xl overflow-y-auto bg-[#f6f7f7] p-4 shadow-xl sm:p-6" tabindex="-1">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">Brief &amp; details</h2>
                    <button type="button" class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="details = false">Close</button>
                </div>

                <section class="mb-4 rounded-lg border border-[#dcdcde] bg-white p-5">
                    <h3 class="mb-2 font-medium">The brief</h3>
                    <RichContent v-if="plan.brief" :html="plan.brief" />
                    <p v-else class="text-sm text-slate-500">No brief written.</p>
                    <ul v-if="plan.brief_references?.length" class="mt-3 space-y-1 text-sm">
                        <li v-for="(r, i) in plan.brief_references" :key="i">
                            <a v-if="r.url" :href="r.url" target="_blank" rel="noopener noreferrer" class="text-indigo-600 hover:underline">{{ r.label ?? r.url }} ↗</a>
                            <span v-else class="text-slate-500">{{ r.label }}</span>
                        </li>
                    </ul>
                </section>

                <PublishKit :plan="plan" :brand="brand" :types="types" :posts="posts" :publisher="publisher" :can-edit-links="!!abilities.canPublishLinks" />

                <section v-if="plan.revisions?.length" class="mt-4 rounded-lg border border-[#dcdcde] bg-white p-5">
                    <h3 class="mb-2 font-medium">Revision history</h3>
                    <ul class="space-y-3 text-sm">
                        <li v-for="r in plan.revisions" :key="r.id">
                            <div class="text-xs text-slate-500">{{ r.by?.name ?? 'Someone' }} · {{ r.at_label }}</div>
                            <p class="whitespace-pre-wrap break-words">{{ r.comment }}</p>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>

        <!-- request revision -->
        <div v-if="revising" class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4" @click.self="revising = false">
            <form class="w-full max-w-md rounded-lg bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="revision-title" @submit.prevent="sendRevision" @keydown.esc="revising = false">
                <h2 id="revision-title" class="font-semibold">Request revision</h2>
                <p class="mt-1 text-sm text-slate-600">The plan goes back to production. Tell the team what needs to change.</p>
                <textarea ref="commentField" v-model="comment" rows="5" maxlength="2000" required class="mt-3 w-full rounded-md border border-slate-300 px-3 py-2 text-sm" placeholder="For example: change the first sentence of the caption and use the blue version of the photo."></textarea>
                <p v-if="errors.comment" class="mt-1 text-sm text-red-600">{{ errors.comment }}</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="revising = false">Cancel</button>
                    <button type="submit" class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700 disabled:opacity-50" :disabled="busy || !comment.trim()">Send back to production</button>
                </div>
            </form>
        </div>
    </div>
</template>
