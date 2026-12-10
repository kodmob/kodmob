/**
 * App'in adres tablosu (6.0; K5, K15, K23, K52). Kök her dilde `app`, önünde dilin site öneki (varsayılan dil öneksiz):
 * `/app/`, `/app/hesabim/profil`; İngilizcede `/en/app/`, `/en/app/account/profile`. Sayfa adları Türkçe ve İngilizce;
 * öbür dillerde İngilizce (kabuğun sözlüğü gibi). Kök derlemeden gelir (sayfanın rotaları `app`; km-i18n): sunucu kökün
 * altındaki her adrese o dilin app sayfasını verir (render.php, manifest rotası `spa`), adres burada çözülür.
 *
 * Görünümler `navigate()` / `replaceUrl()` kullanır (ortak kabuk shell/surface.js dinler). Öbür dilin sayfa adı, sondaki
 * `/` ve bölümün kökü (`aliases`: `/app/hesabim` → Profil) bu dilin adresine çevrilir (`canonical`). Yönetim app'in
 * adresini `appUrl()` ile kurar (K55: Profilim app'te).
 *
 * İçerik sayfaları (4b, K72) parametreli: liste `icerik/<tür>` (`content/<tür>`), kayıt `icerik/<tür>/<kimlik>`, yeni
 * kayıt `olustur/<tür>` (`create/<tür>`; K31). Türün adres parçası yönetimin kuralıyla: Türkçede türün `slug`'ı
 * (`icerik/blog`), İngilizcede adı (`content/posts`); öbür dilin yazımı tanınır, bu dilinkine çevrilir. Türler açılışta
 * verilir (`useTypes`). `href(ad, parametreler, sorgu)` yönetiminkiyle aynı biçim: parametresiz sayfada
 * ikinci değişken sorgudur (`href('notifications', { durum })`).
 */
import { pageInfo } from '../i18n/client.js';
import { LEGACY_PAGES, PAGES } from './pages.js';

// Sayfa tablosu ve eski anahtarlar bağımlılıksız dosyada: sitenin menüsünün derlemesi de okur (vite/site-nav.js).
export { LEGACY_PAGES, PAGES };

const slugLang = (locale) => (locale === 'tr' ? 'tr' : 'en');
const trimBase = (base) => String(base || '').replace(/\/+$/, '') || '/app';
const BY_NAME = Object.fromEntries(PAGES.map((p) => [p.name, p]));

/** İçerik sayfalarının kökleri (dile göre; öbür dilinki de tanınır, bu dile çevrilir). */
const CONTENT = { list: { tr: 'icerik', en: 'content' }, create: { tr: 'olustur', en: 'create' } };
const CONTENT_NAMES = ['list', 'editor'];
const CONTENT_ROOTS = [...Object.values(CONTENT.list), ...Object.values(CONTENT.create)];
let TYPES = {};

/** İçerik türleri (ad → tanım: `slug`, `label`, `can`…; app/boot.js panel/content-types.js'ten verir). */
export function useTypes(types = {}) {
    TYPES = types && typeof types === 'object' ? types : {};
}

/** Açılışta verilen içerik türleri (menü okur). */
export const contentTypes = () => TYPES;

/** Türün bu dildeki adres parçası: Türkçede `slug`'ı, İngilizcede adı (panel/routes.js, kodmob-core PanelUrl). */
const slugOf = (type) => (LANG === 'tr' ? TYPES[type]?.slug || type : type);
/** Parçadan tür: önce bu dilin yazımı, sonra öbürünün (eski ya da öbür dildeki bağlantı). */
function typeOf(part) {
    const names = Object.keys(TYPES);
    const bySlug = names.find((name) => TYPES[name]?.slug === part) || null;
    const byName = names.includes(part) ? part : null;
    return LANG === 'tr' ? bySlug || byName : byName || bySlug;
}
const decode = (value) => {
    try {
        return decodeURIComponent(value);
    } catch {
        return null;
    }
};

/**
 * Paketlerin sayfaları (`{ key, path: { tr, en } }`): app'in sayfasıyla aynı ad ya da adres alınmaz (sunucu da
 * reddeder). Eklenen sayfalar.
 */
export function addPages(pages = []) {
    const taken = new Set(PAGES.flatMap((p) => Object.values(p.segments)));
    const added = [];
    for (const page of pages) {
        const segments = { tr: page.path?.tr || '', en: page.path?.en || page.path?.tr || '' };
        const head = (segment) => segment.split('/')[0];
        // İçerik sayfalarının adı ve kökü de alınmaz (`list`, `icerik/…`).
        const reserved = CONTENT_NAMES.includes(page.key) || CONTENT_ROOTS.includes(head(segments.tr)) || CONTENT_ROOTS.includes(head(segments.en));
        if (!page.key || BY_NAME[page.key] || reserved || !segments.tr || taken.has(segments.tr) || taken.has(segments.en)) continue;
        const entry = { name: page.key, view: page.key, segments, runtime: true, ...(page.param ? { param: page.param } : {}) };
        PAGES.push(entry);
        BY_NAME[page.key] = entry;
        taken.add(segments.tr);
        taken.add(segments.en);
        added.push(entry);
    }
    return added;
}

