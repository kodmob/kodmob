/**
 * Sayfalar listesinin satırları (panel/site-pages.js): Sayfa düzenleyicinin verisinden (GET /admin/layouts `pages`,
 * `zones`). Saf işlev: tarayıcı ve sunucu bağımlılığı yok (birim testi tests/site-pages.test.mjs).
 */
export const KIND = {
    site: { label: 'Site sayfası', tone: 'primary' },
    template: { label: 'Kayıt şablonu', tone: 'neutral' },
    block: { label: 'Blok sayfası', tone: 'success' },
};

/** Kapatılamayan derlenmiş sayfalar (sunucuda Site\Pages\PageSwitch::LOCKED): ana sayfa ve bulunamadı sayfası. */
export const LOCKED = ['home', 'notFound'];

/** En son değişiklik (yayın ya da taslak) ve yayımlanmamış değişiklik var mı: sayfanın bölgelerinden. */
function zoneState(page, zones) {
    let changedAt = '';
    let draft = false;
    for (const key of page.zones || []) {
        const z = zones[key];
        if (!z) continue;
        if (z.draft !== null && z.draft !== undefined) draft = true;
        for (const at of [z.draftAt, z.publishedAt]) if (at && at > changedAt) changedAt = at;
    }
    return { changedAt: changedAt || null, draft };
}

/**
 * Düzenleyicinin verisinden tablo satırları (birim testi: tests/site-pages.test.mjs).
 *
 * Etkin / pasif (K28): derlenmiş sayfa panelden kapatılır (`off`, durum `off`), silinmez; blok sayfası yayından
 * kaldırılır (taslak) ya da silinir; kayıt şablonu ikisini de almaz.
 *
 * @param {{ pages?: object[], zones?: object, defaultLocale?: string, off?: string[] }} data
 */
export function sitePageRows(data) {
    const locale = data.defaultLocale || 'tr';
    const zones = data.zones || {};
    const off = new Set(data.off || []);
    return (data.pages || [])
        // Blok sayfasının şablonu ve panelin sayfası (app'in Genel bakış'ı; 1.6) sitenin sayfası değil.
        .filter((p) => !p.records && !p.panel)
        .map((p) => {
            const kind = p.record ? 'block' : p.dynamic ? 'template' : 'site';
            const paths = p.paths || {};
            const sample = (p.samples || {})[locale] || Object.values(p.samples || {})[0] || '';
            const path = paths[locale] || Object.values(paths)[0] || '';
            const status = p.record ? (p.record.status === 'publish' ? 'publish' : 'draft') : off.has(p.name) ? 'off' : 'publish';
            return {
                name: p.name,
                label: p.label || p.name,
                kind,
                kindLabel: KIND[kind].label,
                path,
                url: kind === 'template' ? sample : path.includes(':') ? '' : path,
                status,
                // Sitenin her dili: sayfanın o dilde adresi var mı (blok sayfasında: o dil yayında mı).
                languages: (data.locales?.length ? data.locales : Object.keys(paths)).map((code) => ({
                    code,
                    ok: p.record ? p.record.locales?.[code] === 'publish' : !!paths[code],
                })),
                recordId: p.record?.id || null,
                switchable: kind === 'block' || (kind === 'site' && !LOCKED.includes(p.name)),
                deletable: kind === 'block',
                ...zoneState(p, zones),
            };
        });
}
