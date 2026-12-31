<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Avatar from '../Components/Avatar.vue';
import BrandLogo from '../Components/BrandLogo.vue';
import Icon from '../Components/Icon.vue';
import CommandPalette from '../Components/CommandPalette.vue';
import { applyUserAppearance, BG_PRESETS, resolveTheme } from '../lib/userAppearance';

const page = usePage();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const locked = computed(() => user.value?.must_change_password);

const drawer = ref(false);
const menuOpen = ref(false);
const createOpen = ref(false);
const paletteOpen = ref(false);
const menuRoot = ref(null);
const createRoot = ref(null);
const brandRoot = ref(null);
const bellRoot = ref(null);
const wsSearchInput = ref(null);
const brandOpen = ref(false);
const bellOpen = ref(false);
const wsSearch = ref('');

const navBrands = computed(() => page.props.navBrands || []);
const navAgencies = computed(() => page.props.navAgencies || []);
const workspace = computed(() => page.props.workspace);
const activeBrand = computed(() => page.props.activeBrand);
const activeAgency = computed(() => page.props.activeAgency);

const wsCrumb = computed(() => {
    if (workspace.value?.type === 'agency') return 'All workspaces › Agency';
    if (workspace.value?.type === 'brand') {
        const b = navBrands.value.find((x) => x.id === workspace.value.id);
        return b?.agency ? `All workspaces › ${b.agency}` : 'All workspaces › Direct Brand';
    }
    return 'Scope › Global Overview';
});
const wsName = computed(() => workspace.value?.name || 'All Workspaces');

const filteredAgencies = computed(() => {
    const q = wsSearch.value.trim().toLowerCase();
    return q ? navAgencies.value.filter((a) => a.name.toLowerCase().includes(q)) : navAgencies.value;
});
const filteredBrands = computed(() => {
    const q = wsSearch.value.trim().toLowerCase();
    return q
        ? navBrands.value.filter((b) => `${b.name} ${b.agency || 'Direct Brand'}`.toLowerCase().includes(q))
        : navBrands.value;
});
const showAllOption = computed(() => {
    const q = wsSearch.value.trim().toLowerCase();
    return !q || 'all workspaces global overview'.includes(q);
});

const toggleBrandMenu = async () => {
    brandOpen.value = !brandOpen.value;
    createOpen.value = bellOpen.value = menuOpen.value = false;
    if (brandOpen.value) {
        wsSearch.value = '';
        await nextTick();
        wsSearchInput.value?.focus();
    }
};
const pick = (type, id = null) => {
    brandOpen.value = false;
    router.post('/workspace', { type, id }, { preserveScroll: true });
};
const isPicked = (type, id) => (type === 'all' ? !workspace.value : workspace.value?.type === type && workspace.value?.id === id);
const notifCount = computed(() => (page.props.pendingRegistrations || 0) + (page.props.notifications?.unread || 0));

// Per-user Appearance (theme, accent, personal wallpaper, overlay, blur, glass)
const activeAppearance = ref(page.props.userAppearance || {
    theme: 'dark',
    accent: null,
    bg_type: 'none',
    bg_preset: null,
    bg_overlay: 65,
    bg_blur: 0,
    glass: false,
    header_opacity: 100,
    sidebar_opacity: 100,
    card_opacity: 100,
    background_url: null,
});
const isDark = computed(() => resolveTheme(activeAppearance.value?.theme) !== 'light');

const bgActive = computed(() => activeAppearance.value?.bg_type && activeAppearance.value.bg_type !== 'none');
const bgMediaStyle = computed(() => {
    const prefs = activeAppearance.value;
    if (!prefs || prefs.bg_type === 'none') return {};
    const blur = prefs.bg_blur ? `blur(${prefs.bg_blur}px)` : 'none';
    if (prefs.bg_type === 'image' && prefs.background_url) {
        return { backgroundImage: `url(${prefs.background_url})`, filter: blur };
    }
    const preset = BG_PRESETS.find((p) => p.key === prefs.bg_preset) || BG_PRESETS[0];
    return { backgroundImage: isDark.value ? preset.dark : preset.light, filter: blur };
});
const bgOverlayStyle = computed(() => {
    const alpha = Math.max(0, Math.min(90, Number(activeAppearance.value?.bg_overlay ?? 65))) / 100;
    return { backgroundColor: isDark.value ? `rgba(9, 9, 11, ${alpha})` : `rgba(244, 245, 247, ${alpha})` };
});

