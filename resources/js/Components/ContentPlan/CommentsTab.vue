<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Avatar from '../Avatar.vue';

// The conversation on a plan: comments from anyone on the team, and the reviewer's revision requests.
const props = defineProps({
    plan: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) },
});

const body = ref('');
const busy = ref(false);

function send() {
    if (busy.value || !body.value.trim()) return;
    busy.value = true;
    router.post(`/content-plans/${props.plan.id}/comments`, { body: body.value }, {
        preserveScroll: true,
        onSuccess: () => (body.value = ''),
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <section class="space-y-4">
        <ul v-if="plan.comments?.length" class="space-y-3">
            <li v-for="c in plan.comments" :key="c.key" class="flex gap-3">
                <Avatar :name="c.by?.name ?? '?'" :url="c.by?.avatar_url" :size="32" />
                <div class="min-w-0 flex-1 rounded-lg border px-3 py-2 text-sm" :class="c.kind === 'revision' ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-line bg-surface'">
                    <div class="flex flex-wrap items-center gap-x-2 text-xs" :class="c.kind === 'revision' ? '' : 'text-slate-500'">
                        <b class="text-sm">{{ c.by?.name ?? 'Someone' }}</b>
                        <span v-if="c.kind === 'revision'" class="rounded-full bg-amber-200 px-2 py-0.5 font-medium">Revision request</span>
                        <span>{{ c.at_label }}</span>
                    </div>
                    <p class="mt-1 whitespace-pre-wrap break-words">{{ c.text }}</p>
                </div>
            </li>
        </ul>
        <p v-else class="text-sm text-slate-500">No comments yet. Use this space for feedback on the brief, questions, or replies to a revision request.</p>

        <form class="rounded-lg border border-line bg-surface p-3" @submit.prevent="send">
            <label for="plan-comment" class="sr-only">Comment</label>
            <textarea id="plan-comment" v-model="body" rows="3" maxlength="2000" placeholder="Write a comment…" class="w-full rounded-md border border-slate-300 bg-surface px-2.5 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500" />
            <p v-if="errors.body" class="mt-1 text-xs text-red-600">{{ errors.body }}</p>
            <div class="mt-2 flex items-center justify-between gap-2">
                <span class="text-xs text-slate-500">The team on this plan is notified.</span>
                <button type="submit" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="busy || !body.trim()">Send</button>
            </div>
        </form>
    </section>
</template>
