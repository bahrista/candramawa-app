<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Avatar from '../../Components/Avatar.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import Breadcrumb from '../../Components/Breadcrumb.vue';
import MediaPicker from '../../Components/ContentPlan/MediaPicker.vue';
import TextField from '../../Components/TextField.vue';
import UserMultiSelect from '../../Components/UserMultiSelect.vue';

const props = defineProps({
    agency: Object,
    tab: String,
    canManage: Boolean,
    members: Array,
    users: Array,
});

const sectionTitle = computed(() => (props.tab === 'settings' ? 'Setting' : 'Profile'));

const profileForm = useForm({
    _method: 'put',
    name: props.agency.name,
    description: props.agency.description ?? '',
    color: props.agency.color || '#6366f1',
    logo: null,
    remove_logo: false,
});

const picking = ref(false);
const preview = ref(null);
const shownLogo = computed(() => {
    if (preview.value) return preview.value;
    return profileForm.remove_logo ? null : props.agency.logo_url;
});
const revoke = () => preview.value && URL.revokeObjectURL(preview.value);
onBeforeUnmount(revoke);

const pickLogo = ([file]) => {
    revoke();
    picking.value = false;
    profileForm.logo = file;
    profileForm.remove_logo = false;
    preview.value = URL.createObjectURL(file);
};
const clearLogo = () => {
    revoke();
    preview.value = null;
    profileForm.logo = null;
    profileForm.remove_logo = true;
};

watch(
    () => props.agency,
    (a) => {
        revoke();
        preview.value = null;
        profileForm.defaults({
            _method: 'put',
            name: a.name,
            description: a.description ?? '',
            color: a.color || '#6366f1',
            logo: null,
            remove_logo: false,
        });
        profileForm.reset();
        profileForm.clearErrors();
    },
);

const saveProfile = () => profileForm.post(`/agencies/${props.agency.id}/profile`, { forceFormData: true });

const teamForm = useForm({ members: props.members.map((m) => m.id) });
watch(() => props.members, (list) => {
    teamForm.defaults({ members: list.map((m) => m.id) });
    teamForm.reset();
});
const saveTeam = () => teamForm.put(`/agencies/${props.agency.id}/members`, { preserveScroll: true });

const destroyAgency = () => {
    if (window.confirm(`Delete "${props.agency.name}"? Its brands will stay as Direct Brands.`)) {
        router.delete(`/agencies/${props.agency.id}`);
    }
};
</script>

