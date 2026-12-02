# Kodmob — yapay zekâ ve geliştirici rehberi

Bu dosya her oturumda okunur (Claude Code; diğer araçlar için `AGENTS.md` buraya bakar). Kod yazmadan önce
buradaki kurallara ve ilgili rapora bakın. Ayrıntılı geçmiş: `CHANGELOG.md` ve (varsa) `docs/*-raporu.md`; açık
riskler: `docs/dikkat.md`. Bu bilgisayara ya da projeye özgü notlar (git dışı): `CLAUDE.local.md`.
Biten rapor `done-` önekiyle kapatılır (`docs/done-*.md`), bitmeden geçerliliğini yitiren (yerine başkası geçen) `old-`
önekiyle: ikisi de yalnızca geçmiş için okunur, yeni iş açık raporlara ya da yeni rapora.

## Proje

Kodmob: kurumsal site ve çok kullanıcılı yönetim paneli çatısı (framework, AGPL-3.0 + ek izinler: LICENSE-EXCEPTION.md; mobile/ MIT); yeni projenin başlangıcıdır
(kodmob.com bu çatının ilk sitesidir). Tek depo:

| Klasör | İçerik |
|---|---|
| `kodmob-core/` | Laravel 12, PHP 8.4: API, sayfa üretimi (render.php), panel uçları, komutlar |
| `kodmob-frontend/` | Vite 7 + Alpine 3 + Tailwind 4 + Nunjucks: site sayfa kabukları ve yönetim paneli |
| `kodmob-frontend/sites/<anahtar>/` | Çok site: alt sitenin kendi derleme katmanı (README orada) |
| `docs/` | Raporlar, `dikkat.md` ("yapıldı, ama…" listesi), `build.md` |
| `build.mjs` | Kökten tek komutla paket (`node build.mjs`) |
| `release/` | Paketler; **git dışı**, `release/ilk-kurulum/.env` canlının gizli anahtarlarını taşır: okunmaz, paylaşılmaz |

Barındırma varsayımı: paylaşımlı hosting (Hostinger), sunucuda derleme yok, SSH yok olabilir
(`/api/v1/setup?token=…` kurulum adresi tabloları kurar).

## Komutlar

```
cd kodmob-core && php artisan test          # backend (SQLite bellek içi)
cd kodmob-core && vendor/bin/pint           # PHP biçimi (CI --test ile denetler)
cd kodmob-core && vendor/bin/phpstan analyse --memory-limit=1G   # statik analiz (Larastan; phpstan-baseline.neon)
cd kodmob-frontend && npm test                          # ön yüz birim testleri
cd kodmob-frontend && npm run test:db                   # backend: SQLite + MySQL + PostgreSQL
cd kodmob-frontend && npm run e2e                       # uçtan uca (Playwright, .e2e/ ayrı ortam, ~6 dk)
cd kodmob-frontend && npm run e2e -- --starter          # başlangıç profiliyle (KM_PROFILE=starter) derleyip starter.spec
cd kodmob-frontend && npm run e2e -- --shop | --tools   # başlangıç profili + Mağaza / Jarvis, Domain, SMS, Siteler (CI'de ayrı adım)
cd kodmob-frontend && npm run deploy:local && npm run serve:local   # yerel site http://127.0.0.1:8090 (.local/; KM_HOST=0.0.0.0 aynı ağa açar)
cd kodmob-frontend && npm run new        # tek giriş: yeni klasörde proje sihirbazı; kurulu projede durum ve menü (--add=mobile|desktop)
cd kodmob-core && php artisan kodmob:install --profile=<ad>   # yeni projenin yerel kurulumu (SQLite; MAMP gerekmez; yönetici ~/.kodmob/yerel.json)
cd kodmob-core && php artisan kodmob:target mobile|desktop|status   # kurulu projeye mobil / masaüstü (var olanı ezmez)
cd kodmob-core && php artisan kodmob:login                    # panele şifresiz giriş (tek kullanımlık bağlantı tarayıcıyı açar; canlıda kapalı)
cd kodmob-core && php artisan kodmob:pack | kodmob:lock | kodmob:upgrade --from=<zip> --dry-run   # çatı paketi ve güncelleme
cd kodmob-core && php artisan kodmob:tool new <ad> | kodmob:tool check <ad> | kodmob:add <klasör|zip|anahtar>   # araç paketi
cd kodmob-core && php artisan kodmob:contracts        # sözleşme + OpenAPI → docs/contracts (uç, yetki, ayar değişince; ContractsTest)
cd kodmob-core && php artisan kodmob:messages         # sunucu mesajlarının kodlu kataloğu → resources/messages.json (yeni sabit mesajda; test kilitli)
```

