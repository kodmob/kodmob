/**
 * Kodmob panel SDK'sı (sürüm 1; docs/arac-paketi.md "Panel"). Modülün panel sayfası çatının iç dosyalarını değil bunu
 * içe aktarır, adres sabittir ve derlemeyle değişmez:
 *
 *   import { http, toast } from '/panel/sdk.js';
 *
 * Panel açılırken araçları `window.kodmob`'a koyar (src/panel/boot.js); bu dosya onları modül olarak dışa açar. Modül
 * sayfaları panel açıldıktan sonra yüklendiği için araçlar hazırdır. SDK'ya eklenen her araç geriye uyumludur;
 * kaldırma ya da imza değişikliği yeni sürümdür (VERSION) ve çatının ana sürümüyle gelir (tanımdaki `kodmob` koşulu).
 *
 * App'teki paket sayfası (6.0, K63; tanımın `app`'i ya da `surface: app` iş sayfası) de bunu içe aktarır: araçlar
 * yönetimdekiyle aynı (4d, K82; src/shell/sdk.js), `surface` 'app', adresler (href / hasRoute / navigate / replaceUrl)
 * app'in.
 */
const sdk = globalThis.kodmob;
if (!sdk || sdk.VERSION !== 1) throw new Error('Kodmob panel SDK\'sı yalnızca yönetimin ya da app\'in içinde kullanılır (/yonetim/, /app/).');

export const VERSION = sdk.VERSION;

/** Sayfanın açıldığı yüzey: 'manage' (yönetim) ya da 'app'. */
export const surface = sdk.surface || 'manage';

/**
 * API istemcisi: `http.get('/tools/x')`, `post`, `put`, `delete`; adresler /api/v1'e göre, oturum ve hata kodları hazır.
 * `http.beacon('/x', body)`: sayfa kapanırken (`pagehide`) beklemeden giden POST.
 */
export const http = sdk.http;

/** Bildirim: `toast.success('…')`, `toast.error(hata)`. */
export const toast = sdk.toast;

/** Onay penceresi: `await confirmAction({ title, message, confirmText })` → true / false. */
export const confirmAction = sdk.confirmAction;

/** Panel adresi ve geçiş: `href('editor', { type, id })`, `navigate(adres)`; sekme / süzgeç için görünümü kurmadan
 * adresi değiştirmek: `replaceUrl(href('stok', { tab: 'rapor' }))`. */
export const href = sdk.href;
export const navigate = sdk.navigate;
export const replaceUrl = sdk.replaceUrl;

/** Projenin yayındaki dilleri (`['tr', 'en']`) ve adları (`{ tr: 'Türkçe' }`). */
export const activeLocales = sdk.activeLocales;
export const localeLabels = sdk.localeLabels;

/**
 * Durum rozetleri: `defineStatus('stock', { low: { label: 'Az', tone: 'warning', icon: 'alert-circle' } })`, şablonda
 * `status('stock', row.status)` → { label, tone, icon, cls, href }; sekme seçenekleri `statusOptions('stock')`.
 */
export const defineStatus = sdk.defineStatus;
export const status = sdk.status;
export const statusOptions = sdk.statusOptions;

/** Biçimlendirme: `fmt.number`, `fmt.tl`, `fmt.percent`, `fmt.date`, `fmt.dateTime`, `fmt.relative`… */
export const fmt = sdk.fmt;

/** Göreli tarih: `relative(iso)` → "3 dk önce". */
export const relative = sdk.relative;

/**
 * Genel silme penceresi (Silinenler): `await deleteRecord({ type: 'brief', id, label })` → silindiyse true. Tür içerik
 * türü ya da modülün kayıt türü (kodmob-core RecordKinds); yetki ve kalıcılık sunucuda.
 */
export const deleteRecord = sdk.deleteRecord;

/**
 * Paketin metni (1.5): `t('stok.kaydedildi', { ad })`. Sözlüğün `client` dalından (`i18n/<dil>.json`); derleyici
 * (`npm run module:build`) app şablonuna sayfanın dilinde gömer. Yoksa çatının metni, o da yoksa anahtar. Betiğin üst
 * düzeyinde değil bileşenin içinde çağırın (şablon sayfaya girince hazır).
 */
export const t = sdk.t;

/** 6.0 öncesinin panel metni çevirisi: metni olduğu gibi döndürür (uyumluluk; panelin metinleri anahtarlı sözlükte). */
export const pt = sdk.pt;

