<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ settings: Object, timezones: Array });
const logoUrl = usePage().props.logoUrl;
const form = useForm({
    app_name: props.settings.app_name,
    timezone: props.settings.timezone,
    allow_registration: props.settings.allow_registration,
    logo: null,
    remove_logo: false,
});
const submit = () => form.post('/settings/general', { forceFormData: true, preserveScroll: true });
</script>

<template>
    <Head title="Settings · General" />
    <SettingsLayout>
        <form class="max-w-xl space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <TextField v-model="form.app_name" label="App name" required :error="form.errors.app_name" />
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Display timezone</span>
                <select v-model="form.timezone" class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                </select>
                <span v-if="form.errors.timezone" class="mt-1 block text-xs text-red-600">{{ form.errors.timezone }}</span>
            </label>
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Logo</span>
                <img v-if="logoUrl && !form.remove_logo" :src="logoUrl" alt="Logo" class="mb-2 h-12 w-auto" />
                <input type="file" accept="image/png,image/jpeg,image/webp" class="text-sm" @change="form.logo = $event.target.files[0]" />
                <span class="mt-1 block text-xs text-slate-500">PNG, JPG or WebP, max 1 MB.</span>
                <label v-if="logoUrl" class="mt-2 flex items-center gap-2 text-sm text-slate-600">
                    <input v-model="form.remove_logo" type="checkbox" class="rounded border-slate-300" /> Remove current logo
                </label>
                <span v-if="form.errors.logo" class="mt-1 block text-xs text-red-600">{{ form.errors.logo }}</span>
            </div>
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input v-model="form.allow_registration" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                <span>Allow public registration<span class="block text-xs text-slate-500">New accounts still need Superadmin approval.</span></span>
            </label>
            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
        </form>
    </SettingsLayout>
</template>
