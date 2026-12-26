export const ACCENT_PRESETS = [
    { key: 'orange', name: 'Cloudflare Orange', hex: '#f6821f' },
    { key: 'blue', name: 'Ocean Blue', hex: '#3b82f6' },
    { key: 'indigo', name: 'Indigo', hex: '#6366f1' },
    { key: 'emerald', name: 'Emerald', hex: '#10b981' },
    { key: 'violet', name: 'Violet', hex: '#8b5cf6' },
    { key: 'rose', name: 'Rose', hex: '#f43f5e' },
];

export const BG_PRESETS = [
    {
        key: 'aurora',
        name: 'Aurora Glow',
        dark: 'radial-gradient(circle at 15% 18%, rgba(246, 130, 31, 0.34), transparent 45%), radial-gradient(circle at 85% 22%, rgba(99, 102, 241, 0.32), transparent 48%), radial-gradient(circle at 55% 85%, rgba(16, 185, 129, 0.24), transparent 50%), linear-gradient(135deg, #09090b 0%, #111827 100%)',
        light: 'radial-gradient(circle at 15% 18%, rgba(246, 130, 31, 0.22), transparent 45%), radial-gradient(circle at 85% 22%, rgba(99, 102, 241, 0.20), transparent 48%), radial-gradient(circle at 55% 85%, rgba(16, 185, 129, 0.16), transparent 50%), linear-gradient(135deg, #f8fafc 0%, #eef2ff 100%)',
    },
    {
        key: 'sunset',
        name: 'Warm Sunset',
        dark: 'radial-gradient(circle at 20% 20%, rgba(244, 63, 94, 0.35), transparent 48%), radial-gradient(circle at 80% 75%, rgba(246, 130, 31, 0.35), transparent 50%), linear-gradient(135deg, #140a0e 0%, #1c1008 100%)',
        light: 'radial-gradient(circle at 20% 20%, rgba(244, 63, 94, 0.20), transparent 48%), radial-gradient(circle at 80% 75%, rgba(246, 130, 31, 0.22), transparent 50%), linear-gradient(135deg, #fff1f2 0%, #fff7ed 100%)',
    },
    {
        key: 'ocean',
        name: 'Deep Ocean',
        dark: 'radial-gradient(circle at 18% 25%, rgba(14, 165, 233, 0.35), transparent 50%), radial-gradient(circle at 82% 75%, rgba(59, 130, 246, 0.30), transparent 50%), linear-gradient(135deg, #06131f 0%, #0b1120 100%)',
        light: 'radial-gradient(circle at 18% 25%, rgba(14, 165, 233, 0.20), transparent 50%), radial-gradient(circle at 82% 75%, rgba(59, 130, 246, 0.18), transparent 50%), linear-gradient(135deg, #f0f9ff 0%, #eff6ff 100%)',
    },
    {
        key: 'emerald',
        name: 'Emerald Forest',
        dark: 'radial-gradient(circle at 22% 20%, rgba(16, 185, 129, 0.32), transparent 48%), radial-gradient(circle at 80% 80%, rgba(20, 184, 166, 0.28), transparent 50%), linear-gradient(135deg, #061712 0%, #0a1418 100%)',
        light: 'radial-gradient(circle at 22% 20%, rgba(16, 185, 129, 0.20), transparent 48%), radial-gradient(circle at 80% 80%, rgba(20, 184, 166, 0.18), transparent 50%), linear-gradient(135deg, #ecfdf5 0%, #f0fdfa 100%)',
    },
    {
        key: 'midnight',
        name: 'Midnight Violet',
        dark: 'radial-gradient(circle at 25% 20%, rgba(139, 92, 246, 0.35), transparent 48%), radial-gradient(circle at 75% 80%, rgba(236, 72, 153, 0.25), transparent 50%), linear-gradient(135deg, #0c0717 0%, #110d1b 100%)',
        light: 'radial-gradient(circle at 25% 20%, rgba(139, 92, 246, 0.20), transparent 48%), radial-gradient(circle at 75% 80%, rgba(236, 72, 153, 0.15), transparent 50%), linear-gradient(135deg, #f5f3ff 0%, #fdf2f8 100%)',
    },
    {
        key: 'mesh',
        name: 'Soft Mesh',
        dark: 'radial-gradient(at 0% 0%, rgba(246, 130, 31, 0.24) 0px, transparent 50%), radial-gradient(at 100% 0%, rgba(56, 189, 248, 0.22) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(168, 85, 247, 0.22) 0px, transparent 50%), #09090b',
        light: 'radial-gradient(at 0% 0%, rgba(246, 130, 31, 0.16) 0px, transparent 50%), radial-gradient(at 100% 0%, rgba(56, 189, 248, 0.16) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(168, 85, 247, 0.14) 0px, transparent 50%), #f4f5f7',
    },
];

