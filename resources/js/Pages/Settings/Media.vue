<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ settings: Object, has_secret: Boolean, active: String });
const errors = usePage().props.errors;
const form = useForm({ ...props.settings, media_s3_secret: '' });
const submit = () => form.put('/settings/media', { preserveScroll: true, onSuccess: () => form.reset('media_s3_secret') });
const test = () => router.post('/settings/media/test', {}, { preserveScroll: true });
</script>

<template>
    <Head title="Settings · Media Storage" />
    <SettingsLayout>
        <div class="max-w-xl space-y-6">
            <form class="space-y-4 rounded-lg border border-slate-200 bg-surface p-6" @submit.prevent="submit">
                <p class="text-sm text-slate-500">Where avatars and logos are stored. Files stay private and are always served through the app.</p>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700">Storage</span>
                    <select v-model="form.media_driver" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm">
                        <option value="local">This server (storage folder)</option>
                        <option value="s3">S3-compatible (Amazon S3, Cloudflare R2, DigitalOcean Spaces, MinIO)</option>
                    </select>
                </label>
                <TextField v-model="form.media_max_mb" label="Largest image upload (MB)" type="number" :error="form.errors.media_max_mb" />

                <template v-if="form.media_driver === 's3'">
                    <TextField v-model="form.media_s3_key" label="Access key ID" autocomplete="off" :error="form.errors.media_s3_key" />
                    <TextField v-model="form.media_s3_secret" label="Secret access key" type="password" autocomplete="new-password" :hint="has_secret ? 'A secret is saved. Leave blank to keep it.' : ''" :error="form.errors.media_s3_secret" />
                    <TextField v-model="form.media_s3_bucket" label="Bucket" :error="form.errors.media_s3_bucket" />
                    <TextField v-model="form.media_s3_region" label="Region" hint="e.g. ap-southeast-1. Use auto for Cloudflare R2." :error="form.errors.media_s3_region" />
                    <TextField v-model="form.media_s3_endpoint" label="Endpoint (optional)" hint="Only for non-Amazon services, e.g. https://ACCOUNT.r2.cloudflarestorage.com" :error="form.errors.media_s3_endpoint" />
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="form.media_s3_path_style" type="checkbox" class="rounded border-slate-300" /> Use path-style URLs (MinIO and some others)
                    </label>
                </template>

                <p v-if="form.media_driver !== active" class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800">
                    Switching storage does not move existing files. After saving, run <code>php artisan media:copy</code> on the server to copy them.
                </p>
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
            </form>

            <section class="space-y-3 rounded-lg border border-slate-200 bg-surface p-6">
                <h2 class="font-medium">Test the connection</h2>
                <p class="text-sm text-slate-500">Currently in use: <b>{{ active === 's3' ? 'S3-compatible storage' : 'this server' }}</b>. Save first, then test.</p>
                <p v-if="errors.test" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ errors.test }}</p>
                <button class="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50" @click="test">Run test</button>
            </section>
        </div>
    </SettingsLayout>
</template>
