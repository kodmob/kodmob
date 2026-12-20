/**
 * Yönetim adresleri — tek kaynak (done-coklu-dil-raporu.md §4.1; 6.0: tek-giris-raporu.md §9).
 *
 * Kök ve sayfa adları sitenin varsayılan dilinden (K35), kişinin arayüz dilinden değil: Türkçe sitede
 * `/yonetim/…` Türkçe adlarla, diğer sitelerde `/manage/…` İngilizce adlarla. History API, `#` yok. Her rotanın
 * kodda kullanılan, değişmeyen bir adı (`name`), Türkçe yolu (`path`) ve İngilizce yolu (`en`; verilmezse adın
 * kebab hali + parametreler: paketlerin ve projenin sayfaları) vardır. Bağlantılar elle yazılmaz:
 *
 *   href('editor', { type: 'projects', id: 12 })   → /yonetim/projeler/12      (İngilizce sitede /manage/projects/12)
 *   href('seo', { tab: 'redirects' })                → /yonetim/seo/yonlendirmeler (/manage/seo/redirects)
 *   href('briefs', {}, { status: 'new' })            → /yonetim/talepler?status=new
 *
 * Yol parçaları: sabit metin · `:type` içerik türü (TYPE_SLUGS) · `:id` / `:job` sayı ·
 * `:idOrNew` sayı ya da `yeni` / `new` (yeni kayıt, id 0) · `:tab` görünümün sekmesi (TAB_SLUGS;
 * varsayılan sekme adrese yazılmaz) · `:guide` rehberin anahtarı. Sonu `?` olan parça isteğe bağlıdır. Sıra
 * önemlidir: ilk eşleşen rota kazanır.
 *
 * Build bu tabloyu km-manifest.json'a (`panel`) yazar; kodmob-core `Core\Support\PanelUrl`
 * aynı tablodan adres üretir. İki taraf aynı vektörlerle sınanır
 * (kodmob-core/tests/fixtures/panel-urls.json; kodmob-frontend/tests/panel-routes.test.mjs).
 *
 * Eski adresler kalıcı olarak çalışır, silinmemeli: `/panel/…` sunucuda 301 ile köke (render.php), eski sayfa adları
 * (`diger-islemler`, `diller`, İngilizce panelin `site-pages`'i…) ve öbür dilin adları burada yenisine
 * (`match().canonical`), `/panel/#/briefs/12` gibi hash adresleri `fromLegacyHash()` ile.
 */
/** 5.x'in kökü: sunucu 301 ile yenisine yönlendirir; panel SDK'sı (`/panel/sdk.js`) bu klasörde kalır. */
export const OLD_BASE = '/panel';
const ROOTS = { tr: '/yonetim', en: '/manage' };
const slugLocale = (locale) => (locale === 'tr' ? 'tr' : 'en');
/** Sitenin varsayılan dilinde yönetimin kökü: tr → `/yonetim`, diğerleri → `/manage` (derleme klasörün adını buradan alır). */
export const panelBaseFor = (locale) => ROOTS[slugLocale(locale)];

/** Adres dili ('tr' ya da 'en') ve kök: derleme (vite.config) ve panelin kabuğu (`<html data-site-locale>`) verir. */
let LOCALE = slugLocale(globalThis.document?.documentElement?.dataset?.siteLocale || 'tr');
export let BASE = ROOTS[LOCALE];

/** Sitenin varsayılan dili → adres dili ve kök (tr dışı her dil İngilizce adlar). */
export function useSiteLocale(locale) {
    LOCALE = slugLocale(locale);
    BASE = ROOTS[LOCALE];
}
const kebab = (s) => String(s).replace(/([a-z0-9])([A-Z])/g, '$1-$2').toLowerCase();

/**
 * İçerik türü (API adı) → adresteki parça. Türleri types.js verir (`useTypes`; projeninkiler profilin
 * panel.js'inde); bu modül türleri kendisi yüklemez: Node (derleme, testler) de onu açabilsin.
 */
export let TYPE_SLUGS = {};
let TYPE_BY_SLUG = {};

