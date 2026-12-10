/**
 * Yönetimden app'e bağlantılar. Kök sitenin varsayılan dilinin app'i (derlemenin rotası `app`: `/app/`), sayfa adları
 * o dilde (app/routes.js).
 *
 * - Hesabım (6.0, K55): Profilim app'e taşındı; eski `/yonetim/profilim` buraya döner (panel/app.js).
 * - Yönetimden kalkan sayfalar (4e, K85): içerik türlerinin listesi ve kaydı, Medya ve app'te açılan paket sayfaları
 *   (`surface: app`, K81). Eski adresleri app'teki karşılığına gider (`appTarget`; tam sayfa geçişi).
 */
import { appUrl } from '../app/routes.js';
import { pageInfo } from '../i18n/client.js';
import { TYPES } from './content-types.js';

const appInfo = () => {
    const info = pageInfo();
    const locale = info.locale === 'tr' || !info.locale ? 'tr' : 'en';
    return { base: String(info.routes?.app || '/app/').replace(/\/+$/, '') || '/app', locale };
};

/** `accountProfile` (Profil) ya da `accountSignIn` (Giriş yöntemleri). */
export function accountUrl(name = 'accountProfile', query = {}) {
    const info = pageInfo();
    return appUrl(name, { base: info.routes?.app || '/app/', locale: info.locale || 'tr', query });
}

/**
 * Tür yönetimden kalktı mı: blok sayfaları (`blocks: true`) kalmaz, Sayfalar ve Sayfa düzenleyicinin işi (K74).
 * Öbür türlerin listesi ve kaydı app'te (4b).
 */
export const typeMoved = (type) => !!type && !type.blocks;

const toQuery = (query = {}) => {
    const search = new URLSearchParams(Object.entries(query || {}).filter(([, v]) => v !== undefined && v !== null && v !== '').map(([k, v]) => [k, String(v)])).toString();
    return search ? `?${search}` : '';
};

/** Adres parçasının sabit kısmı ve parametresi (`talepler/:id?` → [`talepler`, `id`]). */
const splitPath = (path) => {
    const [segment, ...rest] = String(path || '').split('/:');
    return [segment, rest.length ? rest[0].replace(/\?$/, '') : null];
};

/**
 * Yönetimin rotası (routes.js `match`) yönetimden kalkan bir sayfaysa app'teki adresi, değilse null. `pages`: projenin
 * ve paketlerin sayfaları (project.js `PROJECT_PAGES`; app'te açılan paket sayfası `surface: 'app'`). Sorgu korunur.
 */
export function appTarget(route, pages = [], types = TYPES) {
    if (!route) return null;
    const { base, locale } = appInfo();
    const query = toQuery(route.query);
    if (route.view === 'list' || route.view === 'editor') {
        const type = types[route.type];
        if (!typeMoved(type)) return null;
        const slug = encodeURIComponent(locale === 'tr' ? type.slug || route.type : route.type);
        const id = Number(route.id);
        if (route.view === 'list') return `${base}/${locale === 'tr' ? 'icerik' : 'content'}/${slug}${query}`;
        return Number.isInteger(id) && id > 0
            ? `${base}/${locale === 'tr' ? 'icerik' : 'content'}/${slug}/${id}${query}`
            : `${base}/${locale === 'tr' ? 'olustur' : 'create'}/${slug}${query}`;
    }
    if (route.view === 'media') return appUrl('media', { base: `${base}/`, locale, query: route.query || {} });
    const page = pages.find((p) => p.key === route.view && p.surface === 'app');
    if (!page) return null;
    const [segment, param] = splitPath(locale === 'tr' ? page.path : page.en || page.path);
    const value = param ? route[param] : null;
    return `${base}/${segment}${value !== undefined && value !== null && value !== '' ? `/${encodeURIComponent(value)}` : ''}${query}`;
}