const toggleTheme = () => {
    const nextTheme = isDark.value ? 'light' : 'dark';
    const next = { ...activeAppearance.value, theme: nextTheme };
    activeAppearance.value = next;
    applyUserAppearance(next);
    router.put('/profile/appearance', {
        theme: nextTheme,
        accent: next.accent,
        bg_type: next.bg_type,
        bg_preset: next.bg_preset,
        bg_overlay: next.bg_overlay,
        bg_blur: next.bg_blur,
        glass: Boolean(next.glass),
        header_opacity: next.header_opacity ?? 100,
        sidebar_opacity: next.sidebar_opacity ?? 100,
        card_opacity: next.card_opacity ?? 100,
    }, { preserveScroll: true, preserveState: true });
};

const onAppearancePreview = (e) => {
    if (e.detail) activeAppearance.value = { ...activeAppearance.value, ...e.detail };
};

watch(
    () => page.props.userAppearance,
    (val) => {
        if (val) {
            activeAppearance.value = val;
            applyUserAppearance(val);
        }
    },
    { immediate: true, deep: true },
);

// Sidebar yang diciutkan (desktop) dan grup menu yang dilipat diingat di perangkat.
const collapsed = ref(false);
const folded = reactive({});
const subOpen = reactive({ add_strategy: false, add: false });
const store = (key, value) => {
    try { localStorage.setItem(key, value); } catch (e) { /* ignore */ }
};
const toggleCollapsed = () => {
    collapsed.value = !collapsed.value;
    hideTooltip();
    closeAddFlyout();
    if (collapsed.value) document.documentElement.dataset.sidebar = 'collapsed';
    else delete document.documentElement.dataset.sidebar;
    store('candra.sidebar', collapsed.value ? 'collapsed' : 'open');
};

