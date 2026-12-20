# 10 Kayıtlar ve kurallar (başvuru)

Yeni bir şey çoğunlukla bir kayda bir satırdır: hangi iş hangi kayıtla, hangi sınıfla yapılır. Kısa kurallar
[CLAUDE.md](../../CLAUDE.md)'de (her oturumda okunur); bu sayfa ayrıntısıdır: bir işe başlarken ilgili maddeye bakın.
Kavramlar: [02 Mimari](02-mimari.md), modül kancaları: [03 Modül](03-modul.md), sayfalar: [04 Sayfalar](04-sayfalar.md).

## Kayıtlar

- Modül kancaları (her biri bir arayüz, `Core\Hooks`; eşleme `Module::HOOKS`, uygulayanlar `Modules::with()`): `settings()`, `events()`, `search()`, `boot()`, `schedule()`, `health()`
  (Sistem Sağlığı kartı: `Core\Health\Health::section()`; panelde kod gerekmez; metinler `MessageCatalog::text()` /
  `format()` ile, kişinin dilinde), `capabilities()` (modülün yetkileri),
  `contentTypes()` (modülün içerik türleri; modülle açılıp kapanır), `legal()` (yasal metne değer), `backup()`
  (yedeğe giren tabloları: `Core\Database\BackupPart`; kişisel veri `personal: true`, geri yüklemede ayrıca seçilir;
  **aktarıma** katılmak için her tablonun doğal anahtarı `keys`, tablolar arası bağ `refs`, hedefe ait sütunlar
  `transferReset`: Sistem Ayarları › Yedekleme › Aktarım ve `kodmob:transfer`, `Modules\Content\Transfer`; docs/aktarim-raporu.md),
  `steps()` (Genel bakış'taki Sıradaki adımlar; `done` gerçek veriden), `widgets()` (Genel bakış kartları: `stats` |
  `list` | `custom`; kişi düzenler, `Core\Dashboard\Widgets`). Adım ve kartın adı Türkçe yazılır, kişinin dilinde
  görünür (katalog toplar); kartın verisindeki metin `MessageCatalog::text()` / `format()` ile yazılır.
- Yetki: `Core\Security\Capability` (sabit + etiket) ve hazır rollerde yeri (`Roles::DEFAULTS`); projenin hazır
  rollere adı / açıklaması ya da rolü önermemesi `config/project.php` `roles` (`Roles::forProject`), Genel bakış
  kartlarının varsayılan sırası / boyu `widgets`
- Panel şablonunda açık / kapalı öznitelik (`:disabled`, `:required`, `:checked`…) `undefined` dönebilen ifadeye
  bağlanmaz: Alpine onu `""` yapar ve öznitelik konur; `!!a.b` yazılır (`tests/alpine-bindings.test.mjs`)
- Ayar: `SettingDefinition` (anahtar `grup.ad`, etiket, grup, açıklama; `format: 'color' | 'image'` renk / görsel
  seçici, `'district'` (1.7, `int`) il ve ilçe seçici, değer ilçe kimliği); panelde kendiliğinden çizilir ve aranır
