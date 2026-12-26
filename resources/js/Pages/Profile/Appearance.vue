<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Icon from '../../Components/Icon.vue';
import { ACCENT_PRESETS, applyUserAppearance, BG_PRESETS, resolveTheme } from '../../lib/userAppearance';

const props = defineProps({
    appearance: { type: Object, required: true },
    appAccent: { type: String, default: '#f6821f' },
});

const page = usePage();

const form = useForm({
    theme: props.appearance.theme || 'dark',
    accent: props.appearance.accent || null,
    bg_type: props.appearance.bg_type || 'none',
    bg_preset: props.appearance.bg_preset || 'aurora',
    bg_overlay: props.appearance.bg_overlay ?? 65,
    bg_blur: props.appearance.bg_blur ?? 0,
    glass: Boolean(props.appearance.glass),
    header_opacity: props.appearance.header_opacity ?? 100,
    sidebar_opacity: props.appearance.sidebar_opacity ?? 100,
    card_opacity: props.appearance.card_opacity ?? 100,
});

const bgForm = useForm({ background: null });
const fileInput = ref(null);
const saved = ref(false);

const currentLive = computed(() => ({
    theme: form.theme,
    accent: form.accent,
    bg_type: form.bg_type,
    bg_preset: form.bg_preset,
    bg_overlay: Number(form.bg_overlay),
    bg_blur: Number(form.bg_blur),
    glass: Boolean(form.glass),
    header_opacity: Number(form.header_opacity),
    sidebar_opacity: Number(form.sidebar_opacity),
    card_opacity: Number(form.card_opacity),
    background_url: props.appearance.background_url,
}));

watch(currentLive, (prefs) => applyUserAppearance(prefs), { deep: true, immediate: true });

watch(
    () => props.appearance,
    (next) => {
        form.defaults({
            theme: next.theme || 'dark',
            accent: next.accent || null,
            bg_type: next.bg_type || 'none',
            bg_preset: next.bg_preset || 'aurora',
            bg_overlay: next.bg_overlay ?? 65,
            bg_blur: next.bg_blur ?? 0,
            glass: Boolean(next.glass),
            header_opacity: next.header_opacity ?? 100,
            sidebar_opacity: next.sidebar_opacity ?? 100,
            card_opacity: next.card_opacity ?? 100,
        });
        form.reset();
    },
);

const setAllOpacity = (val) => {
    form.header_opacity = val;
    form.sidebar_opacity = val;
    form.card_opacity = val;
};

onBeforeUnmount(() => {
    if (!saved.value && page.props.userAppearance) {
        applyUserAppearance(page.props.userAppearance);
    }
});

const save = () => {
    saved.value = true;
    form.put('/profile/appearance', {
        preserveScroll: true,
        onError: () => { saved.value = false; },
    });
};

const pickBackground = (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    bgForm.background = file;
    bgForm.post('/profile/appearance/background', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.bg_type = 'image';
            bgForm.reset();
        },
    });
};

const removeBackground = () => {
    router.delete('/profile/appearance/background', {
        preserveScroll: true,
        onSuccess: () => {
            if (form.bg_type === 'image') form.bg_type = 'none';
        },
    });
};

const resetAll = () => {
    if (!window.confirm('Reset tampilan akun Anda ke pengaturan default?')) return;
    saved.value = true;
    router.post('/profile/appearance/reset', {}, { preserveScroll: true });
};

const resolvedIsDark = computed(() => resolveTheme(form.theme) !== 'light');
</script>