PHP PATH'te değilse yerel betikler `KM_PHP` ortam değişkenine bakar (Windows'ta MAMP kuruluysa onun PHP'sine).
Yerel PHP yolu ve bu bilgisayarda dokunulmayacak yerler `CLAUDE.local.md`'de.

## Mimari kurallar

**Katmanlar.** `app/Core` çatıdır (her projede aynı); `app/Modules` çatının modülleridir. Modül listesi
`App\Core\Modules` (çekirdek her zaman açık; isteğe bağlılar ve içerik türleri projenin profilinde:
`kodmob-frontend/src/profiles/<ad>/site.config.js` `profile`, `KODMOB_MODULES` üstündedir). Çekirdekten modüle yeni bağımlılık
eklemeyin; gerekirse kayıt / kanca (ör. `Router::useProfile`) kullanın. `ArchitectureTest` izin listesini denetler.
Mimari: `docs/gelistirici/02-mimari.md`.

**Proje kodu ayrı** (çatı güncellemesi dokunmaz): `app/Project/` (ad alanı `App\Project`; ör. portföy
türleri), kayıtları `config/project.php` (`content_types`, `modules`), uçları
`routes/project.php`, testleri `tests/Project/`; site ve panel uzantısı `kodmob-frontend/src/profiles/<ad>/` (`panel.js`: panel
içerik türleri). Çatı (`app/Core`, `app/Modules`, `kodmob-frontend/src` geri kalanı) projenin sınıfına bağlanmaz (`ArchitectureTest`);
türe özgü davranış türün kancasındadır: `ContentType::seoDefaults/seoText/structuredData/llmsText/searchItem`.
Kendi sayfası olan tür: profilin rotasında `dynamic: '<kayıt adı>'` (`Types::paged()`; adres geçmişi, site haritası,
SEO, llms.txt, IndexNow, 404 önerileri, arama bunu dolaşır). Çok parçalı adres (`/hizmet/il/ilce/`): rotada `deep: true`,
adres alanında `path: true` (`Text::path`); kökteki `last` kalıplar rota sırasıyla zincirlenir (kayıt yoksa sıradaki, blok
sayfaları en son; `Router::findLast`). Varsayılan dilde adresi olmayan türün aktarım anahtarı `ContentType::transferKey()`; hedefe ait kalan
alanlar (ör. yayın durumu) `transferKeeps()` / `transferDefaults()`.

**Kayıtlar, dağınık kod değil.** Yeni bir şey çoğunlukla bir kayda bir satırdır:

- Modül kancaları: `Core\Module` → `settings()`, `events()`, `search()`, `boot()`, `schedule()`, `health()`
  (Sistem Sağlığı kartı: `Core\Health\Health::section()`; panelde kod gerekmez), `capabilities()` (modülün yetkileri),
  `contentTypes()` (modülün içerik türleri; modülle açılıp kapanır), `legal()` (yasal metne değer), `backup()`
  (yedeğe giren tabloları: `Core\Database\BackupPart`; kişisel veri `personal: true`, geri yüklemede ayrıca seçilir;
  **aktarıma** katılmak için her tablonun doğal anahtarı `keys`, tablolar arası bağ `refs`, hedefe ait sütunlar
  `transferReset`: Sistem Ayarları › Yedekleme › Aktarım ve `kodmob:transfer`, `Modules\Content\Transfer`; docs/aktarim-raporu.md),
  `steps()` (Genel bakış'taki Sıradaki adımlar; `done` gerçek veriden), `widgets()` (Genel bakış kartları: `stats` |
  `list` | `custom`; kişi düzenler, `Core\Dashboard\Widgets`)
- Yetki: `Core\Security\Capability` (sabit + etiket) ve hazır rollerde yeri (`Roles::DEFAULTS`); projenin hazır
  rollere adı / açıklaması ya da rolü önermemesi `config/project.php` `roles` (`Roles::forProject`), Genel bakış
  kartlarının varsayılan sırası / boyu `widgets`