const rawGroups = computed(() => {
    if (locked.value) return [];
    const groups = [
        { key: 'main', title: null, items: [{ label: 'Dashboard', href: '/', icon: 'dashboard', match: '/' }] },
    ];

    groups.push(
        {
            key: 'content',
            title: 'Creative',
            items: [
                {
                    key: 'add',
                    label: 'Add',
                    icon: 'plus',
                    active: (p) => p === '/content-plans/create',
                    children: [
                        { label: 'Social Content', href: '/content-plans/create?category=social', dot: 'bg-orange-400', icon: 'content', active: (p, q) => p === '/content-plans/create' && (!q.get('category') || q.get('category') === 'social') },
                        { label: 'Flyer & Banner', href: '/content-plans/create?category=flyer_banner', dot: 'bg-sky-400', icon: 'content', active: (p, q) => p === '/content-plans/create' && q.get('category') === 'flyer_banner' },
                        { label: 'Other', href: '/content-plans/create?category=other', dot: 'bg-emerald-400', icon: 'content', active: (p, q) => p === '/content-plans/create' && q.get('category') === 'other' },
                    ],
                },
                { label: 'Tasks', href: '/tasks', icon: 'tasks', match: '/tasks', badge: page.props.taskCount || 0 },
                { label: 'All Content', href: '/content-plans', icon: 'list', active: (p) => p === '/content-plans' || /^\/content-plans\/\d+/.test(p) },
            ],
        },
        {
            key: 'report',
            title: 'Report',
            items: [
                { label: 'Content Report', href: '/reports/content', icon: 'chart', match: '/reports/content' },
                { label: 'Team Performance', href: '/reports/team', icon: 'users', match: '/reports/team' },
            ],
        },
    );

    if (activeBrand.value) {
        const id = activeBrand.value.id;
        const base = `/brands/${id}`;
        groups.push({
            key: 'workspace',
            title: 'Manage',
            items: [
                { label: 'Brand Profile', href: `${base}?tab=profile`, icon: 'user', active: (p, q) => (p === base && (!q.get('tab') || q.get('tab') === 'profile' || q.get('tab') === 'overview')) || p === `${base}/edit` },
                { label: 'Knowledge Base', href: `${base}?tab=knowledge`, icon: 'book', active: (p, q) => (p === base && q.get('tab') === 'knowledge') || p.startsWith(`${base}/knowledge`) },
                { label: 'Product & Services', href: `${base}?tab=products`, icon: 'box', active: (p, q) => (p === base && q.get('tab') === 'products') || p.startsWith(`${base}/products`) },
                { label: 'Content Pilar', href: `${base}?tab=pillars`, icon: 'layers', active: (p, q) => p === base && q.get('tab') === 'pillars' },
                { label: 'Setting', href: `${base}?tab=settings`, icon: 'settings', active: (p, q) => p === base && ['settings', 'team', 'assets'].includes(q.get('tab') || '') },
            ],
        });
    } else if (activeAgency.value) {
        const id = activeAgency.value.id;
        const base = `/agencies/${id}`;
        groups.push({
            key: 'workspace',
            title: 'Manage',
            items: [
                { label: 'Agency Profile', href: `${base}?tab=profile`, icon: 'user', active: (p, q) => (p === base && (!q.get('tab') || q.get('tab') === 'profile')) || p === `${base}/edit` },
                { label: 'Brands', href: '/brands', icon: 'brands', match: '/brands' },
                { label: 'Setting', href: `${base}?tab=settings`, icon: 'settings', active: (p, q) => p === base && q.get('tab') === 'settings' },
            ],
        });
    }

    if (user.value.is_superadmin) {
        groups.push({
            key: 'strategy',
            title: 'Plan & Strategy',
            items: [
                {
                    key: 'add_strategy',
                    label: 'Add',
                    icon: 'plus',
                    active: (p) => p === '/strategy-decks/create' || p === '/ideas/create',
                    children: [
                        { label: 'Plan & Strategy', href: '/strategy-decks/create', dot: 'bg-violet-400', icon: 'slides', active: (p) => p === '/strategy-decks/create' },
                        { label: 'Idea', href: '/ideas/create', dot: 'bg-amber-400', icon: 'bulb', active: (p) => p === '/ideas/create' },
                    ],
                },
                { label: 'All Plan & Strategy', href: '/strategy-decks', icon: 'slides', active: (p) => p === '/strategy-decks' || /^\/strategy-decks\/\d+/.test(p) },
                { label: 'All Idea', href: '/ideas', icon: 'bulb', active: (p) => p === '/ideas' || /^\/ideas\/\d+/.test(p) },
            ],
        });
    }

    const can = (needs) => (needs === 'superadmin' ? user.value.is_superadmin : user.value.permissions.includes(needs));
    const system = [
        { label: 'Branding & General', href: '/settings/general', icon: 'sliders', match: '/settings/general', needs: 'settings.manage' },
        { label: 'Content Types', href: '/settings/content-types', icon: 'sliders', match: '/settings/content-types', needs: 'settings.manage' },
        { label: 'Email', href: '/settings/email', icon: 'mail', match: '/settings/email', needs: 'settings.manage' },
        { label: 'Media Storage', href: '/settings/media', icon: 'image', match: '/settings/media', needs: 'settings.manage' },
        { label: 'User Management', href: '/users', icon: 'users', match: '/users', needs: 'users.manage', badge: page.props.pendingRegistrations || 0 },
        { label: 'Roles', href: '/settings/roles', icon: 'shield', match: '/settings/roles', needs: 'superadmin' },
        { label: 'Activity Log', href: '/settings/activity', icon: 'activity', match: '/settings/activity', needs: 'activity.view' },
    ].filter((i) => can(i.needs));
    if (system.length) groups.push({ key: 'system', title: 'System', items: system });
    return groups;
});

const parseUrl = () => {
    const [path, qs = ''] = page.url.split('?');
    return { path, params: new URLSearchParams(qs) };
};

const isActive = (item) => {
    const { path, params } = parseUrl();
    if (item.children) return item.children.some(isActive) || Boolean(item.active?.(path, params));
    if (item.active) return item.active(path, params);
    if (item.match === '/') return path === '/';
    return [item.match, item.also].filter(Boolean).some((m) => path === m || path.startsWith(m + '/'));
};

