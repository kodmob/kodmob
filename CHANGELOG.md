# Değişiklikler

Kodmob'un sürümleri. Biçim: her sürümde **Eklendi**, **Değişti**, **Düzeltildi**, **Kaldırıldı**; canlıya geçişte
yapılacaklar **Yükseltme** başlığında. Sürüm numarası `kodmob-frontend/package.json`, `kodmob-core/config/kodmob.php` ve
`kodmob.json`'da aynıdır (`node build.mjs --bump minor` üçünü birlikte yükseltir).

## Yayımlanmamış

### Düzeltildi

- **İçi boş modül klasörü açılışı durdurmaz:** eski bir sürümden boş kalan `app/Modules/<Klasör>/` (git boş klasörü
  izlemez; ör. 4.x'in `Briefs`, `License` klasörü) modül sayılmaz (`Modules::moduleDirs`). 5.0.0–5.0.1'de "Çatının
  modülünün tanımı yok ya da bozuk" diye açılış duruyordu. Dosyası olup tanımı olmayan klasör yine hata verir.

- **Site üyeliği 2.0.1:** paketin testi Mağaza paketi kurulu olmayan projede de geçer (Siparişlerim'in örnek siparişi
  yalnızca `commerce_orders` tablosu varsa yazılır). Kod aynı.

### Değişti

- **Geçiş rehberi (4.x → 5.0):** 4.12 ve öncesinden gelen projenin iletişim sayfası adımı (`@/features/contact-form.js`
  4.13'te kalktı; form Talepler paketinin yuvasıyla gelir).

## 5.0.1 — 2026-12-07

### Değişti

- **Stripe ve PayTR 2.0.1:** paketin ana sayfası Keşfet'teki yeri (`kodmob-explore/tools/<anahtar>`); eski ayna
  depolar arşivlendi. Kod aynı.

### Düzeltildi

- **Şablon paketin sayfasına bağlanabilir:** `url('estimate')` gibi bir çağrı profilde o adda rota yoksa paketin site
  sayfasının (`kodmob-tool.json` `site.routes`) adresini verir; 5.0.0'da derleme "tanımsız rota" diye duruyordu
  (profil kendi sayfasını bırakıp paketinkine geçince, ör. Teklif hesaplayıcı). Bölgelerin varsayılan bloklarındaki
  `route:` bağlantısı ve `searchPages` de paketin sayfasını bulur (`vite/site-nav.js` `modulePathOf`).
- **Üçüncü taraf lisansları güncel:** `THIRD-PARTY-NOTICES.md` `paragonie/sodium_compat`'ı (ISC) da sayar; 5.0.0'da
  eksik kaldığı için açık deponun CI'ı lisans denetiminde düşüyordu. Sürüm betiği dökümü artık her sürümde yeniler.
- **Uçtan uca testler paketsiz kurulumda da geçer:** kılavuzun rehber sayısı, gizlilik politikasının "Bize
  yazdığınızda" bölümü, iletişim formu ve başlangıç profilinin Talepler / Görevler modülleri yalnızca paket kuruluysa
  beklenir (açık depoda paket yok; CI 4.10'dan beri bu senaryolarda düşüyordu).

## 5.0.0 — 2026-12-07

- **Kırıcı sürüm: modül ve paket düzeni yeni.** Mağaza, Rezervasyon, Oteller, Domain arama ve Teklif hesaplayıcı
  Keşfet paketi; çatının her modülü tanım dosyasıyla, modül kancaları arayüzle; Kodmob'un paketleri yalnızca 5.x'te
  (yeni ana sürümleriyle). 4.x için uyumluluk köprüsü yok: geçiş adım adım
  [Rehber › 4.x'ten 5.0'a geç](docs/rehber/gecis-5.md)'de, yapılacaklar **Yükseltme**'de.

### Eklendi

- **httpSMS sağlayıcısı (ücretsiz SMS):** Sistem Ayarları › SMS'te NetGSM'in yanında httpSMS: SMS, httpSMS uygulaması
  kurulu bir Android telefonun hattından gider (API anahtarı ve telefonun numarası; "Bağlantıyı dene" hesaptaki
  telefonları getirir).
- **Yedek SMS sağlayıcısı:** birincil gönderemezse (hata, kredi bitti, bağlantı yok) SMS yedekten gider; ör. httpSMS
  birincil, NetGSM yedek. İkisi de gönderemezse hata iki sağlayıcının nedenini birlikte yazar. Gönderim kaydında hangi
  sağlayıcının gönderdiği görünür; deneme SMS'i sırayla ya da yalnızca biriyle gönderilir.
- **Üyelik: telefon birincil.** SMS ayarlıyken Hesabım ve üye portalı telefon formuyla açılır (numara, SMS kodu; numara
  üye değilse aynı adımda üyelik); e-posta ve şifre ikinci seçenektir. Kodun süresi içinde yeniden istenen kod yedek
  sağlayıcıdan gider (birincil, ör. kapalı telefon, isteği kabul edip göndermemiş olabilir). SMS hiç gönderilemezse
  form e-posta ve şifreye geçer, nedeni yazılır. SMS ayarlı değilse giriş eskisi gibi e-posta ve şifreyle.
- **Jarvis'in araç kartı becerinin görünümünden:** beceri `PresentsResult` ile simgesini, tek satırlık özetini, bağlı
  kaydı (rozet, başlık, panel bağlantısı) ve satırlarını verir; sohbet ekranı beceri adı bilmez, paketin becerisi de
  çatınınki gibi görünür. Sözleşme araçları ve site özeti simgelerini kendileri verir.
- **Panel SDK'sı:** `copyText` (panoya kopyala), `fieldErrors` (sunucunun alan hataları), `whenChanged` (canlı şerit
  izlemesi yalnızca değişimde). Sürüm 1 aynı.
- **Yedek parçasında seçenekler:** `BackupPart(..., options: ['anahtar'])` tablo tutmayan ayarı (ör. bir aracın fiyat
  tablosu) yedeğe ve geri yüklemeye katar; tablosuz parça aktarımda yoktur.
- **İşlem Geçmişi, paketin sayfası:** kaydı olmayan tek sayfalık işin olayı (ör. `estimate.updated`) açık paketin aynı
  anahtarlı panel sayfasına bağlanır.
- **Paketin içerik türü:** paket tanımında `types` (profilin `panel.js` `TYPES` biçimi: ad, tekil, simge, adres
  parçası, kayıt adı, yetki, kılavuz). Tür panelde projenin türleri gibi görünür: menü, adres (`/panel/<parça>`),
  düzenleyici, Tüm İşlemler, bildirim ve İşlem Geçmişi bağlantıları (`PanelUrl`). `kodmob:module` kurulu paketin
  türünün adını ayrılmış sayar.
- **Paketin kayıt sayfası:** paketin site rotasında `dynamic: "<kayıt adı>"` (ör. `"product"`) ve adreste `:slug`;
  kayıt bulunmazsa `fallback` rotası. Sayfa derlenen profilin kayıt sayfası gibi çalışır: kayıt verisi, başlık ve
  yapısal veri türün kancasından, adres geçmişi, site haritası, SEO › İçerik, 404 önerileri. Paketin listeleri ve
  kayıtları sayfada adresleriyle gelir (`#km-i18n` `lists`; dil seçici kaydın o dildeki adresine gider).
- **Paketin yasal belge grubu:** `legal/legal.json` `groups` grubun adını dil başına verir (ör. `{"commerce": {"tr":
  "Alışveriş"}}`); çatının sözlüğünde yalnızca `general` kalır.
- **Paketler takıldıkları paketlerden sonra açılır:** açılış ve kancalar önce takıldığı paketinki (ör. Rezervasyon'un
  sepet satırı Mağaza açıldıktan sonra eklenir); döngüde ad sırası.
- **İletişim formu hesaplayıcının sonucunu alır** (Talepler 2.0.0): Teklif hesaplayıcıdan `?estimate=1` ile gelinince
  seçimler ve fiyat aralığı mesaja yazılır, talepte "Hesaplayıcı" olarak görünür.
- **Çatının modülleri de tanım dosyasıyla:** `app/Modules`'taki her klasör paketle aynı `kodmob-tool.json`'u taşır
  (anahtar, ad, açıklama, tür, ad alanı, modül sınıfı, takıldıkları) ve bir modül sınıfıdır (Oturum, Kullanıcılar ve
  roller, İşlem geçmişi, Silinenler, İçerik ve yedek de). Kayıt `ModuleDescriptor` (salt okunur), tür `ModuleKind`
  (`core` | `base` | `tool`); çatınınki ile paketinki aynı yoldan kurulur, farkı `ToolManifest::framework()`'te.
- **Yetkinin `main` alanı:** `Module::capabilities()`'te `main: true` yetkiyi yalnızca ana sitede tanımlar (ör. Çok
  proje). Araç Pazarı'nda kapatılan modülün (paketin de) yetkisi aynı istekte düşer.
- **Projenin modülünün istek şemaları sözleşmede:** `schemas()` (`ProvidesSchemas`) OpenAPI istek gövdesine girer
  (`kodmob:contracts`, panelin OpenAPI'si); önceden belgede yazıyordu ama okunmuyordu. Paketler sözleşmeye girmez:
  Kodmob'un paketlerindeki eşleme kaldırıldı.
- **5.0 öncesi paket yüklenmez, nedeni görünür:** kanca yöntemi yazılmış ama arayüzü bildirilmemiş modül (ör. 4.x paketi)
  Araç Pazarı'nda "Kodmob 5.0 öncesi modül: settings() için ProvidesSettings … arayüzü eksik" sorunuyla kalır; site
  düşmez, kanca sessizce eksik çalışmaz.
- **Geçiş rehberi ve aracı:** [4.x'ten 5.0'a geç](docs/rehber/gecis-5.md) (rehberler ve belge sitesinde);
  `node kodmob-frontend/scripts/hook-interfaces.mjs <klasör> [--check]` 4.x modül sınıfına kanca arayüzlerini ekler
  (eşleme `Module::HOOKS`'tan).

### Değişti

- **Domain arama paket oldu** (`domains`, Keşfet'ten kurulur): adresi `/panel/domain-arama` (önceden
  `/panel/jarvis/domain-arama`), uçları `/api/v1/domains…` (önceden `/api/v1/jarvis/domains…`, `/jarvis/jobs…`,
  `/jarvis/tick`). Tabloları `domain_jobs`, `domain_results`; ayarı `domains.rdap_concurrency`, olayları `domains.*`
  (`domains.job_finished`, `domains.scan_started`, `domains.checked`…), canlı şerit konusu `domain_job`. Yetkisi aynı
  (`km_use_domains`, Satış rolünde). Jarvis açıksa araçları sohbete eklenir; Jarvis'in genel bakışı artık iş listesi
  vermez, sohbet ekranının üstündeki "Domain arama" bağlantısı kalktı. Genel bakıştaki "Domain taramaları" kartı
  paketin liste kartıdır.
- **Teklif hesaplayıcı paket oldu** (`estimate`, Keşfet'ten kurulur): panel adresi aynı (`/panel/teklif-hesaplayici`),
  uçları `/api/v1/admin/estimate` (aynı) ve herkese açık `GET /api/v1/estimate` (yeni). Sitedeki hesaplayıcı paketin
  sayfası (`/teklif-hesapla/`, `/en/estimate/`, `/de/kostenrechner/`) ve Sayfa düzenleyicideki **Teklif hesaplayıcı**
  bloğudur: başlıklar, seçeneklerin adları ve sırası, başta seçili olanlar, düğme ve para birimi bloktan; fiyatlar
  panelden. Fiyatlar sayfa verisiyle gelmez (`needs: ['estimate']` kalktı), blok uçtan okur. Seçeneklerin adları
  artık Sayfa metinleri'nde değil, bloğun satırlarında. Yetki ve olay aynı (`km_manage_estimate` Satış rolünde,
  `estimate.updated`; İşlem Geçmişi'nde kendi sekmesi). Çatıdan kalkanlar: `features/estimator.js`,
  `features/estimate-config.js`, `.estimate-result` / `.estimate-range` stilleri, panel sayfası. Yedekte fiyatlar
  paketin parçasında (`records.estimate`).
- **Mağaza, Rezervasyon ve Oteller paket oldu** (`commerce`, `booking`, `hotels`; Keşfet'ten kurulur, Oteller
  Rezervasyon'a, Rezervasyon Mağaza'ya takılı). Adresler aynı: sitede `/magaza/`, `/sepet/`, `/odeme/`, `/siparis/`,
  `/turlar/`, `/oteller/` ve kayıt sayfaları; panelde `/panel/urunler`, `/panel/turlar`, `/panel/oteller`,
  `/panel/siparisler`, `/panel/kuponlar`, `/panel/rezervasyonlar`; uçlar `/api/v1/shop/…`, `/api/v1/admin/commerce/…`.
  Tablolar, ayarlar, yetkiler ve olaylar aynı adla. Sınıflar `Kodmob\Commerce`, `Kodmob\Booking`, `Kodmob\Hotels`
  (önceden `App\Modules\Commerce\…`). Panel sayfalarının rota adları paketin anahtarıyla: `commerce-orders`,
  `commerce-coupons`, `booking` (önceden `orders`, `coupons`, `bookings`; `PanelUrl::to()` ve panelin `href()`'i).
  Sitedeki sayfaları, stilleri ve betikleri paketin `site/`'ında (site SDK'sıyla); satış belgeleri (mesafeli satış,
  ön bilgilendirme, teslimat, iade, sipariş aydınlatma) ve rezervasyon koşulları paketin `legal/`'ında; `products`,
  `tours` ve altı kayıt sayfası bloğu paketin `blocks/`'unda. Rezervasyon kutusu ve sayfa bölümleri Rezervasyon
  paketinin yuvaları: `<!--km:slot booking.box-->`, `<!--km:slot booking.sections-->`. Stripe, PayTR ve Üyeler
  `Kodmob\Commerce`'e bağlanır (Üyeler'in "Siparişlerim"i Mağaza kapalıyken boş). Çatıdan kalkanlar:
  `features/shop.js`, `pages/shop/`, `vite/commerce-routes.js`, `styles/booking.css`, panelin sipariş, kupon ve
  rezervasyon sayfaları, `stores/content.js`'in sabit `products` / `tours` / `hotels` listeleri (paketin
  listeleri sunucunun bildirdiği adla gelir).
- **`npm test` kurulu paketlerin ön yüz testlerini de çalıştırır** (`scripts/test.mjs`): bağlantı klasöründeki
  (junction, symlink) paketin testleri atlanıyordu; göreli yollar paketin kurulu yerinden çözülür.
- **Çatının deposu yalnızca çatıdır:** örnek site başlangıç profilidir, proje kayıtları boştur (açık depodaki gibi);
  Kodmob'un kendi sitesi de çatıyı kullanan ayrı bir projedir. Yeni modül ve paket çatının deposunda sınanır.
- **Uçtan uca testler (`npm run e2e`):** başlangıç profili dışındaki her profil proje sayılır. Önce çatının senaryoları
  başvuru kurulumunda, sonra projenin kendi senaryoları koşar (önceden `kodmob` adlı profil çatınınki sayılıyordu).
- **Çatının uçtan uca senaryoları deneme profiliyle:** her koşuda başlangıç profilinden üretilir (`e2e/portfoy-profil.mjs`
  → `e2e/.e2e/profil`, git dışı) ve üstüne deneme türlerinin (Projeler, Hizmetler, Referanslar; sunucuda
  `tests/Support/Portfolio`, `KODMOB_E2E_TYPES` yalnızca `APP_ENV=e2e`'de) liste ve kayıt sayfaları eklenir. İçerik
  düzenleyici, sıralama, arama, kayıt sayfası, 404 ve 301 senaryoları artık açık depoda ve projelerde de koşar (önceden
  `projects` türü olmayan kurulumda atlanıyordu). Başlangıç profilinin senaryosu `npm run e2e -- --starter` ile (CI'de
  ayrı adım). Derleme, `src` dışındaki profil klasörünün (`KM_PROFILE_DIR`) sayfa betiklerini de çözer.
- **Kodmob'un paketlerinin tek kaynağı:** talepler, üyeler, bülten gibi paketlerle Stripe, PayTR, NetGSM ve örnek paket
  (`merhaba`) aynı yerden geliştirilip Keşfet'e aynı yoldan gider (önceden ikisi ayrı klasördeydi, Keşfet'teki sürümleri
  geride kalıyordu). Çatının deposunda paket yoktur; uçtan uca ortamı Kodmob'un ücretsiz paketlerini kurulu
  paketlerden, örnek paketi fikstürden alır.
- **SMS ve Çok proje kendi modül klasörlerinde** (`app/Modules/Sms`, `app/Modules/Sites`): yetkileri, panel
  denetleyicileri ve Çok proje'nin Sistem Sağlığı kartı. SMS gönderimi ve site bağlamı çekirdekte kalır.
- **Modül kaydı tanımlardan:** `Modules::CORE` ve `Modules::OPTIONAL` dizileri ile `Capability::MODULE_OF` kalktı;
  `Modules::framework()` / `core()` / `bundled()` / `optional()` kayıt nesneleri verir. Paket anahtarına çatının
  bütün modülleri (çekirdek dahil: `users`, `site`…) kapalı. Otomatik yedeğin zamanlanması, yedek adımı ve kartı
  İçerik modülünde, kullanıcı araması Kullanıcılar'da, "Son işlemlerim" kartı İşlem geçmişi'nde.
- **Modül kancaları küçük arayüzler** (`App\Core\Hooks`): `Core\Module` boş taban sınıf; modül her katkısını
  arayüzle bildirir (`implements ProvidesCapabilities, ProvidesSettings, Boots…`), yalnızca uyguladığı arayüzün yöntemi
  çağrılır. 23 kanca, 23 arayüz (eşleme `Module::HOOKS`); kancayı uygulayan açık modüller `Modules::with(Arayüz::class)`.
  Çatının, Kodmob'un paketlerinin (Lisans kilidi ve Nöbet dahil) ve iskeletin (`kodmob:tool new`) modülleri yeni
  biçimde.
- **Bloğun yeri kuralı** (`docs/gelistirici/08-bloklar.md` › Bloğun yeri): blok, gösterdiğinin sahibinin yanında durur
  (her sitenin bölümü çatıda, modülün verisi modülün paketinde, projenin türüne ya da markasına bağlı olan profilde).
  Profilin bloğu çatı bloğunun işini yalnızca başka görünümle yapıyorsa ayrı blok yazılmaz, çatı bloğuna görünüm
  seçeneği eklenir. Var olan profil blokları toplu birleştirilmez.

### Düzeltildi

- **Araç Pazarı, yalnızca içerik türü getiren paket:** açılınca ya da kapatılınca panel yeniden açılır, türü menüde
  görünür ya da kalkar (önceden yalnızca panel sayfası değişince yenileniyordu; ör. Oteller açıldığında menüde yoktu).
- **Modül derleyici, istemci metinleri:** paketin site betiğindeki `t('a.b')` sözlüğün `client` dalında her dilde
  yoksa derleme durur (önceden sayfada metnin yerine anahtarın kendisi görünüyordu).
- **Modül derleyici (`npm run module:build`):** bağlantı (junction, symlink) üzerinden derlenen paket kendi dosyalarını
  içe aktarabilir (önceden "Modülün dışından içe aktarma" diye duruyordu); `--check` yalnızca satır sonu farklı
  (Windows'ta CRLF) çıktıyı eskimiş saymaz.
- **Canlı paket:** bağlantı (junction, symlink) olan paket klasörü içeriğiyle kopyalanır (önceden dosya sanılıyordu).
- **Yasal belge testi açık depoda geçer:** "çatının belgesindeki her yeri bir modül doldurur" denetimi yalnızca
  Kodmob'un bütün paketleri yanındayken koşar (ödeme kuruluşu paragrafı Stripe / PayTR paketinden gelir; paketsiz
  kurulumda düşüyordu).

### Yükseltme

- **Domain arama kullanan proje paketi Keşfet'ten kurar** (`php artisan kodmob:add domains` ya da Araç Pazarı ›
  Keşfet). Eski taramalar ve sonuçları taşınmaz: `jarvis_jobs` ve `jarvis_domains` tabloları kullanılmaz (sonuçlar
  zaten 24 saatlik önbellekti; gerekirse tarama yeniden başlatılır). Eski adresin yer imi yenisiyle değiştirilir; rol
  menüsündeki Domain arama paket kurulunca yerinde görünür.
- **Teklif hesaplayıcı kullanan proje paketi kurar** (`php artisan kodmob:add estimate` ya da Keşfet). Kayıtlı
  fiyatlar (`estimate` seçeneği) olduğu gibi okunur. Projenin kendi hesaplayıcı sayfası (`routes.config.js`'te
  `module: 'estimate'` rota, `estimator()` bileşeni) çatıdan kalkan dosyalara dayanıyorsa sayfa kaldırılır ve paketin
  sayfası ya da bloğu kullanılır; seçenek adlarını sayfa metinlerinde değiştirmiş proje onları blokta yeniden yazar.
  Hesabı talep formuna taşıyan kod `km_estimate` oturum belleği anahtarını ve `?estimate=1`'i aynen okur (`type`,
  `design`, `features` da yazılır; `services` yok, proje kendi eşler). Eski yedekteki `estimate` alanı geri
  yüklemede okunmaz: fiyatlar paket kurulduktan sonra yeni yedekle taşınır.
