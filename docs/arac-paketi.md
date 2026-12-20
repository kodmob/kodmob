# Araç paketi: yazma, kurma, kataloğa ekleme

Araç, Kodmob projesine eklenen ve Araç Pazarı'nda proje başına açılıp kapanan modüldür. Çatının kendi araçları
(Jarvis, SMS, Çok proje) çatının içindedir; Kodmob'un diğer araçları (Talepler, Domain arama, Teklif hesaplayıcı,
Harita…) ve topluluğunkiler **paket** olarak gelir. Paket ne çatının ne projenin dosyasıdır: `kodmob:upgrade` ona dokunmaz, proje dosyalarınız da
onunla karışmaz. Yayımlanmış paketlerin listesi, getirdikleri sayfa blokları ve kurulum komutları:
**[Keşfet](https://kodmob.github.io/kodmob-explore/)** (panelde Araç Pazarı › Keşfet). Tasarım ve kararlar:
 §6, §9.

## 1. Hızlı başlangıç

```
cd kodmob-core
php artisan kodmob:tool new stok-takibi --label="Stok takibi" --author="Adınız"
php artisan test --filter=StokTakibi        # paketin kendi testi
cd ../kodmob-frontend && npm run build                   # panel sayfası derlemeye girer
```

İskelet `kodmob-core/extensions/stok-takibi/`'ye yazılır ve hemen kuruludur: Araç Pazarı'nda "Topluluk" rozetiyle
görünür, menüde "Proje modülleri" altında sayfası, Proje Ayarları'nda ayarı, Kullanıcılar ve Roller'de yetkisi
vardır.

## 2. Paketin yapısı

```
stok-takibi/
  kodmob-tool.json        tanım (aşağıda)
  php/                    ad alanının kökü (PSR-4): StokTakibiModule.php, controller'lar, servisler
  php/routes.php          (isteğe bağlı) uçlar: /api/v1 altında, araç kapalıyken 404
  database/migrations/    (isteğe bağlı) tablolar
  config/<ad>.php         (isteğe bağlı) ayar dosyası → config('<ad>'): .env değerlerini env() ile yalnızca burada okuyun
                          (canlıda ayar önbelleği kendiliğinden kurulur; başka yerdeki env() orada boş döner)
  panel/stok-takibi.js    (isteğe bağlı) panel sayfasının bileşeni: hazır ES modülü (derlemesiz)
  panel/stok-takibi.html  sayfanın şablonu: düz HTML + Alpine (tanımın "panel" listesi bunları gösterir)
  app/stok-takibi.js      (isteğe bağlı) app'teki sayfanın bileşeni (aynı SDK) ve dil başına şablonu
  app/stok-takibi.tr.html (tanımın "app" listesi; app/stok-takibi.en.html İngilizcesi)
  site/stok-takibi.tr.html  (isteğe bağlı) sitedeki sayfanın dil başına parçası (tanımın "site.routes"u)
  site/stok-takibi.js     (isteğe bağlı) sayfanın betiği (site SDK'sı), site/stok-takibi.css stili
  blocks/<ad>/            (isteğe bağlı) Sayfa düzenleyicinin blokları: block.json, block.html, block.css, block.js, preview.webp
  legal/                  (isteğe bağlı) yasal metinler: genel belgelere parçalar (legal/kvkk/data.tr.html), paketin
                          kendi belgesi (legal/<ad>/doc.json + <dil>.html); §3 Yasal metinler
  i18n/<dil>.json         (isteğe bağlı) modülün sözlüğü: blokların varsayılan metni, site sayfası kaynağının t()'si
  tests/                  PHP testleri (phpunit "Extensions" takımı) ve ön yüz testleri (*.test.mjs; npm test)
  README.md · LICENSE
```

**Tanım (`kodmob-tool.json`):**

Çatının modülleri de (`kodmob-core/app/Modules/<Klasör>/`) aynı dosyayı taşır; farkları: `kind` `core` (çekirdek) de olabilir, `namespace` `App\Modules\<Klasör>`, sürüm, uyum, yazar, lisans, sayfa, tür ve uç alanları yazılmaz (`ToolManifest::framework()`).

| Alan | Açıklama |
|---|---|
| `key` | Klasörün adı; küçük harf, rakam, tire (2–31). Çatının modüllerinin (çekirdek dahil: `users`, `site`…) anahtarlarıyla çakışamaz. |
| `label`, `description` | Araç Pazarı'ndaki ad ve tek cümlelik açıklama (Türkçe). |
| `version` | Paketin sürümü, `x.y.z`. |
| `kodmob` | Uyumlu çatı sürümü: `">=1.0 <2"`, `"^1.0"`. Uyumsuz paket yüklenmez, Araç Pazarı'nda nedeni yazar. |
| `author`, `license`, `homepage` | Yazar, lisans (paketin lisansı sizindir, [ek izin](../LICENSE-EXCEPTION.md); topluluk kataloğu için MIT önerilir), adres. |
| `namespace` | PHP ad alanı, ör. `KodmobTools\\StokTakibi` (JSON'da çift ters eğik çizgi). `App`, `Tests`, `Illuminate`… olamaz. Yayımcıya göre ayrıcalık yok: Kodmob'un paketleri (`Kodmob\…`) de aynı kurallarla yüklenir. |
| `module` | `php/`'deki modül sınıfının adı (`App\Core\Module`'ü genişletir, kancalarını `App\Core\Hooks` arayüzleriyle bildirir). |
| `kind` | (isteğe bağlı) `tool` (varsayılan; Araç Pazarı'nda açılıp kapanır). `base` (temel yapı): kurulu olduğu sürece açık, proje başına kapanmaz. |
| `table_prefix` | (isteğe bağlı) tabloların kısa öneki, ör. `"apt_"`; yoksa tablo adı anahtarla (ya da tekiliyle) başlar. |
| `requires` | (isteğe bağlı) takıldığı modüller, ör. `["commerce"]`: o modül açık değilken paket çalışmaz. |
| `panel` | (isteğe bağlı) derlemesiz panel sayfaları: `key`, `path` (metin, İngilizcesi `en`'de; ya da `{"tr": …, "en": …}`), `label` (metin ya da dil → metin), `icon`, `section` (content, work, inbox, growth, settings), `can`, `guide`, `hint`, `menu`, `script` (`panel/*.js`), `template` (`panel/*.html`), `style` (`panel/*.css`), `surface` (`"app"`: iş sayfası app'te de açılır). §3 Panel. |
| `app` | (isteğe bağlı) app'e (kişinin çalışma alanı, `/app/`) sayfa (adres ve ad `panel`'deki biçimlerle; düz metin ad paketin `messages.en.json`'undan çevrilir): `key`, `path` (metin, İngilizcesi `en`'de; ya da `{"tr": …, "en": …}`), `label` (metin ya da dil → metin), `icon`, `section`, `can`, `menu`, `order`, `group` (menüdeki başlık), `script` (`app/*.js`), `template` (`app/*.html`; `{lang}` dil başına), `style`. §3 App sayfaları. |
| `guides` | (isteğe bağlı) Kılavuz'a rehber: `key`, `surface` (`manage` varsayılan ya da `app`: hangi yüzeyin Kılavuz'u), `title`, `summary` (metin ya da `{"tr": …, "en": …}`), `audience`, `icon`, `tone`, `minutes`, `can` (yetki; `"km_a\|km_b"`), `file` (`guides/<ad>.{lang}.html`; Türkçesi zorunlu). Bağlantı adres yazmaz: `<a data-route="sayfa">`, yüzeyde olmayan sayfa düz metin olur. Örnek: Talepler paketi. |
| `panel_shell` | (isteğe bağlı) panelin her sayfasındaki parça: `script` (`panel/*.js`; girişten sonra bir kez yüklenir, dışa açtığı işlevler Alpine bileşeni olur), `topbar` (`panel/*.html`; üst bardaki yuvaya girer), `style` (`panel/*.css`). Parça sayfa değişimini `km-page` olayından öğrenir (`detail.key`: adresin anahtarı). Örnek: resmî modül `collab`. |
| `public` | (isteğe bağlı) herkese açık uçlar gerekçesiyle, ör. `{"POST v1/shop/payments/stripe": "imzalı bildirim"}`. Mimari testi bu listede olmayan yetkisiz ucu reddeder. |
| `site` | (isteğe bağlı) site sayfaları ve yuvalar: `routes` (ad, dil başına adres `paths`, `title`, `description`, `needs`, bölgeler `zones`; kayıt sayfası `"dynamic": "<kayıt adı>"`), `slots` (başka sayfaya parça). Sayfanın parçası `site/<sayfa>.<dil>.html`. §3 Site sayfaları. |
| `types` | (isteğe bağlı) paketin içerik türlerinin panel tanımı: modül sınıfının `contentTypes()`'ındaki tür adı → `label`, `singular`, `newLabel`, `icon`, `slug`, `record`, `can`, `orderable`, `guide` (profilin `panel.js` `TYPES` biçimi). Panel menüsü, adresleri ve düzenleyicisi buradan; sitedeki sayfası `site.routes`'ta. Örnek: Mağaza (`products`), Rezervasyon (`tours`). |

