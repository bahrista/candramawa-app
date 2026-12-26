<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import BrandLogo from '../../Components/BrandLogo.vue';
import Breadcrumb from '../../Components/Breadcrumb.vue';
import ProfileTab from '../../Components/Brand/ProfileTab.vue';
import TeamTab from '../../Components/Brand/TeamTab.vue';
import PillarsTab from '../../Components/Brand/PillarsTab.vue';
import KnowledgeList from '../../Components/Brand/KnowledgeList.vue';
import ProductList from '../../Components/Brand/ProductList.vue';
import AssetsTab from '../../Components/Brand/AssetsTab.vue';
import SettingsTab from '../../Components/Brand/SettingsTab.vue';

const props = defineProps({
    brand: Object,
    tab: String,
    abilities: Object,
    roles: Array,
    team: Object,
    users: Array,
    pillars: Array,
    knowledge: Array,
    products: Array,
    assets: Array,
    platforms: Object,
    stats: Object,
    storage: { type: Object, default: null },
});

const sectionTitles = {
    overview: 'Profile',
    profile: 'Profile',
    knowledge: 'Knowledge Base',
    products: 'Product & Services',
    pillars: 'Content Pilar',
    settings: 'Setting',
    team: 'Setting',
    assets: 'Setting',
};

const activeTab = computed(() => {
    if (props.tab === 'overview') return 'profile';
    if (props.tab === 'team' || props.tab === 'assets') return 'settings';
    return props.tab || 'profile';
});

const sectionTitle = computed(() => sectionTitles[props.tab] || 'Profile');
</script>

<template>
    <Head :title="`${sectionTitle} — ${brand.name}`" />
    <AppLayout>
        <Breadcrumb :items="[{ label: brand.name, href: '/' }, { label: sectionTitle }]" />

        <div class="rounded-2xl border border-line bg-surface p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
                <div class="flex min-w-0 items-center gap-3.5">
                    <BrandLogo :name="brand.name" :url="brand.logo_url" :color="brand.color" :size="44" />
                    <div class="min-w-0">
                        <h1 class="truncate text-lg font-bold">{{ sectionTitle }}</h1>
                        <p class="truncate text-xs text-stone-text">{{ brand.name }} · {{ brand.agency || 'Direct Brand' }}</p>
                    </div>
                </div>
            </div>
            <ProfileTab v-if="activeTab === 'profile'" :brand="brand" :can-edit="abilities.update" />
            <PillarsTab v-else-if="activeTab === 'pillars'" :brand="brand" :pillars="pillars" :can-manage="abilities.manageAssets" />
            <KnowledgeList v-else-if="activeTab === 'knowledge'" :brand="brand" :items="knowledge" :can-manage="abilities.manageAssets" />
            <ProductList v-else-if="activeTab === 'products'" :brand="brand" :items="products" :can-manage="abilities.manageAssets" />
            <div v-else-if="activeTab === 'settings'" class="space-y-6">
                <section class="space-y-3">
                    <div>
                        <h2 class="text-base font-semibold">Team</h2>
                        <p class="text-xs text-stone-text">Atur anggota tim yang memiliki akses ke brand ini berdasarkan perannya.</p>
                    </div>
                    <TeamTab :key="'team'" :brand="brand" :roles="roles" :team="team" :users="users" :can-edit="abilities.update" />
                </section>

                <section class="space-y-3 border-t border-line pt-6">
                    <div>
                        <h2 class="text-base font-semibold">Digital Asset ({{ assets.length }})</h2>
                        <p class="text-xs text-stone-text">Akun media sosial dan aset digital milik brand.</p>
                    </div>
                    <AssetsTab :brand="brand" :assets="assets" :platforms="platforms" :can-manage="abilities.manageAssets" />
                </section>

                <section v-if="abilities.update || abilities.manageStorage || abilities.delete" class="border-t border-line pt-6">
                    <SettingsTab :brand="brand" :storage="storage" :can-delete="abilities.delete" />
                </section>
            </div>
        </div>
    </AppLayout>
</template>
