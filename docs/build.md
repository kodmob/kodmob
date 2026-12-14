# Build ve yayın paketi

Bir projenin canlı paketini üretmek, canlıya yüklemek ve yerel geliştirme: komutlar ve çıktılar. Sürüm geçmişi:
[CHANGELOG](../CHANGELOG.md); adım adım ilk yayın: [Rehber › Yayına al](rehber/yayina-alma.md).

## Gerekenler

| Araç | Not |
|---|---|
| Node.js 20+ | `kodmob-frontend/` ön yüz derlemesi |
| PHP 8.4 | Varsayılan `C:/MAMP/bin/php/php8.4.1/php.exe`; başka yer için `KM_PHP` |
| Composer | Varsayılan `C:/ProgramData/ComposerSetup/bin/composer.phar`; başka yer için `KM_COMPOSER` |
| Yerel MySQL | Paketle içerik gidecekse `kodmob-core/.env` veritabanı açık olmalı (MAMP) |

## Paket almak

Kök dizinde:

```bash
node build.mjs                  # testler + ön yüz + Laravel + yereldeki içerik
node build.mjs --no-content     # içeriksiz (canlı sitenin güncellemesi)
node build.mjs --bump minor     # önce sürümü yükselt: major | minor | patch
node build.mjs --skip-tests     # testleri atla
node build.mjs --ignore-links   # bağlantı denetimindeki hatalarda durma (eski adı --ignore-health)
```

Windows'ta aynısı: `build`, `build --no-content` … (build.cmd)

> Arama motorları: `kodmob-frontend/.env.production` içinde `SITE_INDEXABLE=false` iken bütün sayfalar `noindex` olur ve robots.txt her şeyi kapatır. Yayına çıkarken `true` yapıp yeniden build alın.

Betik sırasıyla şunları yapar: sürümleri karşılaştırır (`kodmob-frontend/package.json` ile `kodmob-core/config/kodmob.php` aynı olmalı), eksikse bağımlılıkları kurar, `php artisan test` ve `npm test` çalıştırır, içerikli pakette `php artisan kodmob:links` ile çoklu dil ve bağlantı sağlığını denetler (Çoklu Dil > Sağlık ile aynı liste; hata varsa durur), ardından `kodmob-frontend`'de `npm run release` ile paketi üretir. Test geçmezse paket üretilmez.

## Çıktı (`release/`)

| Dosya | Nereye |
|---|---|
| `<profil>-<sürüm>-canli.zip` | Hostingdeki alan adı klasörüne (`domains/<alan>/`) **tek seferde** açılır: içi `public_html/`, `kodmob-core/` (Laravel + vendor), `KURULUM.txt` |
| `ilk-kurulum/.env` | Yalnızca ilk kurulumda `kodmob-core/.env` olur. Gizli: zip'e girmez; silmeyin, paylaşmayın |
| `public_html/`, `kodmob-core/`, `KURULUM.txt` | Zip'in klasör hali (FTP ile yükleyenler için) |

Zip'te `.env`, canlının `storage/`'ı ve `public_html/media/` yoktur: güncellemede üzerine yazılmaz. İki yarıya aynı
derleme kimliği yazılır (`kodmob-core/km-build.json`, `public_html/km-manifest.json` `build`: ürün, sürüm, commit,
commit'lenmemiş değişiklik var mı, tarih). `release/.km-release` ve `release/ilk-kurulum/` korunur, gerisi her
build'de yeniden üretilir. Çatı deposunda `release/kodmob-<sürüm>.zip` ayrı şeydir: ürünlerin yükseltme paketi
(`kodmob:pack`).

## Canlıya yükleme (özet)

1. Zip'i alan adının klasörüne açın (üzerine yazarak). `.env`, `storage/` ve `public_html/media/` korunur.
2. İlk kurulumda `ilk-kurulum/.env` dosyasını `kodmob-core/.env` olarak koyup DB bilgilerini doldurun, kurulum
   adresini açın: `https://alanadi/api/v1/setup?token=<.env'deki SETUP_TOKEN>`.
3. Güncellemede: SSH varsa `kodmob-core` içinde `php artisan kodmob:deploy` (tablolar, alt projeler, SEO ve dil
   yapılandırması, sayfa önbelleği; sonra denetim). SSH yoksa kurulum adresini bir kez açın.
4. Denetim: `php artisan kodmob:deploy --check` (sunucu, `.env`, paketin iki yarısı aynı mı, tablolar, yazma izinleri,
   cron; hata varsa çıkış kodu 1, `--json` izleme için) ya da panelde Sistem Sağlığı › Kurulum.
5. Kontrol: `/`, `/yonetim/` (İngilizce varsayılan dilli sitede `/manage/`), `/api/v1/site`.

## Yerel geliştirme

```bash
cd kodmob-frontend
npm run dev            # Vite (yalnızca ön yüz)
npm run deploy:local   # derleyip .local/public_html'e dağıtır
npm run serve:local    # http://127.0.0.1:8090 (php -S + kodmob-core/dev/router.php)

cd kodmob-core
php artisan test       # backend testleri
vendor/bin/pint        # kod biçimi

cd kodmob-frontend
npm test               # panel rota tablosu (PHP ile ortak vektörler) ve elle yazılmış bağlantı denetimi
```

Yönetim adresleri sitenin varsayılan dilinden: Türkçe sitede `/yonetim/…` Türkçe adlarla (ör. `/yonetim/projeler/12`), diğerlerinde `/manage/…` İngilizce adlarla (`/manage/projects/12`); kişinin arayüz dili adresi değiştirmez. Eski `/panel/…` adresleri 301 ile yenisine gider. Tek kaynak `kodmob-frontend/src/panel/routes.js`. Yeni panel sayfası: rota tablosuna bir satır, `kodmob-core/tests/fixtures/panel-urls.json`'a bir örnek.

Site adresleri: varsayılan dil (Türkçe) öneksiz (`/projeler/x/`), diğerleri önekli (`/en/projects/x/`). Önekler profilin `locales.js`'i, bölüm adları `routes.config.js` (`kodmob-frontend/src/profiles/<ad>/`). Adres değişirse build eski adresi profilin `i18n/url-history.json`'u'a yazar ve site onu 301 ile yeniye yönlendirir (bu dosya git'e girmeli). Yerelde dil kaydı `npm run deploy:local` ile (ya da `php artisan kodmob:i18n`) build'e eşitlenir.

