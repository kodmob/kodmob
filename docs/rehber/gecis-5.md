# 4.x'ten 5.0'a geç

**Sonunda:** projen Kodmob 5.0'da. Senin dosyaların (profil, `app/Project`, kendi paketlerin) ve verin yerinde,
Kodmob'un paketleri 5.0 sürümlerinde; testler geçiyor, canlı site yeni sürümle açılıyor.

5.0 kırıcı bir sürümdür: eski düzen için köprü yoktur. Projeye yeni kurulum gibi geçer: çatının dosyaları tamamen
5.0'ınkiyle değişir, senin dosyaların ve veritabanın olduğu gibi kalır, aradaki farkı aşağıdaki adımlar kapatır.
Neyin neden değiştiği: [CHANGELOG](../../CHANGELOG.md) 5.0.0 (**Yükseltme** başlığı bu rehberin kaynağıdır).

| 5.0'da | Projede ne demek |
|---|---|
| Mağaza, Rezervasyon, Oteller, Domain arama, Teklif hesaplayıcı çatıdan çıktı, Keşfet paketi oldu | Kullanıyorsan paketi kurarsın (2. adım); adresler, tablolar, yetkiler aynı |
| Modül kancaları arayüzle (`App\Core\Hooks`) | Projenin modül sınıfları ve kendi paketlerin bir komutla çevrilir (3. adım) |
| Kodmob'un paketleri yalnızca 5.x'te çalışır | Kurulu paketler 5.0 sürümüne güncellenir (2. adım); 4.x sürümü 5.0'da yüklenmez |
| `app/Modules`'taki her klasör tanımlı bir modül | Eski sürümden kalan modül klasörü siteyi durdurur: canlıda eski kod silinip kurulur (7. adım) |

## Gerekenler

- [ ] Proje 4.x'te ve kilidi var (`kodmob.lock.json`). 4.13'ten eskiyse aradaki sürümlerin **Yükseltme** notları da
      geçerli ([CHANGELOG](../../CHANGELOG.md)).
- [ ] Projede **kaydedilmemiş değişiklik yok**; varsa commit et ya da `git stash -u`.
- [ ] Canlının yedeği: panelde Sistem Ayarları › Yedekleme'den tam yedek ve veritabanının dökümü (hostingin
      phpMyAdmin'i). Geri dönüş bunlarla.
- [ ] 5.0'ın paketi `kodmob-5.0.0.zip` (ya da Kodmob'un deposu, `v5.0.0` etiketi).

## Adımlar

**1. Çatıyı ayrı bir dalda 5.0'a al**

```bash
git switch -c kodmob-5
cd kodmob-core
php artisan kodmob:upgrade --from=../../kodmob-5.0.0.zip --dry-run
php artisan kodmob:upgrade --from=../../kodmob-5.0.0.zip
```

Çıktının anlamı [Çatıyı güncelle](guncelleme.md)'deki gibidir. 5.0'da farklı olanlar:

- `delete` satırları çok: çatıdan pakete geçen modüllerin dosyaları (`app/Modules/Commerce`, `Booking`, `Hotels`,
  `vite/commerce-routes.js`, `features/estimator.js`…) silinir.
- `conflict` (`.kodmob-new`): 5.0'ın dosyasını al. Çatının dosyasında yaptığın değişiklik 5.0'a taşınmaz; gerekiyorsa
  kancayla ya da projenin dosyasında yeniden yap.
- `orphan`: `app/Modules/<Ad>/` altındaysa **sil**. Tanımı olmayan modül klasörü açılışı durdurur.

**2. Kodmob'un paketlerini 5.0 sürümüne al**

Kurulu her Kodmob paketi (`kodmob-core/extensions/`, yazarı Kodmob) güncellenir; 4.x sürümünün uyum aralığı `<5`
olduğu için 5.0'da yüklenmez. Paket başına bir komut (örnekte Talepler):

```bash
php artisan kodmob:add briefs --update
```

Çatıdan çıkan modülü kullanıyorsan (profilin `site.config.js` `modules` listesinde ya da `.env` `KODMOB_MODULES`'ta
anahtarı varsa) paketini kur. Anahtar aynı kalır:

| Modül | Paket |
|---|---|
| Mağaza | `php artisan kodmob:add commerce` (Stripe ya da PayTR kullanıyorsan onlar da, 5.0 sürümleriyle) |
| Rezervasyon | `php artisan kodmob:add booking` (Mağaza'ya takılı) |
| Oteller | `php artisan kodmob:add hotels` (Rezervasyon'a takılı) |
| Domain arama | `php artisan kodmob:add domains` |
| Teklif hesaplayıcı | `php artisan kodmob:add estimate` |

Kayıtlı ürün, sipariş, kupon, rezervasyon ve teklif fiyatları olduğu gibi okunur (tablolar ve migration adları aynı).
Domain taramaları taşınmaz (zaten 24 saatlik önbellekti); eski `jarvis_jobs` ve `jarvis_domains` tabloları
kullanılmaz, istersen silebilirsin.

**3. Projenin modüllerini ve kendi paketlerini çevir**

Modül sınıfı her kancasını bir arayüzle bildirir (`settings()` → `ProvidesSettings`, `boot()` → `Boots`…). Komut
yöntemlere bakıp `implements` ve `use` satırlarını ekler; yöntemlere dokunmaz:

```bash
cd ..
node kodmob-frontend/scripts/hook-interfaces.mjs kodmob-core/app/Project kodmob-core/extensions/<kendi-paketin> --check
node kodmob-frontend/scripts/hook-interfaces.mjs kodmob-core/app/Project kodmob-core/extensions/<kendi-paketin>
```

Birden çok sınıflı dosyayı yazar ve atlar: onu elle çevir (eşleme `App\Core\Module::HOOKS`). Kendi paketinin
`kodmob-tool.json`'unda uyum aralığı `"kodmob": ">=5.0 <6"` olur, sürümü ana sürümle artar (ör. `1.2.0` → `2.0.0`).
Paketin `schemas()` eşlemesi artık okunmaz (sözleşmeye yalnızca çatının ve projenin modülleri girer); kaldırabilirsin.

**4. Profili ve projenin kodunu düzelt**

| Nerede | Ne değişir |
|---|---|
| Profilin `routes.config.js`'i | `import { bookingRoutes, commerceRoutes, hotelRoutes } from '../../../vite/commerce-routes.js'` ve `...commerceRoutes(…)`, `...bookingRoutes(…)`, `...hotelRoutes(…)` satırları silinir (başlangıç profilinden kurulan her projede vardır). Rotalar paketlerin |
| Profilin iletişim sayfası (4.12 ve öncesinden gelen proje) | `pages/contact/main.js`'te `import { contactForm } from '@/features/contact-form.js'` ve `components: { contactForm }` silinir (kalmadıysa `startPage();`): form Talepler paketinden yuvayla gelir (`<!--km:slot contact.form-->`). Atlanırsa `npm test` "profillerin içe aktarmaları" testinde durur |
| Teklif hesaplayıcı sayfası | `@/features/estimator.js` ya da `estimate-config.js`'e dayanan sayfa kalkar; paketin sayfası (`/teklif-hesapla/`) ya da Sayfa düzenleyicideki **Teklif hesaplayıcı** bloğu kullanılır. Seçenek adlarını Sayfa metinleri'nde değiştirdiysen blokta yeniden yaz. Profilin rotasını da sil: şablondaki `url('estimate')` paketin sayfasına gider (5.0.1). Hesabı okuyan kendi formun varsa oturum belleğinin anahtarı `km_estimate`; seçilen tür `type` alanında |
| Rezervasyonlu türün sayfası | `pages/shop/_booking-box.njk` ve `_booking-sections.njk` yerine `<!--km:slot booking.box-->`, `<!--km:slot booking.sections-->` |
| PHP: Mağaza sınıfları | `App\Modules\Commerce\…` → `Kodmob\Commerce\…` (`Kodmob\Booking`, `Kodmob\Hotels`) |
| PHP: panel adresi | `PanelUrl::to('orders')` → `'commerce-orders'`, `coupons` → `commerce-coupons`, `bookings` → `booking` |
| PHP: modül kaydı | `Modules::OPTIONAL` / `CORE` → `Modules::bundled()` / `core()`; `$m['label']` → `$m->label` (`ModuleDescriptor`); `App\Modules\System\SmsController` → `App\Modules\Sms\…` |
| PHP: kancayı çağıran kod | `Modules::instances()` üstünde `->overview()` gibi çağrı → `Modules::with(ProvidesOverview::class)` |
| SMS ayarını yazan kod | `PUT /v1/system/sms` gövdesi sağlayıcı başına (`values: { <sağlayıcı>: {…} }`) |
| Üyelik bağlantıları | `?kip=telefon` gerekmez (telefon varsayılan); e-posta formu `?kip=giris` |
| Profil blokları | Değişmez. Yeni blokta kural: çatı bloğunun işini yapan blok yazılmaz, çatı bloğuna görünüm seçeneği eklenir ([Bloğun yeri](../gelistirici/08-bloklar.md#blogun-yeri)) |

**5. Kur, üret, dene**

```bash
cd kodmob-core
composer install
php artisan migrate
php artisan kodmob:messages && php artisan kodmob:contracts
php artisan test
cd ../kodmob-frontend && npm ci && npm test && npm run e2e && npm run start
```

`kodmob:contracts` sözleşmeyi değiştirir: projenin modüllerinin istek şemaları (`schemas()`) artık OpenAPI'ye girer.

**6. Birleştir:** `git switch main && git merge kodmob-5`

**7. Canlıya: eski kodu silip kur**

Zip'i eskisinin üzerine açma: 4.x'ten kalan dosyalar (`app/Modules/Commerce/`…) 5.0'da açılışı durdurur.

1. `node build.mjs --no-content` ile paketi üret.
2. Sunucuda **yalnızca bunlar kalsın**: `kodmob-core/.env`, `kodmob-core/storage/`, `public_html/media/`. Geri
   kalanını (`kodmob-core`'un diğer klasörleri, `public_html`'in diğer dosyaları) sil.
3. Zip'i aç; SSH varsa `kodmob-core` içinde `php artisan kodmob:deploy`, yoksa kurulum adresini bir kez aç
   ([Yayına al](yayina-alma.md#yeni-surumu-yuklemek)).

## Oldu mu?

- `kodmob.lock.json` → `"version": "5.0.0"`; `git status`'ta `.kodmob-new` yok.
- `php artisan test` ve `npm test` geçiyor; `node kodmob-frontend/scripts/hook-interfaces.mjs kodmob-core/app/Project --check`
  "0 dosyada eksik arayüz" diyor.
- Panelde Araç Pazarı › Kurulu'da sorunlu paket yok; kullandığın Mağaza, Rezervasyon, Domain arama menüde.
- Canlıda site ve panel açılıyor, siparişler ve içerik yerinde.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| "Çatının modülünün tanımı yok ya da bozuk: app/Modules/…/kodmob-tool.json" | 4.x'ten kalan modül klasörü (canlıda üzerine açılan zip, yerelde `orphan`). Klasörü sil. İçi boş kalmış klasör (ör. eski `app/Modules/License/`, yalnızca boş alt klasörleri olan `Briefs/`) 5.0.1'e kadar da durdurur; sonraki sürüm onu atlar. |
| Araç Pazarı: "Kodmob 5.0 öncesi modül: settings() için ProvidesSettings … arayüzü eksik" | Kodmob'un paketiyse `kodmob:add <anahtar> --update`; kendi paketinse 3. adım. |
| Araç Pazarı: "Çatının 5.0.0 sürümüyle uyumsuz (paket: >=4.11 <5)"; paketin testleri "sınıf bulunamadı" | 4.x sürümü: `kodmob:add <anahtar> --update`; kendi paketinse `kodmob-tool.json`'da `">=5.0 <6"` (3. adım). |
| `ArchitectureTest`: "… arayüzü eksik" | Projenin modül sınıfı: 3. adımdaki komut. |
| Derleme `vite/commerce-routes.js`'i bulamıyor | Profilin `routes.config.js`'inden o satırlar (4. adım). |
| Derleme "[i18n] tanımsız rota: estimate" diyor | Profil kendi sayfasını bıraktı, şablon paketin sayfasına bağlanıyor: çatı 5.0.1 ya da sonrası gerekir (`url()` paketin rotasını 5.0.1'den beri bulur). |
| Mağaza ya da Rezervasyon sayfası 404 | Paket kurulu değil ya da kapalı: 2. adım, Araç Pazarı › Kurulu. |
| `/panel/jarvis/domain-arama` açılmıyor | Yeni adres `/panel/domain-arama` (paket kurulu olmalı). |
| `ContractsTest` düşüyor | `php artisan kodmob:contracts` ve commit. |

## Sonra / Ayrıntı

Sonraki sürümler yine [Çatıyı güncelle](guncelleme.md) ile. Modül arayüzleri: [Başvuru › Modül](../gelistirici/03-modul.md);
paket yazımı: [arac-paketi.md](../arac-paketi.md).
