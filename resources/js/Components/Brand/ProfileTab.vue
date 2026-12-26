<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import BrandForm from '../BrandForm.vue';
import BrandLogo from '../BrandLogo.vue';

const props = defineProps({
    brand: { type: Object, required: true },
    canEdit: Boolean,
});

const form = useForm({
    _method: 'put',
    name: props.brand.name,
    description: props.brand.description ?? '',
    color: props.brand.color,
    logo: null,
    remove_logo: false,
});

watch(
    () => props.brand,
    (b) => {
        form.defaults({
            _method: 'put',
            name: b.name,
            description: b.description ?? '',
            color: b.color,
            logo: null,
            remove_logo: false,
        });
        form.reset();
        form.clearErrors();
    },
);

// Files cannot be sent with a real PUT, so we POST and spoof the method.
const submit = () => form.post(`/brands/${props.brand.id}`, { forceFormData: true });
</script>

<template>
    <BrandForm
        v-if="canEdit"
        :form="form"
        :existing-logo-url="brand.logo_url"
        submit-label="Save changes"
        cancel-href="/"
        @submit="submit"
    />

    <section v-else class="max-w-2xl space-y-4 rounded-lg border border-line bg-surface p-5 text-sm">
        <div class="flex items-center gap-4">
            <BrandLogo :name="brand.name" :url="brand.logo_url" :color="brand.color" :size="56" />
            <div class="min-w-0">
                <h2 class="truncate text-lg font-semibold">{{ brand.name }}</h2>
                <p v-if="brand.agency" class="text-xs font-medium text-indigo-600">Agency: {{ brand.agency }}</p>
            </div>
        </div>
        <div>
            <span class="block text-xs font-medium uppercase tracking-wide text-slate-500">Color</span>
            <span class="mt-1 inline-flex items-center gap-2">
                <span class="inline-block h-4 w-4 rounded border border-slate-300" :style="{ backgroundColor: brand.color }" />
                <span class="font-mono text-xs text-slate-700">{{ brand.color }}</span>
            </span>
        </div>
        <div>
            <span class="block text-xs font-medium uppercase tracking-wide text-slate-500">Description</span>
            <p class="mt-1 whitespace-pre-wrap text-slate-700">{{ brand.description || 'No description yet.' }}</p>
        </div>
        <p class="text-xs text-slate-500">Created {{ brand.created_label }}<template v-if="brand.created_by"> by {{ brand.created_by }}</template></p>
    </section>
</template>