- İşlem geçmişi: yazma rotasının adı (`->name('x.y')`) `Core\Activity\ActivityCatalog`'da tanımlı olmalı
  (başlık Türkçe, okunurken kişinin dilinde; ayrıntı satırında sabit sözcük `MessageCatalog::text('…')`, sayı ya da
  ad geçen `MessageCatalog::format('{count} kayıt', ['count' => $n])`, İngilizcesi `messages.en.json`'a)
- İçerik türü: `php artisan kodmob:module <ad> --label=… --singular=…` ya da `--intent=<niyet.json>` (alanlar ve amaç;
  örnek `docs/sablonlar/modul-niyeti.json`) (tür `app/Project`, kayıt
  `config/project.php`, panel profilin `panel.js`'i, test `tests/Project`; hepsi projenin dosyaları)
- Kategori (taksonomi): bir içerik türü (üst kategori kendi türüne `post` alanı + `parentField()`); bağlayan tür
  `terms` alanıyla (`postType`). Süzülecek / sıralanacak alan `filter: true`. Süzme, sıra, sayım
  `publicList($locale, $limit, $offset, $filter, $sort)`, `termCounts()`, `valueStats()` (`ContentType::listFilter`);
  indeks `Core\Content\ContentIndex` (`content_locales`, `content_terms`, `content_values`; JSON'dan türetilir,
  `kodmob:reindex`)
- Üyenin girdiği tür (ilan, gönderi): `ContentType::memberEntry()` (`days`, `limit`, `review`; durumlar `pending`,
  `rejected`, `expired`), alanda `member: false`; yetki `km_submit_content` (Üye), aynı içerik uçlarında kısa form
  `Modules\Content\MemberEntry`, onay (`POST /content/{tür}/{id}/review`; karar sahibine `content.reviewed`),
  panel.js türünde `members: true`; app'te Kayıtlarım (`src/app/entries.js`; türler `/auth/me` `entry_types`);
  sahibin adı / yedek anahtarı `Core\Content\Owners`
- Arama: `ContentType::searchText()` → `content_locales.search` (sadeleştirilmiş), sorgu `Core\Database\Sql::search`
  (FULLTEXT / GIN / LIKE); listede `?q=`, sitenin araması `GET /site-search`. Süzme arayüzü `ui/list-filter`
- İlişki ve görsel kullanımı: `content_links` (`Core\Content\ContentLinks`; `post`, görsel alanları, metindeki görsel),
  ters yön `ContentType::linkedTo()`; görselini başka yerde tutan modül `boot()`'unda `MediaUsage::register()` (yoksa
  Medya'da "kullanılmıyor" görünür, toplu silmede gider). Görüntülenme `Core\Content\ContentStats` (`content_stats`)
- Sayfa herkese aynı (önbellekte, kenar önbelleğinde de: `Core\Content\EdgeCache`); kişiye özel kısım ayrı istekle
  (sitenin kullanıcı menüsü `$store.member`: oturum varsa `/auth/me`). Ağır iş `Background::dispatch()` (görsel boyutları `MakeImageSizes`);
  sürücü yalnızca .env (`CACHE_STORE`, `QUEUE_CONNECTION`, `KODMOB_QUEUE_WORKER`)
- Giriş (Üyelik modülü `Modules\Account`): herkes aynı uçlardan girer (`v1/auth/…`), rolüne göre yönetime ya da
  app'e. Yeni giriş yöntemi `Core\Hooks\ProvidesLoginMethods` (`loginMethods()`: `Core\Security\LoginMethod` — anahtar,
  ad, simge, tür form | passkey | redirect | code, `strong`: ikinci adımın yerini tutar mı). Yöntem kimliği kendi ucunda
  doğrular, sonra `Modules\Account\LoginChain::finish($kişi, $yöntem, $istek)`: hesap durumu, iki adımlı doğrulama
  (gerekirse `otp_required` + bilet; `POST /auth/two-factor`), oturum, `next` (verify | two_factor | manage | app).
  Zincirden geçmeyen oturum açılmaz. Doğrulanmış telefon `Core\Support\Phone::e164()` biçiminde saklanır.
  Yönlendirmeli yöntem (`redirect`; Google, Apple paketleri) yalnızca sağlayıcıyla konuşur: uçları
  `Modules\Account\ExternalLogin::start()` ve `::callback($istek, $yöntem, $state, $kod, fn ($kod) => ['sub' => …,
  'email' => …, 'name' => …])`'ı çağırır (e-posta yalnızca sağlayıcı doğruladıysa); durum, eşleşme, hesap açma, bağlama
  ve zincir çekirdekte. Kod yöntemi (`code`; SMS ile giriş paketi) `POST /auth/<anahtar>/start` ve `/enter` uçlarını
  verir, giriş sayfası onları çağırır; `/enter` kişiyi bulunca `LoginChain::finish()`.
- Kişiye bağlı veri (KVKK): kişinin satırını tutan modül ve paket `Core\Hooks\ProvidesPersonalData`
  (`personalData($kişi)`: okunur bölümler, gizli değer yok; Hesabım › Gizlilik › verimi indir) ve
  `Core\Hooks\ErasesPersonalData` (`erasePersonalData($kişi)`: hesap silinirken veriyi siler ya da kişiden ayırır;
  `Modules\Account\AccountErasure`). Kişinin telefonu `Modules\Account\PhoneChange` (SMS varsa kodla doğrulanınca).
- Kayıt ve e-posta doğrulama (`Modules\Account`): ayar `account.registration` (kapalı | açık | onaylı; varsayılan
  kapalı), `POST /auth/register` (`Registration`: tuzak alan `website`, doldurma süresi `fill_ms`, onay, şifre kuralı;
  rol Üye). Onaylıda kişi `pending` doğar, Kullanıcılar › Etkinleştir onaylar. Doğrulama `EmailVerification` (kod +
  bağlantı; `POST /auth/verify`, `GET /auth/verify?token=`, `POST /auth/verify/resend`); kişinin özeti ve sonraki adımı
  `GET /auth/me`. Boş kullanıcı adı `Modules\Users\Usernames::free()`.
- Giriş sayfaları (`kodmob-frontend/src/auth/`): kök dizinde, her dilde (`paths.js`: `/giris/`, `/kayit-ol/`,
  `/sifremi-unuttum/`, `/sifre-yenile/`, `/e-posta-dogrula/`; İngilizcesi `/login/`… öbür diller İngilizce adla,
  önekli). Derleme rotaları `vite/framework-routes.js` `authRoutes` (dizinlenmez); yalın kabuk `layouts/auth.njk`
  (logo, dil seçici, kart, alt bağlantılar), kart `auth/cards/<rota>.njk`, akış `auth/pages.js` (bileşenler
  `kmAuth*`) ve `auth/flow.js` (girişten sonra nereye). Proje görünümü profilinde aynı yolla değiştirir: tek kartı
  (`src/profiles/<ad>/auth/cards/authLogin.njk`) ya da kabuğu (`layouts/auth.njk`; bloklar `brand`, `aside`, `card`,
  `foot`); kartın alan adları (x-model) sözleşmedir, metin alanında `x-model.fill` (kart sunucudan görünür gelir:
  betik gelmeden yazılan ya da tarayıcının doldurduğu değer silinmesin). Metinler sitenin sözlüğünde (`auth.*`, betikte `client.auth.*`).
  Sunucu e-postalardaki bağlantıyı `Core\Support\SiteManifest::page('authReset', $dil)` ile kurar. Yönetimin kendi
  giriş ekranı yok: oturumsuz yönetim ve oturumu düşen istek (`services/http.js`) giriş sayfasına `?next=` ile gider
  (`auth/flow.js` `loginUrl`); yönetime giremeyen oturum (403 `km_forbidden`) `?denied=1` ile.
- Kişi tek hesapta (`users`): site ziyaretçisi de yönetimin kullanıcısı da; Hesabım ve kişinin sayfaları app'te (`/app/`; paketin sayfası tanımın `app`'i). Herkese açık profil `App\Modules\Account\PublicProfile`
  (çatının rotası `profile`, `/uye/:slug/`; kişinin Gizlilik ayarları), bölüm `PublicProfile::section()`, düğme yuvası
  `profile.actions`, kısa kart `PublicProfile::cards()`. İçerik türü olmayan sayfanın verisi ve <head>'i modülden:
  `PageData::provide()`. Eski Site üyeliği paketi (`members`) yüklenmez (`Extensions::RETIRED`; 1.0 öncesinden geçiş:
  [Geçiş 6.0](../rehber/gecis-6.md)). Tanımın `account` / `portal` bölümleri okunmaz (`kodmob:tool check` uyarır);
  `ProvidesPortal*` kancaları etkisiz (2.0'da kalkar)
- Kurumlar ve güvenlik: paket `orgs` (`Kodmob\Orgs\Orgs`: `role()`, `context($istek, $kişi, 'manager')`, silinirken
  `onDelete()`; ayar `orgs.mode`; app'te Kurumlarım, yönetimde Gelenler › Kurumlar). Paket `safety` (`Kodmob\Safety\Blocks::between()`,
  şikâyet edilebilen konu modülün `boot()`'unda `Kodmob\Safety\Reports::subject($tür, $ad, $bul, $kaldır, $modül)`; app'te
  Hesabım › Engellediklerim, yönetimde Gelenler › Şikâyetler, `km_moderate_reports`). Paketi kurulu olmayabilir:
  araç sınıfın varlığını ve modülün açıklığını sorar (`Modules::enabled('safety')`)
- Mesajlar: paket `messages` (`Kodmob\Messages\Conversations`; app'te Mesajlar, `AppUrl::to('messages',
  $dil, ['yaz' => $kullanıcıAdı])`; engel ve şikâyet `safety`'den, kuruluysa). Sosyal: paket `social`
  (`Kodmob\Social\Posts`; site Akış `/akis/`, görsel `POST /social/images`, yönetimde İçerik ›
  Gönderiler). Aracın kaydı (şikâyet konusu) araç adıyla yapılır: kapalı araçta görünmez
- Bildirim: `NotificationService::notifyCapable()` yetkisi olanlara, yönetimin zilinde; `->create($userId, …)` kişiye,
  app'in zilinde (`notifications.surface`; uçlar `?surface=manage|app`, ortak ön yüz `src/shell/notifications.js`). İkisi
  de anlık bildirimi açık cihazlara kendiliğinden gider; başlık ve
  ileti `Translatable::of('{count} kırık bağlantı', ['count' => $n])` ise okuyanın dilinde gösterilir (düz metin
  olduğu gibi); panel dışı
  anlık bildirim `Core\Push\SendPush::to('user' | 'member', $id, [...])` (abonelik `push_subscriptions`, türü `kind`:
  tarayıcıya Web Push RFC 8291, telefon uygulamasına FCM `Core\Push\Fcm`; servis hesabı Duyurular › Ayarlar;
  site SDK'sının `push.subscribe()`'ı Capacitor içinde FCM jetonu verir)
- E-posta: `Core\Mail\SendMail::to($adres, new SiteMail(…), 'tür')`. Panel kullanıcısına giden alıcının panel dilinde:
  `UiLanguage::using($dil = UiLanguage::of($user), fn () => new SiteMail(MessageCatalog::text('Konu'), […],
  mailLocale: $dil))` (adresle girilen alıcıda `UiLanguage::ofEmail()`); ziyaretçiye giden sitenin sözlüğünden.
- Zamanlanmış görev: `Core\Jobs\Scheduler::define()` ya da modülün `schedule()`'ı (alt siteler aynı listeyi çalıştırır).
  Sunucuda cron çalıştırır; `npm start` ve masaüstü programı açıkken dakikada bir kendileri (`KM_SCHEDULE=0` kapatır)
- Planlanabilir iş (1.1; kişinin bir zamana ya da tekrara bağladığı iş, ör. "videoyu paylaş"): modülün
  `plannedActions()`'ı (`Core\Hooks\ProvidesPlannedActions`) `Core\Planning\PlannedAction` listesi döndürür; iş bir turda
  `PlannedResult::done | running($state) | failed` verir, uzun iş durumunu taşır. Çatı yalnızca sözleşmedir
  (`Core\Planning\PlannedActions`: liste, yetki süzmesi, `run()`); saklayan ve zamanlayan planlayıcı pakettir (Görevler).
  `local: true` iş yalnızca yerel kurulumda (masaüstü, localhost) çalışır. Paketin aralığı `>=1.1`
- Rezervasyonlu tür: `Modules\Commerce\Booking\Bookable` (`bookingProfile()`: birim person | day | fixed | night, özellikler,
  sayfa bölümleri); alanlar `BookingFields`, sitedeki çıktı `BookingView`; `kodmob:module … --bookable=<birim>`
- Yasal belge (gizlilik, KVKK, sözleşme…): `kodmob-frontend/src/legal/<ad>/` (`doc.json`: grup, `module`, adresler; `<dil>.html`
  şablon), başlığı sözlükte `legal.<ad>.title`; modülün genel belgeye paragrafı parça (`{{{parts.<yer>}}}`: çatının
  modülü `src/legal/_modules/<modül>/<belge>/<yer>.<dil>.html`, paket `legal/<belge>/<yer>.<dil>.html`); paketin
  kendi belgesi `legal/<ad>/doc.json`; modülün metne verdiği değerler `ProvidesLegal`; sunucu `Modules/Site/Legal`,
  panel Yasal belgeler (docs/gelistirici/09-yasal-belgeler.md)
- SMS sağlayıcısı: `Core\Sms\SmsProvider` (alanlar + gönderici) + modülün `boot()`'unda `SmsProviders::register()`
  (NetGSM, httpSMS ve deneme çatıda). Ayar birincil + yedek (`SmsSettings::chain()`); `Sms::send()` sırayla dener,
  `fallbackFirst` yedekten başlar (yeniden istenen kod), `via` tek sağlayıcı. Keşfet kataloğu: github.com/kodmob/kodmob-explore (`Core\Extensions\Marketplace`)
- Mağaza ödeme yöntemi: `Modules\Commerce\Payments\PaymentMethod` + modülün `boot()`'unda `Payments::register()` (Stripe,
  PayTR: Mağaza'ya takılı topluluk paketleri, çatıda değil; paketin herkese açık ucu `kodmob-tool.json` `public`). API anahtarı gibi ayar `SettingDefinition` `format: 'secret'` (mühürlü; panele,
  işlem geçmişine, yedeğe girmez)
- Dış kaynak (harita altlığı, video, API): `ProvidesCsp` (`img-src`, `connect-src`, `font-src`, `media-src`, `frame-src`,
  `worker-src`; yalnızca `https://` ve uygun yerde `blob:`/`data:`) ya da `Csp::allow()`; politika `Core\Security\Csp`
  (render.php `storage/framework/csp.json`, site kökü `.htaccess` satırı; `kodmob:csp`). Betik / stil genişlemez
- Çakışma koruması: kayıt formu açtığı sürümü (`modified`) `If-Match` ile gönderir, uç kaydetmeden önce
  `Core\Http\EditGuard::assertFresh($request, $şimdiki, $konu, $id)` (412 `km_edit_conflict`; içerik düzenleyicisi
  kullanır). Birlikte çalışma (kim burada): paket `collab` (`Kodmob\Collab\Presence`; panelin her sayfasında
  `panel_shell`, oda = adresin anahtarı, `km-page` olayı; aralıklar Sistem Ayarları'nda). `panel_shell` app'te de
  yüklenir, yalnızca yönetime girebilene (`me.can_manage`)
- Form belleği (kişinin önceki değerleri): `formMemory('<modül>.<form>')` (`services/form-memory.js`, SDK'da da) →
  `values` (varsayılan alanların son değeri: yeni kayıtta doldur), `history(alan)` (öneri listesi: `<datalist>`),
  `remember(değerler, varsayılanAlanlar)`; sunucu `Auth\Services\FormMemory` (`users.preferences`)
- Görevler: paket `tasks` (`Kodmob\Tasks\Tasks`; görünürlük, durum `todo|doing|review|done`, onay, yorum);
  projenin ek alanları `config/project.php` `task_fields` (`type: location` konum: haritadan seçilir, Harita araçlarında katman); panelde İş yönetimi (bölüm `work`): Görevler (liste + pano),
  Takvim, Onaylar
- Genel bakış kart türleri (`ProvidesWidgets` `type`): `kpi` (üst şerit: `value`, `delta`, `progress`, `sub`), `stats`,
  `list`, `shortcuts`, `chart` (`data.chart` → kmChart), `checklist` (`toggle: {url, on, off}`), `agenda` (`date`),
  `approvals` (`approve`, `reject` adresleri), `draft`, `jarvis`, `modules`, `custom`. Kartın yüzeyi `surface`: `manage`
  (varsayılan; yönetimin Genel bakış'ı, sistemin özeti), `app` (içerik ve iş kartları; app'in Genel bakış'ında
  personele) ya da `both`; uç `GET /admin/dashboard?surface=app`, kişinin düzeni yüzey başına. App yüzeyindeki kart
  sayfa düzenleyicide veri bloğudur (`widget.<anahtar>`; docs/gelistirici/08-bloklar.md › Pano blokları)
- Panel bileşenleri (modül sayfalarında da): `kmChart` (donut | meter | bar | line; renk `tone` durum ya da sabit
  kategorik sıra) ve `kmCalendar` (`source({from,to})`, şablonda `<!--km:calendar-->`); pano sınıfları `pn-board*`
- Dosya eki (PDF, çizim, ölçüm dosyası): kayıt türünü modül `boot()`'unda `Core\Storage\Attachments::subject(tür, ad,
  view, edit)` ile kaydeder; uçlar `/attachments/{tür}/{id}` (çekirdek Files modülü; izinli türler ve boyut
  Ayarlar › Dosyalar), panelde `x-data="kmAttachments({ type, id })"` + `<!--km:attachments-->`; kayıt silinince
  `Attachments::purge(tür, id)`. Dosya web kökünün dışında, indirme her zaman ek olarak
- Belge (makbuz, ekstre, teklif): `Core\Pdf\Pdf::fromHtml(view(…)->render())` (dompdf, internetsiz; görsel `data:`),
  e-postaya ek `SiteMail` `files`; panelde önizleme `blob:` çerçevede (modülün `csp()`'si `frame-src` `blob:`)
- Tek kullanımlık anahtar / kod: `Core\Security\OneTimeCode` (`token`/`hex` + `hash`, `digits` + `bound` kişiye bağlı
  HMAC, `allowSend` saatlik sınır); tabloyu kullanan servis tutar
- Harita ve konum: çatıda `geo` (SDK; okuma NCN/CSV/KML/GPX/GeoJSON, `transform` TUREF/ITRF96 TM, UTM, ED50,
  `defineCrs`, alan / uzunluk) ve `kmMap` (Leaflet, ilk açılışta yüklenir; `onReady`, `onPick`, `onMeasure`; nokta nesnesinin `_icon`'u ya da
  katmanın `icon`'u ikon setinden pin işaretçisi, rengi `_color`); altlık
  ayarları, CSP izni ve Harita araçları sayfası paket `maps`'te (`GET /maps/config`)
- Adres (1.7, `Modules\Addresses`): Türkiye il › ilçe › mahalle › cadde / sokak. Hazır veri çatının dosyasında
  (`app/Modules/Addresses/data/tr.json.gz`; il plaka, ilçe kimlik), sitenin eklediği mahalle ve sokaklar
  `address_neighborhoods` / `address_streets`'te (yedek ve Aktarım'a girer). Sunucuda `Addresses::provinces()`,
  `districts()`, `neighborhoods()`, `streets()`, `normalize()` (formdan gelen değeri denetler), `format()` (tek satır);
  kayıt mahalle ve sokağı **adla** tutar. Seçici `address.mount(öğe, { value, levels, fixed, number, onChange })`
  (panel / app SDK'sı; şablonda `x-data="kmAddress({ value, onChange })"`; sitede `await address(öğe, …)`): ilçe
  seçilince Merkez mahallesi ve Merkez Caddesi gelir. Ayarda `format: 'district'`.
  Yönetim: **Adresler** sayfası (`km_manage_addresses`), CSV `il;ilce;mahalle;sokak`, büyük dosya
  `php artisan kodmob:addresses import|export <dosya>` (.csv.gz de)
- Yapay zekâ sağlayıcısı: `AiProvider` + `Ai::PROVIDERS`; Jarvis aracı: modülün `boot()`'unda
  `SkillRegistry::requires(yetki, new Skill…)`, sohbet kuralları `SkillRegistry::guide()`. Sohbetteki kartı
  (simge, tek satırlık özet, bağlı kayıt ve panel bağlantısı, satırlar) beceri `PresentsResult`'la verir; Jarvis'in
  ekranı beceri adı bilmez (örnek: Domain arama paketi, `paketler/domains`). Panel ucundan araç:
  `Jarvis\Skills\ContractTools`'a `RouteSkill` (uç kullanıcının adına çağrılır; `write: true` onaylı, Operatör).
  Kişisel veri taşıyan uç (talep, sipariş, abone, kullanıcı) araç yapılmaz
- Çatının modülü: `app/Modules/<Klasör>/` + tanımı `kodmob-tool.json` (paketinkiyle aynı; `kind`: `core` | `base` |
  `tool`; `requires`: takıldığı modüller, "modülün modülü"; `ToolManifest::framework()`) + `<Klasör>Module` sınıfı;
  yetkileri sınıfın `capabilities()`'inde (modül kapalıyken yok; `main: true` yalnızca ana sitede) + rotaları
  `module:<ad>` + site sayfası rotada `module: '<ad>'`. Araç projede çalışma anında kapanır (Araç Pazarı,
  `Core\ModuleState`); kurulu olanlar profilden ve Keşfet'ten eklenenler (`Modules::installed()`, `ModuleState::added()`).
  Aracın site sayfası her derlemede (`kodmob-frontend/vite/framework-routes.js` `toolRoutes()`; araç kapalıyken 404)
- Modül (tek sözleşme; docs/modul-sozlesmesi-raporu.md): paket `kodmob-core/extensions/<anahtar>/` (Kodmob'unkiler
  `Kodmob\…`, ör. newsletter, messages, social, news; Keşfet'ten kurulur). Site sayfası tanımın
  `site.routes`'u (temanın genel modül kabuğu `pages/module`), başka sayfaya parça `site.slots` (yuva `<!--km:slot ad-->`),
  blok `blocks/`, sözlük `i18n/<dil>.json` (`client` istemci metinleri), istek şeması `ProvidesSchemas`, statik önbellek
  sıfırlama `Sites::onForget()`; site SDK'sı `/sdk/site.js`, panel SDK'sı `/panel/sdk.js`
- Topluluk aracı (paket): `kodmob-core/extensions/<anahtar>/` (`kodmob-tool.json`, `php/`, `panel` sayfaları: panel SDK'sı
  `/panel/sdk.js`, kaynaktan `npm run module:build`; `tests/`); `php artisan kodmob:tool new <ad>` iskelet, `kodmob:add` kurar; panelden Keşfet › Kur (katalog) ya da
  Zip'ten yükle (`kodmob:tool pack`). Kodmob'un paketleri de Keşfet'ten kurulur (açık depoda paket yok). Biçim ve
  kurallar `docs/arac-paketi.md`;
  çalışma anı `Core\Extensions`. Çatının testleri paketlerden bağımsız (`TestCase::$extensions`)
- Paketin app sayfası: tanımın `app` listesi (`ToolManifest::appPage`; adres ve ad dil başına, `can` boş |
  `verified` | yetki, kişiye göre koşul `Modules\Account\AppPageGates::define()` → `/auth/me` `app_pages`; şablon
  `app/<ad>.{lang}.html`), `GET /extensions` `app`; app'te `src/app/runtime-pages.js` yükler,
  `routes.js` `addPages` adresleri, `meta.js` `SECTIONS` menüyü kurar; SDK app'te de (`surface: 'app'`). Sunucuda adres
  `Modules\Account\AppUrl::to('<anahtar>')`. Biçim `docs/arac-paketi.md` › App sayfaları
- Kullanımdan kalkan şey (korunan yüzeyden; [11 Kararlılık](11-kararlilik.md)): `Core\Support\Deprecations::entries()`'e
  giriş; eski uç `deprecated:<anahtar>` ara katmanı, kod yolu `Deprecations::seen()`, kurulumdan okunan `found()`.
  Kullanımı Sistem Sağlığı › Eski kullanım'da; CHANGELOG "Kullanımdan kalkıyor"

## Site sayfaları

Projenin sitesi profil klasöründe: `kodmob-frontend/src/profiles/<ad>/` (etkin profil `kodmob-frontend/profile.js`, `KM_PROFILE`):
`site.config.js` (`profile.needs`: her sayfada gelen türler), `routes.config.js`, `locales.js`, `i18n/`, `pages/`,
`shell/`, `panel.js`, `site.css` (varsa: belirteçler ve profil bloklarının stili; sitenin stilinin sonunda). Tarayıcıda `@profile/…`; Node testlerinde aynı ad `tests/profile-hook.mjs` ile. Çatı sözlüğü (ortak bileşen metinleri)
`kodmob-frontend/src/i18n/`, profilinki üstüne yazar; çatının rotaları `kodmob-frontend/vite/framework-routes.js`. Adres yapısı derlemenindir
(karar A): profilin `routes.config.js` ve `locales.js` →
`km-manifest.json`. Sunucu kabuğu (`_pages/…`) içerikle tamamlar: `public/render.php` (önbellek yolunda Laravel'siz),
`Modules/Site/Render` (Router, Renderer, SitePage). Panelden değişen metin bölgenin bloğunda (`zone()`); değişmeyen
`t()` (`tx()` yalnızca eski sayfalar için: metni panelde düzenlenmez). CSP satır içi stil ve betiğe kapalı: stil sınıf / belirteçle, betik dosyayla. Sayfa düzenleyici
(docs/gelistirici/08-bloklar.md): blok `kodmob-frontend/src/blocks/<ad>/` (`block.json` + `block.html`; profilin ve paketin
`blocks/`'u da; profilin bloğu çatı bloğunun işini yapıyorsa ayrı blok değil, çatı bloğunun görünüm seçeneği: 08 ›
Bloğun yeri), bölge şablonda `zone('x.y')`, ilk blokları profilin `site.config.js` `zones`'u; derleme
`km-blocks.json` (vite/blocks.js), sunucu `Modules/Site/Blocks` (şablon dili JS ve PHP'de aynı; ortak örnekler
`tests/fixtures/blocks/template.json`). Blok sayfası (panelden açılan sayfa): tür `pages` (`Modules/Site/Pages`),
çatının rotası `page` kökte `/:slug/` ve `last: true` (sunucu en son dener), blokları `page.main@<kimlik>` bölgesinde. Sayfalı liste: rotada `list: { type, perPage, terms,
facets }` (`/x/sayfa/2/`, kategori `/x/<kategori>/`, süzme sorguda ve önbellek dışı; `Router::listed`, `PageData`,
`Site\Render\ListPage`, şablonda `ui/pager/pager.njk`; docs/gelistirici/03-modul.md). Kullanıcı menüsü ve mobil alt
menü: `ui/site/user-menu.njk`, `ui/site/bottom-nav.njk`, ayar `site.config.js` `userMenu` / `bottomNav` (derlemede
`vite/site-nav.js`; bağlantılar app'e), kişinin durumu tarayıcıda `$store.member` (`ui/site/member.js`, çatının
oturumu; docs/gelistirici/04-sayfalar.md).

## Panel

**Ortak kabuk:** yönetim ve app aynı iskeleti kullanır: `kodmob-frontend/src/shell/layout.njk` (üst çubuk,
başlatıcı, bildirim zili, kullanıcı menüsü, alt menü, içerik alanı) ve `src/shell/surface.js` (gezinme, kaydedilmemiş
değişiklik uyarısı, menü yardımcıları, çıkış). Yüzey iskeleti bloklarla doldurur (`launcher`, `topbarSearch`,
`topbarActions`, `userMenuLinks`, `notices`, `views`, `afterShell`) ve bileşenini `compose(surface({ parse, isOwnPath,
views, navKey, … }), { … })` ile kurar (`panel/app.js`). İkisine birden gereken düzeltme kabukta yapılır.
Yönetimin ve app'in stil paketi aynı (`styles/panel/index.css`): yeni şablon klasörü onun `@source`'una eklenir, sitenin
paketinden (`styles/app.css`) `@source not` ile çıkarılır (`tests/panel-css-sources.test.mjs`); kabuktaki ikon adı
`shell/icons.html`'de olmalı (`tests/shell-icons.test.mjs`).

**App:** herkesin hesabı ve işleri. Sayfa `pages/app/index.njk` (rota `app`, `vite/framework-routes.js`;
dil başına derlenir, `spa: true`), bileşen `src/app/app.js` (`kmApp`), adresler `src/app/routes.js` (`PAGES`: sayfa
adı dil başına, Türkçe dışında İngilizce), menü `src/app/meta.js` (`SECTIONS`), oturum `src/app/session.js`
(`/auth/me`). Görünümü `pages/app/_<sayfa>.njk`, metinleri kabuğun sözlüğünde (`src/shell/lang/*.json` `app.*`). Yeni
sayfa: `PAGES`'e bir satır, bölümünü `SECTIONS`'a, görünümünü `index.njk`'nin `views` bloğuna. Sunucu kökün altındaki
her adreste o dilin kabuğunu verir (`Router` `spa`, `render.php`; önbellek yok, `noindex`). Bölümün kökü (`aliases`:
`/app/hesabim`) ilk sekmesine döner. Hesabım (Profil, Giriş yöntemleri): bileşenler `src/app/account/`, uçları
`src/app/account/api.js` (kişinin kendi hesabı, herkese açık; yönetiminkiler `src/panel/api.js`). Yönetim app'e
`accountUrl()` (`src/panel/account-link.js`) ile bağlanır; e-postadaki bağlantı sunucuda `Account\AppUrl` (aynı adres
tablosu, iki taraf aynı adresleri sınar). Yönetimden app'e taşınan eski sayfa rotada kalır, `parse()` ona `external`
verir: kabuk (`shell/surface.js` `go`) başka yüzeyin adresini sayfa yenileyerek açar. Böyle taşınanlar:
içerik türlerinin listesi ve kaydı (blok sayfaları hariç), Medya ve `surface: app` paket sayfaları; yönetimin sayfa
tablosunda `hidden` + `app`, adresi `appTarget(route, PROJECT_PAGES)` (`account-link.js`).
İçerik listesi ve kayıt düzenleyicisi iki yüzeyde aynı görünüm ve şablon (`pages/panel/_list.njk`,
`_editor.njk`; yükleyicileri `src/panel/content-views.js`): adresi `src/shell/nav.js`'ten kurar (`href('list', { type
})`, `href('editor', { type, id })`, `navigate`, `replaceUrl`; her yüzey açılışta `useNav` ile kendininkini verir), türleri
`src/panel/content-types.js`'ten, dil kaydı ve durumları `src/panel/content-meta.js`'ten okur; yönetimin menüsüne ve
adres tablosuna bağlanmaz. App'te adresler `icerik/<tür>`, `icerik/<tür>/<kimlik>`, `olustur/<tür>` (Türkçede türün
`slug`'ı, İngilizcede adı: yönetimin kuralı; sunucuda `Account\AppUrl::content`), menüde İçerik bölümü türün
yetkisinden ya da kısa formundan (`src/app/meta.js` `openableTypes`).

Menü (uygulama başlatıcı: üst barda logonun solundaki noktalı düğme, yüzen kart; sabit yan menü yok) yalnızca beş bölümdür (`meta.js` `SECTIONS`; docs/gelistirici/04-sayfalar.md): Genel bakış
(Sıradaki adımlar), **İçerik** (`content`: sayfalar, blog, içerik türleri), **Gelenler** (`inbox`: talepler, siparişler,
rezervasyonlar), **Görünürlük** (`growth`: SEO, diller, bülten), **Ayarlar** (`settings`). Bölümün sayfaları
başlatıcıda döşeme (`buildSections`); sayfanın bölümü `SECTION_OF` ya da sayfa tanımında `section`, döşeme adı
`TAB_LABEL`. Üst barın altındaki bölüm sekme şeridi varsayılan kapalı (proje `MENU.tabs: true` ile açar).
Seyrek sayfa `PAGES`'te `menu: false` (Tüm İşlemler'de kalır; Tüm İşlemler üst bardan açılır).
Proje menüsünü çatıya dokunmadan sadeleştirir: profilin `panel.js` `MENU = { hide: [sayfa anahtarları] }`.
Sıradaki adımlar modülün `steps()` kancasından (`Core\Setup\Onboarding`). Ayarlar iki sayfa: Proje Ayarları (`projectSettings`) ve Sistem Ayarları
(rota `settings`); ayar tanımının kapsamı `SettingDefinition` `scope` (`project` | `system`). Sayfa anahtarları
küçük harf ve tire (Hızlı İşlem anahtarı olur). **Projenin** panel sayfası çatıya dokunmadan profilin `panel.js`
`PAGES`'ine yazılır (`key`, `path`, `label`, `section`, `can`, `guide`, `load`, `template`; biçim
`kodmob-frontend/src/panel/extension.js`): menü, Tüm İşlemler ("Siteye özel"), tur, arama, adresler ve tembel yükleme
kendiliğinden; yetkisi projenin modülünün `capabilities()`'inden. **Çatının** yeni sayfası: `kodmob-frontend/src/panel/routes.js` (rota), `meta.js` (`PAGES`, yetki), `views.js` (tembel yükleme),
`src/pages/panel/index.njk` (`views` bloğu) + `_<ad>.njk`, `api.js`, `operations.js` (Tüm İşlemler; test her sayfayı arar),
`kodmob-core/tests/fixtures/panel-urls.json` ve `tests/fixtures/site/km-manifest.json` (`panel.routes`). Menüde
görünen sayfanın Kullanım Kılavuzu turu metni `panel/guide.js` `NAV_TEXT`'te (test arar); ekranı değişen işin
rehberi `panel/guides/<dil>/*.html`, Türkçesi ve İngilizcesi birlikte, kaydı `shell/guides.js` `GUIDES` (`surface`:
yönetimin ya da app'in Kılavuz'u) (bağlantı adres yazmaz: `data-route` / `data-tab`; bölüm kimlikleri ve
bağlantılar iki dilde aynı, yüzeyin adres tablosunda; test denetler). Paketin rehberi tanımının `guides`'ında. Tablolar dfGrid (`kodmob-frontend/src/ui/grid`),
formlar alan şemasından.

**Arayüz metinleri:** yönetimin metinleri anahtarlı sözlükte, `kodmob-frontend/src/shell/lang/tr.json` ve
`en.json` (ikisi de tam, aynı anahtarlar). Şablonda `x-t="shell.user.profile"` (yazı), `x-t:aria-label="…"`
(öznitelik), ifadede `$t('anahtar', { count })`; betikte `import { t } from '@/shell/i18n.js'`. Çoğul biçim
`{ "one": "…", "other": "…" }`, parametre `{ad}`. Değişken anahtar yazılmaz (`$t('x.' + ad)` değil,
`$t({ a: 'x.a', b: 'x.b' }[ad])`). Eksik ya da fazla anahtar, boş çeviri ve dillerde farklı yer tutucu derlemeyi durdurur
(`vite/ui-dictionary.js`; `npm test` de denetler). Yeni yazılan ekran da anahtarla yazılır: Türkçe yazılmış metin
çevrilmez. Birçok ekranda geçen sözcükler `ui.*`
(Kaydet, Sil, Vazgeç, Tümü…). Sitede de çalışan ortak bileşende (`src/ui/`: tablo) betiğin en üstünde `t()` çağrılmaz:
sitede bileşen sözlükten önce yüklenir (`ui/site-widgets.js` `setup`); metin kullanıldığı anda çevrilir (ör. getter).
