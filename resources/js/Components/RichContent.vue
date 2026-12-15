<script setup>
// Shows text written in the editor. The HTML has been cleaned on the server (App\Support\RichText).
defineProps({ html: { type: String, default: '' } });
</script>

<template>
    <div class="rich-content text-[15px] text-slate-800" v-html="html" />
</template>
