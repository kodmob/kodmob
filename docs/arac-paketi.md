# Araç paketi: yazma, kurma, kataloğa ekleme

Araç, Kodmob projesine eklenen ve Araç Pazarı'nda proje başına açılıp kapanan modüldür. Çatının kendi araçları
(Jarvis, SMS, Çok proje) çatının içindedir; Kodmob'un diğer araçları (Talepler, Domain arama, Teklif hesaplayıcı,
Harita…) ve topluluğunkiler **paket** olarak gelir. Paket ne çatının ne projenin dosyasıdır: `kodmob:upgrade` ona dokunmaz, proje dosyalarınız da
onunla karışmaz. Tasarım ve kararlar:  §6, §9.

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
  panel/stok-takibi.js    (isteğe bağlı) panel sayfasının bileşeni: hazır ES modülü (derlemesiz)
  panel/stok-takibi.html  sayfanın şablonu: düz HTML + Alpine (tanımın "panel" listesi bunları gösterir)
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
| `kodmob` | Uyumlu çatı sürümü: `">=3.0 <4"`, `"^3.0"`. Uyumsuz paket yüklenmez, Araç Pazarı'nda nedeni yazar. |
| `author`, `license`, `homepage` | Yazar, lisans (paketin lisansı sizindir, [ek izin](../LICENSE-EXCEPTION.md); topluluk kataloğu için MIT önerilir), adres. |
| `namespace` | PHP ad alanı, ör. `KodmobTools\\StokTakibi` (JSON'da çift ters eğik çizgi). `App`, `Tests`, `Illuminate`… olamaz. Yayımcıya göre ayrıcalık yok: Kodmob'un paketleri (`Kodmob\…`) de aynı kurallarla yüklenir. |
| `module` | `php/`'deki modül sınıfının adı (`App\Core\Module`'ü genişletir, kancalarını `App\Core\Hooks` arayüzleriyle bildirir). |
| `kind` | (isteğe bağlı) `tool` (varsayılan; Araç Pazarı'nda açılıp kapanır). `base` (temel yapı): kurulu olduğu sürece açık, proje başına kapanmaz. |
| `table_prefix` | (isteğe bağlı, 4.7.1) tabloların kısa öneki, ör. `"apt_"`; yoksa tablo adı anahtarla (ya da tekiliyle) başlar. |
| `requires` | (isteğe bağlı) takıldığı modüller, ör. `["commerce"]`: o modül açık değilken paket çalışmaz. |
| `panel` | (isteğe bağlı) derlemesiz panel sayfaları: `key`, `path`, `label`, `icon`, `section` (content, inbox, growth, settings), `can`, `guide`, `hint`, `menu`, `script` (`panel/*.js`), `template` (`panel/*.html`), `style` (`panel/*.css`). §3 Panel. |
| `panel_shell` | (isteğe bağlı) panelin her sayfasındaki parça: `script` (`panel/*.js`; girişten sonra bir kez yüklenir, dışa açtığı işlevler Alpine bileşeni olur), `topbar` (`panel/*.html`; üst bardaki yuvaya girer), `style` (`panel/*.css`). Parça sayfa değişimini `km-page` olayından öğrenir (`detail.key`: adresin anahtarı). Örnek: resmî modül `collab`. |
| `public` | (isteğe bağlı) herkese açık uçlar gerekçesiyle, ör. `{"POST v1/shop/payments/stripe": "imzalı bildirim"}`. Mimari testi bu listede olmayan yetkisiz ucu reddeder. |

Composer gerekmez: ad alanı çalışma anında `php/`'ye bağlanır (paylaşımlı hostingde sunucuda komut çalışmayabilir).
Paketin dışarıdan kütüphane ihtiyacı varsa bugün desteklenmiyor (bkz. §7).

## 3. Kurallar (çatınınkiyle aynı)

- **Modül kancaları** (`php/<Ad>Module.php`; her kanca bir arayüz, `App\Core\Hooks`: `implements ProvidesCapabilities,
  ProvidesSettings…`, kanca yöntemi arayüzsüz yazılmışsa paket yüklenmez): `capabilities()` (yetkiler, `km_` ile başlar), `settings()`
  (`SettingDefinition`; Proje Ayarları'nda kendiliğinden çizilir, `scope: 'system'` Sistem Ayarları'na),
  `events()` (olaylar ve İşlem Geçmişi başlıkları), `boot()`, `schedule()`, `health()` (Sistem Sağlığı kartı).
  Araç kapalıyken modül hiç yüklenmez: yetkisi, ayarı, olayı, zamanlanmış görevi yoktur.
- **Uçlar** (`php/routes.php`): panel ucu `auth.jwt` + `cap:<yetki>` ister; yazma rotasının adı
  (`->name('stok_takibi.updated')`) modülün `events()`'inde tanımlı olmalı. Herkese açık uç topluluk paketinde
  önerilmez (gerekirse README'de gerekçesiyle). Hata: `DomainException` / `ValidationException::fields()` (Türkçe).
  Gizli değer `Core\Support\Secret::seal()` ile saklanır, panele geri gönderilmez.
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

  **Panel SDK'sı** (`/panel/sdk.js`, sürüm 1): modül çatının iç dosyalarını değil yalnızca bunu içe aktarır.

  ```js
  import { http, toast, confirmAction, href, navigate, fmt, pt, localSource } from '/panel/sdk.js';
  ```

  `http` API istemcisi (`http.get('/tools/stok-takibi')`, adresler `/api/v1`'e göre), `toast` bildirim,
  `confirmAction` onay penceresi, `href` / `navigate` panel adresi, `fmt` biçimlendirme, `pt` panel metni (çok dilli
  panel), `localSource` tablo verisi; tablo bileşeni `kmGrid` şablonda hazır. `copyText` panoya kopyalar (HTTP
  adresinde de), `fieldErrors(hata)` sunucunun alan hatalarını (`{ alan: 'mesaj' }`) verir, `whenChanged` canlı şerit
  izlemesini yalnızca değişimde çalıştırır (`$watch(() => $store.pulse.version('konu'), whenChanged(yükle))`; konu
  sunucuda `PulseFile::touch('konu')`). Durum rozeti: `defineStatus('stok', { … })`, şablonda `status('stok', değer)`.
  Tam liste `public/panel/sdk.js`'in başında. SDK'ya eklenen araç geriye uyumludur;
  kaldırma ya da imza değişikliği yeni SDK sürümüdür ve çatının ana sürümüyle gelir (tanımdaki `kodmob` koşulu).

  **Kaynaktan derleme (isteğe bağlı):** sayfa büyürse kaynak `panel/src/<sayfa anahtarı>.js` (birden çok dosya, npm
  paketleri; SDK `import { http } from 'kodmob'` diye de yazılabilir) ve `panel/src/<sayfa anahtarı>.njk` (Nunjucks
  parçaları) olur; `kodmob-frontend`'de `npm run module:build -- <modül klasörü>` bunları tanımdaki `script` ve
  `template` dosyalarına derler (`--check`: çıktı güncel mi). Derlenmiş dosyalar modülle birlikte gelir; kurulan
  yerde derleme olmaz. Modülün klasörü dışından (çatının dosyalarından) içe aktarma reddedilir.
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
  Ajana kişisel veri vermeyin):

  ```js
  import { component, http, t } from '/sdk/site.js';
  component('stokPage', () => ({ items: [], async init() { this.items = await http.get('/stock'); } }));
  ```

  **İstemci metinleri:** modülün sözlüğünde `client` (`i18n/<dil>.json` → `{"client": {"stok": {"saved": "…"}}}`);
  sayfada modülün parçası varsa sunucu o dilin metinlerini sayfaya ekler, `t('stok.saved')` okur. Şablonun anahtarı
  (`stok.saved`) betiğe gitmez: betiğin her düz `t('…')` anahtarı `client` dalında her dilde olmalı, yoksa
  `npm run module:build` durur.

  **Yuvalar (başka sayfaya parça):** bir sayfa `<!--km:slot ad-->` ile yer açar (modülün sayfası ya da temanın
  kabuğu); modül tanımında `"site": { "slots": { "account.sections": "stok-hesap" } }` parçasını (`site/stok-hesap.<dil>.html`,
  isteğe bağlı `.js` / `.css`) oraya koyar. Modül kapalıyken gelmez; sayfanın sahibi modül adı bilmez. Çatının yuvaları:
  `site.header` (temanın başlığı), Site üyeliği'nin `account.sections` (Hesabım › Genel bakış) ve `member.actions`
  (üye profili). Hesabım'a kendi sayfasını vermek için yuva yerine üye paneli sayfası kullanın (aşağıda).

  **Yasal metinler:** paket kişisel veri işliyorsa genel belgelere kendi paragrafını verir: KVKK'nın veri tablosuna
  satır `legal/kvkk/data.<dil>.html`, saklama süresi `legal/kvkk/retention.<dil>.html`, gizlilik politikasına bölüm
  `legal/privacy/sections.<dil>.html` (yerlerin listesi: [09 Yasal belgeler](gelistirici/09-yasal-belgeler.md)).
  Sıra `legal/legal.json` `{"order": 10}`. Kendi belgesi (ör. formun aydınlatma metni) `legal/<ad>/doc.json` +
  `<dil>.html`: başlık dil başına tanımda, adres `/yasal/<paths>/`; formdaki bağlantı `km://route/<ad>`. Hepsi
  derlemesiz gelir, paket kapalıyken görünmez. Örnek: resmî `briefs` ve `newsletter`.

  **Üye paneli sayfaları (Hesabım):** Site üyeliği açıkken Hesabım üyenin panelidir; menüsü ve sayfaları sunucudan
  gelir, üye yalnızca açabildiği sayfaları görür (öbürünün parçası ona hiç gitmez). Modül tanımında:

  ```json
  "account": [
      { "key": "stok", "page": "stok-hesap", "label": { "tr": "Stoklarım", "en": "My stock" }, "icon": "package", "can": "member", "order": 50 },
      { "key": "stok-yonetim", "page": "stok-yonetim", "label": "Stok yönetimi", "icon": "sliders", "can": "org.manager", "order": 210 }
  ]
  ```

  Parça `site/<page>.<dil>.html` (kaynak `site/src/<page>.njk`, isteğe bağlı `.js` / `.css`; `module:build` derler).
  `can`: `member` (oturumu olan her üye), `verified` (e-postası doğrulanmış), `org` (seçili kurumun üyesi), `org.manager`
  (yöneticisi ya da sahibi), `org.owner` (sahibi). Kurum sayfaları menüde kurumun adıyla ayrı durur. Topluluk paketinin
  anahtarı paketinkiyle başlar. Koşulun ötesi kodla: modülün `boot()`'unda
  `Kodmob\Members\AccountPages::gate('stok', fn (array $member, ?array $org) => …)`. Sayfanın bileşeni ortak durumu
  `$store.account`'tan okur: `member`, `org` (`{ id, name, role }`), `orgs`, `refresh()`, `reloadMenu()`, `open(anahtar)`.
  Sayfanın verisini veren uç yetkiyi yine kendisi denetler; kurumun ucu kurumu ve rolü
  `Kodmob\Members\Organizations::context($request, $member, 'manager')` ile alır (istekte `org`). Kurum silinirken
  modülün kayıtları için `Organizations::onDelete(fn (int $orgId) => …)`. Adres `/hesap/?sayfa=<anahtar>`.

  **Hesabım'da tablo, takvim, grafik:** parça panel sayfasıyla aynı işaretlemeyi kullanır; site SDK'sının `mount()`'u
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

  **Telefonla giriş (e-postasız üye):** Site üyeliğinin ayarı "Telefonla üyelik" (`members.phone_signup`, varsayılan açık)
  ve SMS ayarlıyken Hesabım önce telefon formunu açar: numara → SMS kodu → giriş (numara üye değilse aynı kodla ad ve
  onay); e-posta ve şifre ikinci seçenek, SMS gönderilemezse form ona geçer. Paketin kendi giriş sayfası
  (ör. önce bir kod, sonra telefon) aynı parçaları PHP'de kullanır; telefon doğrulanmadan üye açılmaz:

  ```php
  use Kodmob\Members\MemberPhone;
  use Kodmob\Members\Members;

  // 1. Kod: numara üye olsun olmasın aynı davranış (numara başına saatte 3, IP başına 30 kod).
  $phone = MemberPhone::sendEnterCode($request->input('phone'), $locale);   // ülke kodlu numarayı döner
  // 2. Kodu denetle (`consume: false` kodu harcamaz: eksik alan isterken), üyeyi bul ya da aç, oturum aç.
  if (! MemberPhone::checkEnterCode($phone, $request->input('code'))) { /* 422 */ }
  $member = Members::byPhone($phone) ?? Members::byPhone($phone, ['name' => $ad], create: true);
  return Members::withSession(response()->json(['ok' => true]), $member['id'], $request);
  ```

  `Members::byPhone($telefon, $alanlar, create: true)`: doğrulanmış telefonun üyesi; yoksa açar (`name` gerekli,
  `email`, `password`, `locale` isteğe bağlı) ve telefonu doğrulanmış sayar: doğrulamayı çağıran yapmış olmalı.
  Kapalı üyeliği de döner (`status`), çağıran denetler. `Members::withSession()` oturum çerezini ve ipucu eşini ekler.
  Kurum daveti e-postayla ya da telefonla (`Organizations::invite($kurum, 'e-posta ya da +90…', $rol)`); telefonla
  davet kişi o numarayla girince Kurumlarım'da görünür.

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
zip'i: `php artisan kodmob:tool pack <klasör> --out=<klasör>` (aynı kaynaktan aynı zip ve sha256). Panelden kurulan paketin PHP tarafı ve panel sayfaları
(tanımın `panel`'i) derlemesiz çalışır; bloğu ya da site sayfası olan paket için sıradaki adım (docs/modul-sozlesmesi-raporu.md).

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

Kodmob'un paketleri (talepler, üyeler, bülten, Stripe, PayTR, NetGSM…) Kodmob'un kendi deposunda geliştirilir ve
kataloğa sürümle aktarılır; açık depoda paket yoktur. Katalog ayrı bir depodadır: **[github.com/kodmob/kodmob-explore](https://github.com/kodmob/kodmob-explore)**. Araç
`tools/<anahtar>/` klasörüne **çekme isteğiyle** (PR) eklenir; CI paketi denetler, `dist/<anahtar>-<sürüm>.zip`'i ve
`catalog.json`'u üretir. Kurulumlar kataloğu en çok 6 saatte bir okur (Araç Pazarı › Keşfet › **Yenile** hemen okur);
okunamazsa son kopya, o da yoksa çatıyla gelen `kodmob-core/resources/marketplace/catalog.json` kullanılır. Adres
`.env`'de `KODMOB_MARKETPLACE_URL` (boş: dışarı istek yok). Örnekler: `merhaba` (en küçük paket), `netgsm` (SMS sağlayıcısı).

```json
{
    "key": "stok-takibi", "label": "Stok takibi", "description": "…", "author": "…", "license": "MIT",
    "version": "0.1.0", "kodmob": ">=5.0 <6", "repository": "https://github.com/…",
    "download": "https://github.com/…/releases/download/v0.1.0/stok-takibi-0.1.0.zip",
    "sha256": "<zip'in sha256 özeti>", "verified": false
}
```

Özet: `sha256sum stok-takibi-0.1.0.zip` (Windows: `certutil -hashfile stok-takibi-0.1.0.zip SHA256`). Yeni sürüm
yeni zip ve yeni özetle ayrı PR'dır.

**Kontrol listesi** (PR'da işaretlenir; inceleyen `verified: true` yapar):

- [ ] `php artisan kodmob:tool check <anahtar> --strict` geçiyor; tanımda lisans ve yazar dolu
- [ ] Paket kuruluyken `php artisan test` geçiyor (çatının `ArchitectureTest`'i paketin uçlarını da denetler:
      her uç `cap:`, yazma rotalarının adı İşlem Geçmişi'nde) ve `npm run test:db` üç veritabanında geçiyor
- [ ] Paketin kendi testleri var (`tests/`), panel sayfası varsa derleme hatasız
- [ ] Gizli değerler `Secret` ile; kişisel veri yapay zekâya gitmiyor; ayar kapalıyken dışarıya istek yok
- [ ] Arayüz metinleri Türkçe, kullanıcının dilinde; README kurulumu ve ne yaptığını anlatıyor
- [ ] `download` https, `sha256` zip'in özeti; zip'te `../` ya da mutlak yol yok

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

- Paketten içerik türü (Ürünler gibi listeler) eklemek: içerik türü projede (`kodmob:module`) kalır.
- Composer bağımlılıkları.
- Modülün panel metinlerinin çok dilli olması (panel metni Türkçe; `pt()` çatının kataloğundakini çevirir).
