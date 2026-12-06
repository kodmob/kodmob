# 02 Mimari

## Üç sahip: çatı, proje, paket

| Sahip | Nerede | Kim değiştirir |
|---|---|---|
| **Çatı** (framework) | `kodmob-core/app/Core`, `app/Modules`, `config/`, `routes/api.php`, `database/`; `kodmob-frontend/src` (profiller hariç), `kodmob-frontend/vite`, `kodmob-frontend/scripts` | `kodmob:upgrade` yeniler (`kodmob.json` `framework`) |
| **Proje** | `kodmob-core/app/Project` (`App\Project`), `config/project.php`, `routes/project.php`, `tests/Project`; `kodmob-frontend/src/profiles/<ad>/` | siz; güncelleme dokunmaz (`kodmob.json` `project`) |
| **Araç paketi** | `kodmob-core/extensions/<anahtar>/` | paketin yazarı; `kodmob:add` kurar ([arac-paketi.md](../arac-paketi.md)) |

Kural: çatı projenin ya da paketin sınıfını bilmez (`ArchitectureTest` denetler). Proje çatıya kayıtlarla ve
kancalarla eklenir; çatı dosyasını değiştirmeniz gerekiyorsa önce bir kanca isteyin (ya da dosyayı `kodmob.json`
`project` listesine alın: güncelleme yenisini yanına yazar).

## İstek akışı

```
1. Ziyaretçi (Public Site) → public_html/.htaccess → api/render.php
              önbellekte varsa Laravel'siz döner; yoksa Laravel: Modules/Site/Render (Router → Renderer)
              derlenmiş kabuk (_pages/<dil>/…) + içerik → HTML (üyeye özel kısımlar /v1/members/context ile hidrate olur)
2. Sistem Yöneticisi → /panel/ (derlenmiş Alpine uygulaması) → /api/v1/… (JSON; erişim jetonu + HttpOnly yenileme çerezi)
3. Üye & Uygulama Portalı (isteğe bağlı) → /app/ (site.config.js `portal` açıkken derlenen SPA; profiles/<ad>/portal.js) → /api/v1/members/portal* (km_member çerezi)
Cron       → php artisan schedule:run (her dakika; yoksa panel istekleri tetikler)
```

**Derleme / sunucu ayrımı (karar A):** adres yapısı derlemenindir. Profilin `routes.config.js` ve `locales.js`'i
Vite'ta `km-manifest.json`'a yazılır (rotalar, diller, profil, panel adresleri); sunucu adresleri yalnızca oradan
okur (`Core\Support\SiteManifest`). Sunucuda derleme yoktur: yeni sayfa ya da dil derleme + yükleme ister; metin,
içerik, renk, logo panelden değişir.

## Modüller

`App\Core\Modules`:

- **Çekirdek** (her zaman açık): sistem, site, medya, bildirimler, canlı şerit, güvenlik, SEO, çoklu dil; ayrıca
  kullanıcılar, roller, işlem geçmişi, yedek.
