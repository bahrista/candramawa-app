<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import Icon from '../../Components/Icon.vue';

const props = defineProps({
    brands: Object,
    filters: Object,
    deletedCount: Number,
    activeAgency: { type: Object, default: null },
    attachableBrands: { type: Array, default: () => [] },
});

const isSuperadmin = usePage().props.auth.user.is_superadmin;
const search = ref(props.filters.search);
const find = () => router.get('/brands', { search: search.value }, { preserveState: true, replace: true });

const addMenuOpen = ref(false);
const addMenuRoot = ref(null);
const attachOpen = ref(false);
const attachForm = useForm({ brand_id: '' });

const openAttachModal = () => {
    addMenuOpen.value = false;
    attachForm.reset();
    attachForm.clearErrors();
    attachOpen.value = true;
};

const submitAttach = () => {
    if (!props.activeAgency || !attachForm.brand_id) return;
    attachForm.post(`/agencies/${props.activeAgency.id}/brands`, {
        preserveScroll: true,
        onSuccess: () => {
            attachOpen.value = false;
            attachForm.reset();
        },
    });
};

const closeOutside = (e) => {
    if (addMenuRoot.value && !addMenuRoot.value.contains(e.target)) addMenuOpen.value = false;
};
onMounted(() => document.addEventListener('click', closeOutside));
onBeforeUnmount(() => document.removeEventListener('click', closeOutside));
</script>

<template>
    <Head title="Brands" />
    <AppLayout>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">Brands</h1>
            <div class="flex items-center gap-3">
                <Link v-if="deletedCount" href="/brands/deleted" class="text-sm text-slate-600 hover:underline">Deleted brands ({{ deletedCount }})</Link>

                <div v-if="isSuperadmin && activeAgency" ref="addMenuRoot" class="relative">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                        :aria-expanded="addMenuOpen"
                        @click="addMenuOpen = !addMenuOpen"
                    >
                        <span>+ Add Brand</span>
                        <Icon name="chev" class="h-3.5 w-3.5 opacity-85" />
                    </button>
                    <div v-if="addMenuOpen" class="account-menu right-0 w-56" role="menu">
                        <Link
                            :href="`/brands/create?agency=${activeAgency.id}`"
                            role="menuitem"
                            class="account-item text-xs"
                            @click="addMenuOpen = false"
                        >
                            <span class="h-2 w-2 rounded-full bg-orange-400" />
                            <span>Create New Brand</span>
                        </Link>
                        <button type="button" role="menuitem" class="account-item text-xs" @click="openAttachModal">
                            <span class="h-2 w-2 rounded-full bg-sky-400" />
                            <span>Add Existing Brand</span>
                        </button>
                    </div>
                </div>

                <Link v-else-if="isSuperadmin" href="/brands/create" class="rounded-xl bg-indigo-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-700">New brand</Link>
            </div>
        </div>

        <form class="mb-4" @submit.prevent="find">
            <input v-model="search" placeholder="Search brand name" class="w-full max-w-sm rounded-xl border border-line bg-surface px-3 py-2 text-sm" />
        </form>

        <div v-if="brands.data.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div v-for="b in brands.data" :key="b.id" class="flex flex-col rounded-2xl border border-line bg-surface p-4" :style="{ borderTop: '4px solid ' + b.color }">
                <div class="flex items-center gap-3">
                    <BrandLogo :name="b.name" :url="b.logo_url" :color="b.color" :size="48" />
                    <div class="min-w-0">
                        <Link :href="`/brands/${b.id}`" class="block truncate font-medium text-indigo-500 hover:underline">{{ b.name }}</Link>
                        <div v-if="b.agency" class="truncate text-xs font-medium text-indigo-500">Agency: {{ b.agency }}</div>
                        <div v-if="b.creator" class="truncate text-xs text-slate-500">by {{ b.creator }}</div>
                    </div>
                </div>
                <p class="mt-3 line-clamp-3 flex-1 text-sm text-slate-600">{{ b.description || 'No description.' }}</p>
                <div class="mt-3 flex justify-end gap-4 text-sm">
                    <Link v-if="b.can_update" :href="`/brands/${b.id}/edit`" class="text-slate-600 hover:underline">Edit</Link>
                    <Link :href="`/brands/${b.id}`" class="text-indigo-500 hover:underline">Open</Link>
                </div>
            </div>
        </div>
        <div v-else class="rounded-2xl border border-dashed border-line bg-surface px-4 py-10 text-center text-slate-500">
            No brands yet.
            <Link v-if="isSuperadmin" :href="activeAgency ? `/brands/create?agency=${activeAgency.id}` : '/brands/create'" class="text-indigo-500 hover:underline">Create your first brand</Link>
            <span v-else>Ask a Superadmin to create a brand and add you to its team.</span>
        </div>

        <div v-if="brands.last_page > 1" class="mt-4 flex flex-wrap gap-1">
            <template v-for="l in brands.links" :key="l.label">
                <Link v-if="l.url" :href="l.url" v-html="l.label" class="rounded border px-3 py-1 text-sm" :class="l.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-line bg-surface'" />
                <span v-else v-html="l.label" class="rounded border border-line px-3 py-1 text-sm text-slate-400" />
            </template>
        </div>

        <!-- Add Existing Brand Modal -->
        <div v-if="attachOpen" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm" @click.self="attachOpen = false">
            <form class="w-full max-w-md space-y-4 rounded-2xl border border-line bg-surface p-5" @submit.prevent="submitAttach">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold">Add Existing Brand</h2>
                    <button type="button" class="text-xs text-stone-text hover:text-ink" @click="attachOpen = false">✕</button>
                </div>
                <p class="text-xs text-stone-text">Pilih brand yang sudah ada untuk dimasukkan ke <b>{{ activeAgency?.name }}</b>:</p>
                <div v-if="attachableBrands.length">
                    <select v-model="attachForm.brand_id" required class="w-full rounded-xl border border-line bg-mist px-3 py-2 text-sm text-ink">
                        <option value="">Pilih brand…</option>
                        <option v-for="b in attachableBrands" :key="b.id" :value="b.id">{{ b.name }} ({{ b.agency || 'Direct Brand' }})</option>
                    </select>
                    <p v-if="attachForm.errors.brand_id" class="mt-1 text-xs text-red-500">{{ attachForm.errors.brand_id }}</p>
                </div>
                <p v-else class="rounded-xl border border-line bg-mist p-4 text-center text-xs text-stone-text">Semua brand yang ada sudah tergabung di {{ activeAgency?.name }}.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-line bg-mist px-3.5 py-2 text-xs font-medium hover:bg-row-hover" @click="attachOpen = false">Batal</button>
                    <button v-if="attachableBrands.length" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="attachForm.processing || !attachForm.brand_id">Simpan</button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
