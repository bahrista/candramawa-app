/**
 * Safely parse external embed URLs (YouTube, TikTok, Instagram, Google Slides, Figma)
 * into iframe-safe embed URLs for Strategy Deck slides.
 */
export function parseEmbed(rawUrl) {
    const url = (rawUrl || '').trim();
    if (!/^https?:\/\//i.test(url)) return null;

    let parsed;
    try {
        parsed = new URL(url);
    } catch {
        return null;
    }

    const host = parsed.hostname.replace(/^www\./, '').toLowerCase();
    const path = parsed.pathname;

    // YouTube
    if (host === 'youtube.com' || host === 'm.youtube.com') {
        if (path.startsWith('/shorts/')) {
            const id = path.split('/')[2];
            if (id) return { provider: 'YouTube Shorts', embedUrl: `https://www.youtube-nocookie.com/embed/${id}`, aspect: '9/16' };
        }
        const v = parsed.searchParams.get('v');
        if (v) return { provider: 'YouTube', embedUrl: `https://www.youtube-nocookie.com/embed/${v}`, aspect: '16/9' };
    }
    if (host === 'youtu.be') {
        const id = path.slice(1).split('/')[0];
        if (id) return { provider: 'YouTube', embedUrl: `https://www.youtube-nocookie.com/embed/${id}`, aspect: '16/9' };
    }

    // TikTok
    if (host === 'tiktok.com') {
        const m = path.match(/\/video\/(\d+)/);
        if (m) return { provider: 'TikTok', embedUrl: `https://www.tiktok.com/embed/v2/${m[1]}`, aspect: '9/16' };
    }

    // Instagram
    if (host === 'instagram.com') {
        const m = path.match(/^\/(p|reel|tv)\/([A-Za-z0-9_-]+)/);
        if (m) return { provider: 'Instagram', embedUrl: `https://www.instagram.com/${m[1]}/${m[2]}/embed`, aspect: '4/5' };
    }

    // Google Slides
    if (host === 'docs.google.com') {
        const m = path.match(/\/presentation\/d\/([A-Za-z0-9_-]+)/);
        if (m) return { provider: 'Google Slides', embedUrl: `https://docs.google.com/presentation/d/${m[1]}/embed`, aspect: '16/9' };
    }

    // Figma
    if (host === 'figma.com') {
        if (/^\/(file|design|proto|board)\//.test(path)) {
            return { provider: 'Figma', embedUrl: `https://www.figma.com/embed?embed_host=share&url=${encodeURIComponent(url)}`, aspect: '16/9' };
        }
    }

    return { provider: host, embedUrl: null, aspect: '16/9' };
}