let BASE = '/app';
let LANG = 'tr';

/** Kökü ve dili kurar (açılışta sayfanın rotasından; testler de çağırır). `base`: `/app/` ya da `/en/app/`. */
export function useApp({ base = pageInfo().routes?.app || '/app/', locale = pageInfo().locale || 'tr' } = {}) {
    BASE = trimBase(base);
    LANG = slugLang(locale);
}

/** App'in arayüz ve adres dili: `tr` ya da `en` (K52). */
export const appLang = () => LANG;

/** App'in kökü, sonunda `/` ile. */
export const appBase = () => `${BASE}/`;

const toQuery = (query = {}) => {
    const search = new URLSearchParams(Object.entries(query).filter(([, v]) => v !== undefined && v !== null && v !== '' && v !== false)).toString();
    return search ? `?${search}` : '';
};

/**
 * Verilen kökte ve dilde sayfanın adresi (sayfanın kendi durumuna dokunmaz): yönetim app'e bağlantı verirken kullanır.
 * Bilinmeyen sayfa adı Genel bakışa.
 */
export function appUrl(name = 'overview', { base = '/app/', locale = 'tr', query = {} } = {}) {
    const segment = BY_NAME[name]?.segments[slugLang(locale)] || '';
    return `${trimBase(base)}/${segment}${toQuery(query)}`;
}

/**
 * İçerik sayfasının adresi: liste (`{ type }`), kayıt (`{ type, id }`; kimlik yoksa ya da 0 ise yeni kayıt). Bilinmeyen
 * tür boş adres (görünüm bağlantıyı göstermez).
 */
function contentUrl(name, { type, id } = {}, query = {}) {
    if (!type || !TYPES[type]) return '';
    const slug = encodeURIComponent(slugOf(type));
    const n = Number(id);
    if (name === 'list') return `${BASE}/${CONTENT.list[LANG]}/${slug}${toQuery(query)}`;
    return Number.isInteger(n) && n > 0 ? `${BASE}/${CONTENT.list[LANG]}/${slug}/${n}${toQuery(query)}` : `${BASE}/${CONTENT.create[LANG]}/${slug}${toQuery(query)}`;
}

/**
 * Sayfanın adresi (bu dilde). İçerik sayfasında ikinci değişken parametreler, üçüncüsü sorgu; öbür sayfalarda ikisi
 * de sorgu. Bilinmeyen sayfa adı Genel bakışa.
 */
export function href(name = 'overview', params = {}, query = {}) {
    if (CONTENT_NAMES.includes(name)) return contentUrl(name, params, query);
    // Parametreli paket sayfası (iş sayfası, 4d): parametre adreste, öbürleri sorguda.
    const param = BY_NAME[name]?.param;
    if (param) {
        const { [param]: value, ...rest } = params || {};
        const url = appUrl(name, { base: BASE, locale: LANG, query: {} });
        const search = new URLSearchParams(Object.entries({ ...rest, ...query }).filter(([, v]) => v !== undefined && v !== null && v !== '').map(([k, v]) => [k, String(v)])).toString();
        return `${value !== undefined && value !== null && value !== '' ? `${url}/${encodeURIComponent(value)}` : url}${search ? `?${search}` : ''}`;
    }
    return appUrl(name, { base: BASE, locale: LANG, query: { ...params, ...query } });
}

export const hasRoute = (name) => !!BY_NAME[name] || CONTENT_NAMES.includes(name);

/** Anahtarın sayfası (eski anahtar çevrilir: `profile` → Hesabım › Profil); yoksa null. */
export function pageName(key) {
    const name = LEGACY_PAGES[key] || key;
    return Object.hasOwn(BY_NAME, name) ? name : null;
}

/** Yol app'in mi (iç bağlantı sayfa yenilenmeden açılır). */
export const isAppPath = (pathname) => pathname === BASE || pathname.startsWith(`${BASE}/`);