/** Tür tablosundan (types.js TYPES biçimi) ad → adres parçası. */
export const typeSlugs = (types) => Object.fromEntries(Object.entries(types).map(([name, t]) => [name, t.slug]));

/** Panelin içerik türleri (types.js yüklenince; Node'da derleme ya da test verir). */
export function useTypes(types) {
    TYPE_SLUGS = typeSlugs(types);
    TYPE_BY_SLUG = flip(TYPE_SLUGS);
}

/** Görünüm → sekme anahtarı → adresteki parça. Listede olmayan sekme (varsayılan) adrese yazılmaz. */
export const TAB_SLUGS = {
    seo: { content: 'icerik', ai: 'yapay-zeka', pages: 'sayfalar', redirects: 'yonlendirmeler', 404: '404', robots: 'robots', settings: 'ayarlar' },
    security: { sessions: 'oturumlar', events: 'kayitlar', blocks: 'ip-engelleri', lockouts: 'kilitli-girisler', settings: 'ayarlar' },
    settings: { mail: 'e-posta', sms: 'sms', ai: 'yapay-zeka', jobs: 'arka-plan', backup: 'yedekleme', panel: 'panel-dili' },
    languages: { list: 'liste', urls: 'adresler', visitor: 'ziyaretci', health: 'saglik' },
    history: { all: 'tumu' },
    tools: { discover: 'kesfet', blocks: 'bloklar' },
};

/**
 * `key`: görünüm ne zaman yeniden kurulur. Aynı anahtarda kalan adres değişikliği (sekme,
 * sohbet, sorgu) görünümü kurmaz; `km-route` olayı gider. Varsayılan anahtar rotanın adıdır.
 */
export const ROUTES = [
    { name: 'overview', path: '' },
    { name: 'other', path: 'tum-islemler', en: 'all-actions' },
    { name: 'jarvis', path: 'jarvis/:id?' },
    // Çoklu Dil (Polyglot): diller, adresler, ziyaretçi, sağlık.
    { name: 'languages', path: 'coklu-dil/:tab?', en: 'polyglot/:tab?' },
    // Sayfalar: sitenin bütün sayfaları (liste); içeriği Sayfa düzenleyicide.
    { name: 'sitePages', path: 'sayfalar', en: 'pages' },
    // Sayfa düzenleyici: sayfa ve dil sorguda (?sayfa=home&dil=en).
    { name: 'builder', path: 'sayfa-duzenleyici' },
    // Medya: kitaplığın tamamı (görsel seçme penceresi ayrı).
    { name: 'media', path: 'medya' },
    // Yasal belgeler: açık modüllerin aydınlatma metinleri ve sözleşmeleri, dil başına özelleştirme.
    { name: 'legal', path: 'yasal-belgeler' },
    // Duyurular (6.0, K39): app'te herkese açılır pencereyle çıkan duyurular; Firebase servis hesabı da burada.
    { name: 'announcements', path: 'duyurular', en: 'announcements' },
    // Adresler (1.7): sitenin mahalle ve cadde / sokakları, CSV ile içe / dışa aktarma.
    { name: 'addresses', path: 'adresler', en: 'addresses' },
    { name: 'seo', path: 'seo/:tab?' },
    // Ayarlar ikiye ayrık: Proje Ayarları (bu proje) ve Sistem Ayarları (kurulumun tamamı; rota adı `settings`).
    { name: 'projectSettings', path: 'proje-ayarlari/:tab?' },
    { name: 'settings', path: 'sistem-ayarlari/:tab?', en: 'system-settings/:tab?' },
    { name: 'history', path: 'islem-gecmisi/:tab?/:id?' },
    { name: 'users', path: 'kullanicilar/:id?' },
    { name: 'roles', path: 'roller' },
    { name: 'security', path: 'guvenlik/:tab?' },
    { name: 'sites', path: 'siteler' },
    // Araç Pazarı: projede kurulu araçlar (aç / kapat) ve eklenebilecekler.
    { name: 'tools', path: 'araclar/:tab?' },
    { name: 'health', path: 'sistem-sagligi' },
    // Geliştiriciler: API adresleri (OpenAPI) ve komutlar.
    { name: 'developers', path: 'gelistiriciler' },
    { name: 'profile', path: 'profilim' },
    // Bildirimler: kişinin bütün bildirimleri (zilde son 30); `?durum=okunmamis&tur=brief&sayfa=2`.
    { name: 'notifications', path: 'bildirimler' },
    // Kullanım Kılavuzu: menüyü tanıtan tur ve rehberler; `kilavuz/<anahtar>` rehberi açar (5.x: `?rehber=`).
    { name: 'guide', path: 'kilavuz/:guide?' },
    { name: 'editor', path: ':type/:idOrNew', key: (p) => `editor-${p.type}-${p.id}` },
    { name: 'list', path: ':type', key: (p) => `list-${p.type}` },
];