- Panel şablonunda açık / kapalı öznitelik (`:disabled`, `:required`, `:checked`…) `undefined` dönebilen ifadeye
  bağlanmaz: Alpine onu `""` yapar ve öznitelik konur; `!!a.b` yazılır (`tests/alpine-bindings.test.mjs`)
- Ayar: `SettingDefinition` (anahtar `grup.ad`, etiket, grup, açıklama; `format: 'color' | 'image'` renk / görsel
  seçici); panelde kendiliğinden çizilir ve aranır
- İşlem geçmişi: yazma rotasının adı (`->name('x.y')`) `Core\Activity\ActivityCatalog`'da tanımlı olmalı
- İçerik türü: `php artisan kodmob:module <ad> --label=… --singular=…` ya da `--intent=<niyet.json>` (alanlar ve amaç;
  örnek `docs/sablonlar/modul-niyeti.json`) (tür `app/Project`, kayıt
  `config/project.php`, panel profilin `panel.js`'i, test `tests/Project`; hepsi projenin dosyaları)
- Kategori (taksonomi): bir içerik türü (üst kategori kendi türüne `post` alanı + `parentField()`); bağlayan tür
  `terms` alanıyla (`postType`). Süzülecek / sıralanacak alan `filter: true`. Süzme, sıra, sayım
  `publicList($locale, $limit, $offset, $filter, $sort)`, `termCounts()`, `valueStats()` (`ContentType::listFilter`);
  indeks `Core\Content\ContentIndex` (`content_locales`, `content_terms`, `content_values`; JSON'dan türetilir,
  `kodmob:reindex`)
- Üyenin girdiği tür (ilan, gönderi): `ContentType::memberEntry()` (`days`, `limit`, `review`; durumlar `pending`,
  `rejected`, `expired`), alanda `member: false`; uçlar ve "Kayıtlarım" `Modules\Members\MemberContent`, panelde onay
  (`POST /admin/content/{tür}/{id}/review`), panel.js türünde `members: true`; sahibin adı / yedek anahtarı
  `Core\Content\Owners`
- Arama: `ContentType::searchText()` → `content_locales.search` (sadeleştirilmiş), sorgu `Core\Database\Sql::search`
  (FULLTEXT / GIN / LIKE); listede `?q=`, sitenin araması `GET /site-search`. Süzme arayüzü `ui/list-filter`
- İlişki ve görsel kullanımı: `content_links` (`Core\Content\ContentLinks`; `post`, görsel alanları, metindeki görsel),
  ters yön `ContentType::linkedTo()`; görselini başka yerde tutan modül `boot()`'unda `MediaUsage::register()` (yoksa
  Medya'da "kullanılmıyor" görünür, toplu silmede gider). Görüntülenme `Core\Content\ContentStats` (`content_stats`)
- Sayfa herkese aynı (önbellekte, kenar önbelleğinde de: `Core\Content\EdgeCache`); üyeye özel kısım ayrı istekle
  (üye bağlantısı: Site üyeliği modülünün `site.header` yuvası, `km_member_hint` çerezi). Ağır iş `Background::dispatch()` (görsel boyutları `MakeImageSizes`);
  sürücü yalnızca .env (`CACHE_STORE`, `QUEUE_CONNECTION`, `KODMOB_QUEUE_WORKER`)
- Site üyesi: resmî modül `members` (`kodmob-core/modules/members`, `Kodmob\Members`; oturum `km_member` çerezi, panelden
  ayrı), site sayfası Hesabım `account` (modülün `site/`'ı); üyeye bildirim `SendPush::to('member', …)`. Profil `MemberProfile` (kullanıcı
  adı, telefon, fotoğraf, `config/project.php` `member_fields`, alan başına gizlilik), herkese açık sayfası rota `member`
  (`/uye/:slug/`). İçerik türü olmayan sayfanın verisi ve <head>'i modülden: `PageData::provide()`. Üyeye bildirim
  (zil + anlık) `MemberNotifications::notify()`; telefon kodu `MemberPhone` (SMS aracı); sosyal giriş `Members::PROVIDERS`.
  Telefonla üyelik (ayar `members.phone_signup`; e-postasız üye, `members.email` boş olabilir): paketin giriş akışı
  `MemberPhone::sendEnterCode()` / `checkEnterCode()` + `Members::byPhone()` + `Members::withSession()`
- Üye paneli (Hesabım; docs/uye-paneli-raporu.md): panel (`/panel/`) yalnızca yönetim ve personelin, sıradan kişi site
  üyesidir. Hesabım'ın menüsü ve sayfaları sunucudan (`Kodmob\Members\AccountPages`; `GET /members/account`,
  `/members/account/pages/{anahtar}`): modül tanımında `account` (`key`, `page` parçası, `label`, `icon`, `can`: member |
  verified | org | org.manager | org.owner, `order`), ek koşul `AccountPages::gate()`. Ön yüzde rol dalı yazılmaz; sayfa
  ortak durumu `$store.account`'tan okur, parçayı site SDK'sının `mount()`'u yerleştirir (panelin işaretleri de:
  `<!--km:grid-->`, `<!--km:calendar-->`, `kmChart(…)`; kod ve stil yalnızca işaret varsa iner, `ui/site-widgets.js`). Kurumlar
  `Kodmob\Members\Organizations` (ayar `members.orgs`; roller owner | manager | member; modülün ucu
  `Organizations::context()`, silinirken `onDelete()`); panelde Gelenler › Kurumlar. Panel hesabını üyeye taşıma
  `kodmob:users-to-members`
