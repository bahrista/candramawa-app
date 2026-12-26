<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';
import SlideRenderer from '../../Components/StrategyDeck/SlideRenderer.vue';

const props = defineProps({
    deck: Object,
    brand: Object,
    creator: Object,
    brandData: Object,
    periodLabel: String,
});

const slides = computed(() => [
    { id: 'cover', kind: 'cover', title: props.deck.title },
    ...(props.deck.sections || []).filter((s) => s.enabled),
]);

const index = ref(0);
const currentSlide = computed(() => slides.value[index.value] || slides.value[0]);

const prev = () => {
    if (index.value > 0) index.value--;
};
const next = () => {
    if (index.value < slides.value.length - 1) index.value++;
};

const onKey = (e) => {
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
    if (e.key === 'ArrowRight' || e.key === ' ') {
        e.preventDefault();
        next();
    } else if (e.key === 'ArrowLeft') {
        e.preventDefault();
        prev();
    } else if (e.key === 'Home') {
        index.value = 0;
    } else if (e.key === 'End') {
        index.value = slides.value.length - 1;
    }
};

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.().catch(() => {});
    }
}

function printDeck() {
    window.print();
}

onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Head :title="`Present · ${deck.title}`" />

    <div class="min-h-screen bg-canvas text-ink flex flex-col">
        <!-- Presentation Controls (hidden when printing) -->
        <header class="print:hidden sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-line bg-surface/90 px-4 py-2.5 backdrop-blur">
            <div class="flex items-center gap-3 min-w-0">
                <Link :href="`/strategy-decks/${deck.id}`" class="rounded-lg border border-line bg-mist px-2.5 py-1.5 text-xs font-medium text-ink hover:bg-row-hover">
                    ← Back to Editor
                </Link>
                <div class="min-w-0">
                    <div class="truncate text-sm font-bold">{{ deck.title }}</div>
                    <div class="text-[11px] text-stone-text">{{ brand?.name }} · Slide {{ index + 1 }} of {{ slides.length }}</div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="button" class="rounded-lg border border-line bg-mist px-3 py-1.5 text-xs font-medium hover:bg-row-hover disabled:opacity-40" :disabled="index === 0" @click="prev">
                    ← Prev
                </button>
                <button type="button" class="rounded-lg bg-indigo-500 px-3 py-1.5 text-xs font-semibold text-white hover:brightness-110 disabled:opacity-40" :disabled="index >= slides.length - 1" @click="next">
                    Next →
                </button>
                <button type="button" class="rounded-lg border border-line bg-mist px-3 py-1.5 text-xs font-medium hover:bg-row-hover" @click="toggleFullscreen">
                    Fullscreen
                </button>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-mist px-3 py-1.5 text-xs font-medium hover:bg-row-hover" @click="printDeck">
                    <Icon name="print" class="h-3.5 w-3.5" /> Export PDF
                </button>
            </div>
        </header>

        <!-- Active Slide Stage (screen) -->
        <main class="print:hidden flex w-full flex-1 flex-col p-3 sm:p-5">
            <SlideRenderer
                class="w-full flex-1"
                :slide="currentSlide"
                :deck="deck"
                :brand="brand"
                :brand-data="brandData"
                :period-label="periodLabel"
                :slide-number="index + 1"
                :total-slides="slides.length"
            />
        </main>

        <!-- Slide Thumbnails / Strip (screen) -->
        <nav class="print:hidden border-t border-line bg-surface px-4 py-2.5 overflow-x-auto">
            <div class="flex w-full items-center gap-2">
                <button
                    v-for="(s, i) in slides"
                    :key="s.id"
                    type="button"
                    class="shrink-0 rounded-lg border px-3 py-1.5 text-xs font-medium transition"
                    :class="index === i ? 'border-indigo-500 bg-indigo-500 text-white' : 'border-line bg-mist text-stone-text hover:text-ink'"
                    @click="index = i"
                >
                    {{ i === 0 ? 'Cover' : `${i}. ${s.title}` }}
                </button>
            </div>
        </nav>

        <!-- Print-all-slides view (PDF export) -->
        <div class="hidden print:block space-y-6 p-4">
            <div v-for="(s, i) in slides" :key="'p' + s.id" class="break-after-page">
                <SlideRenderer
                    :slide="s"
                    :deck="deck"
                    :brand="brand"
                    :brand-data="brandData"
                    :period-label="periodLabel"
                    :slide-number="i + 1"
                    :total-slides="slides.length"
                />
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    @page {
        size: landscape;
        margin: 10mm;
    }
}
</style>
