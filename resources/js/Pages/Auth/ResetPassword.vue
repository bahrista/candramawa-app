<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import TextField from '../../Components/TextField.vue';
const props = defineProps({ token: String, email: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Reset password" />
    <div class="flex min-h-screen items-center justify-center px-4">
        <form class="w-full max-w-sm space-y-4 rounded-lg border border-slate-200 bg-surface p-6 shadow-sm" @submit.prevent="submit">
            <h1 class="text-xl font-semibold text-indigo-700">Reset password</h1>
            <div v-if="$page.props.flash?.success" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ $page.props.flash.success }}</div>
            <TextField v-model="form.email" label="Email" type="email" autocomplete="email" required :error="form.errors.email" />
            <TextField v-model="form.password" label="New password" type="password" autocomplete="new-password" required hint="At least 8 characters." :error="form.errors.password" />
            <TextField v-model="form.password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
            <button class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Reset password</button>
        </form>
    </div>
</template>