// Collapsed rail hover tooltip & Add flyout
const tooltip = reactive({ show: false, label: '', icon: 'grid', badge: 0, active: false, left: 0, top: 0 });
const addFlyout = reactive({ show: false, key: '', groupTitle: '', items: [], left: 0, top: 0 });
const addBtnRefs = reactive({});
const addFlyoutEl = ref(null);
let flyoutTimer = null;

const showTooltip = (e, item) => {
    if (!collapsed.value) return;
    closeAddFlyout();
    const rect = e.currentTarget.getBoundingClientRect();
    tooltip.label = item.label;
    tooltip.icon = item.icon || 'grid';
    tooltip.badge = item.badge || 0;
    tooltip.active = Boolean(item.active);
    tooltip.left = Math.round(rect.right + 10);
    tooltip.top = Math.round(rect.top + rect.height / 2);
    tooltip.show = true;
};
const hideTooltip = () => { tooltip.show = false; };

const openAddFlyout = (e, item, groupTitle) => {
    if (!collapsed.value) return;
    clearTimeout(flyoutTimer);
    hideTooltip();
    const rect = (e?.currentTarget || addBtnRefs[item.key])?.getBoundingClientRect();
    if (!rect) return;
    addFlyout.key = item.key;
    addFlyout.groupTitle = groupTitle || 'Add';
    addFlyout.items = item.children || [];
    addFlyout.left = Math.round(rect.right + 10);
    addFlyout.top = Math.max(68, Math.round(rect.top));
    addFlyout.show = true;
};
const closeAddFlyout = () => {
    clearTimeout(flyoutTimer);
    addFlyout.show = false;
};
const scheduleCloseFlyout = () => {
    clearTimeout(flyoutTimer);
    flyoutTimer = setTimeout(() => { addFlyout.show = false; }, 180);
};
const cancelCloseFlyout = () => clearTimeout(flyoutTimer);

const isSubOpen = (item) => !collapsed.value && Boolean(subOpen[item.key]);
const toggleSub = (item, groupTitle, e) => {
    if (collapsed.value) {
        if (addFlyout.show && addFlyout.key === item.key) closeAddFlyout();
        else openAddFlyout(e, item, groupTitle);
        return;
    }
    subOpen[item.key] = !isSubOpen(item);
    store('candra.nav.sub.v2', JSON.stringify({ ...subOpen }));
};

const groups = computed(() =>
    rawGroups.value.map((g) => ({ ...g, current: g.items.some(isActive) })),
);
const isFolded = (g) => !!folded[g.key];
const toggleGroup = (g) => {
    folded[g.key] = !folded[g.key];
    store('candra.nav', JSON.stringify({ ...folded }));
};

const createGroups = computed(() => [
    {
        title: 'Creative',
        items: rawGroups.value.find((g) => g.key === 'content')?.items.find((i) => i.key === 'add')?.children ?? [],
    },
    {
        title: 'Plan & Strategy',
        items: rawGroups.value.find((g) => g.key === 'strategy')?.items.find((i) => i.key === 'add_strategy')?.children ?? [],
    },
].filter((g) => g.items.length));

const palette = computed(() =>
    groups.value.flatMap((g) => g.items.map((i) => ({ label: i.label, href: i.href, icon: i.icon, group: g.title }))),
);

const logout = () => router.post('/logout');

