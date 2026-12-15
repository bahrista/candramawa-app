<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ settings: Object, timezones: Array, accent_presets: Array, fonts: Array });
const logoUrl = usePage().props.logoUrl;
const form = useForm({
    app_name: props.settings.app_name,
    timezone: props.settings.timezone,
    allow_registration: props.settings.allow_registration,
    logo: null,
    remove_logo: false,
    accent_color: props.settings.accent_color,
    font_style: props.settings.font_style,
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
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Accent color</span>
                <div class="flex flex-wrap items-center gap-2">
                    <button v-for="c in accent_presets" :key="c.hex" type="button" :title="c.name" :aria-label="c.name" :aria-pressed="form.accent_color.toLowerCase() === c.hex" class="size-8 rounded-full border-2" :class="form.accent_color.toLowerCase() === c.hex ? 'border-slate-900 ring-2 ring-offset-2 ring-slate-400' : 'border-white shadow'" :style="{ backgroundColor: c.hex }" @click="form.accent_color = c.hex"></button>
                    <label class="ml-2 flex items-center gap-2 text-sm text-slate-600">Custom <input v-model="form.accent_color" type="color" class="h-8 w-10 cursor-pointer rounded border border-slate-300" /></label>
                    <code class="text-xs text-slate-500">{{ form.accent_color }}</code>
                </div>
                <span class="mt-1 block text-xs text-slate-500">Used for buttons, links and highlights. Reload other open tabs to see it.</span>
                <span v-if="form.errors.accent_color" class="mt-1 block text-xs text-red-600">{{ form.errors.accent_color }}</span>
            </div>
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Font style</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label v-for="f in fonts" :key="f.key" class="cursor-pointer rounded-md border px-3 py-2" :class="form.font_style === f.key ? 'border-indigo-600 bg-indigo-50' : 'border-slate-300 hover:bg-slate-50'">
                        <input v-model="form.font_style" type="radio" :value="f.key" class="sr-only" />
                        <span class="block text-lg font-semibold leading-tight" :style="{ fontFamily: `'${f.display}', sans-serif` }">Aa Content plan</span>
                        <span class="block text-xs text-slate-500" :style="{ fontFamily: `'${f.sans}', sans-serif` }">{{ f.label }}</span>
                    </label>
                </div>
                <span v-if="form.errors.font_style" class="mt-1 block text-xs text-red-600">{{ form.errors.font_style }}</span>
            </div>
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input v-model="form.allow_registration" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                <span>Allow public registration<span class="block text-xs text-slate-500">New accounts still need Superadmin approval.</span></span>
            </label>
            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
        </form>
    </SettingsLayout>
</template>