/** Kökten sonraki yol içerik sayfasıysa `{ name, type, id }`; değilse null (bilinmeyen tür de). */
function contentRoute(rest) {
    const [head, slug, id, ...more] = rest.split('/');
    if (!CONTENT_ROOTS.includes(head) || !slug || more.length) return null;
    const type = typeOf(decode(slug));
    if (!type) return null;
    if (Object.values(CONTENT.create).includes(head)) return id === undefined ? { name: 'editor', type, id: 0 } : null;
    if (id === undefined) return { name: 'list', type, id: null };
    return /^[1-9]\d{0,17}$/.test(id) ? { name: 'editor', type, id: Number(id) } : null;
}

/**
 * Adresten rota: `{ name, key, view, path, query, canonical }` (`query`: sorgunun değerleri, ör. Bildirimler'in süzgeci). `canonical`: adresin bu dildeki doğru yazımı (sondaki `/`,
 * öbür dilin sayfa adı, bölümün kökü); doğruysa null. Bilinmeyen adres `notFound`.
 */
export function match(pathname, search = '') {
    const query = search && !search.startsWith('?') ? `?${search}` : search;
    const rest = isAppPath(pathname) ? pathname.slice(BASE.length).replace(/^\/+|\/+$/g, '') : null;
    if (rest === null) return { name: 'notFound', key: 'notFound', view: 'notFound', path: pathname, canonical: null };
    const content = contentRoute(rest);
    if (content) {
        const { name, type, id } = content;
        const right = contentUrl(name, { type, id });
        // Anahtar: başka tür ya da kayıt görünümü yeniden kurar (yönetimdeki gibi).
        const key = name === 'list' ? `list-${type}` : `editor-${type}-${id}`;
        return { name, key, view: name, type, id, path: pathname, query: Object.fromEntries(new URLSearchParams(query)), canonical: right === pathname ? null : right + query };
    }
    // Sayfanın anahtarı da adres sayılır (sitenin menüsü paketlerin sayfa adlarını derlemede bilmez: `/app/orgs`).
    // Parametreli paket sayfası: son parça parametre (`talepler/12`); rotada `id` gibi adıyla.
    const withParam = PAGES.find((p) => p.param && [p.segments[LANG], ...Object.values(p.segments)].some((s) => rest.startsWith(`${s}/`) && !rest.slice(s.length + 1).includes('/')));
    if (withParam) {
        const segment = [withParam.segments[LANG], ...Object.values(withParam.segments)].find((s) => rest.startsWith(`${s}/`));
        const value = decode(rest.slice(segment.length + 1));
        const right = href(withParam.name, { [withParam.param]: value });
        const params = new URLSearchParams(query);
        const kept = params.toString() ? `?${params}` : '';
        return { name: withParam.name, key: withParam.name, view: withParam.view, [withParam.param]: value, path: pathname, query: Object.fromEntries(params), canonical: right === pathname ? null : right + kept };
    }
    let page = PAGES.find((p) => p.segments[LANG] === rest)
        || PAGES.find((p) => Object.values(p.segments).includes(rest))
        || PAGES.find((p) => p.aliases?.includes(rest))
        || (rest && pageName(rest) ? BY_NAME[pageName(rest)] : null);
    if (!page) return { name: 'notFound', key: 'notFound', view: 'notFound', path: pathname, canonical: null };
    const params = new URLSearchParams(query);
    // Eski Hesabım bağlantısı: kökte `?sayfa=` (bilinmeyen anahtar Genel bakışta kalır).
    let moved = false;
    if (page.name === 'overview' && params.has('sayfa')) {
        page = BY_NAME[pageName(params.get('sayfa')) || 'overview'];
        params.delete('sayfa');
        moved = true;
    }
    const kept = params.toString() ? `?${params}` : '';
    const right = href(page.name);
    return { name: page.name, key: page.name, view: page.view, path: pathname, query: Object.fromEntries(params), canonical: right === pathname && !moved ? null : right + kept };
}

/** Adrese git (ortak kabuk `km-navigate`'i dinler). */
export function navigate(url, { replace = false } = {}) {
    window.dispatchEvent(new CustomEvent('km-navigate', { detail: { url, replace } }));
}

/**
 * Görünümü yeniden kurmadan adresi değiştirir (aynı sayfanın sekmesi, sorgusu; yeni kayıt kaydedilince kimliği). Yalnızca
 * aynı sayfanın (içerikte aynı türün) adresi: verisi geç gelen sayfa, kişi başka sayfaya geçtiyse adresi geri almasın.
 */
export function replaceUrl(url) {
    const [path, search = ''] = String(url).split('?');
    const target = match(path, search);
    const current = match(window.location.pathname, window.location.search);
    if (target.name !== current.name || (target.type || '') !== (current.type || '')) return;
    if (url !== window.location.pathname + window.location.search) history.replaceState(history.state, '', url);
    window.dispatchEvent(new CustomEvent('km-url-replaced', { detail: url }));
}
