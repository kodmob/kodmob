# 01 Kurulum

::: tip Adım adım mı arıyorsun?
Bu sayfa başvurudur (bütün seçenekler). İşi baştan sona bitiren rehberler: [İlk proje](../rehber/ilk-proje.md) ·
[Mobil uygulama](../rehber/mobil-uygulama.md) · [Masaüstü programı](../rehber/masaustu-programi.md).
:::

## Gerekenler

- **PHP 8.4** (8.2 ve üstü çalışır): `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `curl`, `fileinfo`, `gd`.
  MySQL / PostgreSQL için `pdo_mysql` / `pdo_pgsql`.
- **Composer**, **Node.js 20+** (npm).
- Yerelde veritabanı SQLite dosyasıdır: MAMP, Apache ya da MySQL gerekmez.
- PHP PATH'te değilse betikler `KM_PHP` ortam değişkenine bakar (Windows: `set KM_PHP=C:\php\php.exe`).

## Yeni proje

**Sihirbazla (önerilen):** klonladıktan sonra tek komut; gereksinimleri denetler, iki soru sorar, gerisini kurar.

```bash
git clone https://github.com/kodmob/kodmob.git benim-projem && cd benim-projem
cd kodmob-frontend && npm run new          # Windows: kök dizinde new.cmd'ye çift tıklayın
npm start                                  # bağımlılıkları kurar, deploy:local + serve:local
```

1. **Nerede çalışacak?** Web (hosting) · Masaüstü (çevrim dışı Windows programı) · İkisi de. Web hedefinde ayrıca:
   **Mobil uygulama da olsun mu?** (Android + iOS, [Mobil uygulama](#mobil-uygulama)).
2. **Ne tür uygulama?** Başlangıç tarifi (`kodmob-core/resources/recipes/*.json`; liste `npm run new -- --recipes`
   ya da `php artisan kodmob:recipes`):

| Tarif | Açılan modüller | Ayrıca |
|---|---|---|
| `corporate` | blog, briefs, tasks | başlangıç profiliyle aynı |
| `ecommerce` | commerce, newsletter, blog, briefs | |
| `office` | tasks, briefs | sık panel |
| `reservation` | commerce, booking, hotels, blog, briefs | |
| `mini` | briefs | isteğe bağlı her şey kapalı; gerekeni sonra Araç Pazarı'ndan açın |

Tarif yalnızca **yeni** profile yazılır (`site.config.js`: `profile.modules`, `panel.density`); sonrası projenin
dosyasıdır. Masaüstü hedefi her tarife eklenir: profile `desktop: { name, appId, port, icon }` ve sık panel yazılır,
`desktop/icon.svg` üretilir ([Masaüstü](#masaustu-programi)). Soru sormadan:

```bash
npm run new -- --profile=benim-ofisim --recipe=office --target=desktop --name="Benim Ofisim" --yes
```

Tarif eklemek: `resources/recipes/<anahtar>.json` (`key`, `label`, `description`, `order`, `modules`, isteğe bağlı
`panel.density`, `desktop_note`); `php artisan kodmob:recipes` modüllerin çatıda olduğunu ve bağımlılıklarını
(`requires`) denetler.

**Elle (adım adım):**

```bash
cd kodmob-core && composer install
php artisan kodmob:install --profile=benim-sitem [--recipe=ecommerce --target=web --name="Benim Sitem"]
cd ../kodmob-frontend && npm ci && npm run deploy:local && npm run serve:local
```

`kodmob:install` şunları yapar: `.env` (yoksa) ve anahtarlar (`APP_KEY`, `JWT_SECRET`), SQLite dosyası, tablolar,
ilk yönetici (sorar; `--admin`, `--email`, `--password`), başlangıç profilinin kopyası
`kodmob-frontend/src/profiles/benim-sitem/` ve onu etkin yapma (`kodmob-frontend/profile.js`). Var olan `.env`'e dokunmaz (`--local` ile yerel
değerleri yazar). Yönetici bilgisi verilmezse geliştiricinin kişisel yerel ayarından gelir: `~/.kodmob/yerel.json`
(Windows `%USERPROFILE%\.kodmob\yerel.json`; başka yer `KODMOB_YEREL`) `{ "admin": "…", "email": "…", "password": "…" }`;
bir kez yazılır, her projede aynı yerel yönetici kurulur, hiçbir projenin içinde değildir, depoya girmez. Buradaki
şifre kısa olabilir (en az 4 karakter; yalnızca bu bilgisayarın yerel kurulumları); komut satırındaki `--password` en az
10 karakter ister. O da yoksa şifre rastgele üretilir ve gösterilmez.

**Şifresiz giriş:** `php artisan kodmob:login` paneli tarayıcıda oturum açık açar (tek kullanımlık, 2 dakika geçerli
bağlantı; canlıda kapalı). `--print` bağlantıyı yazar, `--ttl=<sn>` süreyi değiştirir. Ayarı komut satırından yazmak:
`php artisan kodmob:setting <anahtar> <değer>` (paneldeki doğrulamayla).

**Aynı ağdaki cihazlardan (telefon, tablet):** `KM_HOST=0.0.0.0 npm run serve:local` (Windows PowerShell'de önce
`$env:KM_HOST = '0.0.0.0'`). Başlangıçta `ağdan: http://192.168.x.x:8090/` adresleri yazılır. Windows ilk açılışta
Node için güvenlik duvarı izni sorar. Ağdaki herkes siteyi ve giriş sayfasını görür, bağlantı HTTP'dir (şifre
ağda şifresiz gider): yalnızca güvenilen ağda kullanın. IP adresinde geçiş anahtarı ve anlık bildirim çalışmaz (güvenli
bağlam ister).

Sonra:

- Site: http://127.0.0.1:8090/ · Yönetim: http://127.0.0.1:8090/yonetim/ (İngilizce varsayılan dilli sitede /manage/)
- İlk düzenlenecek dosya: `kodmob-frontend/src/profiles/benim-sitem/site.config.js` (adres, açık modüller, kurum bilgisi);
  metinler `i18n/tr.json`, sayfalar `pages/` ([04 Sayfalar](04-sayfalar.md)).
- Panelde Proje Ayarları > Kimlik: site adı, logo, renkler (derleme gerekmez).

## Yerel site nasıl çalışır

`npm run deploy:local` canlıdaki yerleşimin aynısını `.local/` altında kurar:

```
.local/public_html/    derlenmiş site ve panel (kodmob-frontend/dist) + api/ (Laravel giriş dosyaları) + media/
.local/kodmob-core     → kodmob-core klasörüne bağlantı (PHP değişikliği hemen geçer)
```

Her seferinde ön yüzü derler (`--no-build` ile atlar), tabloları günceller (ana ve alt projeler) ve dil kaydını
derlemeyle eşitler. `npm run serve:local` PHP'nin kendi sunucusunu açar (port projenin `profile.js` `LOCAL_PORT`'u, yoksa 8090; geçici olarak `KM_PORT`). Ön yüzde anlık
yenileme için `npm run dev` (5173; `/api` istekleri 8090'a gider).

## Testler

```bash
cd kodmob-core && php artisan test          # backend (SQLite, bellek içi)
cd kodmob-core && vendor/bin/pint           # PHP biçimi
cd kodmob-core && vendor/bin/phpstan analyse --memory-limit=1G   # statik analiz: app/, routes/, extensions/ (seviye 6)
cd kodmob-frontend && npm test                          # ön yüz birim testleri
cd kodmob-frontend && npm run lint                      # JS denetimi (ESLint, önerilen kurallar)
cd kodmob-frontend && npm run test:db                   # backend üç veritabanında (PostgreSQL kendiliğinden kurulur)
cd kodmob-frontend && npm run test:db -- sqlite pgsql   # yerelde MySQL yoksa
cd kodmob-frontend && npm run e2e                       # uçtan uca (kurulu Chrome; ayrı .e2e/ ortamı, ~7 dk)
cd kodmob-frontend && npm run e2e -- --starter          # başlangıç profiliyle (sonra npm run build:dev)
cd kodmob-frontend && npm run e2e -- --shop | --tools   # başlangıç profili + Mağaza / Jarvis, Domain, SMS, Siteler açık
```

Uçtan uca testler kendi veritabanını ve rastgele şifreli `e2e` yöneticisini kurar; yerel sitenize dokunmaz.
Çatının senaryoları deneme profiliyle koşar: her koşuda başlangıç profilinden üretilir (`e2e/portfoy-profil.mjs` →
`e2e/.e2e/profil`, git dışı) ve üstüne deneme türlerinin (Projeler, Hizmetler, Referanslar; sunucuda
`tests/Support/Portfolio`) liste ve kayıt sayfaları eklenir (`e2e/portfoy/`). İçerik düzenleyici, sıralama, arama,
kayıt sayfası, 404 ve 301 senaryoları böylece bir projenin türlerine bağlı kalmaz. Başlangıç profilinin kendi senaryosu
(`starter.spec`) `--starter` ile koşar.
Projede `npm run e2e` iki geçiştir: önce çatının senaryoları (`e2e/specs/`) başvuru kurulumunda (deneme profili,
projenin yapılandırması yok; açık depodaki kurulum), sonra projenin kendi senaryoları (`src/profiles/<ad>/e2e/`)
projenin derlemesiyle. Projenin senaryosu `e2e/specs/`'e değil profiline yazılır (`e2e/specs/` çatınındır, güncelleme yeniler).
Çatının senaryoları kurulu paketlerden Kodmob'un ücretsiz olanlarıyla (Talepler, Bülten, Üyelik…) ve örnek paketle
(`merhaba`) koşar (`.e2e/extensions`); paketi kurulu olmayan senaryo atlanır (`requires(request, { packages: […] })`,
`e2e/helpers.js`).
Erişilebilirlik (`a11y.spec`, axe-core, WCAG 2.1 A ve AA): sitenin ana sayfası, giriş, yönetimin ve app'in Genel
bakış'ı; bütün bulgular `.e2e/a11y.json`'da, kritik ve ciddi bulgu testi düşürür (`npm run e2e -- --no-build a11y`).
Testler kodla birlikte yazılır: hata düzeltmesinde önce hatayı yakalayan test.

## Windows notları

- Klasör bağlantıları junction'dır (yönetici izni gerekmez).
- Git Bash'te heredoc içindeki ters eğik çizgi (PHP ad alanı) bozulabilir: PHP dosyasını düzenleyiciyle yazın.
- `*.localhost` adları (alt projeler: `demo.localhost:8090`) Chrome'da kendiliğinden bilgisayarın kendisine gider.

## Masaüstü programı

Her proje Windows'a kurulan, internetsiz çalışan bir program olarak paketlenebilir (Electron + taşınabilir PHP 8.4 +
SQLite; ayrıntı ). Profilin `site.config.js`'inde
`desktop: { name, appId, port, icon }` olmalı: yeni projede sihirbazın Masaüstü hedefi, var olan projede
`npm run new` menüsü ya da `npm run new -- --add=desktop` yazar. Adım adım: [Rehber › Masaüstü programı](../rehber/masaustu-programi.md).

```bash
cd kodmob-frontend
npm run desktop           # desktop/build/ hazırlanır (PHP ilk seferde indirilir, sha256 denetlenir), pencerede açılır
npm run desktop:test      # gerçek pencerede uçtan uca: ilk kurulum sihirbazı → panel → kapanışta yedek → yeniden açılış
npm run desktop:pack     # desktop/dist/<ad>-kurulum-<sürüm>.exe
```

- Veri kullanıcının klasöründe (`%APPDATA%\<ad>`): veritabanı, medya, günlük, otomatik yedekler (günlük ve kapanışta,
  son 30). Programı güncellemek ya da kaldırmak veriyi silmez. Dosya menüsü: yedek al, yedekten geri yükle.
- İlk açılışta kurulum sihirbazı: işletmenin adı ve yönetici hesabı.
- Projenin kancası: profilin `desktop/proje.mjs`'i (varsa) `baslat({ app, pencere, veri, env, ayar, log })` (ör. lisans).
  Projenin kendi uçtan uca adımları: profilin `desktop/test.mjs`'i `export default async ({ pencere, adim, shot, assert }) => …`.

## Mobil uygulama

Canlı siteyi açan Android ve iOS uygulaması (Capacitor WebView kabuğu, `mobile/`). Simge,
açılış ekranı, isteğe bağlı tanıtım ekranları, anlık bildirim (FCM; Kodmob'un `Core\Push\Fcm`'i ve site SDK'sı
`push.subscribe()`, `@capacitor-firebase/messaging`), paylaşım, uygulama içi değerlendirme, App Links / Universal Links.

- **Gerekenler:** Node.js 22+, Android için Java 21 ve Android SDK (Android Studio), iOS için macOS + Xcode + CocoaPods.
- **Profilde** (`src/profiles/<ad>/mobile/`; çatı güncellemesi dokunmaz): `app.config.json` (kimlik, adres, sürüm,
  renkler, izinler; biçim `mobile/app.config.example.json`), `logo.svg` ya da `resources/common/marka/logo.png` +
  `logo-yazi.png`, tanıtım görselleri `resources/common/onboarding/`, Firebase dosyaları
  `resources/android/google-services.json` ve `resources/ios/GoogleService-Info.plist` (depoya girmez), elle yönetilen
  yerel dosyalar `native/` (dosyada `km:elle-yonetilir` işareti; her kurulumda kopyalanır).
- Yeni projede sihirbazın "Mobil uygulama da olsun mu?" sorusu (ya da `kodmob:install … --mobile`), var olan projede
  `npm run new` menüsü ya da `npm run new -- --add=mobile` (`php artisan kodmob:target mobile`) profile bunları yazar;
  var olan ayar ezilmez. Adım adım: [Rehber › Mobil uygulama](../rehber/mobil-uygulama.md).

```bash
cd kodmob-frontend
npm run mobile                  # ilk kurulum: bağımlılıklar, mobile/android ve mobile/ios sıfırdan, simge ve açılış
npm run mobile:android          # hata ayıklama APK'sı → mobile/dist/
npm run mobile:sign             # bir kez: Play imza anahtarı (mobile/release-key.jks; YEDEKLEYİN, depoya girmez)
npm run mobile:android:pack    # mağaza: AAB + APK
npm run mobile:ios:pack        # yalnızca macOS
npm run mobile:setup           # profil değişince (sürüm, renk, izin, logo)
npm run mobile:open -- android    # Android Studio (ios: Xcode)
```

- `mobile/android`, `mobile/ios`, görseller ve çıktılar üretilir, depoya girmez; her şey profilden yeniden kurulur.
- Sürüm: `app.config.json` `version` ve `versionCode` (iOS `ios.buildNumber`); her mağaza yüklemesinde artırın.
- **App Links / Universal Links** (sitenin bağlantıları tarayıcı yerine uygulamada açılır): site derlemesi
  (`npm run build`, `deploy:local`, `release`) profilin `mobile/app.config.json`'undan `/.well-known/assetlinks.json`
  ve `/.well-known/apple-app-site-association`'ı kendisi üretir; site yüklenince yayımlanır, elle bir şey konmaz.
  - Android: `android.certFingerprints` dolu olmalı. `npm run mobile:sign` yükleme anahtarınınkini kendiliğinden ekler;
    Play'den dağıtımda (Play App Signing) Play Console › Uygulama bütünlüğü › Uygulama imzalama anahtarı sertifikası
    SHA-256'sını da listeye ekleyip siteyi yeniden derleyin (yoksa Play'den kurulan uygulamada bağlantılar tarayıcıda açılır).
  - iOS: `ios.teamId` dolu olmalı (Apple Developer › Membership). Dosya uzantısızdır; `.htaccess` JSON olarak verir.
  - Derleme, sitenin adresi `navigation.allowedDomains`'de yoksa uyarır. Kendi dosyanız varsa profilin
    `mobile/well-known/` klasörüne koyun (üretileni ezer). Uygulama yönetimin (`/yonetim/`, `/manage/`, eski `/panel/`) ve `/api/` adreslerini kendine çekmez.
  - Doğrulama: `https://<alan>/.well-known/assetlinks.json` açılmalı; Android'de
    `adb shell pm get-app-links <appId>` → `verified`.
- **Bildirime dokunma:** Kodmob'un FCM gönderimi `click_action` = `kodmob.BILDIRIM_AC` yollar
  (`Core\Push\Fcm::CLICK_ACTION`); kabuk bu eylemi ana ekrana yazar. Tanıtım ekranları açıkken de bildirimin adresi
  (`data.url`) kaybolmaz.
- Bilinen sınırlar: AdMob eklentisi pakette her zaman var (kimlik boşsa Google'ın test kimliği yazılır; mağazada
  "reklam içerir" beyanını kontrol edin). Bu sürümden önce derlenmiş bir uygulamada `kodmob.BILDIRIM_AC` eylemi
  olmadığından bildirime dokunmak uygulamayı açmaz: yeniden derleyip yayımlayın.
  iOS: Capacitor 8.5+ projesi sahne tabanlıdır (SceneDelegate); yapılandırıcının AppDelegate şablonu bu yüzden atlanır.
  Site açılır ve npm eklentileri (bildirim, paylaşım) kendiliğinden kaydolur, ama elle yazılmış yerel eklentiler
  (ör. AppBilling) ve iOS bildirimi macOS + Xcode ile doğrulanmadı; gerekirse profilin `native/ios/` klasörüne kendi
  AppDelegate / SceneDelegate / MainViewController dosyalarınızı (`km:elle-yonetilir` işaretiyle) koyun.
- Ayrıntı: [mobile/docs/README.md](../../mobile/docs/README.md), mağaza kontrol listesi
  [mobile/docs/checklist.md](../../mobile/docs/checklist.md), imza [mobile/docs/signature.md](../../mobile/docs/signature.md).

## Sık kullanılan npm komutları

| Komut | Ne yapar |
|---|---|
| `npm run new` | yeni klasörde proje sihirbazı; kurulu projede durum ve menü (mobil / masaüstü ekle) |
| `npm start` | eksik bağımlılığı kurar (npm, composer), `deploy:local` + `serve:local`; site zaten açıksa adresini yazar |
| `npm run artisan -- <komut>` | `php artisan` doğru PHP ile (`KM_PHP`) |
| `npm run check` | ön yüz testleri + backend testleri + `kodmob:health` |
| `npm run desktop` · `desktop:test` · `desktop:pack` | masaüstü programı |
| `npm run mobile` · `mobile:android` · `mobile:android:pack` · `mobile:ios:pack` · `mobile:setup` · `mobile:sign` · `mobile:open` | mobil uygulama |

Belgelerdeki komut adları testle denetlenir (`kodmob-frontend/tests/docs-commands.test.mjs`): olmayan ya da eskimiş
ad yazılırsa `npm test` düşer.
