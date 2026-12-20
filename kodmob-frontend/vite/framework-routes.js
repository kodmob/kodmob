/**
 * Çatının rotaları: her profilde aynı, profilin rota tablosuna eklenir (vite.config.js). Şablon ve betik
 * kodmob-frontend/src altında (profilde değil). Alan anlamları profilin routes.config.js'indeki gibi.
 */
import { legalRoutes } from './legal.js';
import { panelBaseFor } from '../src/panel/routes.js';
import { AUTH_ROUTE_NAMES, authPath } from '../src/auth/paths.js';

const page = (name) => ({ template: `pages/${name}/index.njk`, script: `/pages/${name}/main.js` });

/**
 * Yönetim (gizli adres, giriş gerekir; rotanın adı `panel`): klasörü sitenin varsayılan dilinden, Türkçe sitede
 * `/yonetim/`, diğerlerinde `/manage/` (K35; src/panel/routes.js). Kabuk Türkçe derlenir (`tr`), arayüz dili kişinin
 * seçimi; içerik kendi uçlarından gelir.
 */
export const panelRoute = (defaultLocale = 'tr') => ({ name: 'panel', paths: { tr: `${panelBaseFor(defaultLocale)}/` }, prefix: false, ...page('panel'), sitemap: false, noindex: true });

export const FRAMEWORK_ROUTES = [
    // Panel bileşen vitrini (panel stil paketi; ortak tablo, rozetler, formlar, katmanlar). Yalnızca geliştirmede.
    { name: 'uiPanel', paths: { tr: '/_ui/panel/' }, prefix: false, ...page('_ui-panel'), titleKey: 'ui.title', dev: true, sitemap: false, noindex: true },
    // App bileşen vitrini (tema motoru: sol menü, sekmeler, kuş bakışı, yıl-ay takvimi, kural listesi…). Yalnızca geliştirmede.
    { name: 'uiApp', paths: { tr: '/_ui/app/' }, prefix: false, ...page('_ui-app'), titleKey: 'ui.title', dev: true, sitemap: false, noindex: true },
];

/**
 * Giriş sayfaları (6.0, K14; src/auth/paths.js): kök dizinde, her dilde; yalın kabuk (layouts/auth.njk, K50), tek şablon
 * ve tek betik. Sayfanın kartı `auth/cards/<rota>.njk`: proje profilinde aynı yolla bir kartı ya da kabuğu değiştirir
 * (akış src/auth/pages.js'te sabit). Arama motorlarına kapalı.
 */
export const authRoutes = (codes, defaultLocale = 'tr') => AUTH_ROUTE_NAMES.map((name) => ({
    name,
    paths: Object.fromEntries(codes.map((code) => [code, authPath(name, code)])),
    ...page('auth'),
    titleKey: `auth.${name}.title`,
    // Yönetimin kökü (girişten sonra; sitenin varsayılan dilinden, K35): kabuk <body data-manage>.
    data: () => ({ manageBase: `${panelBaseFor(defaultLocale)}/` }),
    sitemap: false,
    noindex: true,
    // Dil seçici sayfanın öbür dildeki karşılığına (dizinlenmese de); adresteki sorgu (`?next=`) korunur.
    langSwitch: true,
}));

/**
 * Herkese açık profil (6.0, K59, K65): her dilde `/uye/:slug/` (Türkçe) ya da `/member/:slug/`, önünde dilin öneki.
 * Veriyi sunucu verir (kodmob-core Modules\Account\PublicProfile; PageData::provide): kişi, bölümleri, başlık ve
 * dizinlenme. Düğmeler `profile.actions` yuvasında (paketler: Mesaj gönder, Engelle, Şikâyet et). Site haritasında yok;
 * düzenleyicide adı sayfanın başlığından (`entry: false`: bir listenin kayıt sayfası değil).
 */
export const profileRoute = (codes) => ({
    name: 'profile',
    dynamic: 'user',
    entry: false,
    paths: Object.fromEntries(codes.map((code) => [code, code === 'tr' ? '/uye/:slug/' : '/member/:slug/'])),
    ...page('profile'),
    titleKey: 'profile.title',
    sitemap: false,
});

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
 * App (6.0; K5, K23, K52): oturumu olan herkesin çalışma alanı. Kökü her dilde `app`, önünde dilin öneki (`/app/`,
 * `/en/app/`); her dil için derlenir, arayüz dili adresin dili. `spa`: kökün altındaki her adres bu sayfa (sunucu
 * kodmob-core Router, render.php; adres src/app/routes.js'te çözülür). Arama motorlarına kapalı, site haritasında yok.
 */
export const appRoute = (codes, defaultLocale = 'tr') => ({
    name: 'app',
    paths: Object.fromEntries(codes.map((code) => [code, '/app/'])),
    ...page('app'),
    titleKey: 'meta.siteName',
    // Yönetimin kökü (yönetebilen kişiye "Yönetime git"; sitenin varsayılan dilinden, K35).
    data: () => ({ manageBase: `${panelBaseFor(defaultLocale)}/` }),
    spa: true,
    sitemap: false,
    noindex: true,
});

/**
 * Profilin rotalarından sonra gelenler: panel, app, giriş sayfaları, herkese açık profil, modül kabuğu, yasal belgeler (vite/legal.js; `legal`: readLegal'in
 * çıktısı), blok sayfası en sonda. Araçların (paketlerin) site sayfaları derlemeye girmez: sunucu çalışma anında katar
 * (kodmob-core Site\Render\ModulePages).
 */
export const frameworkRoutes = (codes, existing = [], { legal = {}, defaultLocale = 'tr' } = {}) => [
    panelRoute(defaultLocale),
    ...FRAMEWORK_ROUTES,
    appRoute(codes, defaultLocale),
    ...authRoutes(codes, defaultLocale),
    profileRoute(codes),
    moduleShellRoute(codes),
    ...legalRoutes(codes, legal, existing),
    blockPageRoute(codes),
];