const closeOnOutside = (e) => {
    if (menuRoot.value && !menuRoot.value.contains(e.target)) menuOpen.value = false;
    if (createRoot.value && !createRoot.value.contains(e.target)) createOpen.value = false;
    if (brandRoot.value && !brandRoot.value.contains(e.target)) brandOpen.value = false;
    if (bellRoot.value && !bellRoot.value.contains(e.target)) bellOpen.value = false;
    if (addFlyout.show && !addFlyoutEl.value?.contains(e.target) && !Object.values(addBtnRefs).some((el) => el?.contains?.(e.target))) closeAddFlyout();
};
const onEsc = (e) => {
    if (e.key === 'Escape') {
        menuOpen.value = createOpen.value = brandOpen.value = bellOpen.value = false;
        drawer.value = false;
        hideTooltip();
        closeAddFlyout();
    }
};
let removeNav;
onMounted(() => {
    collapsed.value = document.documentElement.dataset.sidebar === 'collapsed';
    if (page.props.userAppearance) applyUserAppearance(page.props.userAppearance);
    try { Object.assign(folded, JSON.parse(localStorage.getItem('candra.nav') || '{}')); } catch (e) { /* ignore */ }
    try { Object.assign(subOpen, JSON.parse(localStorage.getItem('candra.nav.sub.v2') || '{}')); } catch (e) { /* ignore */ }
    document.addEventListener('click', closeOnOutside);
    document.addEventListener('keydown', onEsc);
    window.addEventListener('candra:appearance-preview', onAppearancePreview);
    removeNav = router.on('navigate', () => {
        drawer.value = false;
        menuOpen.value = createOpen.value = brandOpen.value = bellOpen.value = false;
        hideTooltip();
        closeAddFlyout();
    });
});
onBeforeUnmount(() => {
    document.removeEventListener('click', closeOnOutside);
    document.removeEventListener('keydown', onEsc);
    window.removeEventListener('candra:appearance-preview', onAppearancePreview);
    removeNav?.();
});
</script>

