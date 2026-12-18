<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import SettingsLayout from '../../Layouts/SettingsLayout.vue';
import TextField from '../../Components/TextField.vue';

const props = defineProps({ settings: Object, has_password: Boolean });
const me = usePage().props.auth.user;
const form = useForm({ ...props.settings, mail_password: '' });
const test = useForm({ to: me.email ?? '' });
const submit = () => form.put('/settings/email', { preserveScroll: true, onSuccess: () => form.reset('mail_password') });
const sendTest = () => test.post('/settings/email/test', { preserveScroll: true });
</script>

<template>
    <Head title="Settings · Email" />
    <SettingsLayout>
        <div class="max-w-xl space-y-6">
            <form class="space-y-4 rounded-lg border border-slate-200 bg-surface p-6" @submit.prevent="submit">
                <p class="text-sm text-slate-500">SMTP settings used for password reset emails. Leave the host empty to use the server's .env settings.</p>
                <TextField v-model="form.mail_host" label="SMTP host" hint="e.g. mail.candramawa.co.id" :error="form.errors.mail_host" />
                <div class="grid grid-cols-2 gap-4">
                    <TextField v-model="form.mail_port" label="Port" :error="form.errors.mail_port" />
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700">Encryption</span>
                        <select v-model="form.mail_encryption" class="w-full rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm">
                            <option value="tls">TLS / STARTTLS (587)</option>
                            <option value="ssl">SSL (465)</option>
                            <option value="none">None</option>
                        </select>
                    </label>
                </div>
                <TextField v-model="form.mail_username" label="Username" autocomplete="off" :error="form.errors.mail_username" />
                <TextField v-model="form.mail_password" label="Password" type="password" autocomplete="new-password" :hint="has_password ? 'A password is saved. Leave blank to keep it.' : ''" :error="form.errors.mail_password" />
                <TextField v-model="form.mail_from_address" label="From address" type="email" :error="form.errors.mail_from_address" />
                <TextField v-model="form.mail_from_name" label="From name" :error="form.errors.mail_from_name" />
                <button class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="form.processing">Save</button>
            </form>

            <form class="space-y-3 rounded-lg border border-slate-200 bg-surface p-6" @submit.prevent="sendTest">
                <h2 class="font-medium">Send a test email</h2>
                <p class="text-sm text-slate-500">Save the settings first, then send a test.</p>
                <TextField v-model="test.to" label="Send to" type="email" required :error="test.errors.to" />
                <button class="rounded-md border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50 disabled:opacity-50" :disabled="test.processing">Send test</button>
            </form>
        </div>
    </SettingsLayout>
</template>
