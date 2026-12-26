<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandForm from '../../Components/BrandForm.vue';

const props = defineProps({
    defaultColor: String,
    agencyId: { type: Number, default: null },
    agencies: { type: Array, default: () => [] },
});
const form = useForm({
    name: '',
    description: '',
    color: props.defaultColor,
    agency_id: props.agencyId ?? '',
    logo: null,
    remove_logo: false,
});
const submit = () => form.post('/brands', { forceFormData: true });
</script>

<template>
    <Head title="New brand" />
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">New brand</h1>
        <div v-if="agencies.length" class="mb-4 max-w-2xl rounded-lg border border-line bg-surface p-4">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Parent Agency (optional)</span>
                <select v-model="form.agency_id" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm">
                    <option value="">Direct Brand (No agency)</option>
                    <option v-for="a in agencies" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
            </label>
        </div>
        <BrandForm :form="form" submit-label="Create brand" @submit="submit" />
    </AppLayout>
</template>