/**
 * İngilizce slug parçaları: rotanın `en`'i; yoksa sabit ön ek yerine rotanın adı (kebab), sonra parametreler; sabit
 * yoksa (editor, list) olduğu gibi.
 */
function enSegmentsOf(segments, name, en) {
    if (typeof en === 'string') return en.split('/').filter(Boolean);
    const params = segments.filter((s) => s.startsWith(':'));
    return segments.some((s) => !s.startsWith(':')) ? [kebab(name), ...params] : [...params];
}
const withSegments = (r) => {
    const segments = r.path.split('/').filter(Boolean);
    return { ...r, segments, enSegments: enSegmentsOf(segments, r.name, r.en) };
};
/** Rotanın bir dildeki slug şablonu. */
const template = (route, lang = LOCALE) => (lang === 'tr' ? route.segments : route.enSegments);
const BY_NAME = Object.fromEntries(ROUTES.map((r) => [r.name, withSegments(r)]));

/**
 * Projenin özel sayfaları (profilin panel.js `PAGES`; project.js verir): içerik türü adreslerinden
 * (`:type`) önce eşlenir. Çatının sayfasıyla aynı ad ya da yol olamaz.
 */
export function usePages(pages) {
    for (const p of pages) {
        if (BY_NAME[p.key]) {
            if (BY_NAME[p.key].project) continue;
            throw new Error(`panel.js PAGES: "${p.key}" çatının sayfası`);
        }
        // Modülün sayfası (`runtime`) derlemenin bildirimine girmez: sunucu tanımından ekler (kodmob-core PanelUrl).
        const route = { name: p.key, path: p.path, ...(typeof p.en === 'string' ? { en: p.en } : {}), project: true, ...(p.runtime ? { runtime: true } : {}) };
        ROUTES.splice(ROUTES.findIndex((r) => r.name === 'editor'), 0, route);
        BY_NAME[p.key] = withSegments(route);
        // Sayfanın sekmeleri (`:tab`; anahtar → adresteki parça, varsayılan sekme yazılmaz): modül sayfası `tabs` verir.
        if (p.tabs && typeof p.tabs === 'object') {
            TAB_SLUGS[p.key] = { ...p.tabs };
            TAB_BY_SLUG[p.key] = flip(p.tabs);
        }
    }
}
const PARAM = { ':idOrNew': 'id' };
const paramName = (token) => PARAM[token] || token.slice(1);
function flip(map) {
    return Object.fromEntries(Object.entries(map || {}).map(([k, v]) => [v, k]));
}
const TAB_BY_SLUG = Object.fromEntries(Object.entries(TAB_SLUGS).map(([view, tabs]) => [view, flip(tabs)]));
const isId = (v) => Number.isInteger(v) && v > 0;

/** Rehberin anahtarı (`:guide`): küçük harf, rakam, tire. */
const GUIDE_KEY = /^[a-z0-9][a-z0-9-]{0,40}$/;