<template>
    <Head :title="`${sectionTitle} — ${agency.name}`" />
    <AppLayout>
        <Breadcrumb :items="[{ label: agency.name, href: '/' }, { label: sectionTitle }]" />

        <div class="rounded-2xl border border-line bg-surface p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
                <div class="flex min-w-0 items-center gap-3.5">
                    <BrandLogo :name="agency.name" :url="agency.logo_url" :color="agency.color" :size="44" />
                    <div class="min-w-0">
                        <h1 class="truncate text-lg font-bold">{{ sectionTitle }}</h1>
                        <p class="truncate text-xs text-stone-text">{{ agency.name }} · Agency ({{ agency.brands_count }} brands)</p>
                    </div>
                </div>
            </div>

            <!-- Profile -->
            <template v-if="tab !== 'settings'">
                <form v-if="canManage" class="max-w-2xl space-y-5" @submit.prevent="saveProfile">
                    <div>
                        <span class="mb-2 block text-sm font-medium text-slate-700">Logo Agency</span>
                        <div class="flex items-center gap-4">
                            <BrandLogo :name="profileForm.name" :url="shownLogo" :color="profileForm.color" :size="72" />
                            <div class="space-y-2">
                                <div class="flex gap-2">
                                    <button type="button" class="rounded-md border border-indigo-600 px-3 py-1.5 text-sm font-medium text-indigo-500 hover:bg-indigo-50" @click="picking = true">
                                        {{ shownLogo ? 'Ganti Logo' : 'Upload Logo' }}
                                    </button>
                                    <button v-if="shownLogo" type="button" class="rounded-md px-3 py-1.5 text-sm text-red-500 hover:bg-red-50" @click="clearLogo">Hapus Logo</button>
                                </div>
                                <p class="text-xs text-slate-500">JPG, PNG atau WebP. Maks. 2 MB.</p>
                                <p v-if="profileForm.errors.logo" class="text-xs text-red-500">{{ profileForm.errors.logo }}</p>
                            </div>
                            <MediaPicker :open="picking" mode="file" :max-mb="2" @close="picking = false" @files="pickLogo" />
                        </div>
                    </div>

                    <TextField v-model="profileForm.name" label="Nama Agency" required :error="profileForm.errors.name" />

                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700">Deskripsi</span>
                        <textarea v-model="profileForm.description" rows="3" maxlength="1000" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500" />
                        <span v-if="profileForm.errors.description" class="text-xs text-red-500">{{ profileForm.errors.description }}</span>
                    </label>

                    <div>
                        <span class="mb-1 block text-sm font-medium text-slate-700">Warna Agency</span>
                        <div class="flex items-center gap-3">
                            <input v-model="profileForm.color" type="color" class="h-10 w-14 cursor-pointer rounded border border-slate-300 bg-surface p-1" />
                            <span class="font-mono text-sm text-slate-600">{{ profileForm.color }}</span>
                        </div>
                        <span v-if="profileForm.errors.color" class="text-xs text-red-500">{{ profileForm.errors.color }}</span>
                    </div>

                    <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="profileForm.processing">Save changes</button>
                </form>

                <section v-else class="max-w-2xl space-y-3 text-sm">
                    <p class="whitespace-pre-wrap text-slate-600">{{ agency.description || 'No description yet.' }}</p>
                </section>
            </template>

            <!-- Setting -->
            <template v-else>
                <div class="max-w-2xl space-y-6">
                    <form v-if="canManage" class="space-y-3 rounded-xl border border-line bg-mist p-5" @submit.prevent="saveTeam">
                        <div>
                            <h2 class="text-base font-semibold">Agency Team ({{ members.length }})</h2>
                            <p class="text-xs text-stone-text">Anggota agency dapat mengelola seluruh brand di bawah agency ini.</p>
                        </div>
                        <UserMultiSelect v-model="teamForm.members" :users="users" :known="members" placeholder="Tambah anggota agency…" />
                        <p v-if="teamForm.errors.members" class="text-xs text-red-500">{{ teamForm.errors.members }}</p>
                        <div class="flex items-center gap-3">
                            <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="teamForm.processing || !teamForm.isDirty">Save team</button>
                            <span v-if="teamForm.isDirty" class="text-xs text-amber-500">Unsaved changes</span>
                        </div>
                    </form>

                    <section v-else class="space-y-3 rounded-xl border border-line bg-mist p-5">
                        <h2 class="text-base font-semibold">Agency Team ({{ members.length }})</h2>
                        <ul v-if="members.length" class="flex flex-wrap gap-2">
                            <li v-for="m in members" :key="m.id" class="flex items-center gap-2 rounded-full border border-line bg-surface py-1 pl-1 pr-3 text-sm">
                                <Avatar :name="m.name" :url="m.avatar_url" :size="22" />
                                {{ m.name }}
                            </li>
                        </ul>
                        <p v-else class="text-sm text-stone-text">Belum ada anggota.</p>
                    </section>

                    <section v-if="canManage" class="rounded-xl border border-red-200 bg-surface p-5">
                        <h2 class="font-medium text-red-600">Delete agency</h2>
                        <p class="mt-1 text-sm text-stone-text">Menghapus agency tidak menghapus brand; brand akan menjadi Direct Brand.</p>
                        <button type="button" class="mt-3 rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-600 hover:bg-red-50" @click="destroyAgency">Delete agency</button>
                    </section>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
