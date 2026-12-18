<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import TextField from '../../Components/TextField.vue';
const form = useForm({ name: '', username: '', email: '', password: '', password_confirmation: '' });
const submit = () => form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Register" />
    <div class="flex min-h-screen items-center justify-center px-4">
        <form class="w-full max-w-sm space-y-4 rounded-lg border border-slate-200 bg-surface p-6 shadow-sm" @submit.prevent="submit">
            <h1 class="text-xl font-semibold text-indigo-700">Register</h1>
            <div v-if="$page.props.flash?.success" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ $page.props.flash.success }}</div>
            <p class="text-sm text-slate-500">Create an account. A Superadmin must approve it before you can log in.</p>
            <TextField v-model="form.name" label="Full name" autocomplete="name" required :error="form.errors.name" />
            <TextField v-model="form.username" label="Username" autocomplete="username" required hint="Lowercase letters, numbers, dots and underscores." :error="form.errors.username" />
            <TextField v-model="form.email" label="Email" type="email" autocomplete="email" required :error="form.errors.email" />
            <TextField v-model="form.password" label="Password" type="password" autocomplete="new-password" required hint="At least 8 characters." :error="form.errors.password" />
            <TextField v-model="form.password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <button class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Register</button>
            <p class="text-center text-sm text-slate-500">Already have an account? <Link href="/login" class="text-indigo-600 hover:underline">Log in</Link></p>
        </form>
    </div>
</template>