- Mesajlar ve güvenlik: resmî modül `messages` (`Kodmob\Messages\Conversations`; Hesabım › Mesajlar ve profilde "Mesaj
  gönder" yuvalarla: `account.sections`, `member.actions`); engel `Kodmob\Members\MemberBlocks`, şikâyet `MemberReports` (şikâyet edilebilen konu modülün `boot()`'unda
  `MemberReports::subject()`; panelde Gelenler › Şikâyetler, `km_moderate_members`). Silinen üyenin mesajı "silinmiş üye".
  Sosyal: resmî modül `social` (`Kodmob\Social\Posts`; site Akış `/akis/`, profilde bölüm, panelde İçerik › Gönderiler). Aracın
  kaydı (şikâyet konusu, profil bölümü) araç adıyla yapılır: kapalı araçta görünmez
- Bildirim: `NotificationService::notifyCapable()` (zil + anlık bildirimi açık cihazlar, kendiliğinden); panel dışı
  anlık bildirim `Core\Push\SendPush::to('user' | 'member', $id, [...])` (abonelik `push_subscriptions`, türü `kind`:
  tarayıcıya Web Push RFC 8291, telefon uygulamasına FCM `Core\Push\Fcm`; servis hesabı Sistem Ayarları › Anlık bildirim;
  site SDK'sının `push.subscribe()`'ı Capacitor içinde FCM jetonu verir)
- Zamanlanmış görev: `Core\Jobs\Scheduler::define()` ya da modülün `schedule()`'ı (alt siteler aynı listeyi çalıştırır)
- Rezervasyonlu tür: `Modules\Commerce\Booking\Bookable` (`bookingProfile()`: birim person | day | fixed | night, özellikler,
  sayfa bölümleri); alanlar `BookingFields`, sitedeki çıktı `BookingView`; `kodmob:module … --bookable=<birim>`
- Yasal belge (gizlilik, KVKK, sözleşme…): `kodmob-frontend/src/legal/<ad>/` (`doc.json`: grup, `module`, adresler; `<dil>.html`
  şablon), başlığı sözlükte `legal.<ad>.title`; modülün metne verdiği değerler `Module::legal()`; sunucu
  `Modules/Site/Legal`, panel Yasal belgeler (docs/gelistirici/09-yasal-belgeler.md)
- SMS sağlayıcısı: `Core\Sms\SmsProvider` (alanlar + gönderici) + modülün `boot()`'unda `SmsProviders::register()`
  (NetGSM ve deneme çatıda); Keşfet kataloğu: github.com/kodmob/kodmob-explore (`Core\Extensions\Marketplace`)
- Mağaza ödeme yöntemi: `Modules\Commerce\Payments\PaymentMethod` + modülün `boot()`'unda `Payments::register()` (Stripe,
  PayTR: Mağaza'ya takılı topluluk paketleri, çatıda değil; paketin herkese açık ucu `kodmob-tool.json` `public`). API anahtarı gibi ayar `SettingDefinition` `format: 'secret'` (mühürlü; panele,
  işlem geçmişine, yedeğe girmez)
