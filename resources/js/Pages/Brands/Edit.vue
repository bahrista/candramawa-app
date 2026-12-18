<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandForm from '../../Components/BrandForm.vue';

const props = defineProps({ brand: Object, canDelete: Boolean });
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
</script>

<template>
    <Head title="Edit brand" />
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">Edit {{ brand.name }}</h1>
        <BrandForm :form="form" :existing-logo-url="brand.logo_url" submit-label="Save changes" :cancel-href="`/brands/${brand.id}`" @submit="submit" />

        <section v-if="canDelete" class="mt-6 max-w-2xl rounded-lg border border-red-200 bg-surface p-5">
            <h2 class="font-medium text-red-700">Delete brand</h2>
            <p class="mt-1 text-sm text-slate-600">The brand moves to <b>Deleted brands</b> and its content plans are hidden. You can restore it later.</p>
            <button type="button" class="mt-3 rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50" @click="destroy">Delete brand</button>
        </section>
    </AppLayout>
</template>
