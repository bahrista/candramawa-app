<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import TextField from '../../Components/TextField.vue';
const form = useForm({ email: '' });
const submit = () => form.post('/forgot-password');
</script>

<template>
    <Head title="Forgot password" />
    <div class="flex min-h-screen items-center justify-center px-4">
        <form class="w-full max-w-sm space-y-4 rounded-lg border border-slate-200 bg-surface p-6 shadow-sm" @submit.prevent="submit">
            <h1 class="text-xl font-semibold text-indigo-700">Forgot password</h1>
            <div v-if="$page.props.flash?.success" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ $page.props.flash.success }}</div>
            <p class="text-sm text-slate-500">Enter your account email and we will send you a reset link.</p>
            <TextField v-model="form.email" label="Email" type="email" autocomplete="email" required :error="form.errors.email" />
            <button class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Send reset link</button>
            <p class="text-center text-sm"><Link href="/login" class="text-indigo-600 hover:underline">Back to log in</Link></p>
        </form>
    </div>
</template>
