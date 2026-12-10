# Kodmob — Build ve Yayın

Sürüm: **3.0.0** (1.x WordPress; 2.0 Laravel API + çok kullanıcılı panel + SEO; 2.1 #'sız panel adresleri + dil kaydı; 2.2 çoklu dil: öneksiz Türkçe adresler, içerik çevirileri, kapsamlı 404, Çoklu Dil sayfası; 2.3 iskelet: site profili, panel kod bölme, ikon dosyası, arka plan işleri + SMTP, uçtan uca testler, modül üretici, iki adımlı doğrulama, çerezli oturum, liste SSR, otomatik/uzak yedek, SMS (NetGSM); 2.4 çok site (alt siteler, Siteler sayfası, kodmob:site), SQLite/MySQL/PostgreSQL ve kodmob:db-move, yapay zekâ sağlayıcıları (Claude, OpenAI, Gemini), Diğer İşlemler ve panel araması, site kimliği ve renkler (theme.css), kural testi ve Larastan; 2.5 açık kaynak başlangıç çatısı: proje / çatı ayrımı, Araç Pazarı, araç paketleri; 3.0 ilk açık kaynak sürüm: Sayfa düzenleyici, Mağaza, Rezervasyon, Bülten, yasal belgeler, Jarvis Operatör). Sürümlerin ayrıntısı: [CHANGELOG](../CHANGELOG.md).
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

Betik sırasıyla şunları yapar: sürümleri karşılaştırır (`kodmob-frontend/package.json` ile `kodmob-core/config/kodmob.php` aynı olmalı), eksikse bağımlılıkları kurar, `php artisan test` ve `npm test` (tv) çalıştırır, içerikli pakette `php artisan kodmob:links` ile çoklu dil ve bağlantı sağlığını denetler (Çoklu Dil > Sağlık ile aynı liste; hata varsa durur), ardından `tv` içinde `npm run release` ile paketi üretir. Test geçmezse paket üretilmez.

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

Yönetim adresleri sitenin varsayılan dilinden (6.0): Türkçe sitede `/yonetim/…` Türkçe adlarla (ör. `/yonetim/projeler/12`), diğerlerinde `/manage/…` İngilizce adlarla (`/manage/projects/12`); kişinin arayüz dili adresi değiştirmez. 5.x'in `/panel/…` adresleri 301 ile yenisine gider. Tek kaynak `kodmob-frontend/src/panel/routes.js`. Yeni panel sayfası: rota tablosuna bir satır, `kodmob-core/tests/fixtures/panel-urls.json`'a bir örnek.

Site adresleri: varsayılan dil (Türkçe) öneksiz (`/projeler/x/`), diğerleri önekli (`/en/projects/x/`). Önekler profilin `locales.js`'i, bölüm adları `routes.config.js` (`kodmob-frontend/src/profiles/<ad>/`). Adres değişirse build eski adresi profilin `i18n/url-history.json`'u'a yazar ve site onu 301 ile yeniye yönlendirir (bu dosya git'e girmeli). Yerelde dil kaydı `npm run deploy:local` ile (ya da `php artisan kodmob:i18n`) build'e eşitlenir.

## Dizin yapısı

```text
kodmob/                         tek git deposu (dal: main; eski iki deponun geçmişi alt klasörlerde)
├── build.mjs · build.cmd       tek komutla paket
├── docs/                       build.md (bu dosya), dikkat.md (açık riskler), raporlar
├── .github/workflows/ci.yml    CI: backend + ön yüz + uçtan uca
│
├── kodmob-core/                 Laravel 12 API → canlıda kodmob-core/
│   ├── app/
│   │   ├── Core/               çekirdek: Database (TableRepository, Row), Content (içerik türü altyapısı),
│   │   │                       Security (yetkiler, roller), Activity (işlem kaydı), Settings, Setup, Http
│   │   ├── Modules/            her modül kendi rotası, servisi ve ayarlarıyla
│   │   │   ├── Auth            giriş (JWT), cihaz oturumları, profil
│   │   │   ├── Users           çoklu kullanıcı, roller ve izinler
│   │   │   ├── Projects · Blog · Services · References   içerik türleri
│   │   │   ├── Content         sayfa metinleri, teklif ayarları, yedek / geri yükleme
│   │   │   ├── Media           görseller (WebP varyantları)
│   │   │   ├── Briefs          siteden gelen talepler
│   │   │   ├── History         tüm işlemler (etkinlik kaydı)
│   │   │   ├── Records         silinenler ve geri alma
│   │   │   ├── Notifications · Live   bildirimler, canlı nabız (pulse)
│   │   │   ├── Jarvis          yapay zekâ asistanı ve taramalar
│   │   │   ├── Security        WAF, IP engeli, kilitlenmeler, güvenlik olayları
│   │   │   ├── Seo             meta, analiz, schema, sitemap, robots, llms.txt,
│   │   │   │                   yönlendirmeler, 404 izleme, IndexNow (tamamen kapatılabilir)
│   │   │   ├── Site            sayfa render'ı (render.php + Renderer), sitemap
│   │   │   └── System          ayarlar, sistem durumu
│   │   └── Providers/
│   ├── config/kodmob.php       uygulama ayarları + sürüm ('version')
│   ├── database/migrations/    tablolar (kurulum adresi çalıştırır)
│   ├── public/                 index.php (API), render.php (sayfalar, Laravel'siz hızlı katman)
│   ├── dev/router.php          yerel php -S yönlendirici (.htaccess karşılığı)
│   ├── routes/api.php          /v1/... uç noktaları
│   └── tests/                  Feature + Unit testleri
│
├── kodmob-frontend/                         ön yüz: Vite + Alpine 3 + Tailwind 4
│   ├── src/
│   │   ├── i18n/               sözlükler (tr/en/de.json), locales.js (önekler), url-history.json (eski adresler)
│   │   ├── pages/              site sayfaları (home, projects, blog, …) + panel/ + _ui/ (bileşen vitrini)
│   │   ├── panel/              panel mantığı: routes.js (adresler), meta.js (menü/yetki), api.js, sayfa başına modül
│   │   ├── ui/                 ortak bileşenler: grid/ (kmGrid), records/, confirm, toast, sheet, …
│   │   ├── shell/ · layouts/   site başlığı, alt bilgi, ikonlar, temel şablon
│   │   ├── stores/ · services/ Alpine store'ları, http/auth/config
│   │   ├── domain/ · features/ biçimlendirme, durumlar, teklif hesaplayıcı, brif sihirbazı
│   │   ├── i18n/ · legal/      tr/en/de çeviriler, yasal metinler
│   │   └── styles/             tokens, components, panel/
│   ├── public/                 .htaccess, assets
│   ├── vite/ · vite.config.js  çok sayfalı derleme, dil sayfaları, site-urls.js (adres kuralları)
│   ├── tests/                  node --test (npm test)
│   └── scripts/                deploy-local · serve-local · package-release
│
├── .local/                     yerel test sitesi (canlı yerleşimin aynısı; git'e girmez)
│   ├── public_html/            deploy:local çıktısı (_pages/ kabuklar, panel/, assets/) + media/
│   └── kodmob-core → ../kodmob-core   (junction)
│
├── release/                    build çıktısı (<profil>-<sürüm>-canli.zip, KURULUM.txt, ilk-kurulum/.env; git'e girmez)
├── mockup/                     tasarım görselleri (git'e girmez)
└── .agents/ · .claude/         yapay zekâ aracı yetenekleri (projeye dahil değil, git'e girmez)
```
