/**
 * Yüzeyin adres işlevleri (6.0, K5 / K72): iki yüzeyde açılan görünümler (içerik listesi, kayıt düzenleyicisi,
 * görsel seçici) adresi buradan kurar ve gezer; yönetim ve app açılışta kendi adres tablosunu verir (`useNav`).
 * Görünüm hangi yüzeyde olduğunu bilmez: `href('list', { type })` yönetimde `/yonetim/blog`, app'te `/app/icerik/blog`.
 *
 * Bilinmeyen sayfa adı boş adres döner: görünüm o bağlantıyı göstermez (ör. app'te Sayfa düzenleyici, K74: yüzey
 * isterse tam adres verir).
 */
const impl = {
    href: () => '',
    navigate: () => {},
    replaceUrl: () => {},
    hasRoute: () => false,
};

/** Yüzeyin işlevleri (açılışta bir kez): `{ href(ad, params, sorgu), navigate(adres, { replace }), replaceUrl(adres), hasRoute(ad) }`. */
export function useNav(surface) {
    Object.assign(impl, surface);
}

export const href = (name, params = {}, query = {}) => impl.href(name, params, query);
export const navigate = (url, options = {}) => impl.navigate(url, options);
export const replaceUrl = (url) => impl.replaceUrl(url);
export const hasRoute = (name) => impl.hasRoute(name);
