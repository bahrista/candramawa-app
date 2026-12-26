<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import TextField from '../TextField.vue';

const props = defineProps({
    brand: Object,
    storage: { type: Object, default: null },
    canDelete: Boolean,
});

const errors = usePage().props.errors;
const storageForm = useForm({
    driver: 'default',
    key: '',
    secret: '',
    bucket: '',
    region: '',
    endpoint: '',
    path_style: false,
    content_media_upload: true,
    ...(props.storage ?? {}),
});

const saveStorage = () => storageForm.put(`/brands/${props.brand.id}/storage`, { preserveScroll: true, onSuccess: () => storageForm.reset('secret') });
const testStorage = () => router.post(`/brands/${props.brand.id}/storage/test`, {}, { preserveScroll: true });
const destroy = () => {
    if (window.confirm(`Delete "${props.brand.name}"? It moves to Deleted brands and its content plans are hidden until you restore it.`)) {
        router.delete(`/brands/${props.brand.id}`);
    }
};
</script>

<template>
    <div class="space-y-6">
        <form v-if="storage" class="max-w-2xl space-y-4 rounded-xl border border-line bg-mist p-5" @submit.prevent="saveStorage">
            <div>
                <h2 class="text-base font-semibold">Storage</h2>
                <p class="text-xs text-stone-text">Where this brand's logo, product photos and content plan media are kept. Only a Superadmin can change it.</p>
            </div>
            <label class="block">
                <span class="mb-1 block text-xs font-medium text-stone-text">Storage</span>
                <select v-model="storageForm.driver" class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink">
                    <option value="default">Shared (Settings &gt; Media Storage)</option>
                    <option value="s3">This brand's own S3 bucket</option>
                </select>
            </label>
            <template v-if="storageForm.driver === 's3'">
                <TextField v-model="storageForm.key" label="Access key ID" autocomplete="off" :error="storageForm.errors.key" />
                <TextField v-model="storageForm.secret" label="Secret access key" type="password" autocomplete="new-password" :hint="storage.has_secret ? 'A secret is saved. Leave blank to keep it.' : ''" :error="storageForm.errors.secret" />
                <TextField v-model="storageForm.bucket" label="Bucket" :error="storageForm.errors.bucket" />
                <TextField v-model="storageForm.region" label="Region" hint="e.g. ap-southeast-1. Use auto for Cloudflare R2." :error="storageForm.errors.region" />
                <TextField v-model="storageForm.endpoint" label="Endpoint (optional)" hint="Only for non-Amazon services, e.g. https://ACCOUNT.r2.cloudflarestorage.com" :error="storageForm.errors.endpoint" />
                <label class="flex items-center gap-2 text-xs text-stone-text">
                    <input v-model="storageForm.path_style" type="checkbox" class="rounded border-line" /> Use path-style URLs (MinIO and some others)
                </label>
            </template>
            <div class="rounded-xl border border-line bg-surface p-3">
                <label class="flex items-start gap-2 text-xs text-ink">
                    <input v-model="storageForm.content_media_upload" type="checkbox" class="mt-0.5 rounded border-line" />
                    <span><b>Allow uploading content media</b><br /><span class="text-stone-text">Turn off to accept only Google Drive links for content plan media.</span></span>
                </label>
            </div>
            <p v-if="errors.test" class="rounded-lg bg-red-500/10 px-3 py-2 text-xs text-red-400">{{ errors.test }}</p>
            <div class="flex gap-2">
                <button class="rounded-xl bg-indigo-500 px-4 py-2 text-xs font-semibold text-white hover:brightness-110 disabled:opacity-50" :disabled="storageForm.processing">Save storage</button>
                <button v-if="storage.driver === 's3'" type="button" class="rounded-xl border border-line bg-surface px-4 py-2 text-xs hover:bg-row-hover" @click="testStorage">Test connection</button>
            </div>
        </form>

        <section v-if="canDelete" class="max-w-2xl rounded-xl border border-red-400/30 bg-mist p-5">
            <h2 class="text-base font-semibold text-red-400">Delete brand</h2>
            <p class="mt-1 text-xs text-stone-text">The brand moves to <b>Deleted brands</b> and its content plans are hidden. You can restore it later.</p>
            <button type="button" class="mt-3 rounded-xl border border-red-400/40 px-3.5 py-1.5 text-xs font-medium text-red-400 hover:bg-red-500/10" @click="destroy">Delete brand</button>
        </section>
    </div>
</template>
