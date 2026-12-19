<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandForm from '../../Components/BrandForm.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ brand: Object, canDelete: Boolean, storage: Object });
const destroy = () => {
    if (window.confirm(`Delete "${props.brand.name}"? It moves to Deleted brands and its content plans are hidden until you restore it.`)) router.delete(`/brands/${props.brand.id}`);
};
const form = useForm({
    _method: 'put',
    name: props.brand.name,
    description: props.brand.description ?? '',
    color: props.brand.color,
    logo: null,
    remove_logo: false,
});
// Files cannot be sent with a real PUT, so we POST and spoof the method.
const submit = () => form.post(`/brands/${props.brand.id}`, { forceFormData: true });

const errors = usePage().props.errors;
const storageForm = useForm({ driver: 'default', key: '', secret: '', bucket: '', region: '', endpoint: '', path_style: false, content_media_upload: true, ...(props.storage ?? {}) });
const saveStorage = () => storageForm.put(`/brands/${props.brand.id}/storage`, { preserveScroll: true, onSuccess: () => storageForm.reset('secret') });
const testStorage = () => router.post(`/brands/${props.brand.id}/storage/test`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Edit brand" />
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">Edit {{ brand.name }}</h1>
        <BrandForm :form="form" :existing-logo-url="brand.logo_url" submit-label="Save changes" :cancel-href="`/brands/${brand.id}`" @submit="submit" />

        <form v-if="storage" class="mt-6 max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-surface p-5" @submit.prevent="saveStorage">
            <h2 class="font-medium">Storage</h2>
            <p class="text-sm text-slate-500">Where this brand's logo, product photos and content plan media are kept. Only a Superadmin can change it.</p>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Storage</span>
                <select v-model="storageForm.driver" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm">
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
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="storageForm.path_style" type="checkbox" class="rounded border-slate-300" /> Use path-style URLs (MinIO and some others)
                </label>
            </template>
            <div class="rounded-md border border-slate-200 p-3">
                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input v-model="storageForm.content_media_upload" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                    <span><b>Allow uploading content media</b><br /><span class="text-xs text-slate-500">Turn off to accept only Google Drive links for content plan media: nothing from this brand's content is uploaded to a server. Files already uploaded stay where they are.</span></span>
                </label>
            </div>
            <p v-if="errors.test" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ errors.test }}</p>
            <div class="flex gap-2">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="storageForm.processing">Save storage</button>
                <button v-if="storage.driver === 's3'" type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50" @click="testStorage">Test connection</button>
            </div>
            <p class="text-xs text-slate-500">Existing logo and photos are copied to the new storage when you save.</p>
        </form>

        <section v-if="canDelete" class="mt-6 max-w-2xl rounded-lg border border-red-200 bg-surface p-5">
            <h2 class="font-medium text-red-700">Delete brand</h2>
            <p class="mt-1 text-sm text-slate-600">The brand moves to <b>Deleted brands</b> and its content plans are hidden. You can restore it later.</p>
            <button type="button" class="mt-3 rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50" @click="destroy">Delete brand</button>
        </section>
    </AppLayout>
</template>