/**
 * Tablo (dfGrid): yerel veri kaynağı `localSource(satırlar, { search, facets })`; bileşen `kmGrid` hazır, işaretlemesi
 * şablonda `<div x-data="kmGrid(grid)"><!--km:grid--></div>` (sayfa açılırken yerine konur). Zengin metin: tanımda
 * `"uses": ["richtext"]`, şablonda `x-data="kmRichText(oku, yaz, dil)"`.
 */
export const localSource = sdk.localSource;

/**
 * Sayfalı uçtan tablo verisi (6.2; uç `paged`, ListResult döner): `serverSource('/tools/stok', { map })`. Sayfa,
 * arama, süzgeç ve sıralama sunucuda; büyüyebilen her liste bunu kullanır. Eski çatıda yoksa `undefined`.
 */
export const serverSource = sdk.serverSource;

/** Rota var mı (modülün sayfası kapalı olabilir): `hasRoute('maps')` → true / false; `href` bilinmeyen rotada uyarır. */
export const hasRoute = sdk.hasRoute;

/** Sayı biçimi (grafik ipucu ile aynı): `formatValue(1234.5, 'görev')` → "1.234,5 görev". */
export const formatValue = sdk.formatValue;

/**
 * Konum ve ölçüm (`geo`): ölçüm dosyası okuma `geo.parse(metin, ad)` (NCN, CSV, TXT, KML, GPX, GeoJSON), koordinat
 * dönüşümü `await geo.transform(noktalar, 'tm33', 'wgs84')` (TUREF/ITRF96 TM, UTM, ED50; `geo.defineCrs` ile projeye
 * özgü), alan / uzunluk `geo.area`, `geo.geodesicArea`, `geo.formatArea`. Dönüşüm kütüphanesi ilk kullanımda yüklenir.
 *
 * Bileşenler (panelin her sayfasında hazır, içe aktarılmaz): `x-data="kmChart(cfg)"` grafik, `x-data="kmCalendar(cfg)"`
 * + `<!--km:calendar-->` takvim, `x-data="kmAttachments({ type, id })"` + `<!--km:attachments-->` dosya ekleri,
 * `x-data="kmMap({ onReady, onPick })"` harita (Harita modülü açıkken; Leaflet ilk açılışta yüklenir).
 */
export const geo = sdk.geo;

/**
 * Form belleği (kişiye özel, her cihazda aynı): `const b = formMemory('modul.form'); await b.load();` → `b.values`
 * (varsayılan alanların son değeri), `b.history('alan')` (öneri listesi), `b.remember({ alan: değer }, ['alan'])`.
 */
export const formMemory = sdk.formMemory;

/** Panoya kopyala (HTTP adresinde de): `await copyText('metin')` → kopyalandıysa true. */
export const copyText = sdk.copyText;

/** Sunucunun alan hataları (`ValidationException::fields`): `errors = fieldErrors(hata)` → `{ alan: 'mesaj' }`. */
export const fieldErrors = sdk.fieldErrors;

/**
 * Canlı şerit izlemesi yalnızca değer değişince çalışsın:
 * `this.$watch(() => this.$store.pulse.version('konu'), whenChanged(() => this.load()))`. Konu modülün olay kaydının
 * adıdır (kodmob-core `PulseFile::touch`).
 */
export const whenChanged = sdk.whenChanged;

/** Para: kuruş ↔ tutar ("12,50" ↔ 1250); sitenin SDK'sındakiyle aynı (`fromMinor`, `toMinor`). */
export const fromMinor = sdk.fromMinor;
export const toMinor = sdk.toMinor;

/**
 * Adres seçici (1.7): `const a = address.mount(öğe, { value: { province, district, neighborhood, street, number }, levels,
 * fixed, number, onChange })` → `{ value, set(değer), ready, destroy() }`; il › ilçe › mahalle › cadde / sokak (Türkiye).
 * İlçe seçilince Merkez mahallesi ve Merkez Caddesi gelir; `value.text` tek satır adres, `provinceName` / `districtName`
 * adlar. Listeler: `address.provinces()`,
 * `address.districts(il)`, `address.neighborhoods(ilçe)`, `address.streets(ilçe, mahalle)`, `address.district(ilçe)`;
 * `address.format(değer, { districtName, provinceName })`. Sunucuda `App\Modules\Addresses\Addresses`. Şablonda bileşen olarak
 * (içe aktarılmaz): `<div x-data="kmAddress({ value: { district: form.ilce }, onChange: (v) => … })"></div>`; ayarda
 * `SettingDefinition(..., 'int', ..., format: 'district')` il ve ilçe seçicisiyle çizilir.
 */
export const address = sdk.address;
