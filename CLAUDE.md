# Kodmob — yapay zekâ ve geliştirici rehberi

Bu dosya her oturumda okunur (Claude Code; diğer araçlar için `AGENTS.md` buraya bakar): kısa kurallar ve nereye
bakılacağı. Ayrıntı: hangi iş hangi kayıtla [docs/gelistirici/10-kayitlar.md](docs/gelistirici/10-kayitlar.md),
kavramlar `docs/gelistirici/`, geçmiş `CHANGELOG.md` ve (varsa) `docs/*-raporu.md`, açık riskler `docs/dikkat.md`.
Bu bilgisayara ya da projeye özgü notlar (git dışı): `CLAUDE.local.md`. Biten rapor `done-` önekiyle, geçerliliğini
yitiren `old-` önekiyle kapatılır: ikisi de yalnızca geçmiş için okunur.

## Hızlı işler (rapor okumadan, git'e dokunmadan)

| İstek | Yapılan |
|---|---|
| "Çalıştır", "localhost'ta aç", "ayağa kaldır" | `cd kodmob-frontend && npm start`: bağımlılık eksikse kurar, derler, `.local/`'e dağıtır, sunucuyu açar ve adresi yazar. Port projenin `kodmob-frontend/profile.js` `LOCAL_PORT`'u. Zaten açıksa adresi yazıp çıkar. Durursa yazdığı nedeni kullanıcıya ilet. Commit'lenmemiş dosya, dal ya da eski iş bu isteğin konusu değildir. |
| Sunucu açıkken yeniden derle | `cd kodmob-frontend && npm run deploy:local` |
| Testler | `cd kodmob-core && php artisan test` · `cd kodmob-frontend && npm test` |
| Çatı dosyaları kurulu sürümden ayrılmış mı | `node kodmob-frontend/scripts/framework-check.mjs` |