<template>
    <Head title="Appearance" />
    <AppLayout>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Appearance</h1>
                <p class="mt-1 text-xs text-stone-text">Pengaturan tema, warna aksen, dan background ini hanya berlaku untuk akun Anda sendiri.</p>
            </div>
            <div class="flex items-center gap-2">
                <Link href="/profile" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-medium text-ink hover:bg-row-hover">Account profile</Link>
                <button type="button" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-medium text-stone-text hover:bg-row-hover hover:text-ink" @click="resetAll">Reset to default</button>
            </div>
        </div>

        <form class="space-y-5" @submit.prevent="save">
            <div class="grid gap-5 lg:grid-cols-2">
                <!-- Theme Mode -->
                <section class="rounded-2xl border border-line bg-surface p-5 space-y-3">
                    <div>
                        <h2 class="text-sm font-semibold">Theme Mode</h2>
                        <p class="text-xs text-stone-text">Pilih mode tampilan antarmuka untuk akun Anda.</p>
                    </div>
                    <div class="grid grid-cols-3 gap-2.5 text-xs">
                        <button
                            v-for="m in [
                                { value: 'dark', label: 'Dark', icon: 'moon' },
                                { value: 'light', label: 'Light', icon: 'sun' },
                                { value: 'system', label: 'System', icon: 'sliders' },
                            ]"
                            :key="m.value"
                            type="button"
                            class="flex flex-col items-center gap-2 rounded-xl border p-3.5 font-medium transition"
                            :class="form.theme === m.value ? 'border-indigo-500 text-indigo-500' : 'border-line bg-mist text-stone-text hover:bg-row-hover hover:text-ink'"
                            :style="form.theme === m.value ? { backgroundColor: 'color-mix(in srgb, var(--color-indigo-500) 14%, transparent)' } : undefined"
                            @click="form.theme = m.value"
                        >
                            <Icon :name="m.icon" class="h-4 w-4" />
                            <span>{{ m.label }}</span>
                        </button>
                    </div>
                </section>

                <!-- Color Style (Accent Color) -->
                <section class="rounded-2xl border border-line bg-surface p-5 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold">Color Style</h2>
                            <p class="text-xs text-stone-text">Warna aksen tombol, menu aktif, dan link.</p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-xs font-medium"
                            :class="!form.accent ? 'border-indigo-500 text-indigo-500' : 'border-line bg-mist text-stone-text hover:text-ink'"
                            :style="!form.accent ? { backgroundColor: 'color-mix(in srgb, var(--color-indigo-500) 14%, transparent)' } : undefined"
                            @click="form.accent = null"
                        >
                            App default
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 pt-1">
                        <button
                            v-for="c in ACCENT_PRESETS"
                            :key="c.key"
                            type="button"
                            :title="c.name"
                            class="h-8 w-8 rounded-full border-2 transition"
                            :class="form.accent === c.hex ? 'scale-110 border-white ring-2 ring-indigo-500' : 'border-transparent hover:scale-105'"
                            :style="{ backgroundColor: c.hex }"
                            @click="form.accent = c.hex"
                        />
                        <label class="ml-1 flex items-center gap-2 rounded-xl border border-line bg-mist px-2.5 py-1 text-xs text-stone-text cursor-pointer">
                            <input
                                type="color"
                                :value="form.accent || appAccent"
                                class="h-6 w-6 cursor-pointer rounded border-0 bg-transparent p-0"
                                @input="form.accent = $event.target.value"
                            />
                            <span class="font-mono">{{ form.accent || 'Default' }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.accent" class="text-xs text-red-500">{{ form.errors.accent }}</p>
                </section>
            </div>

            <!-- Background / Wallpaper -->
            <section class="rounded-2xl border border-line bg-surface p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold">Background / Wallpaper</h2>
                        <p class="text-xs text-stone-text">Pilih latar polos, gradien halus, atau upload gambar background pribadi.</p>
                    </div>
                    <div class="inline-flex rounded-xl border border-line bg-mist p-1 text-xs">
                        <button
                            v-for="opt in [
                                { value: 'none', label: 'None (Solid)' },
                                { value: 'preset', label: 'Preset Gradient' },
                                { value: 'image', label: 'Custom Image' },
                            ]"
                            :key="opt.value"
                            type="button"
                            class="rounded-lg px-3 py-1.5 font-medium transition"
                            :class="form.bg_type === opt.value ? 'bg-indigo-500 text-white' : 'text-stone-text hover:text-ink'"
                            @click="form.bg_type = opt.value"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <!-- Preset Gradients -->
                <div v-if="form.bg_type === 'preset'" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <button
                        v-for="p in BG_PRESETS"
                        :key="p.key"
                        type="button"
                        class="group overflow-hidden rounded-xl border text-left transition"
                        :class="form.bg_preset === p.key ? 'border-indigo-500 ring-2 ring-indigo-500/40' : 'border-line hover:border-line-strong'"
                        @click="form.bg_preset = p.key"
                    >
                        <div class="h-16 w-full" :style="{ backgroundImage: resolvedIsDark ? p.dark : p.light }" />
                        <div class="bg-mist px-2.5 py-1.5 text-xs font-medium truncate">{{ p.name }}</div>
                    </button>
                </div>

                <!-- Custom Image Upload -->
                <div v-else-if="form.bg_type === 'image'" class="flex flex-wrap items-center gap-4 rounded-xl border border-line bg-mist p-4">
                    <div class="h-20 w-32 shrink-0 overflow-hidden rounded-xl border border-line bg-surface flex items-center justify-center text-xs text-stone-text">
                        <img v-if="appearance.background_url" :src="appearance.background_url" alt="Personal background" class="h-full w-full object-cover" />
                        <span v-else>No image</span>
                    </div>
                    <div class="space-y-2 text-xs">
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" class="rounded-xl bg-indigo-500 px-3.5 py-1.5 font-semibold text-white hover:brightness-110 disabled:opacity-50" :disabled="bgForm.processing" @click="fileInput.click()">
                                {{ bgForm.processing ? 'Uploading…' : (appearance.background_url ? 'Change image' : 'Upload image') }}
                            </button>
                            <button v-if="appearance.background_url" type="button" class="rounded-xl border border-red-400/40 px-3 py-1.5 font-medium text-red-500 hover:bg-red-500/10" @click="removeBackground">
                                Remove image
                            </button>
                        </div>
                        <p class="text-stone-text">Format JPG, PNG, atau WebP (maks. 5 MB). Gambar disimpan privat hanya untuk akun Anda.</p>
                        <p v-if="bgForm.errors.background" class="text-red-500">{{ bgForm.errors.background }}</p>
                        <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pickBackground" />
                    </div>
                </div>

                <!-- Readability & Surface Transparency Controls -->
                <div v-if="form.bg_type !== 'none'" class="space-y-4 border-t border-line pt-4 text-xs">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="space-y-1.5">
                            <div class="flex justify-between font-medium">
                                <span>Overlay / Dimming</span>
                                <span class="font-mono text-stone-text">{{ form.bg_overlay }}%</span>
                            </div>
                            <input v-model.number="form.bg_overlay" type="range" min="0" max="90" step="5" class="w-full accent-indigo-500" />
                        </label>

                        <label class="space-y-1.5">
                            <div class="flex justify-between font-medium">
                                <span>Background Blur</span>
                                <span class="font-mono text-stone-text">{{ form.bg_blur }}px</span>
                            </div>
                            <input v-model.number="form.bg_blur" type="range" min="0" max="20" step="1" class="w-full accent-indigo-500" />
                        </label>
                    </div>

                    <div class="space-y-3 border-t border-line pt-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-semibold">Surface Transparency</h3>
                                <p class="text-stone-text">Atur transparansi background untuk header, menu vertikal, dan komponen/kartu.</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="preset in [
                                        { label: 'Solid (100%)', val: 100 },
                                        { label: 'Soft Glass (80%)', val: 80 },
                                        { label: 'Frosted (60%)', val: 60 },
                                    ]"
                                    :key="preset.val"
                                    type="button"
                                    class="rounded-lg border border-line bg-mist px-2.5 py-1 font-medium text-stone-text hover:bg-row-hover hover:text-ink"
                                    @click="setAllOpacity(preset.val)"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <label class="space-y-1.5">
                                <div class="flex justify-between font-medium">
                                    <span>Header Opacity</span>
                                    <span class="font-mono text-stone-text">{{ form.header_opacity }}%</span>
                                </div>
                                <input v-model.number="form.header_opacity" type="range" min="10" max="100" step="5" class="w-full accent-indigo-500" />
                            </label>

                            <label class="space-y-1.5">
                                <div class="flex justify-between font-medium">
                                    <span>Vertical Menu Opacity</span>
                                    <span class="font-mono text-stone-text">{{ form.sidebar_opacity }}%</span>
                                </div>
                                <input v-model.number="form.sidebar_opacity" type="range" min="10" max="100" step="5" class="w-full accent-indigo-500" />
                            </label>

                            <label class="space-y-1.5">
                                <div class="flex justify-between font-medium">
                                    <span>Components &amp; Cards</span>
                                    <span class="font-mono text-stone-text">{{ form.card_opacity }}%</span>
                                </div>
                                <input v-model.number="form.card_opacity" type="range" min="10" max="100" step="5" class="w-full accent-indigo-500" />
                            </label>
                        </div>

                        <label class="flex items-start gap-2.5 rounded-xl border border-line bg-mist p-3 cursor-pointer">
                            <input v-model="form.glass" type="checkbox" class="mt-0.5 rounded border-line" />
                            <span><b>Glass Backdrop Blur</b><br /><span class="text-stone-text">Aktifkan efek blur kaca di balik header, menu vertikal, dan kartu saat opacity &lt; 100%.</span></span>
                        </label>
                    </div>
                </div>
            </section>

            <div class="flex items-center justify-end gap-3">
                <span v-if="form.isDirty" class="text-xs text-amber-500">Live preview aktif — klik Save untuk menyimpan ke akun.</span>
                <button class="rounded-xl bg-indigo-500 px-5 py-2.5 text-xs font-semibold text-white hover:brightness-110 disabled:opacity-50" :disabled="form.processing">
                    {{ form.processing ? 'Saving…' : 'Save appearance' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
