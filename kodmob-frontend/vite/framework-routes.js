/**
 * Çatının rotaları: her profilde aynı, profilin rota tablosuna eklenir (vite.config.js). Şablon ve betik
 * kodmob-frontend/src altında (profilde değil). Alan anlamları profilin routes.config.js'indeki gibi.
 */
import { onlyLocales } from './route-locales.js';
import { bookingRoutes, commerceRoutes, hotelRoutes } from './commerce-routes.js';
import { legalRoutes } from './legal.js';

const page = (name) => ({ template: `pages/${name}/index.njk`, script: `/pages/${name}/main.js` });

export const FRAMEWORK_ROUTES = [
    // Yönetim paneli (gizli adres, giriş gerekir). Türkçe; içerik kendi uçlarından gelir.
    { name: 'panel', paths: { tr: '/panel/' }, prefix: false, ...page('panel'), sitemap: false, noindex: true },
    // Panel bileşen vitrini (panel stil paketi; ortak tablo, rozetler, formlar, katmanlar). Yalnızca geliştirmede.
    { name: 'uiPanel', paths: { tr: '/_ui/panel/' }, prefix: false, ...page('_ui-panel'), titleKey: 'ui.title', dev: true, sitemap: false, noindex: true },
];

/**
 * Blok sayfaları (panelden açılan, içeriği Sayfa düzenleyicinin blokları; kodmob-core Site\Pages\PageType): her dilde
 * kökte `/:slug/`. `last`: sunucu bu kalıbı en son dener (sitenin sayfaları ve eski adres yönlendirmeleri önce).
 */
export const blockPageRoute = (codes) => ({
    name: 'page', dynamic: 'page', fallback: 'home', last: true,
    paths: Object.fromEntries(codes.map((code) => [code, '/:slug/'])),
    ...page('page'),
    titleKey: 'meta.siteName',
});

/**
 * Çatının araçlarının site sayfaları (Mağaza, Rezervasyon, Oteller, Bülten, Üyelik, Akış): profil kendi rotalarında yazmadıysa
 * (adını kullanmadıysa) varsayılan adresleriyle her derlemeye girer. Araç kapalıyken sayfalar 404 ve site haritası
 * dışı (rotanın `module`'ü); araç Araç Pazarı › Keşfet'ten derlemesiz eklenince açılır. Profil `toolPages: false` ile almaz.
 */
export const toolRoutes = (codes, existing = []) => {
    const names = new Set(existing.map((r) => r.name));
    return [...commerceRoutes({}, codes), ...bookingRoutes({}, codes), ...hotelRoutes({}, codes)]
        .filter((r) => !names.has(r.name) && Object.keys(r.paths).length);
};

/**
 * Profilin rotalarından sonra gelenler: panel, yasal belgeler (vite/legal.js; `legal`: readLegal'in çıktısı), araç
 * sayfaları, blok sayfası en sonda.
 */
/**
 * Modüllerin site sayfası kabuğu (pages/module; kodmob-core Site\Render\ModulePages): her dilde bir kabuk, adresi yok
 * (`shellOnly`: rota tablosuna, site haritasına, düzenleyicinin sayfalarına girmez; manifest `moduleShells`).
 */
export const moduleShellRoute = (codes) => ({
    // Dizinlenme sitenin ayarıyla derlenir (`robots`); sayfanın `noindex`'ini sunucu yazar.
    name: 'module', shellOnly: true, sitemap: false, titleKey: 'meta.siteName',
    paths: Object.fromEntries(codes.map((code) => [code, '/_module/'])),
    ...page('module'),
});

/**
 * 3. Arayüz Portalı (Üye & Uygulama Portalı; varsayılan /app/): yalnızca `site.config.js` `portal` açıkken
 * derlenir. Arama motorlarına kapalı tek sayfa SPA kabuğu.
 */
export const portalRoute = (portal) => {
    if (!portal?.enabled) return [];
    return [{
        name: 'portal',
        paths: { tr: portal.basePath || '/app/' },
        prefix: false,
        ...page('portal'),
        sitemap: false,
        noindex: true,
    }];
};

export const frameworkRoutes = (codes, existing = [], { tools = true, legal = {}, portal = null } = {}) => [
    ...FRAMEWORK_ROUTES,
    ...portalRoute(portal),
    moduleShellRoute(codes),
    ...legalRoutes(codes, legal, existing),
    ...(tools ? toolRoutes(codes, existing) : []),
    blockPageRoute(codes),
];