Composer gerekmez: ad alanı çalışma anında `php/`'ye bağlanır (paylaşımlı hostingde sunucuda komut çalışmayabilir).
Paketin dışarıdan kütüphane ihtiyacı varsa bugün desteklenmiyor (bkz. §7).

## 3. Kurallar (çatınınkiyle aynı)

- **Modül kancaları** (`php/<Ad>Module.php`; her kanca bir arayüz, `App\Core\Hooks`: `implements ProvidesCapabilities,
  ProvidesSettings…`, kanca yöntemi arayüzsüz yazılmışsa paket yüklenmez): `capabilities()` (yetkiler, `km_` ile başlar), `settings()`
  (`SettingDefinition`; Proje Ayarları'nda kendiliğinden çizilir, `scope: 'system'` Sistem Ayarları'na),
  `events()` (olaylar ve İşlem Geçmişi başlıkları), `boot()`, `schedule()`, `health()` (Sistem Sağlığı kartı).
  Araç kapalıyken modül hiç yüklenmez: yetkisi, ayarı, olayı, zamanlanmış görevi yoktur.
- **Uçlar** (`php/routes.php`): panel ucu `auth.jwt` + `cap:<yetki>` ister; yazma rotasının adı
  (`->name('stok_takibi.updated')`) modülün `events()`'inde tanımlı olmalı; rota adları tekil (rota önbelleği): aynı
  olayı yazan ikinci uç adsız kalır, `->defaults('event', 'stok_takibi.updated')`. Herkese açık uç topluluk paketinde
  önerilmez (gerekirse README'de gerekçesiyle). Hata: `DomainException` / `ValidationException::fields()` (Türkçe).
  Gizli değer `Core\Support\Secret::seal()` ile saklanır, panele geri gönderilmez.
- **Liste uçları**: `items` döndüren her GET ucu üç türden biridir. Büyüyebilen liste **`paged`** (`paged:50`:
  varsayılan sayfa boyu): sorgu `ListQuery::fromRequest()` ile (sayfa, arama `q`, süzgeç, sıralama; ara katman doğrular,
  hatalı değer 422), yanıt `ListResult` (`items`, `total`, `page`, `per_page`, `pages`, `facets`); tablo varsa
  `TableRepository::paginate()`, birleşimli SQL için `ListResult::fromQuery()` (arama sütunları, süzgeç ve sayı,
  sıralama beyaz listesi, toplamlar), hesaplanan rapor için `ListResult::fromRows()`. Bilinmeyen sıralama 422. Büyüyemeyen küme
  (ayar tanımları, bir kaydın ekleri, sepetin satırları) **`bounded`** (en çok 500 satır). Kronolojik akış (mesajlar,
  bildirimler, gönderiler) **`cursor`** (`cursor:30`: varsayılan dilim): sorgu `CursorQuery::fromRequest()`
  (`cursor`, `limit`; hatalı değer 422), yanıt `CursorResult::fromQuery($sorgu, $imleç, ['p.id' => 'desc'], $biçim)`:
  `{ items, next }`, istemci "Daha fazla göster" ile `?cursor=<next>` ister (sayfa numarası yok, dilimler kaymaz).
  Testlerde `ListContract` işaretsiz liste ucunu düşürür. Panelde tablo `serverSource('/uç')` (SDK) ile okur;
  `localSource` yalnızca sınırlı kümeler için. `paged`/`bounded` ve `cursor`'un `next`'i 1.0'da
  var (`"kodmob": ">=1.0 <2"`).
- **Veritabanı**: migration'lar SQLite, MySQL/MariaDB ve PostgreSQL'de çalışmalı; tablo adı anahtarla başlasın
  (`stok_takibi_urunler`; tekili de olur: `licenses` → `license_devices`) ya da tanımın `table_prefix`'iyle. Tablo kuran
  paket `backup()` tanımlar (yoksa verisi yedeğe ve aktarıma girmez). İkisini `kodmob:tool check` denetler (uyarı;
  `--strict` hata sayar); tabloların son hâlini migration'ların `up()`'ından okur (`Schema::create`, `rename`, `drop`),
  bu yüzden adları düz metin yazın. Eski adlı tabloyu yeni migration'da `Schema::rename('products', 'license_products')`
  ile taşıyın. Sürüme özgü SQL yazmayın (`App\Core\Database\Sql`).
- **Çok proje**: paket kurulumun tamamınındır, her proje kendi veritabanında tablolarını ve verisini tutar.
  Yol ve adres için `storage_path()`, `Paths::…`; istek içi statik önbellek tutmayın (site değişince kalır).
- **Panel:** sayfalar tanımın `panel` listesinde; panel açılırken öğrenir (`GET /api/v1/extensions`), sayfa ilk
  açılınca dosyaları `GET /api/v1/extensions/<anahtar>/panel/…` adresinden iner (sürümlü, önbellekli). Sitenin
  derlemesi modüle dokunmaz; Kodmob'un paketleri de aynı yoldan gelir.

  ```json
  "panel": [{ "key": "stok-takibi", "path": "stok-takibi/:tab?", "label": "Stok takibi", "icon": "package",
              "section": "content", "can": "km_use_stok_takibi", "guide": "Turdaki kısa tanıtım.",
              "script": "panel/stok-takibi.js", "template": "panel/stok-takibi.html" }]
  ```

  Sayfa anahtarı aracın anahtarıyla başlar (`stok-takibi`, `stok-takibi-rapor`); `can` zorunlu (araç kapalıyken
  sayfa görünmez). `script` bir ES modülüdür; dışa açtığı işlevler Alpine bileşeni olur (`export function
  kmStokTakibi() { … }`, şablonda `x-data="kmStokTakibi"`). `template` HTML + Alpine; panelin bileşen sınıfları
  (`pn-*`, `card`, `btn`, `badge`, `input`…) kullanılır, Tailwind'in yalnızca çatıda geçen sınıfları vardır: paketin
  kendi stili `style` dosyasıyla gelir. CSP: satır içi stil ve betik yok. Dosyalar `panel/` (ve `public/`) dışından
  verilmez.

  **Panel SDK'sı** (`/panel/sdk.js`, sürüm 1; yönetim `/yonetim/` ya da `/manage/`'de olsa da SDK bu adreste): modül çatının iç dosyalarını değil yalnızca bunu içe aktarır.

  ```js
  import { http, toast, confirmAction, href, navigate, fmt, pt, localSource } from '/panel/sdk.js';
  ```

  `http` API istemcisi (`http.get('/tools/stok-takibi')`, adresler `/api/v1`'e göre), `toast` bildirim,
  `confirmAction` onay penceresi, `href` / `navigate` panel adresi, `fmt` biçimlendirme, `pt` (metni olduğu
  gibi döndürür; uyumluluk için), `localSource` tablo verisi; tablo bileşeni `kmGrid` şablonda hazır. `copyText` panoya kopyalar (HTTP
  adresinde de), `fieldErrors(hata)` sunucunun alan hatalarını (`{ alan: 'mesaj' }`) verir, `whenChanged` canlı şerit
  izlemesini yalnızca değişimde çalıştırır (`$watch(() => $store.pulse.version('konu'), whenChanged(yükle))`; konu
  sunucuda `PulseFile::touch('konu')`). Durum rozeti: `defineStatus('stok', { … })`, şablonda `status('stok', değer)`.
  Adres (1.7): `address.mount(öğe, { value, levels, fixed, number, onChange })` il › ilçe › mahalle › cadde / sokak
  seçicisi, listeler `address.provinces()`, `address.districts(il)`…, `address.format(değer)`; sunucuda
  `App\Modules\Addresses\Addresses` (docs/gelistirici/10-kayitlar.md › Adres).
  Tam liste `public/panel/sdk.js`'in başında. SDK'ya eklenen araç geriye uyumludur;
  kaldırma ya da imza değişikliği yeni SDK sürümüdür ve çatının ana sürümüyle gelir (tanımdaki `kodmob` koşulu).

  **Kaynaktan derleme (isteğe bağlı):** sayfa büyürse kaynak `panel/src/<sayfa anahtarı>.js` (birden çok dosya, npm
  paketleri; SDK `import { http } from 'kodmob'` diye de yazılabilir) ve `panel/src/<sayfa anahtarı>.njk` (Nunjucks
  parçaları) olur; `kodmob-frontend`'de `npm run module:build -- <modül klasörü>` bunları tanımdaki `script` ve
  `template` dosyalarına derler (`--check`: çıktı güncel mi). Derlenmiş dosyalar modülle birlikte gelir; kurulan
  yerde derleme olmaz. Modülün klasörü dışından (çatının dosyalarından) içe aktarma reddedilir.
- **App sayfaları** (`app`): oturumu olan herkesin çalışma alanına (`/app/`, İngilizcesi `/en/app/`) sayfa. Panel
  sayfasıyla aynı yol: derlemesiz ES modülü ve HTML + Alpine şablonu, SDK aynı (`/panel/sdk.js`; app'te `surface`
  `'app'`). Dosyalar `GET /api/v1/extensions/<anahtar>/app/…` adresinden iner; app açılırken `GET /api/v1/extensions`'ın
  `app` listesini okur, adresleri ve menüyü kurar.

  ```json
  "app": [{ "key": "stok-takibi", "path": { "tr": "stoklarim", "en": "stock" },
            "label": { "tr": "Stoklarım", "en": "My stock" }, "icon": "package", "order": 30,
            "can": "verified", "script": "app/stok-takibi.js", "template": "app/stok-takibi.{lang}.html" }]
  ```

  `path` app'in altındaki adres (en çok dört parça; `bildirimler` app'in; `hesabim/…` ve `account/…` yalnızca
  `section: "account"` ile, Hesabım'ın sekmesi olur); tek metin verilirse her dilde aynı. `label` menüdeki ad (Türkçesi zorunlu). `can`: boş (oturumu olan herkes), `verified` (e-postası ya da
  telefonu doğrulanmış) ya da bir yetki adı; kişiye göre koşul ("eczanesi var mı", "kurumun yöneticisi mi") modülün
  `boot()`'unda `App\Modules\Account\AppPageGates::define('<anahtar>', fn (User $u) => …)` ile (koşul tutmazsa sayfa
  menüde ve adreste yok). Sunucunun uçları kendi denetimini yine yapar. `section` app'in bir
  bölümüne (`account`…) koyar, verilmezse sayfa kendi bölümüdür; `order` menüdeki sıra (küçük önce, 50), `menu: false`
  menüde göstermez (adresle açılır); `group` (isteğe bağlı, metin ya da dil → metin) menüdeki başlıktır: paketin
  kendi bölümleri aynı başlık altında toplanır (ör. "Tanımlar", "Raporlar"; sol menü düzeninde başlık olarak görünür).
  `template`'teki `{lang}` arayüzün diliyle değişir (dosyası yoksa Türkçesi). Şablon yönetim sayfasınınkiyle aynı
  yükleyiciden geçer (1.4): tablo (`kmGrid`) hazır, `<!--km:grid-->`, `<!--km:calendar-->`, `<!--km:attachments-->` ve iş
  bileşenlerinin işaretleri (`<!--km:heatmap|sortlist|log|color-->`) açılır.
  **Kaynaktan derleme (1.4, isteğe bağlı):** `app/src/<betik>.js` → tanımdaki `script` (`app/<betik>.js`; sayfalar
  aynı betiği paylaşabilir) ve `app/src/<şablon>.njk` → `template` (`app/<şablon>.{lang}.html` sözlüğün her dili
  için, `i18n/<dil>.json`; şablonda `t('a.b')` ve `locale`, dilde olmayan anahtar Türkçesinden). `npm run
  module:build -- <klasör>`. Şablonun Tailwind sınıfları panelinkiler gibi projenin derlemesinde üretilir
  (`extensions/*/app/**`, 1.4.1); derlemesiz kurulan pakette çatıda olmayan sınıf `style` dosyasıyla gelir.
  **Betiğin metinleri (1.5):** `import { t } from 'kodmob'`; `t('stok.kaydedildi', { ad })` sözlüğün `client` dalından
  (`{"client": {"stok": {"kaydedildi": "{ad} kaydedildi"}}}`; çoğul `{ "one": …, "other": … }` ve `count`).
  Derleyici dalı her dilin şablonuna gömer (`data-km-strings`; dilde olmayan anahtar Türkçesinden), anahtar her dilde
  yoksa durur. Şablon sayfaya girince hazırdır: betiğin üst düzeyinde (modül sabiti) değil, bileşenin içinde çağırın.
  Sunucu sayfanın adresini `App\Modules\Account\AppUrl::to('stok-takibi', $dil, ['sorgu' => …])` ile kurar
  (e-postadaki bağlantı). Örnek: Kodmob'un Kurumlar paketi (`orgs`).