- **Mağaza, Rezervasyon ya da Oteller kullanan proje paketleri kurar** (`php artisan kodmob:add commerce`, `booking`,
  `hotels` ya da Keşfet; Stripe ve PayTR yeni sürümleriyle). Tablolar ve migration adları aynı: kayıtlı ürün,
  sipariş, kupon ve rezervasyonlar olduğu gibi okunur. Projenin kodu `App\Modules\Commerce\…` yerine
  `Kodmob\Commerce\…`, `Kodmob\Booking\…`, `Kodmob\Hotels\…` kullanır; `PanelUrl::to('orders')` →
  `'commerce-orders'` (`coupons` → `commerce-coupons`, `bookings` → `booking`). Projenin rezervasyonlu türünün
  sayfası `pages/shop/_booking-box.njk` ve `_booking-sections.njk` yerine paketin yuvalarını koyar
  (`<!--km:slot booking.box-->`, `<!--km:slot booking.sections-->`). Profilin `routes.config.js`'inde Mağaza'nın
  rotalarını çağıran satırlar (`vite/commerce-routes.js`: `commerceRoutes()`, `bookingRoutes()`, `hotelRoutes()`)
  kalkar: rotalar paketin.
  `$store.km.products` / `tours` / `hotels` aynı adla gelir.
- **SMS ayarının biçimi:** `PUT /v1/system/sms` gövdesi `{ provider, fallback, values: { <sağlayıcı>: { alan: değer } },
  clear: { <sağlayıcı>: [gizli alan] } }` (önceden `values` ve `clear` tek sağlayıcınındı); alan hataları
  `<sağlayıcı>.<alan>` anahtarıyla döner. Kayıtlı ayar olduğu gibi okunur, yeniden girmek gerekmez. Bu adresi kendi
  kodundan çağıran proje gövdeyi yeni biçime geçirir. Gönderim kaydına `provider` sütunu eklenir (migration).
- **Telefonla üyelik varsayılan açık** (`members.phone_signup`; Üyeler 2.0.0): SMS ayarlı sitede ziyaretçi önce telefon
  formunu görür. E-posta ve şifreyle başlamak isteyen site ayarı kapatır (Ayarlar › Üyelik › Telefonla üyelik).
  `?kip=telefon` adresi artık gerekmez; e-posta ve şifre formu `?kip=giris`.
- **Projenin kendi paketi derlenirken "istemci sözlüğünde yok: client.…" diye durursa** betiğin kullandığı metni
  `i18n/<dil>.json`'da `client` dalına (her dilde) ekleyin; o metin sayfada zaten çıkmıyordu.
- **`Modules::optional()` kayıt nesnesi verir** (`ModuleDescriptor`): `$m['label']`, `['class']`, `['kind']`,
  `['requires']` yerine `$m->label`, `->class`, `->kind` (`ModuleKind`), `->requires`. `Modules::OPTIONAL` /
  `CORE` yerine `Modules::bundled()` / `core()`; `Modules::framework($item)` yerine kaydın `framework()`'ü.
  `App\Modules\System\SmsController` ve `SitesController` → `App\Modules\Sms\…`, `App\Modules\Sites\…`.
  Anahtarı çatının bir çekirdek modülüyle aynı olan paket (ör. `users`) yüklenmez: anahtarı değiştirin.
- **Modül sınıfı kancalarını arayüzle bildirir** (projenin `app/Project` modülleri, kendi paketleriniz): her kanca
  yöntemi için `App\Core\Hooks` arayüzü `implements`'e ve `use` satırına eklenir; yöntemler aynı kalır
  (`node kodmob-frontend/scripts/hook-interfaces.mjs kodmob-core/app/Project` bunu yapar). Eşleme:
  `capabilities` → `ProvidesCapabilities`, `settings` → `ProvidesSettings`, `events` → `ProvidesEvents`, `boot` →
  `Boots`, `schedule` → `Schedules`, diğerleri `Provides` + yöntemin adı (`contentTypes` → `ProvidesContentTypes`,
  `panelNotices` → `ProvidesPanelNotices`…; tam liste `Module::HOOKS`). Arayüzü eksik proje modülünü
  `ArchitectureTest` adıyla yazar; paket yüklenmez. Kancayı doğrudan çağıran kod (`Modules::instances()` üstünde
  `->overview()` gibi) `Modules::with(ProvidesOverview::class)` kullanır. Paketin `kodmob` kısıtı 5.0'ı kapsamalı.
- **Kodmob'un paketleri 5.0 sürümleriyle** (uyum aralığı `>=5.0 <6`; 4.x sürümü 5.0'da "uyumsuz" kalır ve
  yüklenmez): Talepler, Birlikte çalışma, Harita, Site üyeliği, Mesajlar, Haber kaynakları, Bülten, Sosyal, Görevler,
  NetGSM, Stripe, PayTR ve Lisans kilidi 2.0.0, örnek paket 0.2.0; Mağaza, Rezervasyon, Oteller, Domain arama, Teklif
  hesaplayıcı 1.0.0. Kurulu her paket `php artisan kodmob:add <anahtar> --update` ya da Araç Pazarı › Kurulu ›
  Güncelle. Projenin kendi paketi aralığını `>=5.0 <6` yapar ve sürümünü ana sürümle artırır.
- **Canlıya 5.0 yeni kurulum gibi:** zip eskisinin üzerine açılmaz. Sunucuda `kodmob-core/.env`,
  `kodmob-core/storage/` ve `public_html/media/` dışındaki dosyalar silinir, sonra zip açılır: 4.x'ten kalan modül
  klasörü (`app/Modules/Commerce/`…) tanımı olmadığı için açılışı durdurur ("Çatının modülünün tanımı yok ya da
  bozuk").

## 4.13.1 — 2026-12-06

### Düzeltildi

- **4.13.0'a yükseltilen projede derleme ve `npm test` duruyordu:** `[yasal] framework: legal/contactNotice: group
  bilinmiyor…`. Yükseltme, pakete taşınan belgelerin (`src/legal/contactNotice/`, `newsletterConsent/`) dosyalarını
  siliyor, boşalan klasörü bırakıyordu; git boş klasörü göstermez, ama yasal belge okuyucusu (`vite/legal.js`) her
  klasörü belge sayıyordu. Artık boş klasör belge sayılmaz ve `kodmob:upgrade` sildiği dosyanın boşalan klasörünü de
  kaldırır (önceden yalnızca eski `modules/` klasöründe yapıyordu).

## 4.13.0 — 2026-12-06

### Eklendi

- **Projenin kendi statik analiz baseline'ı:** `kodmob-core/phpstan-project.neon` (isteğe bağlı, projenin dosyası;
  güncelleme dokunmaz). `phpstan-baseline.neon` çatının dosyası olduğu için proje kendi eski uyarılarını (`app/Project`,
  projenin kendi paketi) oraya alır: `vendor/bin/phpstan analyse --memory-limit=1G --generate-baseline
  phpstan-project.neon`. Çatının `phpstan-project.php`'si dosya varsa yükler.
- **Ön yüz katman testi** (`kodmob-frontend/tests/framework-layers.test.mjs`): çatının ön yüzü (`src/`, profiller
  hariç) paketin adresini, yasal şablon verisini, yetkisini ya da adını bilmez; bugünkü bağlar izin listesinde
  gerekçesiyle (panelin Talepler kısayolları, üye arayüzü, harita), liste yalnızca küçülür. Yalnızca çatının
  deposunda koşar.
- **Yasal belgelerde yerler ve parçalar:** genel belgeler (KVKK, gizlilik, çerez, kullanım koşulları, müşteri
  aydınlatma metni) modül adı bilmez; şablon yer açar (`{{{parts.<yer>}}}`), açık modüllerin parçaları sırayla gelir
  (modülün `legal.json` `order`'ı). Çatının modülleri (Mağaza, Rezervasyon) parçalarını
  `src/legal/_modules/<modül>/<belge>/<yer>.<dil>.html`'de, paketler `legal/<belge>/<yer>.<dil>.html`'de taşır;
  parça başka bir yer açabilir (Mağaza'nın ödeme cümlesindeki `{{{parts.payment}}}`'e Stripe ve PayTR gelir).
  Yerlerin listesi: docs/gelistirici/09-yasal-belgeler.md. Çıktı değişmedi: dört dilde, 104 modül bileşiminde eski
  şablonlarla aynı metin.
- **Paketin kendi yasal belgesi:** `legal/<ad>/doc.json` (grup, sıra, tarih, dil başına adres, başlık, açıklama,
  giriş) + `<dil>.html`. Sitenin derlemesi gerekmez: adresi yasal özet sayfasının altında, sayfası derlemenin yasal
  belge kabuğunda (`km-manifest.json` `legalShells`; başlık ve girişi sunucu yazar); yan menüde, özette, site
  haritasında ve panelin Yasal sayfasında görünür, paket kapalıyken 404. Kurulurken denetlenir (dosya adları, tanım,
  şablonun bölümleri, CSP); bozuk klasörlü paket yüklenmez.
- Derlenmiş sayfadaki `km://route/<ad>` bağlantısı her sayfada adrese çevrilir (yalnızca modülün sayfasında değil):
  derlemede olmayan rotaya (paketin belgesi) şablondan bağlanılır.
- Aynı testte, her projede: profilin içe aktarmaları (`@/…`, `@profile/…`) ve şablon ekleri var olan dosyaya gider.
  Çatıdan kalkan bir dosyayı isteyen profil derlemede değil `npm test`'te durur.

### Değişti

- Talepler, Bülten, Stripe ve PayTR'nin yasal metni pakete taşındı: KVKK'daki veri satırları, aktarım ve saklama
  maddeleri, gizlilik politikasındaki bölümleri, müşteri aydınlatma metnindeki ödeme kuruluşu maddesi artık paketin
  parçası. İletişim aydınlatma metni (`contactNotice`) Talepler'in, ticari ileti onayı (`newsletterConsent`) Bülten'in
  belgesi; adresleri ve rota adları aynı. Paket sürümleri: briefs 1.2.0, newsletter 1.2.0, stripe 1.1.0, paytr 1.1.0.

### Kaldırıldı

- Çatıdaki iletişim formu (`src/features/contact-form.js`, `src/ui/contact/contact-form.njk`): 4.11'den beri
  Talepler paketinde (yuva `contact.form`); çatıdaki kopyanın sözlük anahtarları da paketteydi, kullanılmıyordu.
- `src/legal/contactNotice/`, `src/legal/newsletterConsent/` ve sözlükteki `legal.contactNotice`,
  `legal.newsletterConsent` (paketlere taşındı).

### Düzeltildi

- **Uçtan uca testler 4.11'den beri Kodmob'un paketleri olmadan koşuyordu:** `e2e/run.mjs` paket klasörünün yerine
  yalnızca örnek paketi koyuyordu; paketler `extensions/`'a taşınınca Talepler, Bülten, Kim burada… kurulumdan düştü ve
  10 senaryo düşüyordu (bir kısmı kalkan "Resmi" / "Topluluk" etiketlerini ve Keşfet'teki `core-newsletter`'ı
  bekliyordu). Senaryoların paket klasörü artık `.e2e/extensions`: kurulu paketlerden Kodmob'un ücretsiz olanları,
  tam derlemede örnek paket de (`--shop` / `--tools` / `--starter` lisans kilidini ve topluluk paketlerini artık
  yüklemez). 4.11 öncesindeki gibi profilin (ya da `KODMOB_MODULES`'un) listesinde olmayan paketler kapalı başlar
  (`kodmob:e2e-reset --off=<anahtarlar>`). Paketi kurulu olmayan senaryo (açık depo) düşmek yerine atlanır:
  `requires(request, { packages: […] })` (`e2e/helpers.js`; kurulu paketler `E2E_PACKAGES`). Bülten senaryosu paketi
  kurmak yerine açıp kapatır; yasal senaryo Talepler'in derlemesiz belgesini ve KVKK'daki satırını da sınar.
- **Paketin site sayfası, rota tablosu eskiyken ilk istekte 404 oluyordu ve öyle kalıyordu:** render.php adresi
  Laravel'siz okunan tabloda (`storage/framework/module-routes.json`) arar. Paket tablo yazılmadan açıldıysa (dosyayla
  kuruldu, modül listesi değişti) sayfası eski tabloda yoktu; adres sitenin blok sayfası kalıbına (`/:slug/`, durum 200)
  düşüyor, tablo tazelendikten sonra da yeniden aranmıyordu (yalnızca bulunamayan adres aranıyordu). Bu 404 önbelleğe
  de girip kalıyordu (Hesabım `/hesap/`). Artık tablo değiştiyse adres yenisinde yeniden aranır
  (`ModulePages::rematch`) ve eski tabloyla üretilmiş önbellek silinir (`ModulePages::sync()` değişti mi döner).
- `kodmob:deploy` ve kurulum adresi modüllerin site rotaları tablosunu da (`storage/framework/module-routes.json`,
  render.php'nin Laravel'siz okuduğu) tazeler: yükseltme paketin yerini değiştirdiyse (4.11: `modules/` →
  `extensions/`) tablo eski yolu tutmasın.
- **Statik analiz 4.11'den beri çalışmıyordu:** `phpstan-baseline.neon` taşınan bir dosyayı (`modules/briefs/…`)
  anıyordu, Larastan yapılandırma hatasıyla duruyordu (CI'de de: SQLite işinde PHPUnit adımına gelinmiyordu).
  Baseline'ın yolu düzeldi; analiz artık kurulu paketleri (`extensions/`, testleri hariç) ve `routes/`'u da tarar.
  Bu arada birikmiş 6 uyarı kodda giderildi (tür açıklamaları; panel uyarılarında paketin anahtarlı dizisi de
  güvenle eklenir). Paketlerin daha önce hiç taranmamış 6 eski uyarısı baseline'a girdi; paketi kurulu olmayan
  projede o satırlar hata sayılmaz. Yeni `StaticAnalysisTest`: baseline büyüyemez (en çok 44), çatı dosyalarını anan
  satırların dosyası vardır, taranan klasörler vardır.

### Yükseltme

- Statik analiz artık projenin paketlerini de tarar. Projenin kendi paketi ya da `app/Project` uyarı verirse kodu
  düzeltin ya da eski uyarıları `phpstan-project.neon`'a alın (yukarıdaki komut). Çatının `phpstan-baseline.neon`'ı
  projede değiştirilmez.
- **Profilin iletişim sayfası:** `pages/contact/main.js` `@/features/contact-form.js`'i içe aktarıyorsa iki yeri
  silin: `import { contactForm } from '@/features/contact-form.js';` ve `components: { contactForm }` (bileşen
  kalmadıysa `startPage();`). Form Talepler paketinden yuvayla gelir (`<!--km:slot contact.form-->`). Atlanırsa
  `npm test` "profillerin içe aktarmaları" testinde durur.
- **Yasal metinler için paketleri de güncelleyin:** Talepler 1.2.0, Bülten 1.2.0, Stripe 1.1.0, PayTR 1.1.0 (kurulu
  olanlar; Araç Pazarı › Güncellemeler ya da `kodmob:add`). Yeni çatı eski paketle çalışır ama paketin paragrafları
  KVKK'dan ve gizlilik politikasından düşer, iletişim aydınlatma metni ve ticari ileti onayı 404 döner (formdaki
  bağlantı ana sayfaya gider).
- Profilde `{{#modules.briefs}}`, `{{#modules.newsletter}}`, `{{#modules.stripe}}`, `{{#modules.paytr}}` bölümleriyle
  çatının genel belgesini değiştiren (`src/profiles/<ad>/legal/<belge>/`) proje: o metin aynen çalışır; ama paketin
  parçası şablondaki yere (`{{{parts.<yer>}}}`) gelir, profilin şablonunda yer yoksa gelmez. Paketin paragrafı da
  istenirse bölümü silip yerini açın (yerler: docs/gelistirici/09-yasal-belgeler.md). Profilde `url('contactNotice')`
  ya da `url('newsletterConsent')` derlemede durur: `km://route/contactNotice` yazın.
- Panelde özelleştirilmiş (sabitlenmiş) belgeler değişmez.

## 4.12.0 — 2026-12-06

### Eklendi

- **Canlı paket tek zip:** `node build.mjs` → `release/<profil>-<sürüm>-canli.zip`; içi hostingdeki alan adı
  klasörünün aynası (`public_html/`, `kodmob-core/`, `KURULUM.txt`), tek seferde açılır. `.env`, canlının `storage/`'ı
  ve `public_html/media/` zip'te yok (güncellemede üzerine yazılmaz); gizli anahtarlar `ilk-kurulum/.env`'de kalır,
  KURULUM.txt'de gizli değer yok. İki yarıya aynı derleme kimliği yazılır (`kodmob-core/km-build.json`,
  `km-manifest.json` `build`: ürün, sürüm, commit, commit'lenmemiş değişiklik).
- **`php artisan kodmob:deploy`:** yüklemeden sonraki adımlar (tablolar: çatının, paketlerin, alt projelerin; SEO ve
  dil yapılandırması; sayfa önbelleği), ardından denetim. `--check` yalnızca denetler: sunucu, `.env` (canlıda
  `APP_DEBUG` kapalı, `https`, kurulumdan sonra `SETUP_TOKEN` boş), paketin iki yarısı aynı derlemeden mi, tablolar,
  yazma izinleri, ön yüz dosyaları, cron. Hata varsa çıkış kodu 1; `--json`. Kurulum adresi aynı adımları kullanır.
- Sistem Sağlığı'nda **Kurulum** kartı: aynı denetim panelde (SSH'sız hosting).

### Düzeltildi

- Canlıda komut satırı (`artisan`, cron) site kökünü `kodmob-core` sanıyordu (pakette `public/` yok; `.env`'de
  `SITE_ROOT` yoksa): cron'la çalışan otomatik yedek görselleri bulamıyordu. Artık web girişi gibi `public_html/api`
  bulunur (çekirdek `public_html/api/_core`'daysa bir üstü).
- "Tablo güncellemesi bekliyor" (Sistem Sağlığı, panelin üst uyarısı) paketlerin migration'larını saymıyordu.

### Değişti

- Canlı paketin eski iki zip'i (`kodmob-site-v…`, `kodmob-core-v…`) ve `OKUBENI.txt` kalktı (yerine tek zip ve
  `KURULUM.txt`).

### Yükseltme

- Canlıya bundan sonraki yüklemede tek zip alan adının klasörüne (`public_html`'in bir üstü) açılır; eskisi gibi iki
  ayrı yere değil. `public_html/` içine açılırsa `kodmob-core` bulunamaz.
- 4.11'den beri mimari testi (`ArchitectureTest`) projenin kendi paketlerini de denetler (önce yalnızca çatıyla gelen
  modülleri). Paketin site verisini tutan statik önbelleği (`private static array`) site değişiminde sıfırlanmalı:
  paketin `boot()`'unda `Sites::onForget(static fn () => Sinif::flush());` (her sınıf için ayrı çağrı).
- Taşınan modüllerin panel sayfaları (ör. `maps`) artık çatının sayfa listesinde (`panel/meta.js`) değil, paketin
  tanımından sunucuyla gelir. Profilin `MENU.hide`'ı onları yine gizler; profil testi anahtarı çatının listesinde
  arıyorsa paketlerin tanımını da (`kodmob-core/extensions/*/kodmob-tool.json` `panel`) okusun.

## 4.11.2 — 2026-12-06

### Değişti

- Kodmob'un paketlerinin sürümü arttı (4.11'de taşınıp değiştiler, sürümleri aynı kalmıştı; kurulum güncellemeyi
  sürümden anlar): briefs, collab, maps, messages, news, social, tasks 1.1.0; newsletter 1.1.1; members 1.3.0. Hepsi
  `kodmob >=4.11`.