- Dış kaynak (harita altlığı, video, API): `Module::csp()` (`img-src`, `connect-src`, `font-src`, `media-src`, `frame-src`,
  `worker-src`; yalnızca `https://` ve uygun yerde `blob:`/`data:`) ya da `Csp::allow()`; politika `Core\Security\Csp`
  (render.php `storage/framework/csp.json`, site kökü `.htaccess` satırı; `kodmob:csp`). Betik / stil genişlemez
- Çakışma koruması: kayıt formu açtığı sürümü (`modified`) `If-Match` ile gönderir, uç kaydetmeden önce
  `Core\Http\EditGuard::assertFresh($request, $şimdiki, $konu, $id)` (412 `km_edit_conflict`; içerik düzenleyicisi
  kullanır). Birlikte çalışma (kim burada): resmî modül `collab` (`Kodmob\Collab\Presence`; panelin her sayfasında
  `panel_shell`, oda = adresin anahtarı, `km-page` olayı; aralıklar Sistem Ayarları'nda)
- Form belleği (kişinin önceki değerleri): `formMemory('<modül>.<form>')` (`services/form-memory.js`, SDK'da da) →
  `values` (varsayılan alanların son değeri: yeni kayıtta doldur), `history(alan)` (öneri listesi: `<datalist>`),
  `remember(değerler, varsayılanAlanlar)`; sunucu `Auth\Services\FormMemory` (`users.preferences`)
- Görevler: resmî modül `tasks` (`Kodmob\Tasks\Tasks`; görünürlük, durum `todo|doing|review|done`, onay, yorum);
  projenin ek alanları `config/project.php` `task_fields` (`type: location` konum: haritadan seçilir, Harita araçlarında katman); panelde İş yönetimi (bölüm `work`): Görevler (liste + pano),
  Takvim, Onaylar
- Genel bakış kart türleri (`Module::widgets()` `type`): `kpi` (üst şerit: `value`, `delta`, `progress`, `sub`), `stats`,
  `list`, `shortcuts`, `chart` (`data.chart` → kmChart), `checklist` (`toggle: {url, on, off}`), `agenda` (`date`),
  `approvals` (`approve`, `reject` adresleri), `draft`, `jarvis`, `modules`, `custom`
- Panel bileşenleri (modül sayfalarında da): `kmChart` (donut | meter | bar | line; renk `tone` durum ya da sabit
  kategorik sıra) ve `kmCalendar` (`source({from,to})`, şablonda `<!--km:calendar-->`); pano sınıfları `pn-board*`
- Dosya eki (PDF, çizim, ölçüm dosyası): kayıt türünü modül `boot()`'unda `Core\Storage\Attachments::subject(tür, ad,
  view, edit)` ile kaydeder; uçlar `/admin/attachments/{tür}/{id}` (çekirdek Files modülü; izinli türler ve boyut
  Ayarlar › Dosyalar), panelde `x-data="kmAttachments({ type, id })"` + `<!--km:attachments-->`; kayıt silinince
  `Attachments::purge(tür, id)`. Dosya web kökünün dışında, indirme her zaman ek olarak
- Belge (makbuz, ekstre, teklif): `Core\Pdf\Pdf::fromHtml(view(…)->render())` (dompdf, internetsiz; görsel `data:`),
  e-postaya ek `SiteMail` `files`; panelde önizleme `blob:` çerçevede (modülün `csp()`'si `frame-src` `blob:`)
- Tek kullanımlık anahtar / kod: `Core\Security\OneTimeCode` (`token`/`hex` + `hash`, `digits` + `bound` kişiye bağlı
  HMAC, `allowSend` saatlik sınır); tabloyu kullanan servis tutar
- Harita ve konum: çatıda `geo` (SDK; okuma NCN/CSV/KML/GPX/GeoJSON, `transform` TUREF/ITRF96 TM, UTM, ED50,
  `defineCrs`, alan / uzunluk) ve `kmMap` (Leaflet, ilk açılışta yüklenir; `onReady`, `onPick`, `onMeasure`); altlık
  ayarları, CSP izni ve Harita araçları sayfası resmî modül `maps`'te (`GET /maps/config`)
- Yapay zekâ sağlayıcısı: `AiProvider` + `Ai::PROVIDERS`; Jarvis aracı: modülün `boot()`'unda
  `SkillRegistry::requires(yetki, new Skill…)`, sohbet kuralları `SkillRegistry::guide()`. Panel ucundan araç:
  `Jarvis\Skills\ContractTools`'a `RouteSkill` (uç kullanıcının adına çağrılır; `write: true` onaylı, Operatör).
  Kişisel veri taşıyan uç (talep, sipariş, abone, kullanıcı) araç yapılmaz
- İsteğe bağlı modül: `Modules::OPTIONAL` (`kind`: `base` | `tool`; `requires`: takıldığı modüller, "modülün modülü") + yetkisi `Capability::MODULE_OF` + rotaları
  `module:<ad>` + site sayfası rotada `module: '<ad>'`. Araç projede çalışma anında kapanır (Araç Pazarı,
  `Core\ModuleState`); kurulu olanlar profilden ve Keşfet'ten eklenenler (`Modules::installed()`, `ModuleState::added()`).
  Aracın site sayfası her derlemede (`kodmob-frontend/vite/framework-routes.js` `toolRoutes()`; araç kapalıyken 404)
- Modül (tek sözleşme; docs/modul-sozlesmesi-raporu.md): resmî `kodmob-core/modules/<anahtar>/` (`Kodmob\…`; çatıyla gelir,
  ör. newsletter, members, messages, social, news) ya da topluluk paketi `kodmob-core/extensions/<anahtar>/`. Site sayfası tanımın
  `site.routes`'u (temanın genel modül kabuğu `pages/module`), başka sayfaya parça `site.slots` (yuva `<!--km:slot ad-->`),
  blok `blocks/`, sözlük `i18n/<dil>.json` (`client` istemci metinleri), istek şeması `Module::schemas()`, statik önbellek
  sıfırlama `Sites::onForget()`; site SDK'sı `/sdk/site.js`, panel SDK'sı `/panel/sdk.js`
- Topluluk aracı (paket): `kodmob-core/extensions/<anahtar>/` (`kodmob-tool.json`, `php/`, `panel` sayfaları: panel SDK'sı
  `/panel/sdk.js`, kaynaktan `npm run module:build`; `tests/`); `php artisan kodmob:tool new <ad>` iskelet, `kodmob:add` kurar; panelden Keşfet › Kur (katalog) ya da
  Zip'ten yükle (`kodmob:tool pack`). Çatının resmî paketlerinin kaynağı `explore/<depo-adı>/` (`node explore/build.mjs`,
  `node explore/test.mjs`). Biçim ve kurallar `docs/arac-paketi.md`;
  çalışma anı `Core\Extensions`. Çatının testleri paketlerden bağımsız (`TestCase::$extensions`)

**Uçlar.** Her panel ucu `cap:` ara katmanıyla korunur; herkese açık uç `ArchitectureTest`'teki izin listesine
gerekçeyle eklenir. Uç, yetki, ayar ya da olay değişince `php artisan kodmob:contracts` (docs/contracts; test kilitli).
Yeni ya da dokunulan uçta gövde biçimi bildirimsel: `Core\Http\Schema` + `Field` (aynı Türkçe mesajlar; iş kuralları
serviste), uç `Core\Contracts\RequestSchemas`'a ("YÖNTEM /yol") yazılır, OpenAPI oradan. Hata: `DomainException` / `ValidationException::fields()` (Türkçe mesaj + kod; ön yüz
`kodmob-frontend/src/domain/errors.js`); her mesajın kodu `message_code` (MessageCatalog, `kodmob:messages`). Panel metni Türkçe
yazılır, çok dilli panel metnin kendisini anahtar alır (`frontend-lang.json`; betikte `pt()`). Gizli değerler `Core\Support\Secret::seal()` ile saklanır, panele geri gönderilmez.

**Veritabanı.** SQLite, MySQL/MariaDB ve PostgreSQL desteklenir; testler üçünde de geçmeli (`npm run test:db`).
Sürüme özgü SQL yalnızca `app/Core/Database` altında (`Sql::like()` büyük/küçük harften bağımsız arama).
Migration'lar taşınabilir yazılır. Canlıda yayında olan tabloya değişiklik yeni migration'la yapılır.

**Site sayfaları.** Projenin sitesi profil klasöründe: `kodmob-frontend/src/profiles/<ad>/` (etkin profil `kodmob-frontend/profile.js`, `KM_PROFILE`):
`site.config.js` (`profile.needs`: her sayfada gelen türler), `routes.config.js`, `locales.js`, `i18n/`, `pages/`,
`shell/`, `panel.js`, `site.css` (varsa: belirteçler ve profil bloklarının stili; sitenin stilinin sonunda). Tarayıcıda `@profile/…`; Node testlerinde aynı ad `tests/profile-hook.mjs` ile. Çatı sözlüğü (ortak bileşen metinleri)
`kodmob-frontend/src/i18n/`, profilinki üstüne yazar; çatının rotaları `kodmob-frontend/vite/framework-routes.js`. Adres yapısı derlemenindir
(karar A): profilin `routes.config.js` ve `locales.js` →
`km-manifest.json`. Sunucu kabuğu (`_pages/…`) içerikle tamamlar: `public/render.php` (önbellek yolunda Laravel'siz),
`Modules/Site/Render` (Router, Renderer, SitePage). Panelden değişen metin: şablonda `tx('anahtar')`; değişmeyen
`t()`. CSP satır içi stil ve betiğe kapalı: stil sınıf / belirteçle, betik dosyayla. Sayfa düzenleyici
(docs/gelistirici/08-bloklar.md): blok `kodmob-frontend/src/blocks/<ad>/` (`block.json` + `block.html`; profilin ve paketin
`blocks/`'u da), bölge şablonda `zone('x.y')`, ilk blokları profilin `site.config.js` `zones`'u; derleme
`km-blocks.json` (vite/blocks.js), sunucu `Modules/Site/Blocks` (şablon dili JS ve PHP'de aynı; ortak örnekler
`tests/fixtures/blocks/template.json`). Blok sayfası (panelden açılan sayfa): tür `pages` (`Modules/Site/Pages`),
çatının rotası `page` kökte `/:slug/` ve `last: true` (sunucu en son dener), blokları `page.main@<kimlik>` bölgesinde. Sayfalı liste: rotada `list: { type, perPage, terms,
facets }` (`/x/sayfa/2/`, kategori `/x/<kategori>/`, süzme sorguda ve önbellek dışı; `Router::listed`, `PageData`,
`Site\Render\ListPage`, şablonda `ui/pager/pager.njk`; docs/gelistirici/03-modul.md). Kullanıcı menüsü ve mobil alt
menü: `ui/site/user-menu.njk`, `ui/site/bottom-nav.njk`, ayar `site.config.js` `userMenu` / `bottomNav` (derlemede
`vite/site-nav.js`), üye durumu tarayıcıda `$store.member` (`ui/site/member.js`; docs/gelistirici/04-sayfalar.md).

**Panel.** Menü (uygulama başlatıcı: üst barda logonun solundaki noktalı düğme, yüzen kart; sabit yan menü yok) yalnızca beş bölümdür (`meta.js` `SECTIONS`; docs/gelistirici/04-sayfalar.md): Genel bakış
(Sıradaki adımlar), **İçerik** (`content`: sayfalar, blog, içerik türleri), **Gelenler** (`inbox`: talepler, siparişler,
rezervasyonlar), **Görünürlük** (`growth`: SEO, diller, bülten), **Ayarlar** (`settings`). Bölümün sayfaları
başlatıcıda döşeme (`buildSections`); sayfanın bölümü `SECTION_OF` ya da sayfa tanımında `section`, döşeme adı
`TAB_LABEL`. Üst barın altındaki bölüm sekme şeridi varsayılan kapalı (4.4; proje `MENU.tabs: true` ile açar).
Seyrek sayfa `PAGES`'te `menu: false` (Tüm İşlemler'de kalır; Tüm İşlemler üst bardan açılır).
Proje menüsünü çatıya dokunmadan sadeleştirir: profilin `panel.js` `MENU = { hide: [sayfa anahtarları] }`.
Sıradaki adımlar modülün `steps()` kancasından (`Core\Setup\Onboarding`). Ayarlar iki sayfa: Proje Ayarları (`projectSettings`) ve Sistem Ayarları
(rota `settings`); ayar tanımının kapsamı `SettingDefinition` `scope` (`project` | `system`). Sayfa anahtarları
küçük harf ve tire (Hızlı İşlem anahtarı olur). **Projenin** panel sayfası çatıya dokunmadan profilin `panel.js`
`PAGES`'ine yazılır (`key`, `path`, `label`, `section`, `can`, `guide`, `load`, `template`; biçim
`kodmob-frontend/src/panel/extension.js`): menü, Tüm İşlemler ("Siteye özel"), tur, arama, adresler ve tembel yükleme
kendiliğinden; yetkisi projenin modülünün `capabilities()`'inden. **Çatının** yeni sayfası: `kodmob-frontend/src/panel/routes.js` (rota), `meta.js` (`PAGES`, yetki), `views.js` (tembel yükleme),
`src/pages/panel/index.njk` + `_<ad>.njk`, `api.js`, `operations.js` (Diğer İşlemler; test her sayfayı arar),
`kodmob-core/tests/fixtures/panel-urls.json` ve `tests/fixtures/site/km-manifest.json` (`panel.routes`). Menüde
görünen sayfanın Kullanım Kılavuzu turu metni `panel/guide.js` `NAV_TEXT`'te (test arar); ekranı değişen işin
rehberi `panel/guides/*.html` (bağlantı adres yazmaz: `data-route` / `data-tab`). Tablolar dfGrid (`kodmob-frontend/src/ui/grid`),
formlar alan şemasından.

**Çok site** (docs/gelistirici/02-mimari.md). Tek kurulum, site isteğin alan adından seçilir (`Core\Sites\SiteContext`);
her sitenin veritabanı, depolaması, medyası ve oturum anahtarı ayrıdır.

- Yol ve adres için `storage_path()`, `Paths::siteRoot()`, `Paths::mediaRoot()/mediaUrl()` kullanın; sabit yol yazmayın.
- Yapılandırmada bağlantı adı ortamdan geliyorsa (`env('DB_CONNECTION')`) alt sitede `Sites::apply()`'da `site`'a çevirin.
- İstek içi statik önbellek (`private static array $cache`) ekleyen her sınıf `Sites::forgetMemory()`'ye eklenir
  (yoksa site değişiminde eski site verisi kalır; `ArchitectureTest` denetler). Kapsayıcıda tek örnek (singleton)
  olup veritabanından okuduğunu saklayan servis de `Sites::reconnect()`'te `forgetInstance` ile unutulur (ör.
  `SettingsService`); bunu kural testi göremez.
- Yalnızca ana sitede olan özellik: yetkisini `Capability::all()`'da `Sites::isMain()` ile süzün.
- Kurulumun tamamının ayarı (e-posta, SMS, yapay zekâ): seçenek adı `Options::SHARED`'da; alt proje ana projeninkini
  okur, yazamaz (panelde sekmesi `shared: true`).
- Başka sitenin işini yapmak: `Sites::run($anahtar, fn)`; komut satırı: `KODMOB_SITE=<anahtar> php artisan …`.

## Çalışma biçimi

- **Büyük değişiklikten önce etki analizi**: `docs/sablonlar/etki-analizi.md` (tablolar, uçlar, yetkiler, olaylar,
  panel, alt siteler, veritabanları, yedek, önbellek). Kullanıcının kararı gereken noktaları önerinizle sorun.
- Testler kodla birlikte yazılır; bir hata düzeltmesinde önce hatayı yakalayan test.
- Kullanıcıya görünen her "yapıldı, ama…" `docs/dikkat.md`'ye; plan ve kararlar ilgili rapora.
- Dil: arayüz metinleri, yorumlar, belgeler ve commit mesajları **Türkçe**; çevredeki kodun yorum yoğunluğuna ve
  adlandırmasına uyun. Arayüzde teknik jargon yerine kullanıcının dili ("uç" değil "adres", "endpoint" değil).
- Gizli değerler (`.env`, şifreler, API anahtarları, yerel yöneticinin şifresi) yanıtlara, belgelere ya da hafızaya
  yazılmaz.
- Windows / Bash notu: heredoc içindeki ters eğik çizgi (PHP ad alanları) bozulabilir; PHP dosyalarını düzenleme
  aracıyla yazın.
- İstem kalıpları: `docs/ai/istemler.md`.
- Belgeler iki katman: **rehber** (`docs/rehber/`, tek iş baştan sona; kalıp `docs/sablonlar/rehber.md`) ve **başvuru**
  (`docs/gelistirici/`). Geliştiricinin yeni bir işi (komut, hedef, akış) rehbere de yazılır. Komut, betik ya da tarif
  adı değişince belgeler aynı değişiklikte güncellenir: `kodmob-frontend/tests/docs-commands.test.mjs` eskiyi yakalar.
