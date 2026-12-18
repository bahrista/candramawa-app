<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import TextField from '../../Components/TextField.vue';

const form = useForm({ code: '' });
const submit = () => form.post('/two-factor-challenge', { onFinish: () => form.reset('code') });
</script>

<template>
    <Head title="Two-factor authentication" />
    <div class="flex min-h-screen items-center justify-center px-4">
        <form class="w-full max-w-sm space-y-4 rounded-lg border border-slate-200 bg-surface p-6 shadow-sm" @submit.prevent="submit">
            <h1 class="text-xl font-semibold text-indigo-700">Two-factor authentication</h1>
            <p class="text-sm text-slate-500">Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
            <TextField v-model="form.code" label="Code" autocomplete="one-time-code" required :error="form.errors.code" />
            <button class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Verify</button>
            <p class="text-center text-sm"><Link href="/login" class="text-indigo-600 hover:underline">Back to log in</Link></p>
        </form>
    </div>
</template>
