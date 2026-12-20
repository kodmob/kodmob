/**
 * Kodmob site SDK'sı (sürüm 1; docs/arac-paketi.md "Site sayfaları"). Modülün site sayfası betiği çatının iç dosyalarını
 * değil bunu içe aktarır; adres sabittir, derlemeyle değişmez:
 *
 *   import { component, http, t, toast } from '/sdk/site.js';
 *   component('newsletterPage', () => ({ async init() { await http.post('/newsletter/confirm', { … }); } }));
 *
 * Modülün betiği sitenin betiğinden önce çalışır: `component()` bileşeni kuyruğa bırakır, sayfa Alpine'ı onunla
 * başlatır (kodmob-frontend src/sdk/site-queue.js). Araçlar sayfa açıldıktan sonra hazırdır: bileşenin içinde (init,
 * olaylar) kullanılır, betiğin en üstünde değil.
 */
const QUEUE = '__kodmobSiteComponents';

export const VERSION = 1;

/**
 * Alpine bileşeni: şablonda `x-data="ad"`. Sayfa açılmadan önce kuyruğa bırakılır; sonradan yüklenen betikte (üye
 * panelinin sayfası, `mount()`) hemen kaydedilir.
 */
export function component(name, factory) {
    if (typeof name !== 'string' || typeof factory !== 'function') throw new TypeError('component(ad, işlev)');
    if (typeof globalThis.kodmobSite?.define === 'function') globalThis.kodmobSite.define(name, factory);
    else (globalThis[QUEUE] ||= []).push([name, factory]);
}

const tool = (key) => {
    const value = globalThis.kodmobSite?.[key];
    if (value === undefined) throw new Error(`Kodmob site SDK'sı: ${key} sayfa açılınca hazır olur (bileşenin içinde kullanın).`);
    return value;
};
const lazy = (key) => new Proxy({}, {
    get: (_, name) => {
        const value = tool(key)[name];
        return typeof value === 'function' ? value.bind(tool(key)) : value;
    },
});

/** API istemcisi: `http.get('/x')`, `post`, `put`, `delete`; adresler /api/v1'e göre. */
export const http = lazy('http');

/** Bildirim: `toast.success('…')`, `toast.error(hata)`. */
export const toast = lazy('toast');

/** Biçimlendirme: `fmt.number`, `fmt.date`… */
export const fmt = lazy('fmt');

/** Anlık bildirim: `push.permission()`, `await push.subscribe(açıkAnahtar)`, `push.unsubscribe()`. */
export const push = lazy('push');

/**
 * Yapay zekâ ajanlarına araç (WebMCP; destekleyen tarayıcıda): `webmcp.register({ name, description, inputSchema,
 * execute })` → kaldıran işlev ya da null. `webmcp.supported()`. Ajana kişisel veri vermeyin.
 */
export const webmcp = lazy('webmcp');

/** Sayfanın dili (`tr`, `en`…) ve Intl yerel ayarı (`tr-TR`). */
export const lang = () => tool('lang')();
export const intlLocale = () => tool('intlLocale')();

/** Bu sayfanın diğer dillerdeki adresleri: dil → adres. */
export const alternates = () => tool('alternates')();

/** Metin: modülün sözlüğünden (`i18n/<dil>.json` `client`; sayfaya gelir), yoksa temanınkinden. `t('a.b', { n: 2 })`. */
export const t = (key, params) => tool('t')(key, params);

/** Sunucunun alan hataları (422): `fieldErrors(hata)` → { alan: 'mesaj' }. */
export const fieldErrors = (error) => tool('fieldErrors')(error);

/** Para: kuruş ↔ tutar (`fromMinor(12990)` → 129.9). */
export const fromMinor = (minor) => tool('fromMinor')(minor);
export const toMinor = (value) => tool('toMinor')(value);

/**
 * Bellek içi tablo kaynağı (panel SDK'sındakiyle aynı imza): `kmGrid({ source: localSource(satırlar, { search: ['ad'],
 * facets: ['durum'], sums: ['tutar'] }) })`. Sunucu listesiyle aynı sözleşmeyi (`{ items, total, totals, facets }`) verir.
 */
export const localSource = (rows, options) => tool('localSource')(rows, options);

/**
 * Sunucunun verdiği parçayı bir öğenin içine yerleştirir: metinleri, stili, betiği (bileşenleri kaydolur), sonra HTML
 * (Alpine başlatır). Öğenin önceki içeriği kapatılır. `part`: { html, script?, style?, strings? } (ör. üye panelinin
 * sayfası, GET /members/account/pages/{anahtar}).
 *
 * Parçada panelin bileşenleri olabilir (aynı işaretleme ve ayarlar; kod ve stil yalnızca işaret varsa iner, görünüm
 * sitenin belirteçlerinden): `<div x-data="kmGrid(grid)"><!--km:grid--></div>`,
 * `<div x-data="kmCalendar(takvim)"><!--km:calendar--></div>`, `<div x-data="kmChart(grafik)"></div>`.
 */
export const mount = (element, part) => tool('mount')(element, part);

/**
 * Harita (1.6): `const h = await map(öğe, { center: [enlem, boylam], zoom, points: [{ lat, lng, title, text, url, link,
 * icon, color }] })` → `{ setPoints(noktalar), fit(), destroy() }`. Leaflet ilk çağrıda iner; altlık Harita paketinden
 * (kurulu değilse söz hatayla döner). `icon` ikon setinden pin (ör. `hospital`), metinler kaçışlı. Öğenin yüksekliği
 * sayfanın stilinden.
 */
export const map = (element, options) => tool('map')(element, options);

/**
 * Adres seçici (1.7): `const a = await address(öğe, { value: { province, district, neighborhood, street, number }, levels,
 * fixed, number, onChange })` → `{ value, set(değer), destroy() }`. İl › ilçe › mahalle › cadde / sokak (Türkiye; hazır
 * veri çatıdan, sitenin eklediği mahalle ve sokaklar dahil); ilçe seçilince Merkez mahallesi ve Merkez Caddesi gelir.
 * `value.text` tek satır adres, `provinceName` / `districtName` adlar. Öğeye `km-address-change` olayı da gider.
 */
export const address = (element, options) => tool('address')(element, options);
