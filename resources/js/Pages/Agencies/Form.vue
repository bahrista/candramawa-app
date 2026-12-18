<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import TextField from '../../Components/TextField.vue';
import UserMultiSelect from '../../Components/UserMultiSelect.vue';

const props = defineProps({ agency: Object, users: Array, brands: Array });
const form = useForm({
    name: props.agency?.name ?? '',
    description: props.agency?.description ?? '',
    members: props.agency?.members ?? [],
    brands: props.agency?.brands ?? [],
});
const submit = () => (props.agency ? form.put(`/agencies/${props.agency.id}`) : form.post('/agencies'));
const toggle = (id) => {
    form.brands = form.brands.includes(id) ? form.brands.filter((x) => x !== id) : [...form.brands, id];
};
const title = computed(() => (props.agency ? `Edit ${props.agency.name}` : 'New agency'));
</script>

<template>
    <Head :title="title" />
    <AppLayout>
        <h1 class="mb-6 text-2xl font-semibold">{{ title }}</h1>
        <form class="max-w-2xl space-y-5 rounded-lg border border-line bg-surface p-5" @submit.prevent="submit">
            <TextField v-model="form.name" label="Name" :error="form.errors.name" />
            <TextField v-model="form.description" label="Description (optional)" :error="form.errors.description" />

            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Members</span>
                <p class="mb-2 text-xs text-slate-500">Members can see and manage every brand of this agency, plan content for them and see the agency's team performance.</p>
                <UserMultiSelect v-model="form.members" :users="users" />
                <p v-if="form.errors.members" class="mt-1 text-xs text-red-600">{{ form.errors.members }}</p>
            </div>

            <div>
                <span class="mb-1 block text-sm font-medium text-slate-700">Brands</span>
                <p class="mb-2 text-xs text-slate-500">A brand belongs to one agency. Choosing a brand that is in another agency moves it here.</p>
                <ul class="max-h-72 divide-y divide-line-soft overflow-y-auto rounded-md border border-slate-200">
                    <li v-for="b in brands" :key="b.id">
                        <label class="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-slate-50">
                            <input type="checkbox" class="rounded border-slate-300" :checked="form.brands.includes(b.id)" @change="toggle(b.id)" />
                            <span class="flex-1">{{ b.name }}</span>
                            <span v-if="b.other_agency" class="text-xs text-stone-text">now in {{ b.other_agency }}</span>
                        </label>
                    </li>
                    <li v-if="!brands.length" class="px-3 py-3 text-sm text-stone-text">No brands yet.</li>
                </ul>
            </div>

            <div class="flex gap-2">
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
                <Link href="/agencies" class="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