## Dizin yapısı

```text
<proje>/
├── build.mjs · build.cmd       tek komutla canlı paketi
├── kodmob.json · kodmob.lock.json   çatının dosya listesi ve projede kurulu sürüm (kodmob:upgrade)
├── CLAUDE.md · AGENTS.md       yapay zekâ araçları için kurallar
├── docs/                       rehberler, başvuru, bilinen sınırlar (dikkat.md), bu dosya
├── .github/workflows/          CI: backend + ön yüz + uçtan uca; belgeler sitesi
│
├── kodmob-core/                Laravel 12 API → canlıda kodmob-core/
│   ├── app/Core/               çatının çekirdeği: kayıtlar ve kancalar (Hooks), Database, Content, Security,
│   │                           Settings, Sites (çok proje), Extensions (paketler), Health, Http (şema, mesajlar)…
│   ├── app/Modules/<Ad>/       çatının modülleri, her biri kodmob-tool.json + modül sınıfıyla (Keşfet sayfasında listesi)
│   ├── app/Project/            projenin kodu (güncelleme dokunmaz); kayıtları config/project.php
│   ├── extensions/<anahtar>/   kurulu araç paketleri (Keşfet'ten ya da zip'ten; güncelleme dokunmaz)
│   ├── config/kodmob.php       uygulama ayarları + sürüm ('version')
│   ├── database/migrations/    tablolar (kurulum adresi ya da kodmob:deploy çalıştırır)
│   ├── public/                 index.php (API), render.php (sayfalar, Laravel'siz hızlı katman)
│   ├── routes/                 api.php (/v1/…), project.php (projenin uçları)
│   └── tests/                  Feature + Unit; projenin testleri tests/Project
│
├── kodmob-frontend/            Vite 7 + Alpine 3 + Tailwind 4 + Nunjucks
│   ├── src/profiles/<ad>/      projenin sitesi: site.config.js, routes.config.js, locales.js, sözlükler, sayfalar,
│   │                           blokları, panel.js (projenin panel sayfaları); güncelleme dokunmaz
│   ├── src/pages/              çatının sayfaları: site kabukları, panel/ (yönetim), app/
│   ├── src/panel/ · src/app/ · src/shell/   yönetim, app ve ikisinin ortak kabuğu
│   ├── src/auth/               giriş, kayıt, şifre sayfaları
│   ├── src/blocks/             çatının sayfa blokları (block.json + block.html)
│   ├── src/ui/ · src/sdk/      ortak bileşenler (kmGrid, takvim, grafik…), site ve panel SDK'sı
│   ├── src/legal/ · src/i18n/  yasal belge şablonları, çatının sözlükleri
│   ├── sites/<anahtar>/        alt sitenin kendi derleme katmanı (isteğe bağlı)
│   ├── vite/ · vite.config.js  çok sayfalı derleme, dil sayfaları, adres kuralları
│   ├── scripts/                new, start-local, deploy-local, serve-local, package-release, test…
│   ├── e2e/                    uçtan uca senaryolar (Playwright)
│   └── tests/                  node --test (npm test)
│
├── mobile/ · desktop/          mobil uygulama (Capacitor) ve masaüstü programı kabukları
├── .local/                     yerel site (canlı yerleşimin aynısı; git'e girmez)
└── release/                    build çıktısı (<profil>-<sürüm>-canli.zip, KURULUM.txt, ilk-kurulum/.env; git'e girmez)
```
