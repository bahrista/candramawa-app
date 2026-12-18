<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import MediaPicker from '../../Components/ContentPlan/MediaPicker.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ settings: Object, timezones: Array, accent_presets: Array, fonts: Array });
const logoUrl = usePage().props.logoUrl;
const form = useForm({
    app_name: props.settings.app_name,
    timezone: props.settings.timezone,
    allow_registration: props.settings.allow_registration,
    require_2fa_superadmin: props.settings.require_2fa_superadmin,
    logo: null,
    remove_logo: false,
    accent_color: props.settings.accent_color,
    font_style: props.settings.font_style,
});
const picking = ref(false);
const preview = ref(null);
const shownLogo = computed(() => preview.value ?? (form.remove_logo ? null : logoUrl));
onBeforeUnmount(() => preview.value && URL.revokeObjectURL(preview.value));
const onFiles = ([file]) => {
    preview.value && URL.revokeObjectURL(preview.value);
    form.logo = file;
    form.remove_logo = false;
    preview.value = URL.createObjectURL(file);
    picking.value = false;
};
const submit = () => form.post('/settings/general', { forceFormData: true, preserveScroll: true });
</script>

<template>
    <Head title="Settings · General" />
    <SettingsLayout>
        <form class="max-w-xl space-y-4 rounded-lg border border-slate-200 bg-surface p-6" @submit.prevent="submit">
            <TextField v-model="form.app_name" label="App name" required :error="form.errors.app_name" />
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Display timezone</span>
                <select v-model="form.timezone" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm">
                    <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                </select>
                <span v-if="form.errors.timezone" class="mt-1 block text-xs text-red-600">{{ form.errors.timezone }}</span>
            </label>
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Logo</span>
                <img v-if="shownLogo" :src="shownLogo" alt="Logo" class="mb-2 h-12 w-auto" />
                <div class="flex items-center gap-3">
                    <button type="button" class="rounded-md border border-indigo-600 px-3 py-1.5 text-sm font-medium text-indigo-600 hover:bg-indigo-50" @click="picking = true">{{ shownLogo ? 'Change logo' : 'Choose logo' }}</button>
                    <button v-if="shownLogo" type="button" class="text-sm text-red-600 hover:underline" @click="form.logo = null; form.remove_logo = true; preview = null">Remove</button>
                </div>
                <span class="mt-1 block text-xs text-slate-500">PNG, JPG or WebP, max 1 MB. Saved when you press Save.</span>
                <MediaPicker :open="picking" mode="file" :max-mb="1" @close="picking = false" @files="onFiles" />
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
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input v-model="form.require_2fa_superadmin" type="checkbox" class="mt-0.5 rounded border-slate-300" />
                <span>Require two-factor authentication for Superadmins<span class="block text-xs text-slate-500">Superadmins without it can only open Profile until they turn it on. Set it up on your own account first.</span>
                    <span v-if="form.errors.require_2fa_superadmin" class="mt-1 block text-xs text-red-600">{{ form.errors.require_2fa_superadmin }}</span></span>
            </label>
            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
        </form>
    </SettingsLayout>
</template>