- `tools/yay.mjs --devam`: yarım kalan yayılımı (yükseltmesi yazılmış, commit'lenmemiş ürün) kaldığı yerden sürdürür.

### Düzeltildi

- Çatıyla gelen Keşfet kataloğu Kodmob'un paketlerini taşır: 4.11.0–4.11.1'de hazır tarifler (`ecommerce`: `members`,
  `newsletter`) bağlantısız kurulumda "bilinmeyen modül" diyordu.

### Yükseltme

- Yükseltmenin taşıdığı paketler (eski modüllerin projedeki kopyası) eski sürümde kalır; yenisi:
  `php artisan kodmob:add <anahtar> --update` (Keşfet'ten).
- Projenin testi (`tests/Project`) çatının testleri gibi paketlerden yalıtılır. Taşınan pakete dayanan test (ör.
  uçları `module:maps` arkasında) paketleri yüklesin: sınıfta `protected bool $extensions = true;`.

## 4.11.1 — 2026-12-05

### Düzeltildi

- `kodmob:upgrade` önce kendini yeniler: paketteki yükseltici (`Core\Setup\Upgrader`) projedekinden farklıysa yerine
  konur ve plan onunla çıkar (denemede eski hali geri gelir). 4.11.0'ın notu eksikti: 4.10'un yükselticisi eski
  modülleri taşımayı bilmez, kullanılanları da siler.

### Yükseltme

- **4.10 ve öncesinden:** kurulu `kodmob:upgrade` henüz kendini yenilemiyor. Önce paketteki
  `kodmob-core/app/Core/Setup/Upgrader.php`'yi projeye kopyalayın, sonra `php artisan kodmob:upgrade --from=<paket> --force`
  (ağaç temizken; `--force` yalnızca bu dosya yüzünden). Kullanılan modüller (`briefs`, `tasks`, `members`…)
  `kodmob-core/extensions/`'a taşınır. 4.11.1'den sonraki yükseltmelerde gerekmez.

## 4.11.0 — 2026-12-05

### Eklendi

- Paketler için genel kancalar: istek kapıları (`Core\Http\RequestGates`: her API isteğine ve `module:<anahtar>`
  uçlarına denetim), panelin üst uyarıları (`Module::panelNotices()`; oturumun `/me`'sinde `notices`, panel her
  sayfada gösterir), alt projelerle paylaşılan ayar (`Options::share()`).
- **Ücretli paketi anahtarla kurmak.** Keşfet kaydında lisans sunucusu (`commercial.server`, `product`) varsa
  katalogda yalnızca vitrini durur; panelde **Anahtarla kur** ya da `kodmob:add <anahtar> --license=KML1…`: kod lisans
  sunucusundan iner (`/v1/license/download`), özeti doğrulanır, anahtar kurulumda şifreli saklanır (güncellemede
  sorulmaz, paket kaldırılınca silinir). Fiyat para birimine göre (`commercial.prices`; rozet hepsini gösterir).
  Vitrin kopyası (`"shell": true`) hiçbir yoldan kurulmaz; katalogdan inen paketin anahtarı istenenle aynı olmalı.
  Masaüstünde cihaz kimliği `KODMOB_DEVICE_ID`.

### Değişti

- **Lisans kilidi çatıdan çıktı: ücretli paket `license-lock`** (Keşfet; tek seferlik 20 USD / 20 EUR / 1000 TRY,
  satın alınca anahtarla kurulur). Çatıda lisans kodu, ayarı ve ekranı yok; açık depodaki suret de kalktı. Ayarlar
  aynı ortam değişkenleriyle (`KODMOB_LICENSE`…) ya da `config/project.php` `license` bölümüyle; modülün
  `licenseProduct()` / `licenseUsage()` kancalarını paket okur.
- **"Resmî modül" ayrımı kalktı: Kodmob'un modülleri de paket.** Talepler, görevler, üyeler, mesajlar, sosyal,
  bülten, haberler, birlikte çalışma ve harita `kodmob-core/modules/`'tan `kodmob-core/extensions/`'a geçti ve
  topluluk paketleriyle aynı kurallarla yüklenir: kurulu paket açıktır (proje başına Araç Pazarı'ndan kapanır),
  profilin `modules`'ü onu seçmez, `Kodmob\` ad alanı ve `kind: base` ayrıcalık değildir. Paketlere kapalı olan
  yalnızca çatının modüllerinin anahtarları. Çatı deposunda paket yok; Keşfet'ten kurulur (`kodmob:add <anahtar>`).
  Kodmob'un paketleri Keşfet'te (`kodmob >=4.11`); `tools/kesfet.mjs` aktarır (ücretli paketi vitrin olarak, tam
  zip'i `release/paketler/`'e), içeriği değişip sürümü artmayan paketi durdurur. Çatıyla gelen katalog da onları
  taşır (bağlantısız kurulumda Keşfet listesi).
- Çekirdek paket adı bilmez: Jarvis'in site özeti modüllerin `aiOverview()` kancasından (talepler paketi kendi
  bölümünü verir), sözleşme (`docs/contracts`) ve panel metin kataloğu yalnızca çatıyı anlatır (paketlerin metinleri
  çalışırken eklenir). Çatının testleri paketsiz geçer; paketlerin PHP ve JS testleri kendi `tests/` klasöründe.
- `kodmob:pack` modül sürümü denetimini (`--skip-module-versions`) bıraktı: paketin sürümü Keşfet'te denetlenir.

### Düzeltildi

- `Modules::enabled()` kurulu olmayan paketin anahtarını açık sayıyordu (bilinmeyen anahtar = çekirdek varsayımı):
  paket kurulmadan bülten onay belgesi, talepler bölümü ya da `module:<paket>` ucu görünebilirdi. Artık yalnızca çekirdeğin
  modülleri ve modülsüz kayıt hep açık.
- Modüllerin boot()'unda dolan görsel kullanımı, sayfa verisi ve kayıt sahibi listeleri her açılışta sıfırlanır:
  kapanan paketin kancası (ör. üyelerin profil fotoğrafı) eski açılıştan kalıp tablosu olmayan sorguyu çalıştırmaz.

### Kaldırıldı

- `config/kodmob.php` `license`, `App\Core\License`, `App\Modules\License`, `RequireLicense`, `/v1/admin/license` uçları,
  panelin Lisans sayfası, `/me`'nin `license` alanı (yerine `notices`), `Module::licenseProduct()` / `licenseUsage()`
  (yöntemi yazan modül çalışır; paket kurulu değilse okunmaz).

### Yükseltme

- Lisans kilidini kullanan kurulum (`KODMOB_LICENSE=enforce`) yükseltir yükseltmez paketi kurar (paket 4.11 ister):
  `php artisan kodmob:add license-lock --license=<anahtar>`. Kurulmazsa kilit kalkar (her şey açık); lisans deposu
  (`license_store`) veritabanında kalır, paket kurulunca yeniden okunur.
- `kodmob:upgrade` projenin kullandığı eski modülleri (profilin `modules`'ü, `.env` `KODMOB_MODULES` ve takıldıkları)
  `kodmob-core/modules/<anahtar>`'dan `kodmob-core/extensions/<anahtar>`'a taşır (plan satırı "taşınır"); kullanılmayanlar
  silinir. Sonra yeni sürümleri için: `php artisan kodmob:add <anahtar> --update`.

## 4.10.0 — 2026-12-05

### Eklendi

- **Projenin kendi npm / composer paketleri: `kodmob.project.json`.** Çatının `package.json` / `composer.json`'ı
  çatınındır; projeye özgü paket kökteki `kodmob.project.json`'a yazılır (hedefler: `npm`, `desktop`, `composer`),
  `node kodmob-frontend/scripts/project-deps.mjs apply` onu çatının dosyasına ekler ve kilidi yeniler. Çatı koruması
  o paketleri ayırarak denetler; `kodmob:upgrade` sonrası `apply` yeniden ekler (çakışmada `.kodmob-new`'u temel alır).
  Çatının zaten kullandığı paket buradan değişmez. Rehber: Güncelle › Çatı koruması.
- **`kodmob:upgrade --from=<Kodmob deposunun klasörü>`.** Zip gerekmez: paket deponun commit'lenmiş halinden üretilir
  (`git archive`): sürüm etiketi `v<sürüm>` varsa ondan, yoksa son commit'ten; başka bir nokta için `--ref=<etiket>`.
  Kaydedilmemiş değişiklikler projeye gitmez.

### Değişti

- **Lisans kilidi ücretli bir modül.** Anahtar doğrulama, lisans sunucusu, kira ve sınır denetimi açık depoda yoktur;
  yerinde aynı arayüzlü bir suret bulunur: kilit hep kapalı (her şey açık), anahtar ekleme / kaldırma / kira yükleme
  `404 km_license_unavailable` döner. Modül Kodmob Keşfet'te: "Lisans kilidi".
- `node build.mjs --bump` sürümü `kodmob-frontend/scripts/version.mjs` ile yazar (dört yer tek fonksiyonda).
- **Yapay zekâ rehberi kısaldı.** `CLAUDE.md` kısa kurallar ve nereye bakılacağı; hangi iş hangi kayıtla ayrıntısı
  yeni başvuru belgesinde: `docs/gelistirici/10-kayitlar.md`. Projenin şablonu (`docs/sablonlar/CLAUDE.proje.md`)
  hızlı işler, `npm start` ve çatı koruması ile güncellendi.
- `desktop/package-lock.json` yenilendi (kilit `desktop/package.json` ile uyumsuzdu; projede `npm install` onu
  değiştiriyordu).

## 4.9.1 — 2026-12-05

### Düzeltildi

- **`package-lock.json`'ın sürümü `package.json` ile aynı.** Kilit 4.6.0'da kalmıştı: projede `npm install` kilidi
  değiştiriyor, çatı koruması da o commit'i (haklı olarak) durduruyordu. `node build.mjs --bump` artık kilidin iki
  sürüm alanını da yükseltir; `tests/versions.test.mjs` dört sürüm yerini denetler.

## 4.9.0 — 2026-12-05

### Eklendi

- **Çatı koruması.** Projede çatının dosyaları yalnızca `kodmob:upgrade` ile değişir: `npm install` (kodmob-frontend)
  depoda bir git kancası açar (`.githooks/pre-commit`, `core.hooksPath`); commit'e alınan çatı dosyası
  `kodmob.lock.json`'daki özetiyle tutmuyorsa commit durur. Güncelleme kilidi de yazdığı için güncelleme commit'i
  geçer. Durum: `node kodmob-frontend/scripts/framework-check.mjs` (PHP'siz; FrameworkFiles'ın desen ve özet kuralları).
  Çatının deposunda (kökte `.kodmob-source`) denetim yok. Rehber: Güncelle › Çatı koruması.
- **`npm start` tek komut.** Eksik npm / composer bağımlılığını kurar; `.env` yoksa ya da veritabanı (MySQL,
  PostgreSQL) kapalıysa derlemeden önce nedenini yazıp durur; port doluysa bu projenin sitesi zaten açık mı bakar
  (açıksa adresi yazar); sonra `deploy:local` + `serve:local`.
- **Her projenin kendi yerel portu.** `kodmob-frontend/profile.js` → `export const LOCAL_PORT = <port>` (projenin
  dosyası; güncelleme dokunmaz). `serve:local`, `deploy:local` ve Vite'ın `/api` vekili bunu kullanır; `KM_PORT`
  üstündedir, ikisi de yoksa 8090. Birkaç proje aynı anda açılır.
- **`.gitattributes`** (`kodmob.json` `merge`): git kancaları Windows'ta da LF kalır.

### Düzeltildi

- **Mesaj kataloğu (`resources/messages.json`) yalnızca commit'lenmiş kodun mesajlarını taşır.** 4.8.2'nin kataloğu
  commit'lenmemiş bir modülün beş mesajıyla üretilmişti; yeniden üretildi (projeler güncellemede `kodmob:messages`).
- **`kodmob:pack` commit'lenmemiş çatı dosyasını pakete almaz.** Paket dosyaları diskten okuyordu: aynı depoda yarım
  kalmış iş (yeni modül, kaydedilmemiş değişiklik) pakete ve onu `kodmob:upgrade` ile alan projelere sızabiliyordu.
  Artık değişmiş, yeni, izlenmeyen ya da silinmiş çatı dosyası (`kodmob.json` ve birleştirilenler dahil) varsa liste
  gösterilip durulur; temiz kopya `git worktree add --detach … v<sürüm>` + `--root`, bilerek `--allow-dirty`. Git
  deposu olmayan kökte denetim yok.

### Yükseltme

- Kurulu projede kancayı açmak için bir kez `cd kodmob-frontend && npm install` (ya da
  `node kodmob-frontend/scripts/framework-check.mjs --install`).
- Projenin portunu `kodmob-frontend/profile.js`'e ekleyin: `export const LOCAL_PORT = 8091;`
- `node kodmob-frontend/scripts/framework-check.mjs` kilitten ayrılan çatı dosyalarını listeler. Projeye özgü
  kalacaklar (ör. projenin migration'ları) `kodmob.json` `project` listesine eklenir.

## 4.8.2 — 2026-12-04

### Değişti

- **En üst rolün adı "Sistem Yöneticisi"** (önceden "Geliştirici"; anahtar `developer` aynı). Kurulum ekranı,
  `kodmob:admin` çıktısı, Roller ve hata mesajları yeni adla. Rol panelde düzenlenip adı tabloya yazılmışsa migration
  eski adı çevirir; elle başka ad verilmişse dokunmaz. Paneldeki "Geliştiriciler" sayfası (API belgesi) aynı.
- **Üye portalının (`/app/`) kabuğu panelinkiyle aynı.** Üst bar (başlatıcı düğmesi, marka, telefonda sayfa adı,
  gruplar sekme olarak, kurum çipi, bildirim zili, kullanıcı menüsü), gruptaki sayfalar sekme şeridi, telefonda alt
  menü (gruplar + Menü) ve uygulama başlatıcısı (grupların sayfaları kutucuk). Ortak kabuk `src/styles/shell.css`
  (`pn-*`): panel ve portal birlikte içe aktarır; panelin `screens.css`'inden taşındı. Giriş kapısı yeni kartta.
- **Portal açıkken Hesabım portala gider.** Router `account` sayfasını portalın adresine 302 ile yönlendirir (sorgu
  korunur: doğrulama, şifre yenileme bağlantıları çalışır); `Members::pageUrl` (e-postalardaki bağlantılar) ve sitenin
  `accountHref`'i (üst bardaki Hesabım) portalı gösterir. `Router::portal()` manifestteki portal ayarını verir.

### Düzeltildi

- Hesabım: içerik sütunu telefonda taşmıyor (`minmax(0,1fr)`).
- Lisans kodunun açıklamalarında başka projenin adı ve yolu yok (açık depo taraması temiz).

### Yükseltme

- Kurulum adresini bir kez açın (rol adını çeviren migration).

## 4.8.0 — 2026-12-04

### Eklendi

- **Lisans kilidi** (`App\Core\License`; docs/lisans-kilidi-raporu.md). Kodmob ile dağıtılan ürün (masaüstü `.exe`,
  lisanslı web kurulumu) projenin tamamını ya da yalnızca bir modülü lisansla açar. KML1 anahtarı (Ed25519) çevrim dışı
  doğrulanır, aylık kira lisans sunucusundan (`POST /license/lease`) yenilenir; internetsiz bilgisayar için kira dosyası.
  Anahtarsız 30 gün deneme, kira bitince 30 gün ödemesiz süre; saat geri alınırsa, lisans iptal ya da askıdaysa,
  cihaz sınırı aşılırsa **salt okunur** (okuma, arama, dışa aktarma açık; yazma 423 `km_license_readonly`), yasaklanan
  lisansta **kapalı** (yalnızca lisans ekranı, 423 `km_license_blocked`). Site sayfaları etkilenmez.
- Kilit `KODMOB_LICENSE=enforce` ile açılır (geliştirmede ve testlerde kapalı). Projenin ürünü `config/project.php`
  `license` (`product`, `label`, `modules`: modül → ürün) ya da `.env` `KODMOB_LICENSE_PRODUCT`; modül kendi ürününü
  `Module::licenseProduct()` ile söyler.
- Panel: Ayarlar › Lisans (`/panel/lisans`; anahtar, kira dosyası, cihaz kimliği, kullanım sayıları), lisans uyarısı
  şeridi (`/v1/me` `license`), Sistem Sağlığı'nda lisans kartı. Yetki `km_manage_license`.
- Bağımlılık `paragonie/sodium_compat` (sodium eklentisi olmayan PHP için).
- **Arapça ve sağdan sola düzen (RTL).** Çatı sözlüğü `kodmob-frontend/src/i18n/ar.json`; 12 yasal belgenin `ar.html`
  şablonu (adres parçası İngilizcesini alır: `/ar/legal/privacy-policy/`); resmî modüllerin (briefs, members,
  messages, newsletter, social) `i18n/ar.json`'ı ve derlenmiş `.ar.html` site sayfaları. Profil dil kaydına
  `dir: 'rtl'` yazınca sayfa sağdan sola akar.
- Arapça yazı tipi IBM Plex Sans Arabic (SIL OFL 1.1; 400–700): yalnızca Arapça harf aralığında indirilir, öteki
  dillerin sayfaları yüklemez. `:lang(ar)` harf aralığı sıfır (bağlı yazı), satır aralığı 1.75.
- Aramada Arapça yazım biçimleri aynı sayılır (`Text::foldArabic`: elif biçimleri, ى/ي, ة/ه, hareke, uzatma).
- Kural testi `tests/rtl.test.mjs`: sitenin şablon ve stillerinde fiziksel yön sınıfı / özelliği kalmaz (panel hariç).

### Değişti

- Sitenin stilleri ve bileşenleri mantıksal yöne geçti (`ms-/me-`, `ps-/pe-`, `start-/end-`, `text-start`,
  `border-s`, `margin-inline-*`); soldan sağa dilde görünüm aynı. Yön bildiren ikonlar (ok, köşeli ok, dış bağlantı,
  gönder) `dir="rtl"`'de aynalanır; karusel sağdan solda doğru yöne kayar; kayan şerit dilden bağımsız akar.
- Üye hesabını silme onayında Arapça sözcük (`حذف`) de kabul edilir.

### Yükseltme

- `composer install` (yeni bağımlılık). Lisans kullanmayan projede bir şey yapılmaz: kilit kapalıdır.
- Lisanslı proje: `config/project.php`'ye `'license' => ['product' => '<ürün>', 'label' => '<ad>']`, kurulumun
  `.env`'ine `KODMOB_LICENSE=enforce`, `KODMOB_LICENSE_PUBLIC_KEY` (lisans sunucusunun açık anahtarı) ve gerekirse
  `KODMOB_LICENSE_SERVER`.
- Profilinizde fiziksel yön sınıfı (`ml-`, `pl-`, `left-`, `text-left`…) kullandıysanız Arapça açmadan önce
  mantıksal karşılığına çevirin; çatının kural testi yalnızca çatının dosyalarına bakar.

## 4.7.7 — 2026-12-04

### Kaldırıldı

- Sitenin alt bilgisindeki "Kaynak kodu" bağlantısı ve panel menüsünün sürüm satırındaki "kaynak kodu" bağlantısı.
  Alt bilgide yalnızca "Bu proje Kodmob Core ile geliştirildi" rozeti kalır; rozetin açtığı Kodmob sitesinden kaynak
  koduna ulaşılır. Birlikte kalkanlar: `site.config.js` `sourceUrl`, `.env` `KODMOB_SOURCE_URL`
  (`config('kodmob.source_url')`), `/v1/me` yanıtındaki `source`, `App\Core\SourceCode`, sözlükte `builtWith.source`.

### Yükseltme

- Profilinizin `site.config.js`'inde `sourceUrl` ya da `.env`'de `KODMOB_SOURCE_URL` varsa artık okunmaz; silebilirsiniz.
  Kodmob'un çatı dosyalarını değiştirdiyseniz değiştirdiğiniz sürümün kaynağını kullanıcılarınıza sunmak sizin
  yükümlülüğünüzdür (AGPL md. 13; `LICENSE-EXCEPTION.md`).

## 4.7.6 — 2026-12-04

### Güvenlik

- Canlı paket (`node build.mjs` → `kodmob-core-v<sürüm>.zip`) yerel veritabanını taşımaz: `*.sqlite` (ve `-journal`,
  `-wal`, `-shm`), `*.db` dışarıda. Önceden yerelde SQLite kullanan projenin `kodmob-core/database/database.sqlite`
  dosyası (geliştirmenin yöneticisi ve kayıtları) pakete giriyordu. Paket kurulunca bir denetim daha: `.env` ya da
  veritabanı dosyası girmişse paketleme durur.

### Yükseltme

- Eski paketle kurulmuş sunucuda `kodmob-core/database/database.sqlite` duruyorsa ve canlı `.env`'de
  `DB_CONNECTION` `sqlite` **değilse** (Hostinger: `mysql`), dosya geliştirmeden kalmadır: silin. `sqlite` ise canlının
  veritabanıdır: dokunmayın, yedekleyin.

### Düzeltildi

- Uçtan uca testler: Araç Pazarı'nın Kurulu / Keşfet tablolarında satır adıyla aranır (`tools`, `legal`, `newsletter`).
  Tablo ada göre sıralı ve sayfalıdır (10 satır); araç paketi çok olan projede satır ikinci sayfada kalıyor, senaryo
  onu bulamayıp düşüyordu (CI'da `--tools` geçişi).
- Uçtan uca testler: başlangıç profilinin iletişim formu, Alpine bileşeni bağlanınca gönderilir. Yük altında erken
  basılan "Gönder" sayfayı tarayıcının kendi gönderimiyle yeniliyor, hata iletisi görünmüyordu (ara sıra düşen test).

## 4.7.5 — 2026-12-04

Lisans denetimi (`npm run licenses -- --check`, CI'da) projenin kendi bağımlılıklarıyla da yeşil kalabilir.

### Değişti

- Lisans denetimi SPDX ifadesini çözer: `A OR B` en uygun seçeneği, `A AND B` ikisini birden (en kısıtlayıcısını)
  sayar, parantez gruplar. Önceden `(MIT AND Zlib)` gibi bileşik lisans izin listesi dışında sayılıyordu. İzin
  listesine `Zlib` eklendi.
- Projenin bilerek kabul ettiği lisanslar depo kökündeki `third-party.json`'da (`{ "accepted": { "<paket>": "gerekçe" } }`):
  SPDX olmayan lisans alanı (ör. `SEE LICENSE IN LICENSE`) olan paket, lisansına bakıldıktan sonra buraya yazılır;
  denetim onu sorun saymaz, `THIRD-PARTY-NOTICES.md` gerekçesini dipnotta gösterir. Dosya projenindir (`kodmob.json`
  `project`); güncelleme dokunmaz. Önceden tek yol çatının betiğini değiştirmekti, güncelleme de onu ezerdi.

### Yükseltme

- Projeye bağımlılık eklediyseniz: `cd kodmob-frontend && npm run licenses -- --check`. Sorun çıkan paketin lisansına
  bakın; uygunsa `third-party.json`'a gerekçesiyle yazın, sonra `npm run licenses` (dökümü yeniler).

## 4.7.4 — 2026-12-04

Projelerin CI'ı yeşile: çatının uçtan uca senaryoları projede başvuru kurulumunda koşar, CI dosyaları çatıyla gelir.

**Değişti**
- **Projede uçtan uca testler iki geçiş** (`npm run e2e`, `kodmob-frontend/e2e/run.mjs`; 4.7.1'deki PHP yalıtımının
  karşılığı). Profil çatınınki değilse (ne `starter` ne `kodmob`): (1) `e2e/specs/` başvuru kurulumunda — başlangıç profili,
  çatının modülleri, projenin yapılandırması (`config/project.php`) ve uçları (`routes/project.php`) yok
  (`KODMOB_E2E_REFERENCE`, yalnızca `APP_ENV=e2e`'de geçerli); açık depodaki kurulumun aynısı. (2) Projenin senaryoları
  (`src/profiles/<ad>/e2e/`) projenin kendi derlemesi ve paketleriyle. Önceden çatının senaryoları projenin profiline
  göre koşuyor, menüsünü sadeleştiren, blog / talepler modülünü kapatan ya da kendi site başlığını yazan her projede
  düşüyordu (projelerin CI'ı bu yüzden hiç yeşil olmadı). `--starter` / `--shop` / `--tools` projede de başvuru kurulumunda.
- Senaryolar profile daha az bağlı: blog / talepler / SMS isteyen adımlar modül kapalıysa atlanır, panel menüsünün
  bölümleri ve ana sayfalar (menüde ya da Tüm İşlemler'de) açık modüllere göre beklenir, dinamik rotanın İngilizce adresi
  profilin yoluyla, site başlığı / dil seçici / ikonlar profilin kabuğuna göre, eski yasal adres profil o adreste kendi
  sayfasını açtıysa yönlendirilmez.
- **Başlangıç profili (`src/profiles/starter/`) çatının:** `project` deseni `src/profiles/**` onu da kapsadığından projelerdeki
  kopya kurulduğu günden beri hiç güncellenmiyordu (eski sözlük anahtarıyla derlenmiyordu); başvuru kurulumu ona dayanır.
  `kodmob.json` desenlerinde `!` istisnadır (`FrameworkFiles::matches`): `project`'te `!kodmob-frontend/src/profiles/starter/**`.
- `.github/workflows/ci.yml` ve `docs.yml` çatının dosyası (`kodmob.json` `framework`): `kodmob:upgrade` yeniler.
  Projeler sürümden sürüme geride kalıyordu (ör. lisans denetimi adımı yok). Projeye özgü CI isteyen dosyayı `project`
  listesine ekler.
- Çatıdaki nöbet kopyası 0.4.0 (Keşfet'tekiyle eşit): Sistem Sağlığı kartı ve AI-Native yeteneği `nobet.dongu.create`
  (listeyi uzatma: önizle → onay → kaydet → geri al). Paketin uyumu `>=4.7 <5`.

**Düzeltildi**
- **Kim burada (collab 1.0.2):** sayfa değişince giden çıkış sinyali (`pagehide`) tarayıcıda düşebiliyordu; başka sayfaya
  geçen kişi ötekilerin üst barında kaydın süresi dolana kadar (75 sn) kalıyordu. Sekmenin kimliği artık sayfalar arasında
  aynı (`sessionStorage`); sunucu, sekmenin yeni odadaki ilk sinyalinde onu önceki odadan çıkarır.
- **SEO › Yapay zekâ:** bot eski adresten (301) yeni adrese gelince okuma iki kez sayılıyordu; yönlendirme (3xx) artık
  yazılmaz, okuma vardığı sayfada bir kez sayılır. Adres geçmişi olan sitelerde bot sayıları şişiyordu.
- Uçtan uca kurulum sitenin ziyaret / bot / 404 günlüklerini (`storage/framework/seo/*.log`) temizler: veritabanı
  sıfırlanırken yarıda kalan çalıştırmanın satırları yenisine sayılıyordu (bot sayısı senaryosu düşüyordu).
- **Belgeler iş akışı** projelerin özel depolarında (GitHub Pages yok) her push'ta kırmızıya düşüyordu: belgeler her
  depoda derlenir, Pages'e yayın yalnızca herkese açık depoda.

**Yükseltme**
- `kodmob:upgrade`: `.github/workflows/ci.yml` ve `docs.yml` ilk kez çatıdan gelir; projede değiştirdiyseniz yanına
  `.kodmob-new` düşer, farkı alıp silin. Projenin uçtan uca senaryosu `kodmob-frontend/e2e/specs/` altındaysa
  `src/profiles/<ad>/e2e/`'ye taşıyın (yollar: `../../../../e2e/helpers.js`); `e2e/specs/` çatınındır.
- 4.7.3'ten yükseltmede istisna deseni eski kodla okunur, başlangıç profili bu kez gelmez: yükseltmeden sonra
  `kodmob-frontend/src/profiles/starter/`'ı paketteki (açık depodaki 4.7.4) ile değiştirin; projenin profili o değilse
  kaybedilecek bir şey yoktur.

## 4.7.3 — 2026-12-03

**Düzeltildi**
- `kodmob:tool check` tablo öneki uyarısı yeniden adlandırılan tabloyu eski adıyla sayıyordu (yalnızca
  `Schema::create` okunuyordu): artık migration'ların `up()`'ı sırayla okunur; `Schema::rename` (eski ad gider, yenisi
  gelir) ve `drop`/`dropIfExists` da sayılır, `down()` sayılmaz. Önekini sonradan alan paket temiz geçer.

**Yükseltme**
- Kod değişikliği gerekmez. Tablo adını sabit ya da değişkenle veren migration denetimde görünmez; düz metin yazın.

## 4.7.2 — 2026-12-03

**Düzeltildi**
- **Paket testleri "no such table" ile düşüyordu (4.7.1):** bellek içi şema süreçte bir kez, ilk testte kurulur;
  4.7.1'den beri resmî modüllerin testleri de paketsiz olduğundan şema çoğu zaman paket tabloları olmadan kuruluyordu.
  Artık paket testi (çatı testi olmayan) bekleyen migration'larını kendi işleminde çalıştırır; test bitince geri
  alınır, çatı testleri etkilenmez. Paket testlerindeki elle `migrate` çağrısı artık gerekmez (zararı da yok).

**Yükseltme**
- Kod değişikliği gerekmez.

## 4.7.1 — 2026-12-03

Modül envanterinden çıkan düzeltmeler (docs/modul-envanteri-raporu.md): resmî modüllerin testleri paketlerden
yalıtılır, Hesabım sırası, paket denetimi, modül sürümleri.

**Eklendi**
- `kodmob:tool check` kural uyarıları (`App\Core\Extensions\ToolLint`): paketin önekiyle başlamayan tablo (anahtar,
  tekili ya da yeni `table_prefix` alanı, ör. `"apt_"`) ve tablo kurup `backup()` tanımlamayan modül (verisi yedeğe ve
  aktarıma girmez). Uyarıdır; `--strict` hata sayar.
- `kodmob:pack` resmî modüllerin sürümünü denetler (`App\Core\Setup\ModuleVersions`): son sürüm etiketinden bu yana
  dosyası değişip `kodmob-tool.json` `version`'ı aynı kalan modülde durur (`--skip-module-versions`).

**Değişti**
- Resmî modül sürümleri: `members` 1.0.0 → 1.2.1 (4.4 kurumlar, 4.5 telefonla üyelik, 4.7 portal, 4.7.1 sıra),
  `collab` 1.0.0 → 1.0.1 (4.4 nabız).
- Keşfet kaynakları yayımlananla eşit: `explore/` paytr ve stripe 1.0.1 (`>=3.1 <5`); çatıdaki nöbet kopyası 0.3.2
  (WebMCP aracı, 4.x rolleriyle testler).

**Düzeltildi**
- **Resmî modüllerin testleri kurulu paketleri görüyordu:** yalıtım yalnızca `Tests\` ad alanındaydı; Hesabım'a
  sayfa ekleyen paket kurulu projede Site üyeliği testleri düşüyordu. Artık `Kodmob\…` testleri de paketsiz
  (`TestCase::isFrameworkTest`, kural testi `TestIsolationTest`).
- **Hesabım'da paket sayfası "Genel bakış"ın önüne geçiyordu:** aynı `order`'da (10, 20…) anahtarın alfabe sırası
  belirliyordu; artık Hesabım'ın kendi sayfası önce. Önce gelmesi istenen sayfa küçük sıra verir (ör. `order: 2`).
- Kurum silinirken önceki açılışın kancası da çalışıyordu (`Organizations::onDelete` listesi her açılışta
  büyüyordu): artık yalnızca bu açılışta kaydedilenler (`Modules::bootId()`). Testlerde kapalı paketin kancası "Tanımsız
  ayar" hatası veriyordu; çok siteli zamanlanmış görevlerde de aynı sızıntı olabilirdi.
- Masaüstü testi ikinci açılışta kapalı gelen menüyü bekleyip takılıyordu (4.4'ten beri başlatıcı kapalı): düğmeyle
  açar.

**Yükseltme**
- Kod değişikliği gerekmez. Paket geliştiren: `php artisan kodmob:tool check <anahtar>` uyarılarına bakın; kısa
  tablo öneki kullanıyorsanız `kodmob-tool.json`'a `"table_prefix"` yazın.

## 4.7.0 — 2026-12-03

Yapay zekâ için yetenek katmanı (AI-Native çekirdek), uzaktan yönetim protokolü (KRP), üye ve uygulama portalı (`/app/`);
panelde yol satırı kalktı, sayfanın adı üst barda logonun sağında. (4.6.0 yayımlanmadı.)

**Eklendi**
- **AI-Native çekirdek** (`App\Core\AiNative`): modüllerin yapay zekâya açtığı yetenekler (`Module::aiCapabilities()`,
  CapabilityRegistry), önce deneme (dry-run) sonra uygulama ve geri alma (ActionEngine), nedensellik günlüğü
  (CausalLedger), doğrulama orakılları (`Module::oracles()`: veritabanı, depolama, bakım), dereceli otonomi ve sigortalar
  (`AI_AUTONOMY_MAX_TIER`: 0 yalnızca gözlem … 3 insan kilidi; saatlik sınır, devre kesici). Hazır yetenekler: önbellek
  temizleme, bakım kipi, ayar güncelleme. Jarvis'te araç olarak görünür.
- **Kodmob Remote Protocol (KRP v1)**, varsayılan kapalı (`KODMOB_REMOTE_ENABLED`): Ed25519 tek kullanımlık biletle el
  sıkışma, `/admin/remote/*` (manifest, MCP, otonomi, olay grafiği, deneme / uygulama / geri alma, onaylar; yetki
  `km_manage_system`, nabız `km_view_health`).
- **Üye ve uygulama portalı** (3. arayüz, isteğe bağlı): profilin `site.config.js` `portal` açıkken `/app/` (profilin
  `portal.js`), uçlar `/members/portal*`; modüller `portalRoles()`, `portalGroups()`, `portalPages()` ile katkı verir.

**Değişti**
- **Panelde yol satırı kalktı**: sayfanın adı üst barda logonun sağında, bağlantısız (bölüm adı ve kardeş sayfa menüsü
  yok); telefonda Genel bakış dışında logo gizlenir, yerinde yalnızca sayfanın adı. Satırın kapatma düğmesi ("×") ve
  kullanıcı menüsündeki "Yol satırını göster" kalktı (`km_crumbs_hidden` artık okunmaz). İçerik alanı bir satır yukarı
  kayar: üst barın altına sabitlenmiş tam ekran çalışma alanı (`top-[calc(var(--spacing-topbar)+2.5rem…)]`,
  `lg:top-[6.5rem]`) kullanan profil sayfasında 2.5rem'i çıkarın.

**Yükseltme**
- Kurulum adresini bir kez açın (yerelde `php artisan migrate`): AI-Native çekirdeğin tabloları.
- Remote kapalı gelir; açmak için `.env.example`'daki `KODMOB_REMOTE_*` ayarları.

## 4.5.0 — 2026-12-02

Hesabım'da panelin tablo, takvim ve grafik bileşenleri; telefonla üyelik ve e-postasız üye; kurum daveti telefonla;
yol satırı sayfa başına kapatılır.

**Eklendi**
- **Yol satırı sayfa başına kapatılır**: sağ köşedeki "×" satırı o sayfada gizler (ör. çizim gibi yer isteyen ekranda),
  bu tarayıcıda hatırlanır (`km_crumbs_hidden`); geri açmak kullanıcı menüsü › "Yol satırını göster" (yalnızca gizli
  sayfada görünür).
- **Hesabım'da tablo, takvim, grafik** (modül parçası, ör. kurum yöneticisinin sayfası): panel sayfasıyla aynı işaretleme
  (`<div x-data="kmGrid(cfg)"><!--km:grid--></div>`, `<!--km:calendar-->`, `kmChart(cfg)`), site SDK'sının `mount()`'u
  açar. Kod ve stil yalnızca parçada işaret varsa iner (`ui/site-widgets.js`); görünüm sitenin belirteçlerinden. Site
  SDK'sına `localSource` (panelinkiyle aynı imza). İşaret açma panelde ve sitede ortak (`ui/markers.js`).
- **Telefonla üyelik ve giriş, e-postasız üye** (Site üyeliği; ayar `members.phone_signup`, varsayılan kapalı, SMS aracı
  gerekir): Hesabım'da numara → SMS kodu → giriş; numara üye değilse aynı kodla ad ve onay (e-posta ve şifre isteğe
  bağlı). Numara kayıtlı mı söylenmez; kod numaraya bağlı, numara başına saatte 3 ve 5 deneme, IP başına saatte 30.
  `members.email` boş olabilir (doluysa benzersiz), doğrulanmış telefon kimlik. Paketin kendi giriş akışı için
  `MemberPhone::sendEnterCode()` / `checkEnterCode()`, `Members::byPhone()` ve `Members::withSession()`.
- Kurum daveti telefonla da (`member_org_invites.phone`; SMS ile bildirim): kişi o numarayla girince Kurumlarım'da görür.
- Şifresi olmayan hesapta (telefon, Google, Apple ile gelen) Hesabım › Güvenlik'te "Şifre belirle" (şu anki şifre
  istenmez). Panelde Üyeler listesinde e-postası olmayan üyenin telefonu; aramada telefon da.

**Değişti**
- Tablonun stili (`grid.css`) sitenin ana stilinden çıktı: yalnızca tabloyu kullanan parçada iner. Profilin site
  sayfasında `kmGrid`'i doğrudan kullanıyorsanız sayfanın betiğine `import '@/ui/site-widgets.css'` ekleyin.

**Yükseltme**
- Kurulum adresini bir kez açın (yerelde `php artisan migrate`): `members.email` boş olabilir, `member_org_invites.phone`.
  MySQL / MariaDB, PostgreSQL ve SQLite'ta sınandı; e-postasız üye varken geri dönüş durur.

## 4.4.0 — 2026-12-02

Sayfalar listesi, sade panel (bölüm sekme şeridi yerine yol satırı), panelde istek döngüsü ve tekrarları giderildi,
eski MySQL / MariaDB'de 3.6 tabloları kurulur, hata ve kurulum deneyimi.

**Eklendi**
- **Yol satırı** (üst barın altında, her genişlikte): "Gelenler › Talepler", düzenleyicide "İçerik › Blog › Yazı
  düzenle". Bölüm adı bölümün sayfalarını açar (kardeş sayfaya tek tık, rozetleriyle). Genel bakışta ve tam ekran
  sayfada yok. Sayfanın adı artık her ekran genişliğinde görünür (önceden yalnızca 1536 px ve üstü).
- **Panelin her sayfasında bekleyen tablo güncellemesi uyarısı** (Sistem Sağlığı'nı görebilene; oturumda
  `pending_updates`): "N tablo güncellemesi bekliyor… Kurulum adresini bir kez açın" + Sistem Sağlığı.
- Giriş ekranı `127.0.0.1`'de "localhost'ta aç" (geçiş anahtarı IP adresinde çalışmaz); `kodmob:login` bağlantıyı
  `localhost` ile verir.
- Kurumlar kapalıyken sayfasında "Kurumları aç" düğmesi (doğrudan ayara).
- **Sayfalar** (`/panel/sayfalar`, İçerik'in ilk sayfası; `src/panel/site-pages.js`, satırlar `src/domain/site-pages.js`):
  sitenin bütün sayfaları ortak tabloda: site sayfaları, kayıt şablonları (blog yazısı, ürün…), blok sayfaları; tür,
  durum, yayımlanmamış değişiklik, dil sayısı, son değişiklik; arama, süzgeç, CSV. Satıra tıklayınca Sayfa düzenleyici
  o sayfa seçili açılır; satırın "⋮" menüsünde "Sitede gör" (kayıt şablonunda örnek kaydın adresi), blok sayfasında
  "Bilgiler"; diller rozet (eksik ya da yayında olmayan dil soluk); üstte "Yeni sayfa". Sayfa düzenleyici menüden çıktı (Sayfalar'dan ve Tüm İşlemler'den açılır); "Panele dön" Sayfalar'a döner.
  İçerik bölümü artık Sayfalar'la açılır.

**Değişti**
- **Panelde bölüm sekme şeridi kalktı (varsayılan):** üst barın altındaki "Talepler · Siparişler · Üyeler…" şeridi
  artık yok; içerik üst barın hemen altından başlar. Bölümün sayfaları başlatıcı menüde (üst barın solundaki noktalı
  düğme) döşeme olarak ve Ctrl K aramasında. İsteyen proje açar: profilin `panel.js` `MENU = { tabs: true }`. Kullanım
  Kılavuzu turu bölümün sayfalarını "Sayfaları: …" diye sayar.
- **Giriş ekranı:** "Şifremi unuttum" şifre kutusunun altında, sağda (önceden etiketin yanındaydı).
- **Yerelde opcache** (`serve:local`, uçtan uca havuzu; `scripts/php-pool.mjs` `opcacheArgs`): PHP'de yüklü değilse
  php.ini'ye dokunmadan açılır, değişen dosya bir sonraki istekte. Yerel istek ~490 ms → ~100 ms. `KM_OPCACHE=0` kapatır.
- Nabız (`src/panel/pulse.js`): açılışta okunan değerler başlangıç noktası (`seed`); `version()` yalnızca gerçek
  değişiklikte değişir. Nabız izleyicileri `whenChanged` ile sarılı. Birlikte çalışma modülü aynı ölçüyü kullanır.

**Düzeltildi**
- **Veritabanı hatası duruma göre anlatılır** (`ErrorRenderer::database`): ulaşılamıyor (503
  `km_database_unavailable`), tablolar güncel değil (`km_database_outdated`: yönetici kurulum adresini açmalı), öteki
  (`km_database_error`: "değişiklik yapılmadı"). Önceden hepsi "Kayıt sırasında … tekrar deneyin" diyordu.
- `deploy:local` tablo güncellemesi düşünce uyarıp geçmiyor, durup sebebini yazıyor (veritabanına ulaşılamıyor ya da
  SQL hatası); bilerek atlamak `KM_SKIP_MIGRATE=1`.
- **3.6'nın tabloları eski MySQL / MariaDB'de kurulmuyordu** (`user_tokens.expires_at` varsayılansız NOT NULL
  `timestamp`; `explicit_defaults_for_timestamp=0` ve katı kipte "1067 Invalid default value"). Şifremi unuttum ve
  geçiş anahtarıyla giriş "veritabanı hatası" (DB-…) veriyordu. Sütun `dateTime`; kural testi
  `MigrationPortabilityTest` varsayılansız NOT NULL timestamp'i yakalar (CI'daki MySQL 8 göstermiyordu).
- Tablo (dfGrid): sayısı 0 olan sekme "Tümü"nün önüne kayıyordu (Alpine'ın anahtarlı döngüsü boş metin anahtarıyla).
- **Panelde rozet döngüsü:** açık her panel sekmesi boşta saniyede ~6 kez `/me/badges` istiyordu (Alpine `$watch`
  değeri karşılaştırmaz; rozet listesi her yanıtta yeniden atanıyordu). Artık boşta API isteği yok.
- Panel açılışında `/me`, `/notifications` ve rozetler iki kez isteniyordu (nabzın ilk yanıtı izleyicileri
  tetikliyordu). Ölçümler ve sıradaki işler: docs/hiz-raporu.md.

**Yükseltme**
- Sekme şeridini kullanmaya devam etmek isteyen proje `MENU = { tabs: true }` yazar; `tabs: false` yazan projede bir
  şey değişmez (zaten kapalıydı). Uçtan uca testlerde `[data-testid=section-tabs]`'a tıklayan proje senaryosu
  `openFromMenu(page, bölüm, adres)` ya da `openMenu` + `tabLink` (artık başlatıcıdaki döşeme) kullanmalı.

## 4.3.1 — 2026-12-01

**Değişti**
- **Başvuru belgeleri ve rehberler çatının dosyası** (`kodmob.json` `framework`: `docs/gelistirici/**`,
  `docs/rehber/**`, `docs/sablonlar/rehber.md`): güncellemeyle projeye gelir. Önceden projedeki kopyalar ilk kurulumda
  kalıyor, eski komut adlarını taşıyordu.
- Belge komut testi projede (kilidi olan depoda) yalnızca çatının belgelerini tarar; projenin kendi notları (`dikkat.md`,
  raporlar) geçmişi anlatabilir, denetlenmez. 4.3.0'a yükseltilen projelerde `npm test` bu yüzden düşüyordu.

**Yükseltme**
- Projede `docs/gelistirici/` ya da `docs/rehber/` dosyası çatınınkinden farklıysa bu sürüm onu `.kodmob-new` olarak
  bırakır (dosya ilk kez çatıya geçiyor). Projeye özgü bir ek yoksa yeni sürümü alın.

## 4.3.0 — 2026-12-01

Kullanılabilirlik: tek giriş sihirbazı ve görev odaklı belgeler (docs/kullanilabilirlik-raporu.md).

**Eklendi**
- **`npm run new` kurulu projede menü açar:** durum (web, masaüstü, mobil) ve "Mobil uygulama ekle", "Masaüstü programı
  ekle", sıradaki adımlar, yerel site, yeni proje. Mobil eklenince gereksinimler denetlenir (Node 22, Java 21, Android
  SDK, macOS'ta Xcode) ve eksik olanın nasıl kurulacağı yazılır. Soru sormadan: `npm run new -- --add=mobile|desktop`.
  Terminal değilse yalnızca durumu yazar. Önceden var olan projede "Profil zaten var" deyip duruyordu.
- `php artisan kodmob:target mobile|desktop|status`: etkin profile mobil uygulama ya da masaüstü programı ekler, var
  olanı ezmez (`Recipes::addMobile`, `addDesktop`, `targets`).
- **Rehberler** (`docs/rehber/`, sitede "Ne yapmak istiyorsun?"): ilk proje, içerik türü, panel sayfası, mobil
  uygulama, masaüstü programı, yayına alma, çatı güncellemesi. Her biri gerekenler → adımlar → oldu mu? → sık sorunlar
  (kalıp `docs/sablonlar/rehber.md`). Numaralı belgeler "Başvuru" oldu.
- **Belge komut testi** (`kodmob-frontend/tests/docs-commands.test.mjs`): belgelerdeki `npm run …`, `kodmob:…`,
  `--recipe=…` gerçekten var olmalı; 4.0 öncesi bayraklar yasak.
- Güncellemede **üretilen dosyalar** (`kodmob.json` `generated`: `resources/messages.json`) çakışma çıkarmaz: yenisi
  yazılır, komut yeniden üretmeyi söyler. Yükseltmenin son iletisi numaralı adımlar.

**Değişti**
- `mobile/docs/README.md` Kodmob'a göre yeniden yazıldı (profil, komutlar, gerekenler); kabuğun eski belgesi
  `mobile/docs/kabuk.md`. Belge sitesinin ana sayfası sihirbazla başlar, sürüm çizelgesi güncel; **Sürüm geçmişi**
  sayfası (`docs/degisiklikler.md`) CHANGELOG'un tamamını sitede gösterir.

**Düzeltildi**
- Belgelerde 4.0'dan kalan adlar: `mobil:android`, `masaustu:paket`, `--recipe=ofis`, `.kodmob-yeni`; mobil kabuğun
  hata iletisi `--mobil` diyordu.

## 4.2.0 — 2026-12-01

Form belleği; güncelleme `.gitignore`'ları da getirir; projeleri 4.1.0'a yükseltirken bulunan hatalar.

**Eklendi**
- **Form belleği** (kişiye özel, her cihazda aynı; `Auth\Services\FormMemory`, `GET|PUT|DELETE /me/form-memory/{form}`):
  panelin formları kişinin daha önce yazdıklarını hatırlar. Varsayılan sayılan alanların (büro, mühendis…) son değeri
  yeni kayıtta kendiliğinden dolar, her alanın son 8 değeri öneri listesi olur. Ön yüzde `formMemory(form)`
  (`services/form-memory.js`; panel SDK'sında da). Kaydın kendi bilgisi kayıtta kalır; gizli değer gönderilmez.
- **Güncelleme `.gitignore`'ları da getirir** (`kodmob.json` `merge`): çatının yeni satırları bölümüyle (yorumlarıyla)
  projenin dosyasının sonuna eklenir; projenin kendi satırları ve sırası kalır, satır sonu projenin dosyasınınki.
  `kodmob:upgrade` bunu `merge` olarak gösterir. Önceden paket `.gitignore` taşımıyordu: yeni gelen `mobile/`,
  `desktop/` kuralları (imza anahtarları, Firebase dosyaları) projeye ulaşmıyordu.
- `Field::enum(…)->documented(fn () => …)`: seçeneği veriden gelen alanın sözleşmede (OpenAPI) yazılacak değerleri.

**Düzeltildi**
- **Sözleşme yerel veriye bağlıydı:** `kodmob:contracts` veritabanındaki özel rolleri de `POST /users` rol listesine
  yazıyor, `ContractsTest` (boş veritabanı) düşüyordu. Sözleşmede hazır roller; uç panelden eklenen rolü yine kabul eder.
- **Tarif CRLF'li `site.config.js`'te yazmıyordu** (Windows, `core.autocrlf=true`): tarif notu, masaüstü ve panel ayarı
  sessizce atlanıyordu. Eklenenler dosyanın satır sonuyla yazılır.

## 4.1.0 — 2026-11-30

Birlikte çalışma (isteğe bağlı modül `collab`) ve çekirdekte çakışma koruması; yerel siteyi aynı ağa açma.

**Eklendi**
- **Çakışma koruması** (çekirdek, docs/birlikte-calisma-raporu.md): iki kişi aynı içeriği açıp ikisi de kaydedince
  ikinci kayıt durur; pencere kimin ne zaman kaydettiğini söyler ("Yine de kaydet" / "Vazgeç": değişiklikler formda
  kalır). Önceden son kaydeden ötekinin değişikliğini sessizce siliyordu. Panel açtığı sürümü `If-Match` ile gönderir
  (`Core\Http\EditGuard`); başlıksız istek (API, Jarvis) eskisi gibi, uyuşmazsa 412 `km_edit_conflict`.
- **Birlikte çalışma** (resmî modül `collab`, isteğe bağlı araç; Araç Pazarı): aynı ekranı açan personel üst barda
  birbirini görür, düzenleyicide kimin hangi alanda olduğu alanın kenarında yazar. WebSocket yok: yalnızken seyrek
  sinyal, odaya biri girince nabız dosyası haber verir, birlikteyken sık; iki aralık Sistem Ayarları › Birlikte çalışma
  (`collab.check` 30 sn, `collab.live` 5 sn). Hareket ya da geçmiş kaydı tutulmaz. `mini` kurulumda yok.
- Paket tanımında `panel_shell` (`script`, `topbar`, `style`): modül panelin her sayfasında çalışan bir parça ve üst
  barda bir yuva ekler (`GET /extensions` → `shell`). Panel her sayfa değişiminde `km-page` olayını yayımlar; SDK'da
  `http.beacon()` (sayfa kapanırken beklemeden giden POST).
- Yerel siteyi aynı ağa açmak: `KM_HOST=0.0.0.0 npm run serve:local` (telefon, tablet; ağdaki adresler başlangıçta
  yazılır). Varsayılan yine `127.0.0.1`; yalnızca öndeki vekil açılır, PHP süreçleri bilgisayarın içinde kalır.

## 4.0.0 — 2026-11-29

Büyük sürüm: **geliştirici arayüzü İngilizceleştirildi** (komutlar, npm scriptleri, bayraklar, tarif anahtarları) ve
**panel adresleri dile göre yerelleşti**. Kod iç tanımlayıcıları İngilizce; arayüz metinleri ve belgeler Türkçe kalır.
Kırıcı değişiklikler için **Yükseltme**'ye bakın.

**Eklendi**
- **Panel adresleri dile göre:** rota adları İngilizce ve sabit; adreste görünen slug panel diline göre gelir
  (Türkçe → `/panel/bildirimler`, İngilizce → `/panel/notifications`). İngilizce slug rotanın adıdır; sekme ve türde
  anahtarın kendisi, yeni kayıtta `new`. Modüller otomatik kapsanır. `routes.js` + `PanelUrl` + km-manifest (`routesEn`).
- **Kaynak kodu bağlantısı** (AGPL md. 13, `LICENSE-EXCEPTION.md` Ek izin 2): sitenin alt bilgisinde "Kodmob Core ile
  geliştirildi" rozetinin yanında (rozet kapatılsa da görünür) ve panelde menünün sürüm satırında. Varsayılan adres
  kurulu sürümün resmî depodaki etiketi (`github.com/kodmob/kodmob/tree/v<sürüm>`); çatı dosyalarını değiştiren proje
  kendi kaynağını verir: site için `site.config.js` `sourceUrl`, panel için `.env` `KODMOB_SOURCE_URL`.

**Değişti (İngilizceleştirme)**
- **Artisan komutları:** `kodmob:giris → kodmob:login`, `kodmob:ayar → kodmob:setting`, `kodmob:tarifler → kodmob:recipes`.
- **Komut bayrakları/argümanları:** `--tarif → --recipe`, `--hedef → --target`, `--mobil → --mobile`, `--ad → --name`,
  `--yazdir → --print`, `--sure → --ttl`, `--yonetici → --manager`, `--zayif → --weak`, `--profil → --profile`,
  `--evet → --yes`, `--baslat → --start`; `{anahtar}/{deger} → {key}/{value}`.
- **Hedef değerleri:** `masaustu → desktop`, `ikisi → both` (`--target`).
- **npm scriptleri:** `yeni → new`, `baslat → start`, `kontrol → check`, `lisanslar → licenses`,
  `masaustu* → desktop*`, `mobil* → mobile*` (`mobil:ayarla → mobile:setup`, `mobil:imza → mobile:sign`,
  `mobil:ac → mobile:open`).
- **Mobil `kodmob.mjs` alt komutları:** `kur/ayarla/imza/ac → install/setup/sign/open`. **Desktop:** `--hazirla → --prepare`.
- **Tarif anahtarları:** `kurumsal/eticaret/ofis/rezervasyon → corporate/ecommerce/office/reservation` (`mini` aynı).
- **İçerik tonu anahtarları:** `kurumsal/samimi/teknik → corporate/friendly/technical` (`premium` aynı).
- **Dosya adları:** `yeni.mjs → new.mjs`, `yeni.cmd → new.cmd`. **Upgrade çakışma son eki:** `.kodmob-yeni → .kodmob-new`.

**Yükseltme**
- **Komut/script/bayrak adları değişti.** Kendi scriptlerinizde, cron'larda ve CI'da eski adları yenisiyle değiştirin
  (ör. `npm run yeni` → `npm run new`, `php artisan kodmob:giris` → `kodmob:login`, `--tarif=` → `--recipe=`).
- **Panel adresleri:** Türkçe slug'lar varsayılan dilde aynıdır; başka dilde İngilizce gelir. Kayıtlı eski `#/…` ve
  Türkçe `/panel/…` bağlantıları çalışmaya devam eder (göç ve `fromLegacyHash` korunur).
- **Tarif anahtarı** kullanan otomasyon (`--recipe=eticaret` gibi) yeni anahtarı kullanmalı (`--recipe=ecommerce`).

## 3.7.0 — 2026-11-29

Projelerde yazılıp her projeye yarayan parçalar çatıya alınıyor (docs/cekirdek-yol-haritasi-raporu.md).

**Eklendi**
- **Lisans ve marka düzeni:** `TRADEMARK.md` (Kodmob adı ve logosu: izinsiz kullanımlar — "Kodmob ile yapıldı",
  "<Ad> — Kodmob modülü", kurulum ve bakım hizmeti — ve izin gerektirenler), `THIRD-PARTY-NOTICES.md` (dağıtılan
  parçaların bağımlılıkları ve lisansları; `npm run licenses`, CI'da `--check`: izin listesi dışı lisans ya da
  güncel olmayan döküm hata verir). Ücretli modül: `kodmob:tool new <anahtar> --ticari` MIT yerine ticari LICENSE ve
  sözleşme şablonu yazar (`docs/sablonlar/TICARI-LISANS.md`). README'de destek, kurulum ve ücretli modüller.
  Katkılar `CLA.md` ile kabul edilir (karşılıksız; telif, gelir ya da patent payı yok; herkes için aynı; ücretli iş
  ayrı sözleşmeyle); çekme isteği şablonunda CLA kutusu.
- **Mobil uygulama (çatıda):** `mobile/` Capacitor WebView kabuğu (Android + iOS; bir projede yazılıp genelleştirildi):
  tek JSON'dan yerel projeler, simge ve açılış ekranı, tanıtım ekranları, FCM anlık bildirim, App Links / Universal
  Links, uygulama içi güncelleme ve değerlendirme, imza. Projenin ayarı profilde (`src/profiles/<ad>/mobile/`:
  `app.config.json`, logo, görseller, elle yönetilen yerel dosyalar `native/`); `mobile/android`, `mobile/ios` üretilir,
  depoya girmez. `npm run mobile`, `mobil:android`, `mobil:android:paket`, `mobil:ios:paket`, `mobil:ayarla`,
  `mobil:imza`, `mobil:ac`. Sihirbazda web hedefinde "Mobil uygulama da olsun mu?", `kodmob:install --mobile`.
- **Mobil uygulamanın site tarafı kendiliğinden:** site derlemesi profilin `mobile/app.config.json`'undan
  `/.well-known/assetlinks.json` (Android App Links; `android.certFingerprints`, `npm run mobile:sign` yükleme anahtarınınkini
  ekler) ve `/.well-known/apple-app-site-association`'ı (iOS Universal Links; `ios.teamId`) üretir (`vite/well-known.js`;
  `.htaccess` ve `dev/router.php` uzantısız dosyayı JSON verir). FCM bildirimleri `click_action` = `kodmob.BILDIRIM_AC`
  yollar: dokununca tanıtım ekranları açıkken de uygulama bildirimin adresine gider.
- Site SDK'sının telefon bildirimi `@capacitor-firebase/messaging`'i (`FirebaseMessaging`: `getToken()`, iOS'ta da
  FCM jetonu) de tanır; ikisi de varsa onu seçer (`src/services/native-push.js`).
- **Geliştirici rolü; çekirdek ayarları müşteriden gizli** (`Roles::DEVELOPER`; bir projeden genelleştirildi, docs/gelistirici-rolu-raporu.md):
  kilitli, bütün yetkiler. Hazır **Yönetici** artık çekirdek yetkileri (`Capability::CORE`: yeni `km_manage_system`,
  yapay zekâ, yedek, SMS, sistem sağlığı, siteler, roller, güvenlik) dışında her şeyi yapar: Sistem Ayarları, Araç
  Pazarı, Geliştiriciler, e-posta sunucusu, arka plan işleri, panel dili ve sistem kapsamlı ayarlar (`scope: system`)
  yalnızca Geliştirici'de; sunucu da reddeder. İlk hesap Geliştirici (`kodmob:install`, kurulum adresi, alt site);
  `kodmob:admin --manager` müşterinin Yönetici'si; kurulum ekranında müşterinin Yönetici hesabı isteğe bağlı.
  `kodmob:login` önce Geliştirici'yi açar. İş bildirimleri (sipariş, talep) önce Yönetici'nin e-postasına gider.
  Masaüstü kurulum sihirbazı iki hesap açar (geliştirici + işletmenin yöneticisi).
- **Yeni proje sihirbazı ve başlangıç tarifleri:** `npm run new` (kök dizinde `new.cmd`) gereksinimleri (Node 20+,
  PHP 8.4 ve eklentileri, Composer) denetler, uygulamanın nerede çalışacağını (web · masaüstü · ikisi) ve türünü sorar,
  sonra composer install → `kodmob:install` → npm ci → deploy:local. Tarifler veridir
  (`kodmob-core/resources/recipes/*.json`: kurumsal, eticaret, ofis, rezervasyon, mini); `kodmob:install
  --recipe=<anahtar> --target=web|masaustu|ikisi --name=…` yeni profilin `site.config.js`'ine modülleri, panel görünümünü
  ve masaüstü ayarını yazar (`App\Core\Setup\Recipes`). `php artisan kodmob:recipes` tarifleri listeler ve
  modüllerin çatıda olduğunu, bağımlılıklarını (`requires`) denetler.
- **Masaüstü programı (çatıda):** `desktop/` (Electron ana süreci, ilk kurulum sihirbazı, otomatik yedek, yedekten geri
  yükleme, tek örnek, projenin kancası `desktop/proje.mjs`) bir projeden çatıya alındı. `npm run desktop`,
  `masaustu:test`, `masaustu:paket`. Kurulum sihirbazı çekirdekte Geliştirici rolü varsa iki hesap (geliştirici +
  işletmenin yöneticisi), yoksa tek yönetici açar. `dev/router.php` medya kökü site kökü dışındaysa (`MEDIA_ROOT`)
  `/media/`'yı oradan verir; Windows'ta sürücü harfli önbellek yolları mutlak sayılır (`bootstrap/app.php`).
- **npm komutları:** `baslat` (deploy:local + serve:local), `artisan` (doğru PHP ile), `kontrol` (ön yüz + backend
  testleri + kodmob:health). Eski adlar aynen çalışır.
- **PDF üretimi:** `App\Core\Pdf\Pdf::fromHtml($html, 'A4', 'portrait')` (dompdf 3.1; DejaVu Sans, Türkçe karakterler;
  uzak kaynak, PHP ve betik kapalı; yazı tipi önbelleği depolamada). Blade şablonundan belge (makbuz, ekstre, teklif)
  sunucuda, internetsiz üretilir.
- **E-postaya dosya eki:** `SiteMail`'e `files: [['data' => …, 'name' => 'x.pdf', 'mime' => 'application/pdf']]`.
- CSP: `frame-src` `blob:` kabul eder (yalnızca o; `data:` değil): panelin ürettiği PDF çerçevede açılıp yazdırılır
  (modül `csp()`'de `['frame-src' => ['blob:']]`).
- **Şifresiz yerel giriş:** `php artisan kodmob:login [kullanıcı]` tek kullanımlık, kısa süreli (varsayılan 120 sn)
  geçiş bağlantısıyla paneli tarayıcıda oturum açık açar (`--print`: bağlantıyı yazar). Projeler arası geçişin
  anahtarını kullanır (`Handoff::forUser`); canlıda (`APP_ENV=production`) çalışmaz.
- **Kişisel yerel ayar:** `~/.kodmob/yerel.json` (Windows `%USERPROFILE%\.kodmob\yerel.json`; başka yer
  `KODMOB_YEREL`) `{ "admin", "email", "password" }`: `kodmob:install` her yeni projede bu yöneticiyi kurar. Dosya
  hiçbir projenin içinde değil, depoya girmez (`App\Core\Setup\LocalDefaults`).
- `php artisan kodmob:setting <anahtar> <değer>`: ayarı panelin doğrulamasıyla yazar.
- **Zayıf şifreye izin ve şifre gücü göstergesi** (Kullanıcılar › yeni / düzenle): "Zayıf şifreye izin ver"
  işaretliyse (`weak_password`) yalnızca `PasswordPolicy::WEAK_MIN` (4) karakter aranır; sızıntı, yaygın şifre,
  harf + rakam ve kullanıcı adı denetimi yapılmaz (çoğunlukla çevrim dışı kurulum için). İşlem geçmişine "zayıf şifreye
  izinle" yazılır. `kodmob:admin --weak` aynısı. Şifre alanının altında dört dilimli güç göstergesi
  (`domain/password-strength.js`; tahmin, kural sunucuda). Seçenek ucu `password_weak_min` verir; `PUT /users/{id}`
  şeması `UserService::updateSchema` (şifre isteğe bağlı).
- **Projenin hazır rollere adı ve açıklaması:** `config/project.php` `roles` (ör. `'editor' => ['label' => 'Personel',
  'description' => '…']`); `false` rolü yeni kullanıcıya önermez, kullanıcısı yoksa Roller'de göstermez (`hidden`).
  Yalnızca ad ve açıklama; yetkiyi modül verir. Yönetici değişmez. Çatının testleri projenin rol adlarından bağımsız.
- **Projenin Genel bakış kart düzeni:** `config/project.php` `widgets` (anahtar → `order`, `size`); yalnızca
  varsayılan düzen, kişinin kaydettiği düzen üstündedir.
- **Tabloda sütun süzgeçleri** (dfGrid `columnFilters: true`; `ui/grid/grid-filters.js`): her sütun türüne göre süzgeç
  olur: tarih → tarih aralığı, sayı / TL → en az / en çok (yeni süzgeç türü `number-range`, `_from` / `_to`), metin →
  seçim kutusu (seçenekler verideki değerlerden, sayılarıyla). Sütunda `filter: false`, `filterKey`, `filterLabel`,
  `filterFormat`. Bellek içi kaynakta `localSource(…, { autoFacets: true })` metin alanlarını kendiliğinden sayar;
  sayı alanının aralığı artık sayı gibi karşılaştırılır ("950" < "2000"). Süzgeç paneli geniş ekranda 6 sütun.
- Tablolarda (dfGrid) **sağ tık**: satırın bütün işlemleri imlecin yerinde açılır (klavyede Menü tuşu / Shift+F10);
  işlemi olmayan satırda, bağlantıda ve alanda tarayıcının menüsü kalır. Yeni seçenekler: `dense` (sık satır),
  `rowClick` (satıra tıklayınca açar; düğme, bağlantı ve metin seçimi hariç), `actionsMenu` (işlemler hep "⋮"de).
- **Panelde sık görünüm (masaüstü programı ölçüsü):** profilin `site.config.js` `panel: { density: 'compact' }`.
  Kök yazı 15px ve Tailwind boşluk birimi 0.2rem (bütün ekranlar orantılı sıkılaşır); 28px düğme ve alan, tek satırlı
  çizgili tablo, araç çubuğu gibi sayfa başlığı, başlık çubuklu pencereler, tam genişlik, sistem yazı tipi (Windows'ta
  Segoe UI), küçük köşeler (`styles/panel/compact.css`). Kişi kullanıcı menüsünden "Görünüm: sık / rahat" ile
  değiştirir (`ui/theme/density.js`, `km_density`). Varsayılan rahat: var olan projelerde değişiklik yok.
- Projenin uçtan uca senaryoları profilde: `src/profiles/<ad>/e2e/*.spec.js` (Playwright yapılandırması çatının
  `e2e/specs/`'iyle birlikte etkin profilin `e2e/` klasörünü de okur; çatı güncellemesi dokunmaz).
- Projenin panel sayfaları tablo bileşenini (kmGrid) kendiliğinden alır: şablonda `x-data="kmGrid(…)"` doğrudan
  kullanılır (önceden yalnızca çatının görünümleri yüklüyordu; proje sayfasında tablo çizilmiyordu).

**Değişti**
- **Lisans: MIT'ten GNU AGPL-3.0'a** (`LICENSE`), ek izinlerle (`LICENSE-EXCEPTION.md`, AGPL md. 7): sitenin kendi
  dosyaları (profil, tema, içerik) ve araç paketleri istediği lisansla, kapalı ya da ücretli olabilir; tarayıcıya
  giden derlenmiş dosyalarda değiştirilmemiş çatı için resmî depoya bağlantı yeterli. Kodmob'un kendisini değiştirip
  internetten sunan, değişikliklerin kaynağını sunar. Mobil kabuk (`mobile/`) MIT kalır (`mobile/LICENSE`; mağazalar ve
  platform SDK'ları). Çatıyla gelen modüller `AGPL-3.0-only`. 3.6.0 ve önceki sürümler MIT olarak kalır. AGPL
  dışında kullanım için ticari lisans; README'de Kodmob Bulut.
- `kodmob:install` rastgele ürettiği şifreyi artık ekrana basmaz (günlüğe, ekran kaydına düşmesin); giriş
  `kodmob:login` ile, kalıcı yerel şifre kişisel yerel ayarla.
- Tek kullanımlık anahtar ve kodların ortak parçası `App\Core\Security\OneTimeCode` (anahtar, özet, sayı kodu, kişiye
  bağlı HMAC, saatlik gönderim sınırı): panelde şifre yenileme, geçiş anahtarı, projeler arası geçiş, üye bağlantıları
  ve üyenin telefon kodu bunu kullanır. Saklanan özetlerin biçimi aynı: yükseltmeden önce gönderilen bağlantı ve kodlar
  geçerli kalır. Site adı (e-posta, SMS, geçiş anahtarı) `SiteProfile::name()`.

**Düzeltildi**
- Para alanı (`domain/money.js` `toMinor`): Türkçede nokta binlik ayıracıdır. "30.000" artık otuz bin (önceden 30);
  virgül yokken noktadan sonra tam üçer haneli gruplar binlik sayılır, "1.5" / "30.00" ondalık kalır. Eksi değer 0
  (önceden işaret silinip artı oluyordu). Kuponlar ve bütün para alanları etkilenir; birim testi `tests/money.test.mjs`.
- Kullanıcılar: sayfa açılır açılmaz "Yeni kullanıcı"ya basılınca rol boş kalıyor, kayıt "Rol seçin." ile
  reddediliyordu (seçenekler gelmeden form kuruluyordu); form artık seçenekleri bekler.
- Genel bakış kartında uzun tutar ("3.038.000,50 TL") iki satıra bölünüyordu: kartın genişliğine göre küçülür.
- Uzun formlu pencerede Kaydet / Vazgeç ekran alçakken görünmüyordu: başlık ile alt çubuk arası kayar.
- Genel bakış: "İçerik ekle" menüsü selamlama bandının kenarında kesiliyordu (`.pn-hero` taşmayı gizliyordu).
- Kimlik isteyen gizli proje sayfası (`PAGES` `hidden`, adres `x/:id`): menü tanımı adresini parametresiz kurmaya
  çalışıp konsola hata yazıyordu; Tüm İşlemler'in "Siteye özel" kartında da çıkıyordu. Artık adresi kurulmaz, kartta
  yer almaz (listeden açılır).
- `PersonalBackupTest` ve `OnboardingTest`: projenin modülü kişisel veri yedeği ya da Sıradaki adım ekleyince çatının
  testleri kırılıyordu; ikisi de projenin modüllerinden bağımsız.

**Yükseltme**
- Lisans AGPL-3.0'a geçti: projenin kendi dosyaları (profil, içerik, araç paketleri) etkilenmez. Çatı dosyalarını
  değiştirdiyseniz (`kodmob.json` `project` listesi) ve siteyi internetten sunuyorsanız, o değişikliklerin kaynağını
  sitenin kullanıcılarına sunmanız gerekir; ya da değişikliği çatıya katkı olarak gönderin (`LICENSE-EXCEPTION.md`).
- Geliştirici rolü: migration (`2026_11_24_000200_add_developer_role`) en eski etkin Yönetici'yi Geliştirici yapar;
  diğer Yöneticiler müşterinin yöneticisi olur ve çekirdek sayfalarını (Sistem Ayarları, Araç Pazarı, Sistem Sağlığı…)
  artık görmez. Kurulumu yapan kişinin hesabı en eski yönetici değilse, yükseltmeden sonra Kullanıcılar'dan rolünü
  Geliştirici yapın (yalnızca bir Geliştirici verebilir).

## 3.6.0 — 2026-11-28

**Eklendi**
- **Panelde şifremi unuttum** (docs/done-giris-kurtarma-raporu.md): giriş ekranında kullanıcı adı ya da e-posta →
  e-postaya tek kullanımlık bağlantı (30 dk, `/panel/?sifirla=…`; anahtar adresten hemen silinir), telefonu kayıtlıysa
  ve SMS sağlayıcısı ayarlıysa 6 haneli kod (10 dk), iki adımlı doğrulaması açık kişide doğrulayıcı uygulamanın kodu ya
  da yedek kod (harcanır). Yanıt kişiden bağımsız (kullanıcının varlığı söylenmez), kişi başına saatte 3 gönderim, kodda
  5 yanlış denemede iptal, anahtar / kod yalnızca özetiyle saklanır (`user_tokens`). Şifre yenilenince bütün oturumlar
  kapanır, kişiye "şifreniz değiştirildi" e-postası gider, güvenlik günlüğüne (`password_reset`) ve işlem geçmişine
  yazılır; oturum açılmaz (kişi yeni şifresiyle, iki adımlı doğrulaması varsa onunla da girer). Uçlar:
  `POST /auth/forgot`, `POST /auth/reset` (`Auth\Services\PasswordReset`).
- **Geçiş anahtarı (passkey) ile şifresiz giriş:** Profilim › Geçiş anahtarları'ndan eklenir (Windows Hello, Touch ID,
  Android, iPhone; cihazın PIN'i / parmak izi / yüzü), girişte "Geçiş anahtarıyla giriş". Keşfedilebilir anahtar,
  kullanıcı doğrulaması zorunlu: iki adımlı doğrulamanın yerini tutar. Kütüphanesiz: tarayıcının `getPublicKey()` (SPKI)
  ve `getAuthenticatorData()` çıktıları, imza openssl ile (ES256, RS256); köken, alan adı özeti, tek kullanımlık sorgu
  (5 dk), imza sayacı (kopya anahtar) denetlenir (`Auth\Services\WebAuthn`, `Passkeys`; `user_passkeys`). Uçlar:
  `POST /auth/passkey/options`, `POST /auth/passkey`, `GET|POST|DELETE /me/passkeys…`. Güvenlik günlüğünde
  `passkey_login`; işlem geçmişinde `profile.passkey_added` / `profile.passkey_removed`.

**Yükseltme**
- Yeni migration (`user_tokens`, `user_passkeys`): `php artisan migrate` ya da kurulum adresi.
- Geçiş anahtarı yalnızca alan adında ve güvenli bağlantıda çalışır (HTTPS ya da http://localhost); IP adresinde
  (http://127.0.0.1) giriş ekranı nedenini yazar.

**Düzeltildi**
- **MySQL'de açık işlemde arama boş dönüyordu:** InnoDB'nin FULLTEXT dizini commit edilmemiş satırları görmez; işlem
  içindeyken (içe aktarım, testler) `Sql::search` aynı kuralı (her sözcük geçmeli) LIKE ile uygular. Açık depo CI'ında
  MySQL'de `ListPageTest` düşüyordu.
- Uçtan uca: menüyü açan yardımcı sayfa açılışındaki yönlendirmeye denk gelen tıkı yeniden dener (CI'da bülten
  senaryosu); başlangıç profili senaryosu profilin modüllerini (blog, talepler, görevler) bekler, başka senaryonun
  açtığı aracı saymaz.

## 3.5.1 — 2026-11-28

**Değişti**
- **"Kodmob Core ile geliştirildi" rozeti** artık depoya değil çatının tanıtım ve belge sitesine gider
  (GitHub Pages: [kodmob.github.io/kodmob](https://kodmob.github.io/kodmob/)).
- **Belge sitesinin ana sayfası yenilendi:** büyük panel görüntüsü (açık / koyu temaya göre), simgeli özellik kartları,
  "3.5'te yeni" (uygulama başlatıcı), ekranlar (görev panosu, takvim, başlatıcı), telefon, sürüm çizelgesi, teknoloji
  yığını (`docs/.vitepress/theme/`: `Sahne.vue`, `Vitrin.vue`, `vitrin.css`; marka mavisi panelinkiyle aynı).
- Üst bar: sayfanın adı geniş ekranda (2xl, 1536 px ve üstü) logonun sağında yeniden görünür; daha darda gizli.
  Arama en çok `max-w-3xl` büyür, sağdaki öğeler (tarih, Hızlı işlem, bildirim, kullanıcı) sağ kenara yaslı.

**Eklendi**
- **Tanıtım görüntüleri senaryosu:** `E2E_TANITIM=1 npm run e2e -- tanitim` temiz örnek veriyle (uydurma adlar) paneli
  açık / koyu ve telefonda çeker, `docs/public/ekran/`'a yazar (sürüm çıkarken yenilenir; olağan koşuda atlanır).

**Düzeltildi**
- Uçtan uca: başlatıcı senaryosu profilden bağımsız (menüyü sadeleştiren profilde Ayarlar bölümü olmayabilir).

## 3.5.0 — 2026-11-27

**Değişti**
- **Panel menüsü: uygulama başlatıcı.** Sabit sol menü kalktı; içerik tam genişlikte. Üst barda logonun (proje adı)
  solundaki noktalı düğme menüyü yüzen, oval, animasyonlu bir kart olarak açar: en üstte panelin sürümü, proje seçici,
  bölümler (açılır kapanır) ve sayfaları döşeme olarak. Dışına tıklama, Esc ya da sayfa seçmek kapatır; telefonda
  da aynı kart (alt çubuktaki Menü). Kılavuz turu menü adımlarında kartı açar.
- **Menü temaya uyar:** açık temada açık, koyu temada koyu (eskiden temadan bağımsız lacivertti). Menü stilleri yüzey
  belirteçlerinden (`pn-launcher`, `pn-app`, `pn-nav-*`; screens.css); `--color-nav*` belirteçleri kalır (UI kiti).
- **Telefonda alt menü** ekranın kenarlarından boşluklu, yüzen oval çubuk; etkin öğe hap vurgulu (`pn-dock`).
- **Üst bar sadeleşti:** sayfanın adı üst barda yazmaz (sayfa kendi başlığını taşır; `h1` ekran okuyucu için durur),
  arama alanı boşalan yere genişler, tarih ve saat tek satır (dar alanda alt alta düşmez), Jarvis yalnızca simge
  (Jarvis modülü kapalıyken zaten görünmez).

**Düzeltildi**
- **Windows'ta ara sıra 500:** güvenlik politikası dosyası (`storage/framework/csp.json`) yazılırken aynı anda gelen
  istek okuyamayıp hata veriyordu (yazma kilidi Windows'ta okumayı da engeller). Okuma kısa aralıkla yeniden dener.
- `storage/framework/edge.json` (kenar önbelleği ayarı, çalışma anı dosyası) git dışı.

**Kaldırıldı**
- Menünün altındaki **Siteyi aç** ve **Çıkış yap** (ikisi de sağ üstteki kullanıcı menüsünde) ve alttaki sürüm yazısı
  (menünün en üstünde).

**Yükseltme**
- Profilde ya da paketin şablonunda `lg:pl-sidebar` / `w-sidebar`'a göre konumlanan öğe varsa sol boşluğu kaldırın
  (menü artık yer kaplamaz). Uçtan uca testlerde menü bağlantısına tıklamadan önce `openMenu(page)` (e2e/helpers.js);
  menü kapalıyken bağlantılar DOM'da ama görünmez (`toBeAttached`).

## 3.4.1 — 2026-11-27

**Düzeltildi**
- **Açık / kapalı öznitelikte `undefined`:** Alpine 3, içinde nokta olan ifade `undefined` dönünce değeri boş metne
  çevirir ve öznitelik konur (`disabled=""` alanı kapatır). Kullanıcılar › Yeni kullanıcı'da rol seçilemiyordu
  (`readonly || user.is_self`; yeni kayıtta `is_self` yok); alanında olmayan değerle bağlanan kutular da kapalı ya da
  işaretli görünebiliyordu (rol yetkisinde `c.locked`, işlem geçmişinde `e.current`, dillerde `l.default`…). 32 bağlama
  `!!` ile düzeltildi; `tests/alpine-bindings.test.mjs` panel ve modül şablonlarında bu kalıbı yakalar.

**Güvenlik**
- **Sınırsız 404 önbelleği:** her farklı bulunamayan adres önbelleğe ayrı dosya yazıyordu; giriş yapmamış biri
  rastgele adreslerle paylaşımlı hostingin disk / dosya sayısı kotasını doldurabilirdi. Önbellekte en çok 2000 404
  sayfası (`PageCache::NOT_FOUND_MAX`; içerik değişince sıfırlanır), süresi geçmiş önbellek her gün silinir
  (`site:page-cache`, `PageCache::prune()`).
- **Paket kurmak yalnızca Yönetici'nin:** Keşfet › Kur, Zip'ten yükle, Güncelle ve Paketi kaldır `km_manage_settings`
  yetkisiyle açıktı; paket sunucuda PHP çalıştırdığı için ayar yetkili özel rol kod çalıştırabiliyordu.
- **Rol verirken yetki yükseltme:** kullanıcı yöneten (Yönetici olmayan) kişi kendi yetkilerini aşan rolü veremez,
  daha geniş yetkili kullanıcıyı düzenleyemez / pasife alamaz (e-postasını değiştirip hesabı ele geçiremez).
- **Adresten görsel:** alan adının IPv6 kayıtları da denetlenir (gömülü IPv4 dahil), bağlantı denetlenen IP'ye
  sabitlenir ve yönlendirmeler elle izlenir (DNS yeniden bağlamayla iç ağa istek atılamaz; `MediaLibrary::pin`).

## 3.4.0 — 2026-11-24

**Eklendi**
- Yazı tipi önyüklemesi profilden: `site.config.js` `fonts.preload` (kök-göreli `.woff2` adresleri; derlemede
  doğrulanır). Verilmezse çatının yazı tipi önyüklenir; panel her zaman çatının yazı tipiyle. Kendi yazı tipi olan
  temada çatınınki boşuna inmez.
- **WebMCP** (yapay zekâ ajanlarına sitenin araçları; W3C taslağı, Chrome'da deneme): site SDK'sında
  `webmcp.register({ name, description, inputSchema, execute })` ve `webmcp.supported()`; çatının kodunda
  `services/webmcp.js` `registerTool()`. Desteklemeyen tarayıcıda hiçbir şey yapmaz; hatalı tanım her yerde hata verir.
- Site kökünün `.htaccess`'i: temanın ve projenin hash'siz sabit dosyaları (`/assets`, `/media`, `/api`, `/panel`
  dışındaki görsel ve yazı tipleri) 30 gün önbellekte.

## 3.3.1 — 2026-11-23

**Değişti**
- Kullanıcı menüsü ve mobil alt menü: öğenin `route` alanı profilin rotası yoksa modülün site sayfasını (resmî modül
  ya da paketin `site.routes`'u) da tanır; adres sayfanın dilinde çözülür (`{ route: 'stokDurumu', … }`). Önceden
  modül sayfasına yalnızca tek dilli `href` ile bağlanılabiliyordu.

## 3.3.0 — 2026-11-23

**Eklendi**
- **Kullanıcı menüsü (sağ üst):** Site üyeliği açıkken üst barın giriş düğmesi yerine. Ziyaretçide "Giriş yap" /
  "Kayıt ol" dönüşümlü etiketli düğme ve dar panel; üyede avatar ya da baş harfler, ad, okunmamış bildirim noktası;
  panelde üye kartı (kurum ya da @kullanıcı adı, Profili gör), üç hızlı kutu, açılır gruplar (Hesabım, kurum
  sayfaları; sunucunun `GET /members/account` listesi, menü ilk açılınca), profilin ek bağlantıları, çıkış.
  Şablon `ui/site/user-menu.njk`, ayar `site.config.js` `userMenu` (docs/gelistirici/04-sayfalar.md).
- **Mobil alt menü:** altta yüzen, en çok beş sekmeli çubuk (≥1024 px'te gizli): profilin rotası, adres, Hesabım
  sayfası (`account: '<anahtar>'`), ortada öne çıkan düğme (`fab`), üyenin avatarıyla Hesabım; Mesajlar ve
  bildirim rozeti. Şablon `ui/site/bottom-nav.njk`, ayar `site.config.js` `bottomNav`. Ayar derlemede doğrulanır
  (`vite/site-nav.js`); üyeye özel kısım tarayıcıda `$store.member` (`ui/site/member.js`) ile gelir, sayfa önbellekte
  herkese aynı kalır. Starter profili ikisini de içerir (ayar verilmezse görünmez).

**Yükseltme**
- Projenin kabuğu kendiliğinden değişmez: menüleri isteyen profil üst bara ve kabuğa `include` satırlarını ve
  `site.config.js`'e `userMenu` / `bottomNav` ayarını ekler.

## 3.2.1 — 2026-11-22

**Düzeltildi**
- Çatı güncellemesi (`kodmob:upgrade`) site ve panel SDK'sını (`kodmob-frontend/public/sdk/`, `public/panel/sdk.js`), service worker'ı (`public/sw.js`) ve çevrim dışı sayfayı (`public/offline.*`) taşımıyordu: `kodmob.json` desenlerinde yoktu. Projede bu dosyalar eski kalıyor, yeni SDK araçlarını (ör. `mount()`) kullanan modül sayfaları çalışmıyordu.
- Canlı paket araç paketlerinin (`kodmob-core/extensions/<anahtar>/`) `panel/` klasörünü dışarıda bırakıyordu; derlemesiz panel sayfaları çalışma anında oradan sunulduğu için paketin paneli canlıda açılmıyordu. Artık yalnızca derleme kaynakları (`panel/src`, `site/src`) ve testler dışarıda.

## 3.2.0 — 2026-11-22

**Eklendi**
- **Üye paneli (Hesabım):** Site üyeliği açıkken Hesabım tek sayfa değil, menülü üye panelidir. Menüyü ve sayfaları
  sunucu verir (`GET /members/account`, `GET /members/account/pages/{anahtar}`): üye yalnızca açabildiği sayfaları
  görür, öbürünün parçası ona hiç gitmez. Hazır sayfalar: Genel bakış (doğrulama, davetler, bildirimler), Profil,
  Kayıtlarım (üyenin girebildiği tür varsa), Siparişlerim (Mağaza açıkken), Kurumlarım, Güvenlik (bağlı hesaplar, bu
  cihazda bildirim, şifre, hesabı silme); Mesajlar kendi sayfası oldu. Modüller sayfa ekler: tanımda `account`
  (`can`: member, verified, org, org.manager, org.owner; docs/arac-paketi.md). Adres `/hesap/?sayfa=<anahtar>`; eski
  bağlantılar (`?mesaj=`, `?yaz=`, `?dogrula=`…) çalışır. Site SDK'sına `mount()` (sunucudan gelen parçayı yerleştirir);
  `component()` sayfa açıldıktan sonra yüklenen betikte de kaydeder.
- **Kurumlar** (Site üyeliği; ayar Proje Ayarları › Üyelik › Kurumlar: kapalı / yalnızca site yönetimi açar / üyeler
  de açar): oda, hastane, okul, ekip. Roller sahip, yönetici, üye (unvan serbest); e-postayla davet (7 gün, anahtarın
  özeti saklanır, kabul eden üyenin doğrulanmış e-postası davetinkiyle aynı olmalı). Hesabım › Kurumlarım ve Kurum
  üyeleri (yönetici); panelde Gelenler › **Kurumlar** (bütün kurumlar: aç, kapat, sil, kişiler, roller, davet). Sahip
  hesabını silerse sahiplik yöneticiye, yoksa üyeye geçer. Modüller kurumun kaydını `org_id` ile tutar:
  `Organizations::context()`, `Organizations::onDelete()`.
- **Telefon uygulamasına anlık bildirim (FCM):** Sistem Ayarları › Anlık bildirim › Firebase servis hesabı (JSON,
  mühürlü). Abonelik türü `webpush` | `fcm`; `SendPush` türe göre gönderir (FCM HTTP v1, RS256 imzalı jeton, ek
  kütüphane yok). Site SDK'sının `push.subscribe()`'ı uygulamanın içinde (Capacitor, `@capacitor/push-notifications`)
  kendiliğinden FCM jetonu alır; modüllerin kodu değişmez. Bildirime dokununca `url` açılır. Sistem Sağlığı'nda
  uygulama satırı ve servis hesabı uyarısı. Biten jeton silinir; kimlik hatası (401 / 403) aboneliği silmez.
- **Panel yalnızca yönetimin:** `php artisan kodmob:users-to-members --role=<rol> [--org=<kurum> --org-role=member]
  [--passive] [--dry-run]` panel hesabı açılmış sıradan kişileri site üyesine taşır (aynı şifre, doğrulanmış e-posta;
  yönetici taşınmaz; `--passive` panel hesabını pasife alır). Güvenlik denetimi panelde herkes için iki adımlı
  doğrulamayı önerir.
- **Profilin imleci:** `src/profiles/<ad>/effects/cursor.js` `initCursor` dışa aktarırsa çatının özel imlecinin yerine
  o kurulur; çatının kuralları (fareli cihaz, yazı alanı, etkileşimli öğe seçicileri) `ui/effects/cursor.js`'ten
  dışa açık.
- **Hafta sonu çalışma saatleri ve Facebook:** Proje Ayarları › İletişim'te Cumartesi ve Pazar saatleri (0–0: kapalı);
  WhatsApp düğmesinin "çevrimiçi" durumu günün kendi saatiyle (`hours.byDay`). Sosyal medyaya Facebook (alt bilgi
  simgesi, kurumun yapısal verisinde `sameAs`).
- **Site haritası tarayıcıda okunabilir:** `/sitemap.xml` ve parçaları tarayıcıda açılınca tablo olarak görünür
  (adres, diller, görsel sayısı, son güncelleme, arama kutusu; dizinde parçalar). XSLT kullanılmaz (Chrome Kasım 2026'da
  kaldırdı): XML'in içindeki XHTML betiği (`public/assets/sitemap/sitemap.js`) çizer; arama motorları ham XML'i okur.
  Dizinde tür parçalarının son değişiklik tarihi (`lastmod`).
- **Çok parçalı kayıt adresi:** rotada `deep: true`, adres alanında `path: true` (`/drone-olcumu/yozgat/sorgun/`;
  her parça ayrı sadeleşir ve kodlanır). Kökteki son kalıplar (`last`) zincirlenir: projenin türünde kayıt yoksa blok
  sayfası; adresi değişen kayıt 301 alır, blok sayfası türün kaydı olan adresi alamaz. Aktarım anahtarı kancası
  `ContentType::transferKey()` (varsayılan dilde adresi olmayan kayıtlar için); hedefe ait kalan alanlar
  `transferKeeps()` / `transferDefaults()` (ör. yayın durumu: canlıya taslak girer, canlıdaki durum değişmez).
  Çok parçalı rotanın kabuğu adını taşır (`_pages/tr/__entry-region/`): aynı kalıptaki blok sayfası kabuğunun üstüne
  yazılmaz; geliştirme sunucusu çok parçalı adresi tanır.
- **Aktarım (seçerek dışa aktarma, birleştirerek içe aktarma):** Sistem Ayarları › Yedekleme › Aktarım ve
  `kodmob:transfer units|export|plan|import`. Birimler: her içerik türü, blog, modül verisi (`BackupPart` `keys`),
  ayarlar (gizliler hariç), sayfa düzeni, SEO, yasal metinler, sayfa metinleri. İçe aktarma aynı anahtarlı kaydı günceller,
  yenisini ekler, dosyada olmayana dokunmaz; önce plan (eklenecek / güncellenecek / aynı / bu sitede daha yeni), sonra
  anlık yedek ve tek işlem. Görseller dosya adıyla, içerik bağları adresle taşınır. Yerelde hazırlanan içeriği canlıya
  taşımanın yolu (`docs/aktarim-raporu.md`).
- **Haber kaynakları (resmî modül `news`, blog'a takılı):** başka sitelerin haberleri bloga gelir.
  RSS / Atom ya da RSS'i olmayan site için sayfadan okuma (CSS seçicileri; Tarım ve Orman Bakanlığı hazır ayarı), saatte
  bir çekim ve "Şimdi çek", kopya denetimi, kategori kara listesi, gömülü paragraf temizliği, kapak görseli Medya'ya,
  kaynak başına tam metin ya da özet, yayın ya da taslak, önizleme, son çalışmalar (`docs/haberler-raporu.md`).
- **Projenin menüsü sadeleşir:** profilin `panel.js`'inde `MENU = { hide: [...], tabs: false }`. Gizlenen sayfa yan
  menüde ve sekmede durmaz, Tüm İşlemler'de, aramada ve adresinde kalır (ör. bir kez ayarlanan sayfalar);
  `tabs: false` bölüm sekmelerini kapatır (yalnızca üretim işi yapılan panel).
- **Şablonda `hasRoute('ad')`:** ana şablon blog rotası olmayan profilde de derlenir (önceden `url('blog')` hata
  veriyordu; RSS bağlantısı yalnızca blog varken).
- **Görevler (resmî modül `tasks`, başlangıçta açık):** atama, teslim tarihi, öncelik, etiket, yorum, bitince onay;
  panelde yeni **İş yönetimi** bölümü: Görevler (liste ve sürükle-bırak pano), Takvim, Onaylar; bildirim (atanan,
  onaylayan, yorum), menü rozetleri, panel araması, yedek. Projenin ek alanları `config/project.php` `task_fields`.
- **Yeni Genel bakış:** selamlama bandı (Yeni görev, İçerik ekle, Tüm işlemler), sayı kartları şeridi, içerik
  kısayolları, Görevlerim (işaretle), Yaklaşan teslimler, Onaylar, İçerik durumu (halka grafik), Hızlı taslak, Jarvis,
  Proje modülleri. Yan menü açılır gruplar (sayfalar rozetleriyle); üst çubukta Hızlı işlem.
- **Panel bileşenleri:** `kmChart` (halka, oran çubuğu, çubuk, çizgi/alan; ipucu, gösterge, açık/koyu renkler) ve
  `kmCalendar` (ay takvimi); modül sayfalarında da.
- **İçerik Güvenliği Politikası kaydı:** `Module::csp()` / `Csp::allow()` ile dış kaynak (harita altlığı vb.);
  politika tek yerden (`Core\Security\Csp`), render.php ve `.htaccess` eşitlenir, `kodmob:csp`.
- **Dosya ekleri (çekirdek):** her kayda PDF, çizim (DWG, DXF), ölçüm (NCN, CSV), KML, GPX, GeoJSON, ZIP…; izinli türler
  ve en büyük boyut Ayarlar › Dosyalar'da (betik ve sayfa türleri hiçbir zaman), dosyalar web kökünün dışında, indirme
  yetkiyle; panelde `kmAttachments` (sürükle-bırak). Görevlere bağlı (görev çekmecesinde Dosyalar).
- **Harita (resmî araç `maps`) ve konum altyapısı:** çatıda `geo` (ölçüm dosyası okuma, TUREF/ITRF96 TM, UTM, ED50
  dönüşümü, alan / uzunluk, NCN / CSV dışa verme) ve `kmMap` (Leaflet; ilk açılışta yüklenir); araç açılınca altlık
  ayarları (harita, uydu; CSP'ye kendiliğinden), İş yönetimi › Harita araçları: dosya aç, koordinat sorgula, haritaya
  tıkla, uzunluk / alan ölç; görevin ölçüm dosyası "Haritada göster" ile açılır.
- **Görev konumu:** `task_fields`'ta `'type' => 'location'` alanı ("enlem,boylam"; sunucu doğrular); görev formunda
  "Haritadan" seçilir, Harita araçlarında Görevler katmanı (durum renginde, gecikmiş kırmızı; `GET /admin/tasks/map`),
  `?gorev=<kimlik>` göreve yakınlaşır. Haritada ölçülen alan / çizgi göreve GeoJSON eki olarak eklenir. Yeni görev
  adresten dolu açılır: `?yeni=1&baslik=…&f_<ek alan>=…`.
- **Profilin site stili:** `src/profiles/<ad>/site.css` (varsa) sitenin stilinin en sonunda: renk / yazı belirteçlerini
  (`@theme`, koyu tema `@layer base`) ve profil bloklarının stilini taşır (vite.config.js `@profile-style`).
- **Yedek komutlarında kişisel parçalar:** `kodmob:export --personal` ve `kodmob:import --personal` (görevler,
  talepler, aboneler); seçeneksiz komut eskisi gibi atlar.
- **Jarvis dönem raporu** (`period_report`): "geçen ayın raporu" — işlemler, içerik, en çok görüntülenenler, önceki
  dönemle karşılaştırma; kişisel veri gitmez, işlemler kişinin göreceğiyle sınırlı.

**Değişti**
- Hesabım'ın kartları üye panelinin sayfalarına dağıldı; Mesajlar `account.sections` yuvası yerine kendi sayfası. Yuva Genel bakış'ta yaşar. Güvenlik denetimi iki adımlı doğrulamada "yalnızca yöneticiler"i uyarı sayar (panel yönetim ve personelin).
- Genel bakış › İçerik kartı türlere kısayol oldu ve sayıları tek sorguda alır (kayıtlar belleğe alınmaz).
- Sitenin stili panelin kaynaklarını taramaz (`@source not`): site CSS'i ~%9 küçük.
- İçerik türlerinin ikon alanı 15 ikon daha alır (`Fields::ICONS`: crosshair, ruler, camera, send, file-check, layout,
  pen-tool, shield-check, clipboard, truck, tree, home, cog, tag, star); listede olmayan ikon `layers`'a düşer.
- Kaydırınca belirme açılışta yerleşim okumaz ve `<html>`'e sınıf eklemez: gizleme ekran dışındaki öğeye tek tek
  (`.reveal.is-waiting`); açılıştaki uzun görev kısalır (PageSpeed TBT). `html.reveal-ready` kalktı.
- Logo bağlantısının erişilebilir adı görünen yazısı (ayrı `aria-label` yok; sesli komutla aynı ad).

**Düzeltildi**
- Sitede panel oturumu yokken alınan 401 (ör. Hesabım'da oturumu düşen üye) ziyaretçiyi panelin giriş ekranına gönderiyordu; artık hata çağırana döner (panel sayfaları ve panel oturumu aynı).
- Mobil menü açılınca kesik görünüyordu (header'ın bulanık arka planı `fixed` çekmeceyi header'ın kutusuna
  bağlıyordu): çekmece header'a göre konumlu, ekranın kalanını kaplar.
- WhatsApp düğmesinin yazı kontrastı yetersizdi (4.3:1; erişilebilirlik denetimi): koyu yeşil (6.4:1), alt satır
  soluk değil.
- Paketin OKUBENI.txt'si Hostinger klasörünü ve e-posta hesabını her projede kodmob.com yazıyordu: sitenin adresinden; eski siteden geçiş adımı genel (önce tam yedek).
- Güvenlik güncellemeleri: Laravel 12.73, Symfony 7.4.23 (composer audit temiz: e-posta başlığı enjeksiyonu, güvenilir vekil, yönlendirme ve HEAD isteği duyuruları).
- Haber kaynakları, haber kutusunun kendisi bağlantı olan liste sayfalarını (kart düzeni: `<a class="kart">…</a>`) okuyamıyordu.
- Resmî modüller (`kodmob-core/modules/*`: üyelik, mesajlar, bülten, görevler, haberler…) çatı paketine girmiyordu:
  `kodmob:upgrade` projelere bunların yenisini ve yeni modülleri getirmiyordu (`kodmob.json` `framework`'e eklendi).
  Yerel SQLite veritabanı pakete girmez.
- `kodmob:upgrade` git'teki her projede "kaydedilmemiş değişiklikler var" diyordu: kendi açtığı geçici paket klasörünü
  değişiklik sayıyordu (denetim artık paket açılmadan önce).
- Modül sayfalarında (Bülten, Sosyal…) ikonlar görünmüyordu: çalışma anı şablonundaki ikon başvuruları ikon dosyasına
  çevrilir.
- Resmî modüllerin panel / site şablonlarındaki ve profillerin panel sayfalarındaki Tailwind sınıfları üretilmiyordu
  (`@source "…/*/panel"` klasörle eşleşmez): desenler `/**` ile biter (test kilitli).
- `PersonalBackupTest` projenin kişisel olmayan yedek parçası (ör. filo) varken başarısız oluyordu: yalnızca kişisel
  parçalara bakar.
- Harita: noktalar içi boş halka görünüyordu (katman stili noktaya da uygulanıyordu); ölçerken bir katmanın nesnesine
  (parsel, nokta) tıklayınca nokta konmuyordu.

**Yükseltme**
- Yeni tablolar `member_orgs`, `member_org_members`, `member_org_invites` ve `push_subscriptions.kind` sütunu: kurulum adresi ya da `php artisan migrate`. Kurumlar varsayılan kapalı; var olan projelerde Hesabım aynı adreste, menülü açılır.
- Tabloları kurmak için kurulum adresi (`/api/v1/setup`) ya da `php artisan migrate` (görevler ve dosya ekleri tabloları).
- `storage/app/attachments` yazılabilir olmalı (dosya ekleri); sunucunun `upload_max_filesize` sınırı Ayarlar › Dosyalar'daki boyuttan küçük olmasın.

## 3.1.1 — 2026-10-26

**Değişti**
- Çalışma anı dosyaları (hata günlüğü, Keşfet kataloğunun kopyası, proje ikonunun boyları) git'e girmez.

## 3.1.0 — 2026-10-26

**Değişti**
- **Keşfet kataloğu ayrı depoda:** [kodmob/kodmob-explore](https://github.com/kodmob/kodmob-explore). Depoya araç
  eklenince CI paketler ve kataloğu üretir; Araç Pazarı › Keşfet kataloğu birkaç saatte bir okur (**Yenile** hemen),
  okunamazsa son kopya ya da çatıyla gelen. `kodmob:add <anahtar>` aynı kataloğu kullanır (sha256 denetlenir). Adres
  `KODMOB_MARKETPLACE_URL`. İlk paketler: `merhaba` (örnek), `netgsm` (NetGSM SMS).
- **SMS sağlayıcı kaydı:** `Core\Sms\SmsProvider` + `SmsProviders::register()`; Sistem Ayarları › SMS formu sağlayıcının
  alan tanımından çizilir. NetGSM çatıda kalır (yerleşik sağlayıcı); başka sağlayıcı (İleti Merkezi, Twilio…) araç paketi
  olarak eklenir. 3.0'ın NetGSM ayarları kendiliğinden yeni biçime taşınır.
- İç düzenleme: saklanmayan JSON yanıtı (`Controller::noStore`), sayfalı liste (`Core\Database\Paged`), şimdinin
  zamanı (`Clock::moment()` / `Clock::later()`), sipariş durumunun etiketi ve tonu, üyeyi silme, rotalarda dil süzgeci
  ve panelin sayfa düğmeleri tek yerde.
- E-posta: gönderen adı panelde ya da `.env`'de (`MAIL_FROM_NAME`) verilmemişse sitenin adı; talebe yanıtın konusu
  sitenin adıyla ("<site> · Talebiniz"). `.env.example`'da kodmob.com değerleri yerine örnek değerler.
- Klasör adları: `kodmob-api/` → **`kodmob-core/`**, `tv/` → **`kodmob-frontend/`**. Komutlar aynı, yalnızca klasör
  adı değişti (`cd kodmob-core && php artisan test`, `cd kodmob-frontend && npm test`). `kodmob:module`'ün ön yüz
  klasörü seçeneği `--tv` yerine `--frontend`. Canlı sunucunun düzeni değişmedi (Laravel klasörü zaten `kodmob-core/`).
- Panelin yan menüsü sadeleşti: yalnızca beş bölüm (Genel bakış, İçerik, Gelenler, Görünürlük, Ayarlar). Bölümün
  sayfaları içerik alanının üstünde sekme; adresler değişmedi. Rolün özel yan menüsü (Roller › Yan Menü) kalktı: herkes
  aynı bölümleri yetkisine göre görür. Kılavuz turu bölümleri anlatır.
- Ayarlar › Proje sekmeli: her grup üstte bir sekme (Kimlik, İletişim, Sosyal medya, Yasal, Talepler, Mağaza…);
  adres `?grup=magaza`, değişiklik olan sekmede nokta, Kaydet hepsini gönderir. Aramadan ya da Sıradaki adımlardan
  gelinince alanın sekmesi açılır ve alan vurgulanır. Ayar vurgusu yavaş sunucuda 10 sn'ye kadar alanı bekler.

**Eklendi**
- **Site üyeliği** (araç `members`, Araç Pazarı'ndan): ziyaretçi sitenin **Hesabım** sayfasında (`/hesap/`, `/en/account/`)
  üye olur, e-postasını doğrular, girer; bilgilerini ve şifresini değiştirir, siparişlerini görür, sipariş bildirimlerini
  açar, hesabını siler (KVKK). **Google ile giriş** isteğe bağlı (Proje Ayarları › Üyelik). Panelde Gelenler › **Üyeler**
  (arama, kapat / aç, sil). Oturum panelden ayrı, HttpOnly çerezde; kayıtta tuzak alan ve süre denetimi. Sipariş durumu
  değişince üyenin cihazlarına anlık bildirim.
- **Güvenlik:** sızmış şifre denetimi (Have I Been Pwned; yalnızca özetin ilk 5 hanesi gider, servis yoksa atlanır),
  **yeni cihaz uyarısı** e-postası, **zorunlu iki adımlı doğrulama** (kapalı / yöneticiler / herkes; açılana kadar
  yalnızca Profilim), Güvenlik sayfasında ve Sistem Sağlığı'nda **güvenlik puanı** (denetimden, 100 üzerinden).
- **Genel bakış kartları:** Genel bakış artık kartlardan (içerik, son değişenler, talepler, satış, son siparişler, bülten,
  bildirimler, son işlemlerim, domain taramaları). "Kartları düzenle": sürükle ya da oklarla sırala, küçük / orta / geniş,
  gizle ve geri ekle, varsayılana dön; düzen kişiye saklanır. Modüller kart ekler: `Module::widgets()` (sayılar, liste ya da
  özel şablon). Uçlar: `GET /admin/dashboard`, `PUT` / `DELETE /me/dashboard`.
- **Çok dilli panel:** Sistem Ayarları › **Panel dili**: panelin bütün metinleri ve sunucunun mesajları tek dosyada
  (`frontend-lang.json`) dışa aktarılır, doldurulan dosya içe aktarılınca dil kurulur; kişi dilini Profilim'den seçer.
  Sunucunun her mesajı kodlu (`message_code`; alan hataları `details.codes`); katalog `php artisan kodmob:messages`
  (`resources/messages.json`).
- **Web uygulaması (PWA) ve anlık bildirimler:** site ve panel telefona / bilgisayara uygulama olarak eklenir (dinamik
  manifest: ad, renk, ikon ayarlardan; panelin ayrı manifesti). Service worker çevrim dışı sayfası gösterir ve sürüm izli
  dosyaları saklar. Bildirimler sayfasında **"Bu cihazda aç"**: zildeki her bildirim panel kapalıyken de cihaza gelir
  (Web Push, ek kütüphanesiz; RFC 8291 / 8292). Sistem Sağlığı'nda "Anlık bildirim" kartı. Uçlar: `/push`,
  `/push/subscribe`, `/push/unsubscribe`, `/push/test`, `/manifest.webmanifest`, `/icon/{boy}.png`.
- Proje Ayarları › Kimlik › **Proje ikonu**: sekme simgesi, telefona eklenen uygulama ve bildirim ikonu; yüklenen
  görselden 32 / 180 / 192 / 512 ve maskable boyları üretilir.
- **Bildirimler sayfası** (`/panel/bildirimler`): kişinin bütün bildirimleri sayfa sayfa; Tümü / Okunmamış / Okunmuş
  ve türe göre süzgeç (adreste), tek tek ya da seçerek okundu / okunmadı say ve sil, okunmuşları temizle. Zilde
  "Tümünü gör", kullanıcı menüsünde "Bildirimler". Uçlar: `GET /notifications?page=…`, `POST /notifications/unread`,
  `POST /notifications/delete`.
- Site alt bilgisinde **"Bu proje Kodmob Core ile geliştirildi"** rozeti (telif yazısının yanında; TR / EN / DE).
  Profil `site.config.js` `builtWith: false` ile kapatır.
- Kullanım Kılavuzu › **Hız, önbellek ve ölçek** rehberi: sayfa önbelleği, görseller ve WebP, hızı ölçmek, yük testi,
  CDN, VPS, PostgreSQL ve Redis.
- Uçtan uca testlerde `--tools` kipi (başlangıç profili + Jarvis, Domain, SMS, Siteler); CI'de ayrı adım: açık depoda
  atlanan 7 senaryo artık koşuyor.
- Genel bakış › **Sıradaki adımlar**: siteyi yayına hazırlarken sırayla (kimlik ve logo, iletişim ve yasal bilgiler,
  ana sayfa, ilk içerikler, e-posta denemesi, otomatik yedek; Mağaza açıksa ödeme yöntemi). Her adım ilgili ekranı açar
  ve gerçek veriden kendiliğinden işaretlenir. Modüller adım ekler: `Module::steps()`.
- Talepler: yeni durum **Yanıtlandı** (Yeni → Okundu → Yanıtlandı); ayrıntıda talebin yolu ve "Yanıtladım" düğmesi,
  listede "Yanıtlandı say" ve sekmesi.
- Siparişler › ayrıntı: siparişin yolu (ödeme bekliyor → ödendi → hazırlanıyor → kargoda → tamamlandı); şimdiki adım
  vurgulu, iptal / iade kapanış olarak yazar.

**Yükseltme**
- Yeni tablolar `known_devices`, `members`, `member_sessions`, `member_tokens`: kurulum adresini bir kez açın.
- Yeni tablo `push_subscriptions`: kurulum adresini (`/api/v1/setup?token=…`) bir kez açın ya da `php artisan migrate`.
- `public/site.webmanifest` kalktı (manifest artık `/api/v1/manifest.webmanifest`); sunucuda kalan eski dosya zararsızdır.
- 3.0 ile başlamış projede güncellemeden önce klasörleri ve `kodmob.json` / `kodmob.lock.json`'daki yolları yeniden
  adlandırın: [07 Güncelleme](docs/gelistirici/07-guncelleme.md) "3.0'dan sonraki sürüme".

**Düzeltildi**
- Üyelik › Siparişlerim siparişi olan üyede hata veriyordu (eksik içe aktarma; statik analiz yakaladı, test eklendi).
- Panel: verisi geç gelen ya da kapanırken adresini yazan sayfa (Proje / Sistem Ayarları, SEO…), kişi başka sayfaya
  geçtiyse adres çubuğunu eski sayfaya geri alıyordu (yavaş sunucuda). Adres artık yalnızca aynı sayfadayken yazılır
  (`replaceUrl`, bütün sayfalar).
- Talepler listesinde "Okundu say" 409 hatası veriyordu (panelin durum adresi yalnızca arşivi biliyordu).
- Koyu temada beyaz düğme (`btn-white`; ör. Çağrı bandı, Öne çıkan projeler): beyaz zemin üstünde açık mavi yazı
  okunmuyordu; artık koyu zemin, açık yazı ve ince açık kenar, üzerine gelince zemin açılır.

## 3.0.0 — 2026-10-22

İlk açık kaynak sürüm (MIT): [github.com/kodmob/kodmob](https://github.com/kodmob/kodmob), geliştirici belgeleri
[kodmob.github.io/kodmob](https://kodmob.github.io/kodmob/). 2.5'ten bu yana Sayfa düzenleyici ve bloklar, Mağaza,
Rezervasyon ve Oteller, Bülten, yasal belgeler, Jarvis Operatör, sözleşme ve OpenAPI eklendi.

**Eklendi**
- Açık kaynak: `LICENSE` (MIT; "Kodmob" adı ve logosu lisansa dahil değil), `SECURITY.md` (açık GitHub'da özel
  bildirimle), `CONTRIBUTING.md`, geliştirici belgeleri sitesi (`docs/`, VitePress; GitHub Pages iş akışı
  `.github/workflows/docs.yml`), README baştan (Türkçe + İngilizce özet).
- Profilin kendi testleri: `kodmob-frontend/src/profiles/<ad>/tests/*.test.mjs` (`npm test` çalıştırır); başlangıç profilinde
  rota ve sözlük denetimi.
- Uçtan uca senaryolarda `requires(request, { types, modules })`: istediği içerik türü ya da modül derlemede yoksa
  senaryo nedeniyle atlanır (başlangıç profilinde portföy türü, SMS, Jarvis yok).
- Sayfa düzenleyici (`/panel/sayfa-duzenleyici`): sitenin gerçek sayfası önizlemede; blokları sürükle-bırak, yazıya
  çift tıklayıp yerinde yazma, cihaz genişlikleri, dil, gizle / çoğalt / taşı, sayfalar arası kopyala-yapıştır, geri al,
  taslak (kendiliğinden kaydedilir) ve Yayınla, bölge başına yayın geçmişi. Jarvis: bloğu isteğe göre yaz, diğer
  dillere çevir, sayfaya bölüm öner. Yetki `km_edit_layout` (Editör rolünde).
- Bloklar ve bölgeler: `kodmob-frontend/src/blocks/<ad>/`, şablonda `zone()`, profilin `site.config.js` `zones`'u; derleme
  `km-blocks.json`. Bloklar: Karşılama, Özellik kartları, Süreç adımları, Son yazılar, Çağrı bandı, Metin, Rakamlar,
  Logo şeridi, Müşteri yorumları, Sık sorulanlar, Güven rozetleri, Görsel ve metin; Mağaza: Öne çıkan ürünler / turlar;
  Animasyon: Kayan etiketler, Harf animasyonlu başlık. Belge: [docs/gelistirici/08-bloklar.md](docs/gelistirici/08-bloklar.md).
- Araç Pazarı › Keşfet'te bloklar (kategorileriyle) ve "Kitaplığa ekle".
- Tur ve otel sayfasının bölümleri bloklardan: "Kayıt sayfası" blokları (Bilgiler, Öne çıkanlar, Olanaklar, Program,
  Dahil olanlar, Sık sorulanlar; içerik kayıttan) Sayfa düzenleyicide sıralanır, gizlenir, başlıkları değişir.
  Blok tanımında `scope: entry`; şablon bölgeye ilk blokları verebilir (`zone(anahtar, etiket, [bloklar])`).
- Oteller (araç `hotels`, Rezervasyon'a takılı) ve gece birimi (`night`): giriş – çıkış, oda sayısı, yetişkin /
  çocuk; oda tipi × pansiyon fiyat matrisi (sadece oda, oda kahvaltı, yarım / tam pansiyon, her şey dahil), oda tipi
  başına adet ve toplam oda sayısı, en az gece, giriş / çıkış saati, olanaklar; sitede otel listesi ve sayfası
  (`hotelRoutes()`), yapısal veri `Hotel`. `kodmob:module … --bookable=night`.
- kodmob.com ana sayfası bloklardan: Görselli karşılama, Referans logoları, Öne çıkan projeler, Hizmet kartları,
  Neden biz (profilin blokları; `kodmob-frontend/src/profiles/kodmob/blocks/`) ve çatının Süreç adımları, Son yazılar, Çağrı
  bandı. Metinler'de değiştirilmiş ana sayfa metinleri bloklara taşınır (bloğun ilk halinde sözlük anahtarı).
  Çağrı bandına isteğe bağlı ikinci düğme.
- Blok sayfaları: Sayfa düzenleyicide **Yeni sayfa** ile yalnızca bloklardan oluşan sayfa (kampanya, etkinlik…);
  adres kökte (`/kampanya/`), taslak açılır, Yayınla ile yayına girer. Bağlantı alanlarında seçilebilir; site
  haritası, arama ve yedekte. İçerik türü `pages` (her projede).
- Rezervasyon profilleri: rezerve edilebilen her tür (`Bookable`) birimini seçer (kişi / gün / sabit fiyat) ve
  özelliklerini (paketler, grup, sezon, erken rezervasyon, kapasite, tarihler) ve sayfa bölümlerini (program, dahil /
  hariç, SSS…). Yeni rezervasyon kutusu: paket kartları, sayaçlar, grup kademeleri, özet; telefonda alttan açılan
  sayfa. `kodmob:module … --bookable=person|day|fixed`.
- Mağaza (commerce), Stripe, PayTR ve Rezervasyon modülleri.
- Yedekte kişisel kayıtlar: siparişler, ödemeler, kuponlar, rezervasyonlar, talepler ve bülten aboneleri (modül kancası
  `Module::backup()`). Otomatik yedekte ve geri yükleme öncesi anlık yedekte hep var; elle indirilen yedeğe "Kişisel
  kayıtları da ekle" ile girer; geri yüklemede ayrıca seçilir (seçilmezse sitedeki kayıtlar kalır). Kimlikler korunur
  (sipariş numarası aynı), siparişteki ürün geri yüklenen ürüne bağlanır.
- Uzak depoya giden yedek şifreli: yedek şifresiyle AES-256-GCM (`.zip.kmbak`; anahtar kurulumdan bağımsız). Yeni
  sunucuda dosya Yedekleme'den yüklenip (ya da otomatik yedek klasörüne konup) şifreyle geri yüklenir; otomatik yedeğin
  zip'i de Dosyadan geri yükle ile yüklenebilir.
- Niyetten içerik türü: `php artisan kodmob:module --intent=kurslar.intent.json` (alanlar ve amaç tek JSON
  dosyasında; yapay zekâ yazabilir). Örnek `docs/sablonlar/modul-niyeti.json`.
- Jarvis Operatör: Jarvis panel uçlarından üretilen araçlarla SEO durumunu, 404 ve kırık bağlantıları, içerik
  listesini, sistem ve çeviri sağlığını, yasal belgeleri okur; yönlendirme ekleme ve yazı çevirisi gibi işleri önerir,
  sohbette çıkan onay kartıyla onaylarsanız sizin adınıza ve yetkinizle yapar (İşlem Geçmişi'nde sizin adınızla).
  Kişisel veri (talepler, siparişler, aboneler) Jarvis'e gitmez.
- Çatının sözleşmesi ve OpenAPI: `php artisan kodmob:contracts` modülleri, uçları, yetkileri, ayarları, olayları ve
  zamanlanmış görevleri koddan `docs/contracts/`'a yazar; test depodakiyle karşılaştırır. OpenAPI 3.1 herkese açık
  değil: panelde Araç Pazarı › "API belgesi" (yalnızca ayar yetkisi olan). Bildirimsel istek şemaları
  (`Core\Http\Schema`): kullanıcı ve SEO yönlendirmesi uçları; aynı tanım doğrular ve belgeler.
- Yasal belgeler: gizlilik politikası, KVKK aydınlatma
  metni, çerez politikası ve kullanım koşulları her projede; modül açılınca kendi belgeleri gelir (Talepler: iletişim
  aydınlatma metni; Bülten: ticari ileti onayı; Mağaza: mesafeli satış sözleşmesi, ön bilgilendirme formu, teslimat,
  iade ve müşteri aydınlatma metni; Rezervasyon: rezervasyon koşulları) ve genel belgelerdeki bölümleri görünür.
  Türkçe, İngilizce, Almanca şablonlar; firma bilgileri ve modül değerleri (kargo ücreti, saklama süreleri, ödeme
  yöntemleri) ayarlardan. Adresler `/yasal/` altında (özet sayfası, yan menü, içindekiler); panelde Temel ›
  **Yasal belgeler**: dil başına özelleştir, şablona dön. Yetki `km_manage_legal`; Proje Ayarları › Yasal'a MERSİS,
  KEP, yetkili mahkeme. Modüller metne `Module::legal()` kancasıyla değer verir.
- Bülten (araç `newsletter`): sitede "Bülten aboneliği" bloğu ve
  Bülten sayfası (`/bulten/`); abonelik her zaman çift onaylı (onay e-postası, onayın tarihi ve IP özeti), her
  e-postada abonelikten çıkma bağlantısı ve tek tık çıkma (List-Unsubscribe). Panelde `/panel/bulten`: bülten yaz,
  kendine deneme gönder, onaylı abonelere (dile göre) gönder; saatlik sınırla parça parça, duraklat / devam et,
  e-posta hatasında kendiliğinden durur. Aboneler tablosu (CSV, ekle, kalıcı sil). Yetki `km_manage_newsletter`.
- Araç Pazarı › Keşfet'te **Projeye ekle**: çatının araçları (Mağaza, Rezervasyon, Oteller, Jarvis…) derlemeden ve
  profili değiştirmeden bu projeye eklenir; takıldığı araçlar birlikte gelir (Oteller → Mağaza, Rezervasyon).
  Kurulu sekmesinde **Projeden çıkar** (verisi silinmez; önce ona takılı olan çıkarılır). Kayıt projenin
  `storage/framework/modules.json`'ında (`added`), işlem geçmişinde `tools.installed`.

**Değişti**
- Çatının testleri projenin koduna bağlı değil: backend testleri kendi içerik türleriyle (`tests/Support/Portfolio`;
  `TestCase::CONTENT_TYPES`), ön yüz birim testleri test profiliyle (`kodmob-frontend/tests/fixtures/profile`; `KM_PROFILE_DIR`)
  çalışır. Projenin `app/Project`'i ve sitenin profili silinse de değişse de çatının testleri geçer.
- Yerel bilgisayara ve projeye özgü yapay zekâ notları `CLAUDE.local.md`'de (git dışı); `CLAUDE.md` genel.
- Başlangıç profilinin ana sayfası bloklardan (Sayfa düzenleyici'den değişir).
- Yasal sayfalar profilden çatıya geçti: `/gizlilik/`, `/cerezler/`, `/kvkk/` ve Mağaza'nın `/satis-sozlesmesi/`'i
  301 ile `/yasal/…` adreslerine gider. kodmob.com'un elle yazılmış metinleri yerine genel şablonlar (eski metinler
  git geçmişinde); panelde Metinler'deki `shop.terms.*` kalktı. Ödeme adımında sözleşme ve ön bilgilendirme formu ayrı
  bağlantı; iletişim ve brif formunun onay bağlantısı iletişim aydınlatma metnine.
- Çatının araçlarının site sayfaları (Mağaza, Sepet, Ödeme, Turlar, Oteller…) her profilin derlemesinde; araç
  kapalıyken 404 ve site haritası dışı. Profil aynı adlı rotayı kendisi yazdıysa onunki geçer; istemeyen profil
  `site.config.js`'te `toolPages: false`.
- Kökteki tek parçalı bilinmeyen adres (`/x/`) artık blok sayfası adayı: sitenin sayfaları ve eski adres
  yönlendirmeleri önce eşlenir, kayıt yoksa yine 404. Önizleme çerçevesinde özel imleç efekti kapalı.
- Yedek sayfa düzenini (bölgeler) de taşır.

**Düzeltildi**
- Roller ve İzinler: iki menü grubunun adı boş olduğundan sayfa listesinde konsol hatası (Alpine anahtar çakışması).
- Örnek araç paketi (test) çatının 3.x sürümüyle uyumlu.
- Sayfa düzenleyici panele dönüp yeniden açılınca "Sayfa açılıyor…"da kalıyordu (yenileyince düzeliyordu): kapanan
  görünümün bayrağı panelin kök bileşenine yazılıyordu. Aynı kalıp başka panel sayfalarında da (olay dinleyicileri)
  düzeltildi; birim testi bileşenlerde tanımsız özelliğe atamayı yakalar.
- Siteler: panel bu bilgisayardaysa yeni siteye "Yerel deneme adresi" (`anahtar.localhost`) eklenir, "Panele git"
  yerelde onu açar; açılmayacak alan adı (`deneme.127.0.0.1`) açıklamalı hatayla reddedilir.
- Sayfalar HTML'de `no-store` taşıyordu: geri / ileri önbelleği çalışmıyordu ve değişmeyen sayfa her seferinde
  baştan iniyordu. Artık `no-cache` + `Last-Modified` / `ETag` (304); panel saklanmaz. Açılışta sayan rakamlar
  ve kaydırınca belirme daha az yerleşim yaptırır.
- Paneldeki satırlarda (tur paketleri) para sütunu kuruş olarak görünüyordu; düzenleyip kaydetmek fiyatı 100 ile
  çarpıyordu. Satırların sütun adları artık her hücrenin üstünde.
- Sayfa düzenleyicinin sayfa seçicisi ve Yayınla menüsü sahnenin altında kalıyordu.
- Sayfa düzenleyici: seçim kalkarken konsolda "Cannot read properties of null (reading 'zone')" hatası.
- Bloktaki bağlantı projede kapalı aracın sayfasına (rotanın modülü) gitmiyor.
- Testler uygulama açılırken geçici depolamada: yerel sitenin araç ayarı (Araç Pazarı) testleri etkilemiyor.
- `kodmob:db-move` MySQL'de sunucudaki bütün veritabanlarını taramıyor (yalnızca kendi şeması); büyük MySQL
  sunucularında dakikalarca sürüyordu.
- Mağaza testleri sipariş numarasını kimlik 1 varsaymıyor (MySQL ve PostgreSQL).

**Yükseltme**
- Uzak depoya yedek gönderiliyorsa Sistem Ayarları › Yedekleme'de **yedek şifresi** girin (en az 12 karakter); girilene
  kadar uzak depoya yedek gönderilmez (Sistem Sağlığı uyarır). Şifreyi başka yerde saklayın.
- Site kökündeki `.htaccess` yenisiyle değiştirilmeli (önizleme başlıkları, `km-blocks.json` erişimi, HTML önbellek
  başlığı); kurulum
  adresi yeni tabloları (`page_layouts`, `page_layout_revisions`) kurar.

## 2.5.0 — 2026-10-20

Açık kaynak başlangıç çatısına geçiş: proje ile çatı ayrıldı, panel proje odaklı sadeleşti, araçlar paket oldu.

**Eklendi**
- Panel: üstte proje seçici; projeler arası tek oturumla geçiş (aynı e-postalı yönetici, 60 sn'lik tek kullanımlık anahtar).
- Panel: Proje Ayarları ve Sistem Ayarları (ayar tanımında `scope`); Tüm İşlemler üst barda.
- Araç Pazarı (`/panel/araclar`): araçlar her projede ayrı açılıp kapanır; Keşfet'te eklenebilecek araçlar ve topluluk kataloğu.
- Araç paketleri: `kodmob-core/extensions/<anahtar>/`, `kodmob:tool new | check | list`, `kodmob:add` (klasör, zip, katalog;
  sha256 denetimi). Belge: [docs/arac-paketi.md](docs/arac-paketi.md).
- Alt projeler e-posta, SMS ve yapay zekâ ayarını ana projeden kullanır.
- Proje klasörleri: `app/Project`, `config/project.php`, `routes/project.php`, `tests/Project`, profilin `panel.js`'i
  (projenin panel sayfaları ve içerik türleri). Çatı projenin sınıfını bilmez.
- Site profili klasörü (`kodmob-frontend/src/profiles/<ad>/`) ve sade başlangıç profili (`starter`: ana sayfa, blog, iletişim formu,
  yasal metinler, 404; tr + en).
- Kurulum ve güncelleme: `kodmob:install` (yeni projenin yerel kurulumu, SQLite), `kodmob.json`, `kodmob:pack`,
  `kodmob:lock`, `kodmob:upgrade` (yalnızca projede değişmemiş çatı dosyalarını yeniler).
- SEO > Yapay zekâ: yapay zekâ botlarının ziyaretleri, site denetimi, içerik hazırlık puanı.
- Site Sihirbazı: işletme bilgisinden yapay zekâ önerisiyle yeni alt site.
- Kullanım Kılavuzu (tur ve rehberler) ve Sistem Sağlığı (kartlar, hata kodları, Bildir); `kodmob:health`.
- Geliştirici belgeleri ([docs/gelistirici/](docs/gelistirici/README.md)) ve bu dosya.

**Değişti**
- Yan menü: Genel bakış, Temel (Blog, Talepler, Sayfalar ve Diller, SEO), Proje modülleri, Proje Ayarları, altta Sistem.
  Eski `/panel/ayarlar/…` adresleri yenisine açılır; kaydedilmiş rol menüleri değişmez.
- İsteğe bağlı modüller sitenin profilinden seçilir (`profile.modules`); domain arama Jarvis'ten ayrı modül; SMS ve
  çok proje isteğe bağlı.
- Yerel geliştirme MAMP'sız: SQLite ve PHP'nin kendi sunucusu.
- İstek sınırları yol başına sayılır.

**Kaldırıldı**
- WordPress REST hata kodları (ön yüz `errors.js`).

**Yükseltme**
- İki zip'i her zamanki yerlerine açın; kurulum adresini bir kez açın: yeni tablolar (`seo_ai_hits`, `handoff_tokens`)
  ana ve alt projelerde oluşur.

## 2.4.0 — 2026-10-18

**Eklendi**
- Ayarlar > Kimlik: site adı, logo (yazı ya da görsel), ana renk, koyu bant rengi (`/api/v1/theme.css`).
- Ayarlar > Yapay zekâ: Claude, OpenAI, Gemini (eski Jarvis anahtarı kendiliğinden taşınır).
- Diğer İşlemler sayfası ve kişiye özel Hızlı İşlemler; üst barda panel araması (Ctrl+K).
- Çok site: tek kurulumdan alt siteler (alan adıyla seçilir, ayrı veritabanı ve depolama), `kodmob:site`, site başına
  zamanlanmış görevler, `kodmob:site export`.
- SQLite, MySQL / MariaDB ve PostgreSQL desteği; `kodmob:db-move`.
- Mimari kural testleri (ArchitectureTest), statik analiz (Larastan), CLAUDE.md / AGENTS.md.

**Yükseltme**
- `public_html/.htaccess` yeni haliyle yüklenmeli (`_sites` kuralı); kurulum adresi yeni sütunları kurar.

## 2.3.0 — 2026-10-16

**Eklendi**
- Arka plan işleri ve SMTP (Ayarlar > E-posta, Arka plan), iki adımlı doğrulama, HttpOnly çerezli oturum yenileme.
- Otomatik ve uzak (S3) yedek, SMS (NetGSM), kullanıcılara SMS ve e-posta.
- İçerik türü kaydı ve `kodmob:module` üreticisi; uçtan uca testler (Playwright) ve CI.

## 2.2.1 — 2026-10-16

**Düzeltildi**
- Panel düzenleyicisi tabloları düzleştiriyordu.

## 2.2.0 — 2026-10-16

**Eklendi**
- Çoklu dil: Türkçe öneksiz adresler (eski `/tr/…` 301), içerik çevirileri (dil başına yayın, blog çeviri grupları,
  Jarvis ile çeviri), adresi değişen kayıt 301, silinen 410, yol gösteren 404, kırık bağlantı denetimi, Çoklu Dil sayfası.

## 2.1.0 — 2026-10-15

**Değişti**
- Panel adreslerinde `#` yok (`/panel/projeler/12`); eski bağlantılar kendiliğinden çevrilir. Dil kaydı tablosu.

## 2.0.0 — 2026-10-15

İlk Laravel sürümü (WordPress'ten geçiş): roller ve yetkiler, işlem geçmişi, oturumlar, güvenlik, SEO modülü
(robots.txt panelden), Jarvis ve domain arama, dfGrid tabloları, canlı bildirimler.