- **İsteğe bağlı**: çatının modülleri (`Modules::OPTIONAL`: `blog`, `estimate`, `jarvis`, `domains`, `sms`, `sites`,
  Mağaza ve takılıları; profilin `site.config.js` `profile.modules`'ünden ya da Keşfet'ten eklenir) ve kurulu paketler
  (aşağıda; kurulu olduğu sürece açık). `kind: base` temel yapı, `kind: tool` araç (Araç Pazarı'nda
  proje başına kapanır, `Core\ModuleState`; çatının aracı Keşfet'ten derlemesiz eklenir: `ModuleState::added()`,
  `Modules::installed()` = profil + eklenenler). Araçların site rotaları her derlemede (`kodmob-frontend/vite/framework-routes.js`
  `toolRoutes()`; profil `toolPages: false` ile almaz). Kapalı modülün sınıfı yüklenmez: yetkisi, ayarı, menüsü, uçları (404,
  `module:` ara katmanı) ve site sayfası (rotanın `module`'ü) yoktur.
- **Projenin modülleri** (`config/project.php` `modules`): her zaman açık.
- **Paketler** (`kodmob-core/extensions/<anahtar>/`; tek modül sözleşmesi: tanım `kodmob-tool.json`, PHP, tablolar,
  panel ve site sayfaları, bloklar, sözlük; derlemesiz): klasördeki geçerli paket, tek yükleyici (`Core\Extensions`).
  Kodmob'un paketleri (talepler, görevler, üyeler, bülten…) de topluluk paketleri gibi Keşfet'ten kurulur; yayımcıya
  göre ayrıcalık yok. Paketlere kapalı olan yalnızca çatının modüllerinin anahtarları (docs/arac-paketi.md). Çekirdek
  paket adı bilmez (kanca ve kayıtla bağlanır); çatının testleri paketsiz geçer, paketin testleri paketin klasöründe.

Modül ne katar: [03 Modül](03-modul.md).

## Çok proje (alt siteler)

Tek kurulum, proje isteğin alan adından seçilir (`Core\Sites\SiteContext`; kayıt `storage/sites.json`). Her
projenin veritabanı, depolaması (`storage/sites/<anahtar>/`), medyası (`media/<anahtar>/`) ve oturum anahtarı
ayrıdır; ana projenin derlemesini kullanır (kendi derlemesi `kodmob-frontend/sites/<anahtar>/`). E-posta, SMS ve yapay zekâ
ayarları ana projeden gelir (`Options::SHARED`). Kod yazarken:

- Yol ve adres: `storage_path()`, `Paths::siteRoot()`, `Paths::mediaRoot()/mediaUrl()`; sabit yol yazmayın.
- İstek içi statik önbellek (`private static array $cache`) ekleyen sınıf `Sites::forgetMemory()`'ye eklenir.
- Başka projenin işi: `Sites::run($anahtar, fn)`; komut satırı `KODMOB_SITE=<anahtar> php artisan …`.
- Yalnızca ana projede olan özellik: yetkisini `Sites::isMain()` ile süzün.

## Veritabanı

SQLite, MySQL / MariaDB ve PostgreSQL. Migration'lar taşınabilir yazılır; sürüme özgü SQL yalnızca
`app/Core/Database` altında (`Sql::like()` büyük/küçük harften bağımsız arama). Canlıdaki tabloya değişiklik yeni
migration'la. Taşıma: `php artisan kodmob:db-move --to=<adres>`. Testler üçünde de geçmeli (`npm run test:db`).

İçerik türlerinin kayıtları tek tabloda (`contents`; tür `type`, alanlar JSON `data`), blog yazıları `posts`'ta;
kendi tablosu gereken veri (talepler, oturumlar, işler) ayrı tablolarda.

## Güvenlik

- Her panel ucu `cap:` ile korunur; herkese açık uç `ArchitectureTest`'teki izin listesinde gerekçeyle.
- Oturum: kısa ömürlü erişim jetonu (sessionStorage) + HttpOnly yenileme çerezi; iki adımlı doğrulama; hatalı
  girişte kilit; istek sınırları.
- CSP satır içi stil ve betiğe kapalı: stil sınıfla, betik dosyayla.
- Gizli değer (`Secret::seal()`, `APP_KEY` ile) saklanır, panele geri gönderilmez.
- Talep sahiplerinin kişisel verisi yapay zekâ sağlayıcısına gönderilmez.

## Ön yüz

Vite 7 + Alpine 3 + Tailwind 4 + Nunjucks. Site sayfaları derlemede HTML kabuk olur (dil başına), içeriği sunucu
doldurur; panel tek sayfa uygulamasıdır (`kodmob-frontend/src/panel`, görünümler tembel yüklenir, tablolar dfGrid
`kodmob-frontend/src/ui/grid`, formlar alan şemasından). İkonlar tek SVG dosyasında (`shell/icons.html`).