export function resolveTheme(theme) {
    if (theme === 'system' && typeof window !== 'undefined' && window.matchMedia) {
        return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
    }
    return theme === 'light' ? 'light' : 'dark';
}

function hexToRgb(hex) {
    const h = hex.replace('#', '');
    return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
}

function mixHex(hex, targetHex, amount) {
    const [r1, g1, b1] = hexToRgb(hex);
    const [r2, g2, b2] = hexToRgb(targetHex);
    const r = Math.round(r1 + (r2 - r1) * amount);
    const g = Math.round(g1 + (g2 - g1) * amount);
    const b = Math.round(b1 + (b2 - b1) * amount);
    return `#${[r, g, b].map((v) => v.toString(16).padStart(2, '0')).join('')}`;
}

export function applyUserAppearance(prefs) {
    if (typeof document === 'undefined' || !prefs) return;
    const root = document.documentElement;
    const resolved = resolveTheme(prefs.theme);

    if (resolved === 'light') root.dataset.theme = 'light';
    else delete root.dataset.theme;

    try {
        localStorage.setItem('candra.theme', resolved);
    } catch (e) { /* ignore */ }

    const vars = ['--color-indigo-50', '--color-indigo-400', '--color-indigo-500', '--color-indigo-600', '--color-indigo-700'];
    if (prefs.accent && /^#[0-9a-f]{6}$/i.test(prefs.accent)) {
        root.style.setProperty('--color-indigo-50', mixHex(prefs.accent, '#ffffff', 0.92));
        root.style.setProperty('--color-indigo-400', mixHex(prefs.accent, '#ffffff', 0.2));
        root.style.setProperty('--color-indigo-500', prefs.accent);
        root.style.setProperty('--color-indigo-600', mixHex(prefs.accent, '#000000', 0.14));
        root.style.setProperty('--color-indigo-700', mixHex(prefs.accent, '#000000', 0.25));
    } else {
        vars.forEach((v) => root.style.removeProperty(v));
    }

    const hasBg = prefs.bg_type && prefs.bg_type !== 'none';
    if (hasBg) root.dataset.hasBg = 'true';
    else delete root.dataset.hasBg;

    if (prefs.glass && hasBg) root.dataset.glass = 'true';
    else delete root.dataset.glass;

    const clampOpacity = (value, fallback) => {
        const num = Number(value);
        if (Number.isNaN(num)) return fallback;
        return Math.max(10, Math.min(100, Math.round(num)));
    };
    const defaultOp = prefs.glass ? 80 : 100;
    const headerOpacity = clampOpacity(prefs.header_opacity, defaultOp);
    const sidebarOpacity = clampOpacity(prefs.sidebar_opacity, defaultOp);
    const cardOpacity = clampOpacity(prefs.card_opacity, defaultOp);
    const menuOpacity = Math.max(cardOpacity, 78);
    const glass = Boolean(prefs.glass);

    root.style.setProperty('--header-opacity', `${headerOpacity}%`);
    root.style.setProperty('--sidebar-opacity', `${sidebarOpacity}%`);
    root.style.setProperty('--card-opacity', `${cardOpacity}%`);
    root.style.setProperty('--menu-opacity', `${menuOpacity}%`);
    root.style.setProperty('--header-blur', glass && headerOpacity < 100 ? '14px' : '0px');
    root.style.setProperty('--sidebar-blur', glass && sidebarOpacity < 100 ? '14px' : '0px');
    root.style.setProperty('--card-blur', glass && cardOpacity < 100 ? '14px' : '0px');

    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('candra:appearance-preview', { detail: { ...prefs, resolvedTheme: resolved } }));
    }
}