/** Adresteki parça → değer; uymuyorsa undefined. */
function readSegment(token, segment, name, lang = LOCALE) {
    const en = lang !== 'tr';
    if (!token.startsWith(':')) return segment === token ? true : undefined;
    if (token === ':type') return en ? (TYPE_SLUGS[segment] !== undefined ? segment : undefined) : TYPE_BY_SLUG[segment];
    if (token === ':tab') return en ? (TAB_SLUGS[name] && segment in TAB_SLUGS[name] ? segment : undefined) : TAB_BY_SLUG[name]?.[segment];
    if (token === ':guide') return GUIDE_KEY.test(segment) ? segment : undefined;
    if (token === ':idOrNew' && segment === (en ? 'new' : 'yeni')) return 0;
    return /^[1-9]\d{0,9}$/.test(segment) ? Number(segment) : undefined;
}

/** Değer → adresteki parça; yoksa ya da geçersizse null. */
function writeSegment(token, params, name) {
    const en = LOCALE !== 'tr';
    const value = params[paramName(token)];
    if (token === ':type') return en ? (TYPE_SLUGS[value] !== undefined ? value : null) : (TYPE_SLUGS[value] ?? null);
    if (token === ':tab') return en ? (TAB_SLUGS[name] && value in TAB_SLUGS[name] ? value : null) : (TAB_SLUGS[name]?.[value] ?? null);
    if (token === ':guide') return GUIDE_KEY.test(String(value ?? '')) ? String(value) : null;
    if (token === ':idOrNew') return value === 0 || value === 'new' ? (en ? 'new' : 'yeni') : isId(Number(value)) ? String(Number(value)) : null;
    return value !== null && value !== undefined && value !== '' && isId(Number(value)) ? String(Number(value)) : null;
}

function walk(route, segs, i, j, params, lang = LOCALE) {
    const tpl = template(route, lang);
    if (i === tpl.length) return j === segs.length ? params : null;
    const part = tpl[i];
    const optional = part.endsWith('?');
    const token = optional ? part.slice(0, -1) : part;
    if (j < segs.length) {
        const value = readSegment(token, segs[j], route.name, lang);
        if (value !== undefined) {
            const found = walk(route, segs, i + 1, j + 1, token.startsWith(':') ? { ...params, [paramName(token)]: value } : params, lang);
            if (found) return found;
        }
    }
    return optional ? walk(route, segs, i + 1, j, params, lang) : null;
}

function toQuery(query = {}) {
    const search = new URLSearchParams();
    Object.entries(query).forEach(([key, value]) => {
        if (value === undefined || value === null || value === '') return;
        if (Array.isArray(value)) value.forEach((v) => search.append(`${key}[]`, v));
        else search.append(key, value);
    });
    const text = search.toString();
    return text ? `?${text}` : '';
}

/** Rota adı + parametreler (+ sorgu) → adres. Bilinmeyen rota ya da eksik zorunlu parametre: genel bakış (konsolda hata). */
/** Rota tanımlı mı (modül sayfası kapalı olabilir): `href` bilinmeyen rotada konsola hata yazar. */
export const hasRoute = (name) => !!BY_NAME[name];

export function href(name, params = {}, query = {}) {
    const route = BY_NAME[name];
    if (!route) {
        console.error(`[panel] bilinmeyen rota: ${name}`);
        return `${BASE}/`;
    }
    const parts = [];
    for (const part of template(route)) {
        const optional = part.endsWith('?');
        const token = optional ? part.slice(0, -1) : part;
        if (!token.startsWith(':')) {
            parts.push(token);
            continue;
        }
        const value = writeSegment(token, params || {}, name);
        if (value !== null) parts.push(value);
        else if (!optional) {
            console.error(`[panel] ${name} rotası için ${token} eksik`, params);
            return `${BASE}/`;
        }
    }
    return `${BASE}/${parts.join('/')}${toQuery(query || {})}`;
}

/** Yönetim yolu mu (`/yonetim`, `/yonetim/…`; 5.x'in `/panel/…`'i de: sunucu yönlendirmeden önce)? */
export const isPanelPath = (pathname) => [BASE, OLD_BASE].some((root) => pathname === root || pathname.startsWith(`${root}/`));

