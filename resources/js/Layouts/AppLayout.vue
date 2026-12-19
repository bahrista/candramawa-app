<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Avatar from '../Components/Avatar.vue';
import Icon from '../Components/Icon.vue';
import CommandPalette from '../Components/CommandPalette.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const locked = computed(() => user.value?.must_change_password);

const drawer = ref(false);
const menuOpen = ref(false);
const paletteOpen = ref(false);
const menuRoot = ref(null);
const brandRoot = ref(null);
const bellRoot = ref(null);
const brandOpen = ref(false);
const bellOpen = ref(false);

const navBrands = computed(() => page.props.navBrands || []);
// Workspace dari header: semua, satu agency, atau satu brand. Daftar di bawahnya hanya menampilkan pilihan itu.
const navAgencies = computed(() => page.props.navAgencies || []);
const workspace = computed(() => page.props.workspace);
const pick = (type, id = null) => {
    brandOpen.value = false;
    router.post('/workspace', { type, id }, { preserveScroll: true });
};
const isPicked = (type, id) => workspace.value?.type === type && workspace.value?.id === id;
const notifCount = computed(() => (page.props.pendingRegistrations || 0) + (page.props.notifications?.unread || 0));

// Sidebar yang diciutkan (desktop) dan grup menu yang dilipat diingat di perangkat.
const collapsed = ref(false);
const folded = reactive({});
const store = (key, value) => {
    try { localStorage.setItem(key, value); } catch (e) { /* ignore */ }
};
const toggleCollapsed = () => {
    collapsed.value = !collapsed.value;
    if (collapsed.value) document.documentElement.dataset.sidebar = 'collapsed';
    else delete document.documentElement.dataset.sidebar;
    store('candra.sidebar', collapsed.value ? 'collapsed' : 'open');
};