**Çatının sahibi bu depodur** (kökte `.kodmob-source`). Çatıyı kullanan projelerde çatı dosyaları yalnızca
`kodmob:upgrade` ile değişir; commit kancası (`.githooks/pre-commit`) elle değişikliği durdurur. Projeye gereken çatı
değişikliği burada yapılır ve sürümle gider ([Güncelle › Çatı koruması](docs/rehber/guncelleme.md#çatı-koruması)).

## Proje

Kodmob: kurumsal site ve çok kullanıcılı yönetim paneli çatısı (AGPL-3.0 + ek izinler: LICENSE-EXCEPTION.md;
mobile/ MIT); yeni projenin başlangıcıdır. Barındırma varsayımı: paylaşımlı hosting, sunucuda derleme yok, SSH
olmayabilir (`/api/v1/setup?token=…` kurulum adresi tabloları kurar).


| Klasör | İçerik |
|---|---|
| `kodmob-core/` | Laravel 12, PHP 8.4: API, sayfa üretimi (render.php), panel uçları, komutlar |
| `kodmob-frontend/` | Vite 7 + Alpine 3 + Tailwind 4 + Nunjucks: site sayfa kabukları ve yönetim paneli |
| `kodmob-frontend/sites/<anahtar>/` | Çok site: alt sitenin kendi derleme katmanı (README orada) |
| `docs/` | Rehber (`rehber/`), başvuru (`gelistirici/`), raporlar, `dikkat.md`, `build.md` |
| `build.mjs` | Kökten tek komutla canlı paketi (`node build.mjs`) |
| `release/` | Paketler; **git dışı**, `release/ilk-kurulum/.env` canlının gizli anahtarlarını taşır: okunmaz, paylaşılmaz |

## Komutlar

```
cd kodmob-core && php artisan test          # backend (SQLite bellek içi)
cd kodmob-core && vendor/bin/pint           # PHP biçimi (CI --test ile denetler)
cd kodmob-core && vendor/bin/phpstan analyse --memory-limit=1G   # statik analiz (Larastan; eski uyarı listesi boş kalır)
cd kodmob-frontend && npm test                          # ön yüz birim testleri
cd kodmob-frontend && npm run lint                      # JS denetimi (ESLint; CI ve sürüm aracı da çalıştırır)
cd kodmob-frontend && npm run test:db                   # backend: SQLite + MySQL + PostgreSQL
cd kodmob-frontend && npm run e2e                       # uçtan uca (Playwright, .e2e/ ayrı ortam, ~6 dk; --starter, --shop | --tools)
cd kodmob-frontend && npm start                         # yerel site (port profile.js LOCAL_PORT; KM_HOST=0.0.0.0 aynı ağa açar)
cd kodmob-frontend && npm run new        # tek giriş: yeni klasörde proje sihirbazı; kurulu projede durum ve menü (--add=mobile|desktop)
cd kodmob-core && php artisan kodmob:install --profile=<ad>   # yeni projenin yerel kurulumu (SQLite; yönetici ~/.kodmob/yerel.json)
cd kodmob-core && php artisan kodmob:login                    # panele şifresiz giriş (tek kullanımlık bağlantı; canlıda kapalı)
cd kodmob-core && php artisan kodmob:pack | kodmob:lock | kodmob:upgrade --from=<zip|depo> --dry-run   # çatı paketi ve güncelleme
cd kodmob-core && php artisan kodmob:module <ad> | kodmob:tool new <ad> | kodmob:add <klasör|zip|anahtar>   # içerik türü, araç paketi
cd kodmob-core && php artisan kodmob:contracts        # sözleşme + OpenAPI → docs/contracts (uç, yetki, ayar değişince; ContractsTest)
cd kodmob-core && php artisan kodmob:messages         # sunucu mesajlarının kodlu kataloğu → resources/messages.json (test kilitli)
```

PHP PATH'te değilse yerel betikler `KM_PHP` ortam değişkenine bakar (Windows'ta MAMP kuruluysa onun PHP'sine).

## Mimari kurallar

**Katmanlar.** `app/Core` çatıdır (her projede aynı); `app/Modules` çatının modülleri (her klasör tanımı
`kodmob-tool.json` ve sınıfı olan bir modül); paketler
`kodmob-core/extensions/<anahtar>/` (Kodmob'unkiler de: yayımcıya göre ayrıcalık yok, Keşfet'ten kurulur; çatı
deposunda paket yok). Çekirdek paket adı bilmez, testleri paketsiz geçer. Çekirdekten modüle yeni bağımlılık eklenmez; kayıt / kanca kullanılır. `ArchitectureTest` izin listesini denetler (docs/gelistirici/02-mimari.md).

**Proje kodu ayrı** (çatı güncellemesi dokunmaz): `app/Project/` (`App\Project`), kayıtları `config/project.php`, uçları
`routes/project.php`, testleri `tests/Project/`; site ve panel uzantısı `kodmob-frontend/src/profiles/<ad>/`. Çatı
projenin sınıfına bağlanmaz; türe özgü davranış türün kancasındadır (`ContentType::…`).

**Kayıtlar, dağınık kod değil.** Yeni bir şey çoğunlukla bir kayda bir satırdır: modül kancası (`Core\Hooks` arayüzü), yetki
(`Capability` + `Roles::DEFAULTS`), ayar (`SettingDefinition`), işlem geçmişi (`ActivityCatalog`), zamanlanmış görev,
bildirim, CSP izni, panel sayfası (profilin `panel.js` `PAGES`'i)… Hangi iş hangi kayıtla:
[docs/gelistirici/10-kayitlar.md](docs/gelistirici/10-kayitlar.md). Bir işe başlamadan ilgili maddesini okuyun.

**Uçlar.** Her panel ucu `cap:` ara katmanıyla korunur; herkese açık uç `ArchitectureTest`'teki izin listesine
gerekçeyle eklenir. Uç, yetki, ayar ya da olay değişince `php artisan kodmob:contracts`. Gövde biçimi bildirimsel:
`Core\Http\Schema` + `Field`, uç `Core\Contracts\RequestSchemas`'a. Hata: `DomainException` /
`ValidationException::fields()` (Türkçe mesaj + kod; ön yüz `kodmob-frontend/src/domain/errors.js`); her mesajın kodu
(`kodmob:messages`) ve İngilizcesi (`resources/messages.en.json`; sunucu isteğin dilinde döndürür). Gizli değerler `Core\Support\Secret::seal()` ile saklanır, panele geri gönderilmez.

**Veritabanı.** SQLite, MySQL/MariaDB ve PostgreSQL; testler üçünde de geçmeli (`npm run test:db`). Sürüme özgü SQL
yalnızca `app/Core/Database` altında. Migration'lar taşınabilir; canlıdaki tabloya değişiklik yeni migration'la.

**Sayfalar.** Site: profilin `routes.config.js` + şablonları, sunucu kabuğu `public/render.php`; panelden değişen metin
bölgenin bloğunda (`zone()`; `tx()` yalnızca eski sayfalar), değişmeyen `t()`; CSP satır içi stil ve betiğe kapalı. Profilin bloğu çatı bloğunun işini yapıyorsa ayrı blok
yazılmaz, profil çatı bloğuna görünüm ekler (`block-variants.json`; 08-bloklar › Bloğun yeri). Panel menüsü beş bölüm (`meta.js` `SECTIONS`); projenin
panel sayfası profilin `panel.js`'inde. Ayrıntı: docs/gelistirici/10-kayitlar.md (Site sayfaları, Panel).

**Çok site.** Tek kurulum, site isteğin alan adından (`Core\Sites\SiteContext`); her sitenin veritabanı, depolaması,
medyası ve oturum anahtarı ayrı.

- Yol ve adres için `storage_path()`, `Paths::siteRoot()`, `Paths::mediaRoot()/mediaUrl()`; sabit yol yazılmaz.
- İstek içi statik önbellek (`private static array $cache`) ekleyen sınıf `Sites::forgetMemory()`'ye eklenir
  (`ArchitectureTest`); veritabanından okuduğunu saklayan tek örnek servis `Sites::reconnect()`'te unutulur.
- Yalnızca ana sitede olan özellik: yetkisinin tanımında `main: true` (ya da `Sites::isMain()` ile süzülür). Kurulumun
  tamamının ayarı `Options::SHARED`.
- Başka sitenin işi: `Sites::run($anahtar, fn)`; komut satırı `KODMOB_SITE=<anahtar> php artisan …`.

## Çalışma biçimi

- **Büyük değişiklikten önce etki analizi**: `docs/sablonlar/etki-analizi.md`. Kullanıcının kararı gereken noktaları
  önerinizle sorun.
- Testler kodla birlikte yazılır; bir hata düzeltmesinde önce hatayı yakalayan test.
- Korunan yüzey (docs/gelistirici/11-kararlilik.md: paket tanımı, kancalar, kayıtlar, uçlar, bloklar, profil, komutlar)
  ara sürümde bozulmaz: eskisi çalışmayı sürdürür, `Core\Support\Deprecations`'a girer, ana sürümde kalkar.
- Kullanıcıya görünen her "yapıldı, ama…" `docs/dikkat.md`'ye; plan ve kararlar ilgili rapora. Çatının değişikliği
  `CHANGELOG.md` "Yayımlanmamış"a aynı commit'te yazılır.
- Dil: arayüz metinleri, yorumlar, belgeler ve commit mesajları **Türkçe**; arayüzde teknik jargon yerine kullanıcının
  dili ("uç" değil "adres").
- Gizli değerler (`.env`, şifreler, API anahtarları, yerel yöneticinin şifresi) yanıtlara, belgelere ya da hafızaya
  yazılmaz.
- Windows / Bash: heredoc içindeki ters eğik çizgi (PHP ad alanları) bozulabilir; PHP dosyalarını düzenleme aracıyla
  yazın.
- Belgeler iki katman: **rehber** (`docs/rehber/`, tek iş baştan sona) ve **başvuru** (`docs/gelistirici/`). Komut ya da
  betik adı değişince belgeler aynı değişiklikte güncellenir (`kodmob-frontend/tests/docs-commands.test.mjs`).
  İstem kalıpları: `docs/ai/istemler.md`.
