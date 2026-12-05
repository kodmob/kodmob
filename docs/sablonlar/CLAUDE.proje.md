# <Proje adı> — yapay zekâ ve geliştirici rehberi

<!-- Kodmob ile başlayan projenin CLAUDE.md şablonu (docs/sablonlar/CLAUDE.proje.md). Kök klasöre CLAUDE.md
     olarak kopyalayın, <…> yerlerini doldurun; AGENTS.md "kurallar CLAUDE.md'de" diye buraya yönlendirir. -->

Bu dosya her oturumda okunur. Proje Kodmob çatısı üzerinde kurulu; çatının belgeleri `docs/gelistirici/` (hangi iş
hangi kayıtla: `docs/gelistirici/10-kayitlar.md`), bilinen sınırlar `docs/dikkat.md`, araç paketleri
`docs/arac-paketi.md`.

## Hızlı işler

| İstek | Yapılan |
|---|---|
| "Çalıştır", "localhost'ta aç" | `cd kodmob-frontend && npm start` (port `kodmob-frontend/profile.js` `LOCAL_PORT`; açıksa adresi yazar) |
| Testler | `cd kodmob-core && php artisan test` · `cd kodmob-frontend && npm test` |
| Çatı dosyaları kurulu sürümden ayrılmış mı | `node kodmob-frontend/scripts/framework-check.mjs` |

## Proje

<Ne yapıyor, kimin için, canlı adres, barındırma (paylaşımlı hosting / VPS).>

| Klasör | İçerik |
|---|---|
| `kodmob-frontend/src/profiles/<ad>/` | sitenin profili: `site.config.js`, `routes.config.js`, `locales.js`, `i18n/`, `pages/`, `shell/`, `panel.js` |
| `kodmob-core/app/Project/` | projenin içerik türleri ve modülleri (`App\Project`) |
| `kodmob-core/config/project.php` | kayıtlar: `content_types`, `modules` |
| `kodmob-core/routes/project.php` | projenin uçları (`/api/v1/…`) |
| `kodmob-core/tests/Project/` | projenin testleri |
| `kodmob-core/extensions/` | kurulu araç paketleri (`kodmob:add`) |

Çatının dosyaları (`app/Core`, `app/Modules`, `kodmob-frontend/src`'nin geri kalanı) yalnızca `kodmob:upgrade` ile
yenilenir; commit kancası elle değişikliği durdurur. Gerekirse kanca / kayıt kullanın, projeye özgü dosyayı
`kodmob.json` `project` listesine alın, projenin npm / composer paketini kökteki `kodmob.project.json`'a yazın
(`node kodmob-frontend/scripts/project-deps.mjs apply`). Her projeye gereken değişiklik çatıya istenir, sürümle gelir.

## Komutlar

```
cd kodmob-core && php artisan test          # backend
cd kodmob-core && vendor/bin/pint           # PHP biçimi
cd kodmob-frontend && npm test                          # ön yüz
cd kodmob-frontend && npm run test:db                   # SQLite + MySQL + PostgreSQL
cd kodmob-frontend && npm run e2e                       # uçtan uca
cd kodmob-frontend && npm start                         # yerel site (port profile.js LOCAL_PORT)
cd kodmob-core && php artisan kodmob:module <ad> --label=… --singular=…   # içerik türü
cd kodmob-core && php artisan kodmob:upgrade --from=<zip|depo> --dry-run   # çatı güncellemesi
node build.mjs --bump minor                # canlı paket
```

## Kurallar (çatıdan)

- Yeni şey çoğunlukla bir kayda bir satırdır: modül kancaları (`settings`, `capabilities`, `events`, `schedule`,
  `health`, `search`, `boot`), içerik türü `kodmob:module`, panel sayfası profilin `panel.js` `PAGES`'i.
- Her panel ucu `cap:` ile korunur; yazma rotasının adı modülün `events()`'inde; herkese açık uç gerekçeyle.
- Hata `ValidationException::fields()` / `DomainException` (Türkçe ileti + kod); gizli değer `Secret::seal()`.
- Veritabanı: SQLite, MySQL, PostgreSQL; migration'lar taşınabilir; canlıdaki tabloya değişiklik yeni migration'la.
- Çok proje: yol için `storage_path()`, `Paths::…`; istek içi statik önbellek `Sites::forgetMemory()`'ye.
- Site sayfası: şablonda panelden değişen metin `tx()`, sabit `t()`; CSP satır içi stil ve betiğe kapalı.
- Testler kodla birlikte; hata düzeltmesinde önce hatayı yakalayan test.

## Projeye özel kurallar

<Marka, dil, içerik kuralları; dış servisler; dokunulmaması gerekenler; gizli değerlerin yeri (yanıtlara ve
belgelere yazılmaz).>