- **İş sayfası app'te**: yönetim sayfasına `"surface": "app"` yazın; aynı betik ve şablon app'te de açılır
  (`/app/<path>`, İngilizcesi `en`; `talepler/:id?` → `/app/talepler/12`), menüde `section`'ın bölümünde (`inbox`
  Gelenler, `work` İş), koşulu `can`. SDK iki yüzeyde aynı (`surface` hangisinde olduğunu söyler); tablo, takvim ve
  ekler işaretleri app'te de genişler. Uçlarınız `km_access_panel` istemesin (her uç kendi yetkisini): app'te yönetime
  giremeyen kişi de çalışır. Örnek: Talepler paketi (`briefs`).
- **Site sayfaları** (`site.routes`): modül kurulunca sitede açılır, derleme gerekmez. Sayfa temanın genel modül
  kabuğuna yerleşir (üst menü, alt bilgi, stil temanındır):

  ```json
  "site": { "routes": [{
      "name": "stokDurumu", "page": "stok-takibi",
      "paths": { "tr": "/stok/", "en": "/stock/" },
      "title": { "tr": "Stok durumu", "en": "Stock" }, "description": { "tr": "…", "en": "…" },
      "noindex": false, "sitemap": true,
      "zones": { "stokDurumu.main": { "label": "Stok sayfası", "blocks": [{ "type": "stok-kart" }] } }
  }] }
  ```

  Adres dilin önekiyle verilir (`/en/stock/`); temanın aynı adlı ya da aynı adresli sayfası önce gelir (tema
  özelleştirir). `dynamic: true` ve adreste bir `:slug`: kayıt sayfası (verisi ve <head>'i modülün PHP'sinden,
  `PageData::provide()`). Parça `site/<page>.<dil>.html` (o dilde yoksa varsayılan dilinki); içinde
  `km://route/<rota>[/<kayıt>]` sitenin o dildeki adresine, `<!--km:zone x.y--><!--/km:zone-->` Sayfa düzenleyicinin
  bölgesine çevrilir (düzenlenmemiş bölge `zones`'taki ilk bloklarla çizilir). Başlık, açıklama, kanonik adres, diğer
  dillerdeki karşılıklar ve dil seçici rotanın tanımından; site haritası, önbellek bugünkü gibi.

  **Site SDK'sı** (`/sdk/site.js`, sürüm 1): sayfanın betiği sitenin betiğinden önce çalışır, Alpine bileşenini
  kuyruğa bırakır; araçlar bileşenin içinde hazırdır: `http`, `toast`, `fmt`, `t` (modülün istemci metinleri, yoksa
  temanınkiler), `lang`, `intlLocale`, `alternates`, `fieldErrors` (422 alan hataları), `fromMinor` / `toMinor` (para),
  `push` (anlık bildirim: `permission`, `subscribe`, `unsubscribe`), `webmcp` (yapay zekâ ajanlarına araç:
  `register({ name, description, inputSchema, execute })` destekleyen tarayıcıda kaydeder, yoksa null; `supported()`.
  Ajana kişisel veri vermeyin), `map` (1.6: `await map(öğe, { center, zoom, points: [{ lat, lng, title, text, url,
  link, icon, color }] })` → `{ setPoints, fit, destroy }`; Leaflet ilk çağrıda iner, altlık Harita paketinden, kurulu
  değilse söz hatayla döner; `icon` ikon setinden pin, metinler kaçışlı; öğenin yüksekliği bloğun stilinden),
  `address` (1.7: `await address(öğe, { value: { province, district, neighborhood, street, number }, levels, fixed,
  onChange })` → `{ value, set, destroy }`; Türkiye il › ilçe › mahalle › cadde / sokak, `value.text` tek satır):

  ```js
  import { component, http, t } from '/sdk/site.js';
  component('stokPage', () => ({ items: [], async init() { this.items = await http.get('/stock'); } }));
  ```

  **İstemci metinleri:** modülün sözlüğünde `client` (`i18n/<dil>.json` → `{"client": {"stok": {"saved": "…"}}}`);
  sayfada modülün parçası varsa sunucu o dilin metinlerini sayfaya ekler, `t('stok.saved')` okur. Şablonun anahtarı
  (`stok.saved`) betiğe gitmez: betiğin her düz `t('…')` anahtarı `client` dalında her dilde olmalı, yoksa
  `npm run module:build` durur.

  **Yuvalar (başka sayfaya parça):** bir sayfa `<!--km:slot ad-->` ile yer açar (modülün sayfası ya da temanın
  kabuğu); modül tanımında `"site": { "slots": { "site.header": "stok-baslik" } }` parçasını (`site/stok-baslik.<dil>.html`,
  isteğe bağlı `.js` / `.css`) oraya koyar. Modül kapalıyken gelmez; sayfanın sahibi modül adı bilmez. Çatının yuvaları:
  `site.header` (temanın başlığı), herkese açık profilin `profile.actions`'ı (kişinin adının altındaki düğmeler,
  veri `$store.km.profile`: `username`, `name`). Profile bölüm (kişinin paylaştıkları) yuvayla değil kayıtla:
  `App\Modules\Account\PublicProfile::section()`. Kişinin çalışma alanına sayfa vermek için app sayfası kullanın
  (`app`, yukarıda).

  **Yasal metinler:** paket kişisel veri işliyorsa genel belgelere kendi paragrafını verir: KVKK'nın veri tablosuna
  satır `legal/kvkk/data.<dil>.html`, saklama süresi `legal/kvkk/retention.<dil>.html`, gizlilik politikasına bölüm
  `legal/privacy/sections.<dil>.html` (yerlerin listesi: [09 Yasal belgeler](gelistirici/09-yasal-belgeler.md)).
  Sıra `legal/legal.json` `{"order": 10}`. Kendi belgesi (ör. formun aydınlatma metni) `legal/<ad>/doc.json` +
  `<dil>.html`: başlık dil başına tanımda, adres `/yasal/<paths>/`; formdaki bağlantı `km://route/<ad>`. Hepsi
  derlemesiz gelir, paket kapalıyken görünmez. Örnek: resmî `briefs` ve `newsletter`.

  **Kişinin sayfaları app'te** (App sayfaları, yukarıda); tanımın eski `account` / `portal` bölümleri okunmaz
  (`kodmob:tool check` uyarır). Kurumun ucu kurumu ve rolü Kurumlar
  paketinden alır (`Kodmob\Orgs\Orgs::context($request, $kişi, 'manager')`); kurum silinirken modülün kayıtları için
  `Orgs::onDelete(fn (int $orgId) => …)`.

  **Sitenin parçasında tablo, takvim, grafik:** parça (sitenin sayfası ya da yuvası) panel sayfasıyla aynı işaretlemeyi kullanır; site SDK'sının `mount()`'u
  işaretleri açar, bileşenler (`kmGrid`, `kmCalendar`, `kmChart`) kayıtlıdır. Ayarlar ve olaylar paneldekiyle aynı
  (`grid-open`, `grid-action`, `grid-bulk`; takvimde `source({ from, to })`; grafikte `donut`, `meter`, `bar`, `line`).
  Kod ve stil yalnızca parçada işaret varsa iner (sitenin öteki sayfalarına girmez); görünüm sitenin belirteçlerinden,
  profilin `site.css`'i boyar. Tabloda `can` isteyen işlem sitede görünmez (oturum deposu panelin); yetkiyi uç denetler.

  ```html
  <div x-data="stokYonetim">
    <div x-data="kmGrid(grid)" @grid-open="ac($event.detail.row)"><!--km:grid--></div>
    <div x-data="kmCalendar(takvim)"><!--km:calendar--></div>
    <div x-data="kmChart(ozet)"></div>
  </div>
  ```

  ```js
  import { component, http, localSource } from 'kodmob';

  component('stokYonetim', () => ({
      grid: {
          id: 'stok-yonetim',
          // Sunucu listesi (`{ items, total, facets }`) ya da bellek içi: localSource(satırlar, { search, facets, sums }).
          source: async (q) => localSource((await http.get('/stok/items')).items, { search: ['ad'], facets: ['durum'] })(q),
          columns: [{ key: 'ad', label: 'Ad', card: 'title' }, { key: 'adet', label: 'Adet', format: 'number' }],
      },
      takvim: { source: async ({ from, to }) => (await http.get(`/stok/teslimler?from=${from}&to=${to}`)).items },
      ozet: { type: 'donut', items: [{ label: 'Stokta', value: 42, tone: 'success' }, { label: 'Bitti', value: 3, tone: 'danger' }] },
      ac(row) { /* satıra tıklandı */ },
  }));
  ```

  **Telefonla giriş:** çatının girişinde (giriş yöntemi sözleşmesi; SMS ile giriş paketi `sms-login`): numara →
  SMS kodu → giriş, numara kayıtlı değilse aynı kodla ad ve onay. Kurumlar paketi davetleri e-postayla ya da telefonla gönderir; telefonla davet kişi o numarayı doğrulayınca
  Kurumlarım'da görünür.

  **Kaynaktan derleme:** `site/src/<page>.njk` (Nunjucks; `t('a.b')` modülün sözlüğünden, `url('home')`,
  `zone('x.y')`, `locale`), `site/src/<page>.js` (`import … from 'kodmob'` site SDK'sına) ve `.css`;
  `npm run module:build -- <klasör>` dil başına parçaları ve dosyaları yazar.
- **Bloklar** (`blocks/<ad>/`): biçim çatınınkiyle aynı (`docs/gelistirici/08-bloklar.md`); modül kurulunca
  düzenleyicide görünür, kapanınca kalkar (sayfadaki kopyası çizilmez). Varsayılan metin düz, dil nesnesi
  (`{"tr": "…", "en": "…"}`) ya da modülün sözlüğünden `@anahtar.yolu`. `block.css` yalnızca blok sayfadaysa
  `<head>`'e, `block.js` (`init(el)`) yalnızca blok sayfadaysa iner. Şablonda satır içi stil, betik ya da olay
  özniteliği (`onclick`) olmaz; çatının ya da temanın aynı adlı bloğu varsa modülünkü yüklenmez (Araç Pazarı'nda
  nedeni yazar).
- **Kişisel veri** yapay zekâ sağlayıcısına gönderilmez; ayar kapalıyken dışarıya istek atılmaz.

## 4. Kurma ve güncelleme

**Panelden (derlemesiz):** Ayarlar › Araç Pazarı › Keşfet › **Kur**. Yalnızca topluluk kataloğundaki paket kurulur:
indirilir, `sha256` özeti katalogdakiyle karşılaştırılır, `extensions/<anahtar>/`'a açılır, tabloları ana projede ve her
alt projede kurulur; araç hemen çalışır. Kurulu sekmesinde yeni sürüm varsa **Güncelle**, menüde **Paketi kaldır**
(dosyalar silinir, tabloları ve verisi kalır). Paketler ana projeden kurulur (kurulumun tamamınındır), her proje
kendi Kurulu sekmesinden kapatır. Elinizdeki paket **Zip'ten yükle** ile kurulur (WordPress'teki gibi): tanımı okunur,
kuruluysa sürümler gösterilip onay istenir; en çok 20 MB; `.env` `KODMOB_PACKAGE_UPLOAD=false` bunu kapatır. Paket
zip'i: `php artisan kodmob:tool pack <klasör> --out=<klasör>` (aynı kaynaktan aynı zip ve sha256). Panelden kurulan paketin PHP tarafı, panel ve app
sayfaları, site sayfaları, blokları ve yasal metinleri derlemesiz çalışır; yalnızca paketin yeni Tailwind sınıfları
sitenin stiline bir sonraki derlemede girer.