/** Adresin kökten sonraki parçaları (`/yonetim/seo/x` → ['seo', 'x']); çözülemezse null. */
function segmentsOf(pathname) {
    const value = String(pathname || '');
    const root = [BASE, OLD_BASE].find((r) => value === r || value.startsWith(`${r}/`)) || BASE;
    try {
        return value.slice(root.length).replace(/\/index\.html$/, '/').split('/').filter(Boolean).map(decodeURIComponent);
    } catch {
        return null;
    }
}

/** Parçalar → { route, params }: önce sitenin adres dili, sonra öbürü (dil değişmiş sitenin eski bağlantısı). */
function find(segs) {
    for (const lang of [LOCALE, LOCALE === 'tr' ? 'en' : 'tr']) {
        for (const route of ROUTES) {
            const params = walk(BY_NAME[route.name], segs, 0, 0, {}, lang);
            if (params) return { route, params };
        }
    }
    return null;
}

/**
 * Adres → rota: { name, view, type, id, job, tab, query, key, path }. Eşleşmeyen yönetim adresi
 * `notFound` görünümüdür. `canonical`: aynı rotanın kanonik adresi (sondaki `/`, `index.html`, öbür dilin ve
 * eski sürümlerin adları düzeltilmiş); yükte adres buna çevrilir.
 */
export function match(pathname, search = '') {
    const query = Object.fromEntries(new URLSearchParams(search));
    const segs = segmentsOf(pathname);
    const found = segs && (find(segs) || find(legacy(segs)));
    if (found) {
        const { route, params } = found;
        // 5.x'in rehber bağlantısı (`kilavuz?rehber=site`): rehber adrese geçer.
        if (route.name === 'guide' && !params.guide && GUIDE_KEY.test(query.rehber || '')) {
            params.guide = query.rehber;
            delete query.rehber;
            search = new URLSearchParams(query).toString();
        }
        const key = route.key ? route.key(params) : route.name;
        return { name: route.name, view: route.name, ...params, query, key, canonical: href(route.name, params) + (search && search !== '?' ? (search.startsWith('?') ? search : `?${search}`) : '') };
    }
    const rest = String(pathname || '').slice(BASE.length) || '/';
    return { name: 'notFound', view: 'notFound', query, key: `notFound:${rest}`, path: `${BASE}${rest}`, canonical: null };
}

/** Eski sayfa adları (5.x): Türkçe paneldeki ve İngilizce panel dilindeki; yenisi aynı dilde. */
const RENAMED = {
    'diger-islemler': 'tum-islemler', diller: 'coklu-dil',
    other: 'all-actions', languages: 'polyglot', 'site-pages': 'pages', settings: 'system-settings',
};

/**
 * Eski yol (yer imleri, gönderilmiş bağlantılar, e-postalar): yeniden adlanan sayfalar (RENAMED), `ayarlar/e-posta` →
 * Sistem Ayarları, `ayarlar` → Proje Ayarları, `diller/metinler` → Sayfa düzenleyici (6.0: sayfa metinleri bloklarda).
 */
function legacy(segs) {
    if ((segs[0] === 'diller' || segs[0] === 'languages') && (segs[1] === 'metinler' || segs[1] === 'texts')) return [BY_NAME.builder.segments[0]];
    if (segs[0] === 'ayarlar') return Object.values(TAB_SLUGS.settings).includes(segs[1]) ? ['sistem-ayarlari', segs[1]] : ['proje-ayarlari'];
    return RENAMED[segs[0]] ? [RENAMED[segs[0]], ...segs.slice(1)] : segs;
}

