/**
 * Giriş sayfalarının yönlendirme kuralları (6.0; sunucu Account\LoginChain::next):
 *
 *   verify      e-posta doğrulama sayfası (K49; atlanabilir: kişi sonra da doğrulayabilir); yönetebilen kişi yönetime
 *   two_factor  yönetime girebilen kişi yönetime (iki adımlı doğrulamayı açana dek yalnızca app'in Hesabım › Giriş
 *               yöntemleri'ni kullanır; K55)
 *   manage      istenen sayfa (yönetimin ya da sitenin) varsa o, yoksa yönetim
 *   app         istenen sayfa (sitenin ya da app'in) ya da app (bu dilde; 6.0 aşama 3f); app yoksa sitenin ana sayfası
 *
 * `next` adresten gelir ve yalnızca bu sitenin yolu olabilir (açık yönlendirme olmasın).
 */
import { pageInfo } from '../i18n/client.js';
import { AUTH_ROUTE_NAMES } from './paths.js';

const dataset = () => (typeof document !== 'undefined' ? document.body?.dataset || {} : {});

/** Bu dildeki sayfanın adresi (derlemenin rotaları; km-i18n) ve sorgusu (boş değerler yazılmaz). */
export function pageUrl(name, query = {}, routes = pageInfo().routes || {}) {
    const path = routes[name] || '/';
    const search = new URLSearchParams(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '' && value !== false)).toString();
    return search ? `${path}?${search}` : path;
}

/** Adresteki `next` güvenliyse o, değilse boş: `/` ile başlar, `//` ve `/\` (başka site) değil, satır sonu yok. */
export function safeNext(value = typeof location !== 'undefined' ? new URLSearchParams(location.search).get('next') : '') {
    if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//') || value.startsWith('/\\') || /[\r\n]/.test(value)) return '';
    return value;
}

/**
 * Giriş sayfasının adresi, dönülecek yolla (`next`; yalnızca bu sitenin yolu) ve ek sorguyla (ör. `denied: 1`).
 * Sayfanın rota tablosunda giriş sayfası yoksa boş: çağıran kendi yedeğini kullanır.
 */
export function loginUrl(next = '', extra = {}, routes = pageInfo().routes || {}) {
    return routes.authLogin ? pageUrl('authLogin', { next: safeNext(next), ...extra }, routes) : '';
}

/** Yönetimin kökü (`/yonetim/` ya da `/manage/`; derleme kabuğa yazar). */
export const manageBase = (data = dataset()) => data.manage || '/yonetim/';

/** Yol yönetimin içinde mi. */
export const inManage = (path, base = manageBase()) => path === base.replace(/\/$/, '') || path.startsWith(base);

/**
 * Girişten (ya da kayıttan, doğrulamadan) sonra gidilecek adres. `data`: sunucunun yanıtı (`next`, `can_manage`);
 * `sent`: doğrulama kodu az önce gönderildi (kayıt).
 */
export function destination(data, { next = safeNext(), sent = false, base = manageBase(), routes = pageInfo().routes || {} } = {}) {
    // Giriş sayfasına geri dönülmez (döngü).
    const auth = AUTH_ROUTE_NAMES.map((name) => routes[name]).filter(Boolean);
    const wanted = next && !auth.some((path) => next.split(/[?#]/)[0] === path) ? next : '';
    // Doğrulama adımı Üye için (K49). Yönetebilen kişi beklemez (6.0 öncesi panel gibi; yönetimin ve komut satırının
    // açtığı hesaplar doğrulanmamış doğar): doğrulama sayfası ona da açıktır.
    if (data?.next === 'verify' && !data?.can_manage) return pageUrl('authVerify', { next: wanted, sent: sent ? 1 : '' }, routes);
    if (data?.can_manage) return wanted || base;
    return wanted && !inManage(wanted, base) ? wanted : routes.app || dataset().home || '/';
}