<template>
    <div v-if="bgActive" class="user-bg-layer" aria-hidden="true">
        <div class="user-bg-media" :style="bgMediaStyle" />
        <div class="user-bg-overlay" :style="bgOverlayStyle" />
    </div>

    <div class="shell" :data-drawer="drawer ? '' : null">
        <header class="topbar">
            <button type="button" class="topbar-burger" aria-label="Open menu" :aria-expanded="drawer" @click="drawer = true">
                <Icon name="menu" />
            </button>

            <Link href="/" class="topbar-brand" :data-logo="page.props.logoUrl ? '' : null">
                <span class="shell-mark" aria-hidden="true">{{ (page.props.appName || 'C')[0].toUpperCase() }}</span>
                <img v-if="page.props.logoUrl" :src="page.props.logoUrl" :alt="page.props.appName" class="shell-logo" />
                <span v-else class="topbar-brand-name">{{ page.props.appName }}</span>
            </Link>

            <div v-if="!locked" ref="brandRoot" class="brand-switch">
                <button type="button" class="ws-trigger" aria-haspopup="listbox" :aria-expanded="brandOpen" @click="toggleBrandMenu">
                    <span class="min-w-0">
                        <span class="ws-crumb">{{ wsCrumb }}</span>
                        <span class="flex items-center gap-1">
                            <span class="ws-name">{{ wsName }}</span>
                            <Icon name="chev" class="h-3.5 w-3.5 shrink-0 text-stone-text transition-transform" :class="brandOpen ? 'rotate-180' : ''" />
                        </span>
                    </span>
                </button>
                <div v-if="brandOpen" class="account-menu ws-menu" role="listbox">
                    <div class="px-1 pb-1.5">
                        <input
                            ref="wsSearchInput"
                            v-model="wsSearch"
                            type="search"
                            placeholder="Cari workspace atau brand…"
                            class="w-full rounded-lg border border-line bg-mist px-2.5 py-1.5 text-xs text-ink outline-none focus:border-indigo-500"
                        />
                    </div>
                    <div class="ws-menu-list">
                        <button v-if="showAllOption" type="button" class="account-item w-full text-xs" role="option" :aria-selected="isPicked('all')" @click="pick('all')">
                            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-md bg-indigo-50 text-xs font-bold text-indigo-500">✦</span>
                            <span class="flex-1 font-medium">All Workspaces</span>
                            <span v-if="isPicked('all')" class="text-xs font-bold text-indigo-500">✓</span>
                        </button>
                        <template v-if="filteredAgencies.length">
                            <div v-if="showAllOption" class="brand-menu-sep" />
                            <div class="px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-stone-text">Agencies</div>
                            <button v-for="a in filteredAgencies" :key="'a' + a.id" type="button" role="option" class="account-item w-full text-xs" :aria-selected="isPicked('agency', a.id)" @click="pick('agency', a.id)">
                                <BrandLogo :name="a.name" :url="a.logo_url" :color="a.color" :size="24" />
                                <span class="flex-1 truncate font-medium">{{ a.name }}</span>
                                <span class="text-[11px] text-stone-text">{{ a.brands_count }}</span>
                                <span v-if="isPicked('agency', a.id)" class="text-xs font-bold text-indigo-500">✓</span>
                            </button>
                        </template>
                        <template v-if="filteredBrands.length">
                            <div v-if="showAllOption || filteredAgencies.length" class="brand-menu-sep" />
                            <div class="px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-stone-text">Brands ({{ filteredBrands.length }})</div>
                            <button v-for="b in filteredBrands" :key="'b' + b.id" type="button" role="option" class="account-item w-full text-xs" :aria-selected="isPicked('brand', b.id)" @click="pick('brand', b.id)">
                                <BrandLogo :name="b.name" :url="b.logo_url" :color="b.color" :size="24" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium">{{ b.name }}</span>
                                    <span class="block truncate text-[11px] text-stone-text">{{ b.agency || 'Direct Brand' }}</span>
                                </span>
                                <span class="text-[11px] text-stone-text">{{ b.plans_count }}</span>
                                <span v-if="isPicked('brand', b.id)" class="text-xs font-bold text-indigo-500">✓</span>
                            </button>
                        </template>
                        <p v-if="!showAllOption && !filteredAgencies.length && !filteredBrands.length" class="py-4 text-center text-xs text-stone-text">Workspace tidak ditemukan.</p>
                    </div>
                    <div v-if="user.is_superadmin" class="ws-menu-footer">
                        <Link href="/agencies/create" class="flex items-center justify-center rounded-lg border border-line bg-mist px-2 py-1.5 text-xs font-medium text-ink hover:bg-row-hover" @click="brandOpen = false">+ Create Agency</Link>
                        <Link href="/brands/create" class="flex items-center justify-center rounded-lg bg-indigo-500 px-2 py-1.5 text-xs font-semibold text-white hover:brightness-110" @click="brandOpen = false">+ Create Brand</Link>
                    </div>
                </div>
            </div>

            <span class="topbar-spacer" />

            <button v-if="!locked" type="button" class="topbar-search" aria-haspopup="dialog" @click="paletteOpen = true">
                <Icon name="search" />
                <span class="topbar-search-text">Find pages…</span>
                <kbd class="kbd" aria-hidden="true">Ctrl K</kbd>
            </button>

            <div v-if="!locked" ref="createRoot" class="account">
                <button type="button" class="topbar-create" aria-haspopup="menu" :aria-expanded="createOpen" @click="createOpen = !createOpen">
                    <Icon name="plus" class="h-4 w-4" />
                    <span class="hidden sm:inline">Create</span>
                    <Icon name="chev" class="topbar-create-chev h-3 w-3 opacity-80" />
                </button>
                <div v-if="createOpen" class="account-menu" role="menu">
                    <template v-for="(cg, idx) in createGroups" :key="cg.title">
                        <div v-if="idx > 0" class="brand-menu-sep" />
                        <div class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-stone-text">{{ cg.title }}</div>
                        <Link
                            v-for="c in cg.items"
                            :key="c.href"
                            :href="c.href"
                            role="menuitem"
                            class="account-item text-xs"
                            @click="createOpen = false"
                        >
                            <span class="h-2 w-2 rounded-full" :class="c.dot" />
                            <span>{{ c.label }}</span>
                        </Link>
                    </template>
                </div>
            </div>

            <div v-if="!locked" ref="bellRoot" class="account">
                <button type="button" class="topbar-icon" aria-label="Notifications" aria-haspopup="menu" :aria-expanded="bellOpen" @click="bellOpen = !bellOpen">
                    <Icon name="bell" />
                    <span v-if="notifCount" class="topbar-dot">{{ notifCount }}</span>
                </button>
                <div v-if="bellOpen" class="account-menu" role="menu">
                    <div class="account-who"><b>Notifications</b></div>
                    <Link v-if="page.props.pendingRegistrations" href="/users" role="menuitem" class="account-item">
                        <Icon name="users" /><span><b>{{ page.props.pendingRegistrations }}</b> registration{{ page.props.pendingRegistrations === 1 ? '' : 's' }} waiting for approval</span>
                    </Link>
                    <Link v-for="n in page.props.notifications?.items ?? []" :key="n.id" :href="`/notifications/${n.id}`" role="menuitem" class="account-item !items-start" :class="n.read ? 'opacity-60' : ''">
                        <Icon name="bell" /><span class="min-w-0 whitespace-normal">
                            <b v-if="!n.read" class="mr-1 inline-block h-2 w-2 rounded-full bg-indigo-600 align-middle" />{{ n.text }}
                            <span v-if="n.comment" class="block break-words text-xs opacity-80">“{{ n.comment }}”</span>
                            <span class="block text-xs opacity-60">{{ n.ago }}</span>
                        </span>
                    </Link>
                    <button v-if="page.props.notifications?.unread" type="button" class="account-item" @click="router.post('/notifications/read-all', {}, { preserveScroll: true })">Mark all as read</button>
                    <p v-if="!notifCount && !(page.props.notifications?.items ?? []).length" class="px-3 py-3 text-sm text-stone-text">You're all caught up.</p>
                </div>
            </div>

            <button type="button" class="topbar-icon" :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'" :title="isDark ? 'Light mode' : 'Dark mode'" @click="toggleTheme">
                <Icon :name="isDark ? 'sun' : 'moon'" />
            </button>

            <div ref="menuRoot" class="account">
                <button type="button" class="account-button" aria-haspopup="menu" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">
                    <span class="account-hello">{{ user.name }}</span>
                    <Avatar :name="user.name" :url="user.avatar_url" :size="32" />
                </button>

                <div v-if="menuOpen" class="account-menu" role="menu">
                    <div class="account-who">
                        <Avatar :name="user.name" :url="user.avatar_url" :size="40" />
                        <div class="min-w-0">
                            <b class="truncate">{{ user.name }}</b>
                            <span>{{ user.role_name }} · {{ user.job_title || '@' + user.username }}</span>
                        </div>
                    </div>
                    <Link href="/profile" role="menuitem" class="account-item"><Icon name="user" />Account profile</Link>
                    <Link href="/profile/appearance" role="menuitem" class="account-item"><Icon name="palette" />Appearance</Link>
                    <button type="button" role="menuitem" class="account-item is-danger" @click="logout"><Icon name="out" />Log out</button>
                </div>
            </div>
        </header>

        <aside class="shell-side" aria-label="Menu">
            <nav class="shell-nav" @scroll="hideTooltip(); closeAddFlyout()">
                <div v-for="g in groups" :key="g.key" class="nav-group" :data-collapsed="g.title && isFolded(g) ? 'true' : 'false'">
                    <button v-if="g.title" type="button" class="nav-group-btn" :aria-expanded="!isFolded(g)" @click="toggleGroup(g)">
                        <span class="shell-label">{{ g.title }}</span>
                        <Icon name="chev" class="nav-group-chev" />
                    </button>
                    <div class="nav-items">
                        <template v-for="item in g.items" :key="item.href ?? item.key">
                            <template v-if="item.children">
                                <button
                                    :ref="(el) => { if (el) addBtnRefs[item.key] = el }"
                                    type="button"
                                    class="nav-sub-btn"
                                    :aria-label="item.label"
                                    :data-active="isActive(item) ? 'true' : null"
                                    :aria-expanded="collapsed ? (addFlyout.show && addFlyout.key === item.key) : isSubOpen(item)"
                                    @click="toggleSub(item, g.title, $event)"
                                    @mouseenter="openAddFlyout($event, item, g.title)"
                                    @mouseleave="scheduleCloseFlyout"
                                    @focus="openAddFlyout($event, item, g.title)"
                                >
                                    <Icon :name="item.icon" />
                                    <span class="shell-label">{{ item.label }}</span>
                                    <Icon name="chev" class="nav-sub-chev" />
                                </button>
                                <div v-show="!collapsed && isSubOpen(item)" class="nav-sub">
                                    <Link
                                        v-for="child in item.children"
                                        :key="child.href"
                                        :href="child.href"
                                        class="nav-sub-item"
                                        :aria-current="isActive(child) ? 'page' : null"
                                    >
                                        <span>{{ child.label }}</span>
                                    </Link>
                                </div>
                            </template>
                            <Link
                                v-else
                                :href="item.href"
                                class="nav-item"
                                :aria-label="item.label"
                                :aria-current="isActive(item) ? 'page' : null"
                                @mouseenter="showTooltip($event, { label: item.label, icon: item.icon, badge: item.badge, active: isActive(item) })"
                                @mouseleave="hideTooltip"
                                @focus="showTooltip($event, { label: item.label, icon: item.icon, badge: item.badge, active: isActive(item) })"
                                @blur="hideTooltip"
                            >
                                <Icon :name="item.icon" />
                                <span class="shell-label">{{ item.label }}</span>
                                <span v-if="item.badge" class="nav-count">{{ item.badge }}</span>
                            </Link>
                        </template>
                    </div>
                </div>
            </nav>

            <button
                type="button"
                class="shell-collapse"
                aria-label="Collapse or expand menu"
                :aria-pressed="collapsed"
                @click="toggleCollapsed"
                @mouseenter="showTooltip($event, { label: 'Expand menu', icon: 'chevRight', badge: 0, active: false })"
                @mouseleave="hideTooltip"
                @focus="showTooltip($event, { label: 'Expand menu', icon: 'chevRight', badge: 0, active: false })"
                @blur="hideTooltip"
            >
                <Icon name="chev" style="transform: rotate(90deg)" />
                <span class="shell-label">Collapse menu</span>
            </button>
        </aside>

        <div v-if="tooltip.show && collapsed" class="rail-tooltip" role="tooltip" :style="{ left: tooltip.left + 'px', top: tooltip.top + 'px', transform: 'translateY(-50%)' }">
            <span class="grid h-6 w-6 place-items-center rounded-lg" :class="tooltip.active ? 'bg-indigo-50 text-indigo-500' : 'bg-mist text-stone-text'">
                <Icon :name="tooltip.icon" class="h-3.5 w-3.5" />
            </span>
            <span class="font-semibold" :class="tooltip.active ? 'text-indigo-500' : ''">{{ tooltip.label }}</span>
            <span v-if="tooltip.badge" class="rounded-full bg-indigo-500 px-1.5 py-0.5 text-[11px] font-semibold text-white">{{ tooltip.badge }}</span>
        </div>

        <div
            v-if="addFlyout.show && collapsed"
            ref="addFlyoutEl"
            class="rail-flyout"
            :style="{ left: addFlyout.left + 'px', top: addFlyout.top + 'px' }"
            @mouseenter="cancelCloseFlyout"
            @mouseleave="scheduleCloseFlyout"
        >
            <div class="mb-1 flex items-center justify-between border-b border-line-soft px-2.5 py-1.5">
                <span class="flex items-center gap-1.5 text-xs font-semibold"><Icon name="plus" class="h-3.5 w-3.5" /> Add</span>
                <span class="text-[11px] uppercase tracking-wide text-stone-text">{{ addFlyout.groupTitle }}</span>
            </div>
            <div class="space-y-0.5">
                <Link
                    v-for="c in addFlyout.items"
                    :key="c.href"
                    :href="c.href"
                    class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs hover:bg-mist"
                    :class="isActive(c) ? 'bg-indigo-50 font-semibold text-indigo-500' : 'text-ink'"
                    @click="closeAddFlyout"
                >
                    <span class="h-2 w-2 shrink-0 rounded-full" :class="c.dot" />
                    <span>{{ c.label }}</span>
                </Link>
            </div>
        </div>

        <div v-if="drawer" class="shell-scrim" @click="drawer = false" />

        <div class="shell-main">
            <main id="content" class="shell-content">
                <div class="page">
                    <div v-if="flash" class="rounded-lg border border-line bg-surface px-4 py-3 text-sm shadow-sm" style="border-left: 4px solid #2e7d32">{{ flash }}</div>
                    <div v-if="flashError" class="rounded-lg border border-line bg-surface px-4 py-3 text-sm shadow-sm" style="border-left: 4px solid #c62828" role="alert">{{ flashError }}</div>
                    <slot />
                </div>
            </main>

            <footer class="shell-footer">Candramawa App v{{ page.props.appVersion }} Creative Planner</footer>
        </div>

        <CommandPalette v-model="paletteOpen" :entries="palette" />
    </div>
</template>