/** Eski hash adresi (`#/briefs/12`, `#/settings?tab=backup`) → yeni adres. */
export function fromLegacyHash(hash) {
    const [path, search = ''] = String(hash || '').replace(/^#?\/?/, '').split('?');
    const q = Object.fromEntries(new URLSearchParams(search));
    const [head, id] = path.split('/').filter(Boolean);
    const num = (v) => (/^[1-9]\d*$/.test(String(v ?? '')) ? Number(v) : null);
    if (!head) return href('overview');
    if (TYPE_SLUGS[head]) return id ? href('editor', { type: head, id: id === 'new' ? 0 : num(id) ?? 0 }) : href('list', { type: head });
    if (head === 'jarvis') return href('jarvis', { id: num(id) });
    if (head === 'history') return href('history', { tab: q.scope === 'all' ? 'all' : null, id: num(q.id) }, { user_id: q.user_id });
    if (head === 'users') return href('users', { id: num(q.id) });
    // Ayarlar ikiye ayrıldı: sistem sekmesi (yedekleme, e-posta…) Sistem Ayarları'na, gerisi Proje Ayarları'na.
    if (head === 'settings') return TAB_SLUGS.settings[q.tab] ? href('settings', { tab: q.tab }) : href('projectSettings');
    if (head === 'seo' || head === 'security') return href(head, { tab: q.tab || null });
    // Sayfa metinleri kalktı (6.0): metinler Sayfa düzenleyicide.
    if (head === 'texts') return href('builder');
    // Kayıt kimliği alan sayfa (`talepler/:id?` gibi; modüllerin sayfaları dahil).
    if (BY_NAME[head] && num(id) && BY_NAME[head].path.includes(':id')) return href(head, { id: num(id) });
    if (BY_NAME[head]) return href(head);
    return href('overview');
}

/**
 * Saklanmış bağlantı (bildirim, işlem kaydı, e-posta: yönetim adresi, 5.x'in `/panel/…`'i ya da eski `#/…`) →
 * yönetim adresi; yönetim dışıysa olduğu gibi.
 */
export function toPanelUrl(url) {
    const value = String(url || '');
    if (value.startsWith('#/') || value === '#') return fromLegacyHash(value);
    const legacy = value.match(/^\/panel\/?#(\/.*)?$/);
    if (legacy) return fromLegacyHash(`#${legacy[1] || '/'}`);
    if (value === OLD_BASE || value.startsWith(`${OLD_BASE}/`) || value.startsWith(`${OLD_BASE}?`)) {
        const [path, search = ''] = value.split('?');
        return match(path, search).canonical || BASE + value.slice(OLD_BASE.length);
    }
    return value;
}

/**
 * Panel içinde gezinme (görünümlerden): kaydedilmemiş değişiklik koruması ve geçmiş kaydı
 * kmPanel'dedir (app.js `km-navigate`).
 */
export function navigate(url, { replace = false } = {}) {
    window.dispatchEvent(new CustomEvent('km-navigate', { detail: { url: toPanelUrl(url), replace } }));
}

/** Görünümü yeniden kurmadan adresi değiştirir (sekme, sohbet, süzgeç): `replaceState` + kmPanel'e haber. */
export function replaceUrl(url) {
    const next = toPanelUrl(url);
    // Yalnızca aynı sayfanın adresi (sekme, kimlik, sorgu) yazılır: verisi geç gelen sayfa, kişi başka sayfaya geçtiyse
    // adresi geri almasın (yavaş sunucuda görülen yarış).
    const [path, search = ''] = next.split('?');
    const target = match(path, search);
    const current = match(window.location.pathname, window.location.search);
    if (target.name !== current.name || (target.type || '') !== (current.type || '')) return;
    if (next !== window.location.pathname + window.location.search) history.replaceState(history.state, '', next);
    window.dispatchEvent(new CustomEvent('km-url-replaced', { detail: next }));
}

/** km-manifest.json `panel` bölümü (kodmob-core PanelUrl okur). */
export function panelManifest() {
    const built = ROUTES.filter((r) => !r.runtime);
    const names = new Set(built.map((r) => r.name));
    return {
        // Kök ve adres dili sitenin varsayılan dilinden (K35): PanelUrl `locale`'e göre `routes` ya da `routesEn`.
        base: BASE, locale: LOCALE, types: TYPE_SLUGS,
        tabs: Object.fromEntries(Object.entries(TAB_SLUGS).filter(([view]) => names.has(view))),
        routes: Object.fromEntries(built.map((r) => [r.name, r.path])),
        routesEn: Object.fromEntries(built.map((r) => [r.name, enSegmentsOf(r.path.split('/').filter(Boolean), r.name, r.en).join('/')])),
    };
}
