<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../Layouts/AppLayout.vue';
import Breadcrumb from '../../../Components/Breadcrumb.vue';
import LinksField from '../../../Components/LinksField.vue';
import SelectField from '../../../Components/SelectField.vue';
import RichEditor from '../../../Components/RichEditor.vue';
import TextField from '../../../Components/TextField.vue';

const props = defineProps({ brand: Object, item: { type: Object, default: null } });

const form = useForm({
    type: props.item?.type ?? 'product',
    name: props.item?.name ?? '',
    _method: props.item ? 'put' : 'post',
    photo: null,
    remove_photo: false,
    description: props.item?.description ?? '',
    key_benefits: props.item?.key_benefits ?? '',
    price: props.item?.price ?? '',
    is_active: props.item?.is_active ?? true,
    links: (props.item?.links ?? []).map((l) => ({ url: l.url, label: l.label ?? '' })),
});

const submit = () => form.post(props.item ? `/brands/${props.brand.id}/products/${props.item.id}` : `/brands/${props.brand.id}/products`);

// the photo: a new file is previewed at once; the old one can be removed
const fileInput = ref(null);
const preview = ref(null);
const shownPhoto = computed(() => preview.value ?? (form.remove_photo ? null : props.item?.photo_url ?? null));
const revoke = () => preview.value && URL.revokeObjectURL(preview.value);
onBeforeUnmount(revoke);
const pick = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    revoke();
    form.photo = file;
    form.remove_photo = false;
    preview.value = URL.createObjectURL(file);
};
const clearPhoto = () => {
    revoke();
    preview.value = null;
    form.photo = null;
    form.remove_photo = true;
    if (fileInput.value) fileInput.value.value = '';
};
const destroy = () => {
    if (window.confirm(`Delete "${props.item.name}"? Content briefs that reference it will show "Removed entry".`)) router.delete(`/brands/${props.brand.id}/products/${props.item.id}`);
};
</script>

<template>
    <Head :title="item ? 'Edit product or service' : 'New product or service'" />
    <AppLayout>
        <Breadcrumb :items="[
            { label: 'Brands', href: '/brands' },
            { label: brand.name, href: `/brands/${brand.id}?tab=products` },
            { label: item ? `Edit ${item.name}` : 'New product or service' },
        ]" />
        <h1 class="mb-6 text-2xl font-semibold">{{ item ? 'Edit product or service' : 'New product or service' }}</h1>

        <form class="max-w-3xl space-y-5 rounded-lg border border-[#dcdcde] bg-white p-5" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]">
                <SelectField v-model="form.type" label="Type" star :options="[{ value: 'product', label: 'Product' }, { value: 'service', label: 'Service' }]" :error="form.errors.type" />
                <TextField v-model="form.name" label="Name" star maxlength="255" :error="form.errors.name" />
            </div>
            <div>
                <span class="mb-2 block text-sm font-medium text-slate-700">Photo <span class="font-normal text-slate-400">(optional)</span></span>
                <div class="flex items-center gap-4">
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50 text-xs text-slate-400">
                        <img v-if="shownPhoto" :src="shownPhoto" alt="" class="h-full w-full object-cover" />
                        <span v-else>No photo</span>
                    </div>
                    <div class="space-y-2">
                        <div class="flex gap-2">
                            <button type="button" class="rounded-md border border-indigo-600 px-3 py-1.5 text-sm font-medium text-indigo-600 hover:bg-indigo-50" @click="fileInput.click()">{{ shownPhoto ? 'Change photo' : 'Upload photo' }}</button>
                            <button v-if="shownPhoto" type="button" class="rounded-md px-3 py-1.5 text-sm text-red-600 hover:bg-red-50" @click="clearPhoto">Remove</button>
                        </div>
                        <p class="text-xs text-slate-500">JPG, PNG or WebP. Max 2 MB.</p>
                        <p v-if="form.errors.photo" class="text-xs text-red-600">{{ form.errors.photo }}</p>
                    </div>
                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="pick" />
                </div>
            </div>
            <RichEditor v-model="form.description" label="Description" :max-chars="5000" min-height="10rem" placeholder="What is it, and who is it for?" :error="form.errors.description" />
            <RichEditor v-model="form.key_benefits" label="Key benefits (optional)" :max-chars="3000" min-height="7rem" placeholder="What does the customer get? A bulleted list works well." :error="form.errors.key_benefits" />
            <TextField v-model="form.price" label="Price (optional)" maxlength="100" placeholder="e.g. Rp 32.000, or from Rp 500.000 / month" :error="form.errors.price" />
            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Links <span class="font-normal text-slate-400">(optional, e.g. photos or the online shop)</span></span>
                <LinksField v-model="form.links" :errors="form.errors" />
            </div>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" /> Active (offered in the brief’s reference list)</label>
            <div class="flex items-center gap-3">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">{{ item ? 'Save changes' : 'Add entry' }}</button>
                <Link :href="item ? `/brands/${brand.id}/products/${item.id}` : `/brands/${brand.id}?tab=products`" class="text-sm text-slate-600 hover:underline">Cancel</Link>
                <button v-if="item" type="button" class="ml-auto text-sm text-red-600 hover:underline" @click="destroy">Delete entry</button>
            </div>
        </form>
    </AppLayout>
</template>
