/**
 * Giriş sayfaları (6.0, K14, §9): kök dizinde, ziyaretçinin dilinde. Rota adı → dil → yol; listede olmayan dil
 * İngilizcesini alır (dil önekiyle: `/de/login/`). Derleme (vite/framework-routes.js), yönetim (yönlendirme) ve sunucu
 * (km-manifest.json rotaları; kodmob-core SiteManifest::page: e-postadaki bağlantılar) aynı tablodan okur.
 */
export const AUTH_PAGES = {
    authLogin: { tr: '/giris/', en: '/login/' },
    authRegister: { tr: '/kayit-ol/', en: '/register/' },
    authForgot: { tr: '/sifremi-unuttum/', en: '/forgot-password/' },
    authReset: { tr: '/sifre-yenile/', en: '/reset-password/' },
    authVerify: { tr: '/e-posta-dogrula/', en: '/verify-email/' },
};

export const AUTH_ROUTE_NAMES = Object.keys(AUTH_PAGES);

/** Sayfanın o dildeki yolu (önek hariç). */
export const authPath = (name, locale) => AUTH_PAGES[name]?.[locale] ?? AUTH_PAGES[name]?.en ?? '/';

/** Kök dizindeki adlar (`giris`, `login`…): blok sayfası ve dil öneki olamaz (vite/site-urls.js RESERVED). */
export const AUTH_SEGMENTS = [...new Set(Object.values(AUTH_PAGES).flatMap((paths) => Object.values(paths).map((p) => p.split('/')[1])))];
