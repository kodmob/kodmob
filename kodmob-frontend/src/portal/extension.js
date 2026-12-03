/**
 * 3. Arayüz (Üye & Uygulama Portalı) uzantı noktası.
 *
 * Projenin `profiles/<ad>/portal.js` dosyası çatının dosyalarına dokunmadan projeye özel iş sayfaları
 * (`PAGES`) ve portal kabuk seçenekleri (`PORTAL`) ekler. `site.config.js` içinde `portal: false`
 * (varsayılan) olan projelerde (ör. tek yöneticili kurumsal siteler) `/app/` hiç derlenmez.
 *
 * Bu dosya Vite takma adı gerektirmez: derleme (vite.config.js) ve Node testleri doğrudan açar.
 */

export const PORTAL_LAYOUTS = ['default', 'wide', 'full', 'custom'];

/**
 * Projenin özel portal sayfalarını doğrular ve varsayılanlarını tamamlar:
 *
 *   {
 *     key: 'nobet-takvimi',
 *     path: 'nobetler/:tab?',
 *     label: 'Nöbet Takvimi',
 *     icon: 'calendar',
 *     group: 'workspace',
 *     layout: 'full',           // default | wide | full | custom
 *     can: 'role:chamber_admin|perm:nobet.view',
 *     order: 15,
 *     load: () => import('./portal/nobet-takvimi.js'),
 *     template: 'portal/_nobet-takvimi.njk',
 *   }
 */
export function portalProjectPages(pages = []) {
    if (!Array.isArray(pages)) return [];
    const seen = new Set();
    return pages.map((p) => {
        const key = String(p?.key || '').trim();
        if (!/^[a-z][a-z0-9-]{1,40}$/.test(key)) {
            throw new Error(`portal.js PAGES: geçersiz anahtar "${key}"`);
        }
        if (seen.has(key)) {
            throw new Error(`portal.js PAGES: yinelenen anahtar "${key}"`);
        }
        seen.add(key);
        const path = String(p?.path || key).replace(/^\/+|\/+$/g, '');
        if (!path || !p?.template) {
            throw new Error(`portal.js PAGES ${key}: path ve template gerekli`);
        }
        const layout = PORTAL_LAYOUTS.includes(p.layout) ? p.layout : 'default';
        return {
            key,
            path,
            label: p.label || key,
            icon: p.icon || 'layers',
            group: p.group || 'workspace',
            layout,
            can: p.can || 'member',
            order: Number.isFinite(p.order) ? p.order : 50,
            template: String(p.template),
            load: typeof p.load === 'function' ? p.load : null,
            custom: true,
        };
    });
}

/**
 * `site.config.js` `portal` ayarı ile profilin `portal.js` ayarını birleştirir.
 * `sitePortal` falsy ise `null` döner → Portal tamamen kapalıdır (sıfır çıktı).
 */
export function normalizePortalConfig(sitePortal, profilePortal = {}) {
    if (!sitePortal) return null;
    const cfg = typeof sitePortal === 'object' ? sitePortal : {};
    const prof = profilePortal && typeof profilePortal === 'object' ? profilePortal : {};
    const merged = { ...prof, ...cfg };
    const rawPath = String(merged.path || '/app/').trim();
    const cleanPath = `/${rawPath.replace(/^\/+|\/+$/g, '')}/`;
    if (!/^\/[a-z0-9][a-z0-9-]{0,30}\/$/.test(cleanPath)) {
        throw new Error(`[portal] geçersiz portal.path "${rawPath}" (ör. "/app/" ya da "/portal/").`);
    }
    const loginSegment = String(merged.loginPath || 'giris').replace(/^\/+|\/+$/g, '') || 'giris';
    return {
        enabled: true,
        basePath: cleanPath,
        loginSegment,
        title: String(merged.title || 'Portal'),
        brand: String(merged.brand || ''),
        register: merged.register !== false,
        homeLabel: String(merged.homeLabel || 'Siteye dön'),
        groups: Array.isArray(merged.groups) ? merged.groups : [],
    };
}
