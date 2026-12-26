export const WIDGET_GROUPS = [
    {
        label: 'Content & Media',
        items: [
            { type: 'title', label: 'Title (H1–H5)', desc: 'Heading besar atau sub-judul slide' },
            { type: 'text', label: 'Text', desc: 'Paragraf, list, dan formatting rich text' },
            { type: 'table', label: 'Table', desc: 'Tabel bebas dengan kolom & baris dinamis' },
            { type: 'image', label: 'Image', desc: 'Upload gambar atau tempel URL gambar' },
            { type: 'embed', label: 'Embed', desc: 'Link TikTok, IG, YouTube, Figma, Slides' },
            { type: 'callout', label: 'Callout / Highlight', desc: 'Kotak sorotan untuk Big Idea atau Insight' },
            { type: 'link_card', label: 'Link Card', desc: 'Kartu referensi eksternal (Drive/Canva/Web)' },
            { type: 'divider', label: 'Divider / Spacer', desc: 'Garis pemisah atau jarak antar blok' },
        ],
    },
    {
        label: 'Brand & Creative Data',
        items: [
            { type: 'content_idea', label: 'Content Idea', desc: 'Ambil dari Idea/Content atau buat & simpan ke menu' },
            { type: 'knowledge_base', label: 'Knowledge Base', desc: 'Insert Knowledge Base atau buat baru ke menu' },
            { type: 'product_service', label: 'Product & Services', desc: 'Insert produk/layanan atau buat baru ke menu' },
            { type: 'content_pillar', label: 'Content Pilar', desc: 'Pilar konten + % alokasi & simpan ke menu' },
        ],
    },
    {
        label: 'Strategy & Planning',
        items: [
            { type: 'kpi', label: 'KPI / Metric Cards', desc: 'Kartu target angka (Reach, ER, ROAS, Leads)' },
            { type: 'calendar_plan', label: 'Calendar Plan', desc: 'Jadwal Yearly, Monthly, Daily, atau Custom Date' },
            { type: 'checklist', label: 'Checklist / Requirement', desc: 'Kebutuhan produksi, PIC & status kesiapan' },
            { type: 'matrix', label: 'Framework Matrix', desc: 'Grid STP, SWOT, TOFU-MOFU-BOFU, atau custom' },
            { type: 'allocation', label: 'Allocation Bar', desc: 'Visualisasi persentase budget atau distribusi' },
        ],
    },
];

export const WIDGET_LABELS = Object.fromEntries(
    WIDGET_GROUPS.flatMap((g) => g.items.map((i) => [i.type, i.label])),
);

export function uid(prefix = 'w') {
    return `${prefix}_${Date.now().toString(36)}_${Math.random().toString(36).slice(2, 6)}`;
}

export function createWidget(type, col = 0) {
    const defaults = {
        title: { level: 'h2', text: '', align: 'left' },
        text: { html: '' },
        table: { headers: ['Item', 'Detail', 'Notes'], rows: [['', '', '']] },
        image: { url: '', caption: '', aspect: 'auto' },
        embed: { url: '', title: '', notes: '' },
        callout: { label: 'Key Highlight', text: '', tone: 'accent' },
        link_card: { items: [{ title: '', url: '', description: '' }] },
        divider: { style: 'line' },
        content_idea: { idea_ids: [], content_plan_ids: [], drafts: [] },
        knowledge_base: { knowledge_ids: [], drafts: [] },
        product_service: { product_ids: [], drafts: [] },
        content_pillar: { items: [] },
        kpi: { items: [] },
        calendar_plan: { mode: 'monthly', start_date: '', end_date: '', items: [] },
        checklist: { items: [] },
        matrix: {
            preset: 'stp',
            cells: [
                { title: 'Segmenting', body: '' },
                { title: 'Targeting', body: '' },
                { title: 'Positioning', body: '' },
            ],
        },
        allocation: { title: 'Alokasi Distribusi', items: [] },
    };

    return {
        id: uid('w'),
        type,
        col,
        data: JSON.parse(JSON.stringify(defaults[type] ?? {})),
    };
}