const rawGroups = computed(() => {
    if (locked.value) return [];
    const groups = [
        { key: 'main', title: null, items: [{ label: 'Dashboard', href: '/', icon: 'dashboard', match: '/' }] },
        { key: 'workspace', title: 'Manage', items: [{ label: 'Brands', href: '/brands', icon: 'brands', match: '/brands' }] },
        {
            key: 'content',
            title: 'Content Plan',
            items: [
                { label: 'Tasks', href: '/tasks', icon: 'tasks', match: '/tasks', badge: page.props.taskCount || 0 },
                { label: 'Add Content Plan', href: '/content-plans/create', icon: 'content', active: (u) => u === '/content-plans/create' },
                { label: 'All Content', href: '/content-plans', icon: 'list', active: (u) => u === '/content-plans' || /^\/content-plans\/\d+/.test(u) },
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
    ];
    if (user.value.is_superadmin) groups[1].items.push({ label: 'Agencies', href: '/agencies', icon: 'brands', match: '/agencies' });
    // Every settings page is its own item in the System group (what the person may open depends on the role).
    const can = (needs) => (needs === 'superadmin' ? user.value.is_superadmin : user.value.permissions.includes(needs));
    const system = [
        { label: 'Branding & General', href: '/settings/general', icon: 'sliders', match: '/settings/general', needs: 'settings.manage' },
        { label: 'Content Types', href: '/settings/content-types', icon: 'sliders', match: '/settings/content-types', needs: 'settings.manage' },
        { label: 'Email', href: '/settings/email', icon: 'mail', match: '/settings/email', needs: 'settings.manage' },
        { label: 'Media Storage', href: '/settings/media', icon: 'image', match: '/settings/media', needs: 'settings.manage' },
        { label: 'User Management', href: '/users', icon: 'users', match: '/users', needs: 'users.manage', badge: page.props.pendingRegistrations || 0 },
        { label: 'Roles', href: '/settings/roles', icon: 'shield', match: '/settings/roles', needs: 'superadmin' },
        { label: 'Activity log', href: '/settings/activity', icon: 'activity', match: '/settings/activity', needs: 'activity.view' },
    ].filter((i) => can(i.needs));
    if (system.length) groups.push({ key: 'system', title: 'System', items: system });
    return groups;
});

const isActive = (item) => {
    const url = page.url.split('?')[0];
    if (item.active) return item.active(url);
    if (item.match === '/') return url === '/';
    return [item.match, item.also].filter(Boolean).some((m) => url === m || url.startsWith(m + '/'));
};

const groups = computed(() =>
    rawGroups.value.map((g) => ({ ...g, current: g.items.some(isActive) })),
);
const isFolded = (g) => !g.current && !!folded[g.key];
const toggleGroup = (g) => {
    folded[g.key] = !folded[g.key];
    store('candra.nav', JSON.stringify({ ...folded }));
};

const palette = computed(() =>
    groups.value.flatMap((g) => g.items.map((i) => ({ label: i.label, href: i.href, icon: i.icon, group: g.title }))),
);

const logout = () => router.post('/logout');

const closeOnOutside = (e) => {
    if (menuRoot.value && !menuRoot.value.contains(e.target)) menuOpen.value = false;
    if (brandRoot.value && !brandRoot.value.contains(e.target)) brandOpen.value = false;
    if (bellRoot.value && !bellRoot.value.contains(e.target)) bellOpen.value = false;
};
const onEsc = (e) => {
    if (e.key === 'Escape') {
        menuOpen.value = brandOpen.value = bellOpen.value = false;
        drawer.value = false;
    }
};
let removeNav;
onMounted(() => {
    collapsed.value = document.documentElement.dataset.sidebar === 'collapsed';
    try { Object.assign(folded, JSON.parse(localStorage.getItem('candra.nav') || '{}')); } catch (e) { /* ignore */ }
    document.addEventListener('click', closeOnOutside);
    document.addEventListener('keydown', onEsc);
    removeNav = router.on('navigate', () => {
        drawer.value = false;
        menuOpen.value = brandOpen.value = bellOpen.value = false;
    });
});
onBeforeUnmount(() => {
    document.removeEventListener('click', closeOnOutside);
    document.removeEventListener('keydown', onEsc);
    removeNav?.();
});
</script>

<template>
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
                <button type="button" class="brand-switch-btn" aria-haspopup="listbox" :aria-expanded="brandOpen" @click="brandOpen = !brandOpen">
                    <Icon name="brands" />
                    <span class="brand-switch-name">{{ workspace ? workspace.name : 'All workspaces' }}</span>
                    <Icon name="chev" class="account-chev" style="transform: none" />
                </button>
                <div v-if="brandOpen" class="account-menu brand-menu" role="listbox">
                    <button type="button" class="account-item w-full" role="option" :aria-selected="!workspace" @click="pick('all')"><Icon name="list" />All workspaces</button>
                    <template v-if="navAgencies.length">
                        <div class="brand-menu-sep" />
                        <div class="px-3 py-1 text-[11px] uppercase tracking-wide opacity-60">Agencies</div>
                        <button v-for="a in navAgencies" :key="'a' + a.id" type="button" role="option" class="account-item w-full" :aria-selected="isPicked('agency', a.id)" @click="pick('agency', a.id)">
                            <span class="brand-dot" aria-hidden="true">{{ a.name[0].toUpperCase() }}</span>
                            <span class="truncate">{{ a.name }}</span>
                        </button>
                    </template>
                    <template v-if="navBrands.length">
                        <div class="brand-menu-sep" />
                        <div class="px-3 py-1 text-[11px] uppercase tracking-wide opacity-60">Brands</div>
                        <button v-for="b in navBrands" :key="'b' + b.id" type="button" role="option" class="account-item w-full" :aria-selected="isPicked('brand', b.id)" @click="pick('brand', b.id)">
                            <span class="brand-dot" aria-hidden="true">{{ b.name[0].toUpperCase() }}</span>
                            <span class="min-w-0"><span class="block truncate">{{ b.name }}</span><span v-if="b.agency" class="block truncate text-[11px] opacity-60">{{ b.agency }}</span></span>
                        </button>
                    </template>
                </div>
            </div>

            <span class="topbar-spacer" />

            <button v-if="!locked" type="button" class="topbar-search" aria-haspopup="dialog" @click="paletteOpen = true">
                <Icon name="search" />
                <span class="topbar-search-text">Search pages</span>
                <kbd class="kbd" aria-hidden="true">Ctrl K</kbd>
            </button>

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
                    <button type="button" role="menuitem" class="account-item is-danger" @click="logout"><Icon name="out" />Log out</button>
                </div>
            </div>
        </header>

        <aside class="shell-side" aria-label="Menu">
            <nav class="shell-nav">
                <div v-for="g in groups" :key="g.key" class="nav-group" :data-collapsed="g.title && isFolded(g) ? 'true' : 'false'">
                    <button v-if="g.title" type="button" class="nav-group-btn" :aria-expanded="!isFolded(g)" @click="toggleGroup(g)">
                        <span class="shell-label">{{ g.title }}</span>
                        <Icon name="chev" class="nav-group-chev" />
                    </button>
                    <div class="nav-items">
                        <Link v-for="item in g.items" :key="item.href" :href="item.href" class="nav-item" :title="item.label" :aria-current="isActive(item) ? 'page' : null">
                            <Icon :name="item.icon" />
                            <span class="shell-label">{{ item.label }}</span>
                            <span v-if="item.badge" class="nav-count">{{ item.badge }}</span>
                        </Link>
                    </div>
                </div>
            </nav>

            <button type="button" class="shell-collapse" title="Collapse menu" :aria-pressed="collapsed" @click="toggleCollapsed">
                <Icon name="chev" style="transform: rotate(90deg)" />
                <span class="shell-label">Collapse menu</span>
            </button>
        </aside>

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