**Komut satırından (geliştirici):**

```
php artisan kodmob:add ../indirilenler/stok-takibi            # klasör
php artisan kodmob:add ../indirilenler/stok-takibi-main.zip   # zip (tek üst klasörlü olabilir)
php artisan kodmob:add stok-takibi                            # katalogdan: indirir, sha256 özetini denetler
php artisan kodmob:add stok-takibi --update                   # kurulu paketin yerine yenisi
php artisan kodmob:tool list                                  # kurulu ve yüklenemeyen paketler
php artisan kodmob:tool check stok-takibi                     # tanım, uyum, testler, tablo öneki ve yedek (--strict)
```

Komutla kurulunca: tablolar için `php artisan migrate` (canlıda kurulum adresi `/api/v1/setup?token=…` bütün projelerin
tablolarını kurar), panel sayfası için `kodmob-frontend`'de derleme, paketi yükleme.

**Kaldırma:** Araç Pazarı › Kurulu › Paketi kaldır ya da `kodmob-core/extensions/<anahtar>/` klasörünü silip derleyin.
Tabloları ve verisi kalır (elle silinir).

## 5. Kataloğa ekleme (topluluk)

Katalog ayrı bir depodadır: **[github.com/kodmob/kodmob-explore](https://github.com/kodmob/kodmob-explore)**; listesi
[kodmob.github.io/kodmob-explore](https://kodmob.github.io/kodmob-explore/) sayfasında. Kodmob'un paketleri de oraya aynı
biçimde girer (açık depoda paket yoktur). Topluluk paketinin yolu:

1. **Hazırla:** `php artisan kodmob:tool check <anahtar> --strict` geçiyor; paket kuruluyken `php artisan test` geçiyor;
   paketin kendi testleri var. Tanımda yazar, lisans ve `"kodmob": ">=1.0 <2"` gibi uyumlu sürüm aralığı.
2. **Ekle:** kodmob-explore'u çatallayın (fork), paket klasörünü `tools/<anahtar>/`'a kopyalayın. Orada
   `node scripts/build-catalog.mjs --check`: çekme isteğinde CI'nin çalıştırdığı denetim budur (tanım alanları, sürüm,
   uyumlu çatı, modül sınıfı, `Kodmob\` ad alanı yalnızca Kodmob'un).
3. **Çekme isteği:** şablondaki kontrol listesini işaretleyin (aşağıda). Bakımcı paketi kurup testlerini çalıştırır.
4. **Birleşince:** CI `dist/<anahtar>-<sürüm>.zip`'i (belirlenimci: aynı içerik, aynı sha256) ve `catalog.json`'u üretip
   depoya yazar; `catalog.json` elle yazılmaz. Kurulumlar kataloğu en çok 6 saatte bir okur (Araç Pazarı › Keşfet ›
   **Yenile** hemen okur); okunamazsa son kopya, o da yoksa çatıyla gelen `kodmob-core/resources/marketplace/catalog.json`.
5. **Doğrulanmış:** inceleyen bakımcı `verified.json`'a `"<anahtar>@<sürüm>"` ekler; Keşfet o sürüme rozet koyar.

Yeni sürüm, `version`'ı yükselten ayrı bir çekme isteğidir (eski zip katalogdan kalkar). Katalog adresi `.env`'de
`KODMOB_MARKETPLACE_URL` (boş: dışarı istek yok). Örnekler: `merhaba` (en küçük paket), `netgsm` (SMS sağlayıcısı).

**Kontrol listesi** (çekme isteğinin şablonunda; inceleyen doğrularsa `verified.json`'a ekler):

- [ ] `php artisan kodmob:tool check <anahtar> --strict` geçiyor; tanımda lisans ve yazar dolu
- [ ] Paket kuruluyken `php artisan test` geçiyor (çatının `ArchitectureTest`'i paketin uçlarını da denetler:
      her uç `cap:`, yazma rotalarının adı İşlem Geçmişi'nde) ve `npm run test:db` üç veritabanında geçiyor
- [ ] Paketin kendi testleri var (`tests/`), panel sayfası varsa derleme hatasız
- [ ] Gizli değerler `Secret` ile; kişisel veri yapay zekâya gitmiyor; ayar kapalıyken dışarıya istek yok
- [ ] Arayüz metinleri Türkçe, kullanıcının dilinde; README kurulumu ve ne yaptığını anlatıyor
- [ ] Klasörde yalnızca paketin dosyaları (derleme çıktısı, `node_modules`, `vendor`, gizli değer yok)

**"Doğrulanmış"** yalnızca incelenen sürüm içindir; paket sunucuda çatıyla aynı yetkiyle çalışır (veritabanı,
dosyalar). Yalnızca güvendiğiniz paketi kurun.

### Ücretli modül

Paketinizi satabilirsiniz. Kodmob AGPL-3.0'dır, ama araç paketleri için bir
[ek izin](../LICENSE-EXCEPTION.md) vardır: paketin lisansı sizindir, kapalı ve ücretli olabilir. Koşulu iki tane: paket
çatıyla yalnızca araç paketi arayüzleri üzerinden konuşur (tanım, modül kancaları, kayıtlar, panel noktaları, API), ve
içinde çatının dosyalarının kopyası ya da değiştirilmiş hali bulunmaz. Çatıda bir değişiklik gerekiyorsa onu çatıya
katkı olarak gönderin.

```
php artisan kodmob:tool new stok-pro --label="Stok Pro" --author="Ticari unvanınız" --ticari
```

İskelet MIT yerine ticari `LICENSE` ("kaynak görülebilir, dağıtılamaz"), tanımda `"license": "Ticari"` ve
`LISANS-SOZLESMESI.md` yazar. Bu sonuncusu [sözleşme şablonundan](sablonlar/TICARI-LISANS.md) gelir: proje başına
lisans, bir yıl güncelleme ve destek, yasaklar, sorumluluk sınırı, cayma hakkı, KVKK. Köşeli parantezli yerleri
doldurup bir avukata inceletin.

- **Ad:** "<Ürününüzün adı> — Kodmob modülü"; "Kodmob X" değil ([TRADEMARK.md](../TRADEMARK.md)).
- **Dağıtım:** zip'i (`kodmob:tool pack`) satış sonrası müşteriye verin; Araç Pazarı › Zip'ten yükle ile kurulur.
  Herkese açık kataloğa ücretli paketin kodu konmaz. Keşfet kataloğundaki girdiye isteğe bağlı `commercial` alanı
  eklenebilir: Keşfet kartında fiyat rozeti ve **Satın al** düğmesi görünür (`return_url` ile).

  ```json
  "commercial": {
      "price": 1000, "currency": "TRY", "prices": { "TRY": 1000, "USD": 20, "EUR": 20 }, "period": "once",
      "purchase_url": "https://…", "server": "https://lisans.ornek.com/api", "product": "stok-pro"
  }
  ```

  `prices` para birimine göre fiyatlardır (rozet hepsini gösterir); `period` `monthly`, `yearly` ya da `once`.
- **Anahtarla kurulum (lisans sunucusu):** `server` ve `product` varsa Keşfet'te paketin yalnızca **vitrini** durur
  (`"shell": true`: tanım, README, LICENSE, sözleşme ve boş modül sınıfı; katalog başka dosyayı reddeder). Satın alan
  müşteri lisans anahtarıyla kurar: panelde **Anahtarla kur**, komutla `php artisan kodmob:add stok-pro --license=KML1…`.
  Çatı `POST {server}/v1/license/download { key, device, product }` ile indirme adresini ve özeti alır, indirileni
  özetle doğrular; anahtar kurulumda şifreli saklanır (`storage/app/package-licenses.json`), güncellemede yeniden
  sorulmaz. `device` masaüstünde `KODMOB_DEVICE_ID`, sunucuda kurulumun APP_KEY'inden türer (lisansın cihaz sınırı
  buna göre sayılır). Vitrin kopyası hiçbir yoldan kurulmaz, klasörde de yüklenmez. Çalışırken lisans denetimi
  (gerekiyorsa) paketin kendi içindedir; çatıya koruma kodu girmez.
- **Bağımlılık:** pakete eklediğiniz kütüphanelerin lisansı kapalı kaynak dağıtıma uygun olmalı (MIT, BSD, Apache;
  GPL değil).

## 6. Geliştirirken

- Paketi kendi deposunda geliştirip denemek için: `kodmob-core/extensions/<anahtar>` klasörüne bağlantı
  (Windows: `New-Item -ItemType Junction`, Linux/macOS: `ln -s`) ya da `KODMOB_EXTENSIONS` ortam değişkeniyle başka
  klasör. Sitenin derlemesi paketi okumaz.
- Çatının testleri kurulu paketlerden bağımsızdır (`Tests\TestCase::$extensions`); paketin testleri (`Tests\`
  dışındaki ad alanı) ve `ArchitectureTest` paketleri yükler.
- Paketin ön yüz testleri `tests/*.test.mjs` (`node:test`): `npm test` kurulu paketlerinkini de çalıştırır, bağlantı
  klasöründekiler dahil (kodmob-frontend/scripts/test.mjs). Göreli yol paketin kurulu yerinden
  (`kodmob-core/extensions/<anahtar>/tests/`) çözülür; panel betiğinin `kodmob`'u panel SDK'sına, blok betiğinin
  `/sdk/site.js`'i site SDK'sına gider (araçları sınamada `globalThis.kodmobSite`'a konur).
- Örnek paket: `kodmob-core/tests/fixtures/extensions/merhaba` (`kodmob:tool new` çıktısı; uçtan uca testler Kodmob'un
  ücretsiz paketlerinin yanına kurar, `extensions.spec` onu sınar).

## 7. Bugün olmayanlar

- Composer bağımlılıkları.
- Paketin panel şablonlarındaki metinlerin çevrilmesi: adlar, menü, yetkiler, ayarlar ve sunucu mesajları paketin
  `messages.en.json`'uyla İngilizce; şablonun kendi metni yazıldığı dilde.
