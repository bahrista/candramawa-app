<script setup>
import { onMounted, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import TextField from './TextField.vue';

const props = defineProps({ twoFactor: Object });
const page = usePage();

const qr = ref('');
const render = async () => {
    qr.value = props.twoFactor.pending ? await QRCode.toDataURL(props.twoFactor.pending.uri, { margin: 1, width: 180 }) : '';
};
onMounted(render);
watch(() => props.twoFactor.pending?.uri, render);

const confirm = useForm({ code: '' });
const off = useForm({ current_password: '' });
const again = useForm({ current_password: '' });
const showOff = ref(false);
const showAgain = ref(false);

const start = () => router.post('/profile/two-factor', {}, { preserveScroll: true });
const doConfirm = () => confirm.post('/profile/two-factor/confirm', { preserveScroll: true, onSuccess: () => confirm.reset() });
const doOff = () => off.delete('/profile/two-factor', { preserveScroll: true, onSuccess: () => { off.reset(); showOff.value = false; } });
const doAgain = () => again.post('/profile/two-factor/recovery-codes', { preserveScroll: true, onSuccess: () => { again.reset(); showAgain.value = false; } });
</script>

<template>
    <section class="rounded-lg border border-[#dcdcde] bg-white p-5">
        <h2 class="mb-1 font-medium">Two-factor authentication</h2>
        <p class="mb-4 text-sm text-slate-500">Ask for a code from an authenticator app (Google Authenticator, Authy, 1Password) when you log in.</p>

        <div v-if="page.props.flash?.recovery_codes" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm">
            <b>Recovery codes</b>: save these somewhere safe. Each works once if you lose your phone. They are not shown again.
            <ul class="mt-2 grid grid-cols-2 gap-1 font-mono text-sm"><li v-for="c in page.props.flash.recovery_codes" :key="c">{{ c }}</li></ul>
        </div>

        <!-- Off, not started -->
        <button v-if="!twoFactor.enabled && !twoFactor.pending" class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700" @click="start">Turn on</button>

        <!-- Setting up -->
        <form v-else-if="twoFactor.pending" class="space-y-3" @submit.prevent="doConfirm">
            <p class="text-sm">1. Scan this code with your authenticator app, or type the key by hand.</p>
            <img v-if="qr" :src="qr" alt="Two-factor QR code" width="180" height="180" />
            <code class="block break-all rounded bg-slate-100 px-2 py-1 text-sm">{{ twoFactor.pending.secret }}</code>
            <p class="text-sm">2. Enter the 6-digit code it shows.</p>
            <TextField v-model="confirm.code" label="Code" autocomplete="one-time-code" required :error="confirm.errors.code" />
            <button class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="confirm.processing">Confirm and turn on</button>
        </form>

        <!-- On -->
        <div v-else class="space-y-3 text-sm">
            <p class="rounded-md bg-green-bg px-3 py-2 text-green-tx">Two-factor authentication is on. {{ twoFactor.codes_left }} recovery codes left.</p>
            <div class="flex flex-wrap gap-4">
                <button class="text-indigo-600 hover:underline" @click="showAgain = !showAgain">Make new recovery codes</button>
                <button class="text-red-600 hover:underline" @click="showOff = !showOff">Turn off</button>
            </div>
            <form v-if="showAgain" class="space-y-2" @submit.prevent="doAgain">
                <TextField v-model="again.current_password" label="Your password" type="password" autocomplete="current-password" required :error="again.errors.current_password" />
                <button class="rounded-md bg-slate-800 px-3 py-2 text-sm font-medium text-white" :disabled="again.processing">Make new codes</button>
            </form>
            <form v-if="showOff" class="space-y-2" @submit.prevent="doOff">
                <TextField v-model="off.current_password" label="Your password" type="password" autocomplete="current-password" required :error="off.errors.current_password" />
                <button class="rounded-md bg-red-600 px-3 py-2 text-sm font-medium text-white" :disabled="off.processing">Turn off two-factor</button>
            </form>
        </div>
    </section>
</template>
