# Değişiklikler

Kodmob'un sürümleri. Biçim: her sürümde **Eklendi**, **Değişti**, **Düzeltildi**, **Kaldırıldı**; canlıya geçişte
yapılacaklar **Yükseltme** başlığında. Sürüm numarası `kodmob-frontend/package.json`, `kodmob-core/config/kodmob.php` ve
`kodmob.json`'da aynıdır (`node build.mjs --bump minor` üçünü birlikte yükseltir).

## Yayımlanmamış

## 1.7.0 — 2026-12-20

### Eklendi

- **Adresler:** Türkiye il › ilçe › mahalle › cadde / sokak altyapısı (çatının modülü, kapatılamaz). 81 il, 970 ilçe
  ve ~48 bin mahalle sıkıştırılmış dosya olarak çatıyla gelir (veritabanına yazılmaz, il başına önbellekte); her ilçede
  **Merkez** mahallesi, her mahallede **Merkez Caddesi** varsayılan seçilir. Site kendi mahalle ve sokaklarını
  yönetimdeki yeni **Adresler** sayfasından ekler ya da CSV ile içe aktarır (`il;ilce;mahalle;sokak`, .csv.gz de);
  dışa aktarma, yedek ve Aktarım'a girer. Büyük dosya için `php artisan kodmob:addresses import|export`. Yetki
  `km_manage_addresses` (Yönetici, Editör).
- **Adres seçici:** paketin panel / app sayfası `import { address } from 'kodmob'` ile `address.mount(öğe, { value,
  levels, fixed, onChange })`, site bloğu `/sdk/site.js`'in `address`'i. Herkese açık listeler `GET
  /api/v1/addresses/…` (yalnızca okuma, tarayıcı önbelleğe alır); sunucuda `Addresses::normalize()` / `format()`.
  Şablonda bileşen `x-data="kmAddress({ value, onChange })"` (panel ve app); ayarda `format: 'district'` (tam sayı,
  ilçe kimliği) il ve ilçe seçicisiyle çizilir.

### Düzeltildi

- **Paketin blokları ve hata mesajları iki dilde:** `kodmob:messages --packages` paketin `blocks/*/block.json`'undaki
  adı, açıklamayı ve alanları (etiket, ipucu, seçenekler), site sayfası bölgelerinin adını ve `Schema::fail` /
  `ValidationException::fields`'e giden dizinin (adı `$errors` olmasa da) mesajlarını paketin kataloğuna alır. Sayfa
  düzenleyici paket bloğunu kişinin dilinde gösterir. Kodmob'un paketlerinde eksik İngilizceler dolduruldu.

## 1.6.0 — 2026-12-19

### Eklendi

- **Sade görünüm:** kabuk temasına `style: 'clean'` (profilin `panel.theme`'i). Kartın başlığı açık vurgu zeminli
  şerit ve adı vurgu renginde, kartlar gölgesiz ve küçük köşeli, selamlama bandı düz sayfa başlığı, sayı kartları
  sıkı, Genel bakış'ta kartlar üstten hizalı; sol menüde tam boy satırlar ve bölüm çizgileri. `density: 'compact'` ile
  eski masaüstü panellerinin düzeni. Vitrinde (`/_ui/app/`) Tema motoru › Görünüm.
- **App'in Genel bakış'ı bloklarla:** sayfa düzenleyicide yeni sayfa **App › Genel bakış** (bölge `app.overview`).
  App kartları kendiliğinden **veri bloğu** (`widget.<anahtar>`, kategori Veri); yanlarına **pano blokları**
  (`scope: "panel"`: metin, sık sorulanlar, bağlantı kartı) eklenir. Her bloğun genişliği (Dar / Orta / Geniş) ve
  **görünürlüğü** (varsayılan herkes; seçilen rollere daraltılır) seçilir. Bölge yayımlanınca app onu gösterir,
  yayımlanmadıkça eski kart düzeni sürer. App'te yetkili kişiye "Panoyu düzenle" bağlantısı.
  `GET /admin/dashboard?surface=app` yanıtına `zone`, önizleme için `preview` parametresi.
- **Site SDK'sında harita:** `map(öğe, { center, zoom, points })` (`/sdk/site.js`): paketin site bloğu ya da sayfası
  haritada nokta gösterir (ikon setinden pin, açılır pencerede ad, açıklama, bağlantı). Leaflet ve stili ilk çağrıda
  iner, sitenin açılışına yük bindirmez; altlık Harita paketinden.

## 1.5.0 — 2026-12-19

### Eklendi

- **Paketin betiğinde dil:** panel SDK'sında `t('a.b', { ad })`. Paketin sözlüğündeki `client` dalı (`i18n/<dil>.json`)
  derleyiciyle app şablonuna sayfanın dilinde gömülür (dilde olmayan anahtar Türkçesinden); `t` önce ona, sonra
  çatının metinlerine bakar. `t`'yi `kodmob`'dan alan betiğin anahtarı `client` dalında her dilde olmalı, yoksa
  `npm run module:build` durur. Betiğin üst düzeyinde değil bileşenin içinde çağrılır.
- **Sıradaki adımlar ve Sağlık bağlantısı yönetimin dışına:** modülün adımı (`ProvidesSteps`) ve sağlık bölümünün
  bağlantısı `route` yerine `url` verebilir (ör. paketin app sayfası, `AppUrl::to(…)`); kartlardaki gibi.
- **Haritada pin işaretçisi:** `kmMap`'in `addGeoJSON`'ında nokta nesnesi `_icon` (ikon setinden ad) verirse ya da
  katman `icon` seçeneğiyle eklenirse yuvarlak nokta yerine renkli damla pin çizilir (rengi `_color`, yoksa katmanın);
  ad ve renk doğrulanır. İkon setine konum türleri için `hospital`, `building`, `pill`, `plus-square`, `heart`, `flag`.

## 1.4.1 — 2026-12-19

### Düzeltildi

- **Paketin app sayfalarının stili:** yönetimin ve app'in stil derlemesi kurulu paketlerin `app/` şablonlarını da
  tarar (yalnızca `panel/`'i tarıyordu): app sayfasında yalnızca paketin kullandığı Tailwind sınıfları projenin
  derlemesinde üretilir.

## 1.4.0 — 2026-12-19

### Eklendi

- **App sayfasında çatının bileşenleri:** paketin app sayfası yönetim sayfasıyla aynı yükleyiciden geçer: tablo
  (`kmGrid`) hazır, şablondaki `<!--km:grid-->`, `<!--km:calendar-->`, `<!--km:attachments-->` ve iş bileşenlerinin
  işaretleri açılır.
- **Modül derleyicisi app sayfalarını derler:** `app/src/<betik>.js` → `app/<betik>.js` (panel SDK'sı; paylaşılan betik
  bir kez), `app/src/<şablon>.njk` → `app/<şablon>.<dil>.html` sözlüğün her dili için (`t()`, `locale`; dilde olmayan
  anahtar Türkçesinden).

## 1.3.1 — 2026-12-18

### Düzeltildi

- **Sol menü düzeninde yönetimin menüsü:** sayfalar üç sütunlu döşeme olarak kalıyor, adlar kesiliyordu (ızgaranın
  yardımcı sınıfı tema kuralını eziyordu); artık tek sütun satır. Yönetimde proje seçici adı gösterdiği için üstteki ad
  tekrar etmez.

## 1.3.0 — 2026-12-18

### Eklendi

- **Kabuğun teması:** profilde `panel.theme` (`layout: 'sidebar'` geniş ekranda sabit sol menü, `nav: 'navy'` lacivert
  menü, `accent` hazır vurgu rengi ya da `#rrggbb`); yönetim ve app aynı kabuk. Sayfa başlığı bileşeni (`pn-pagehead`),
  taşınca oklu kutulu sekmeler (`kmTabs`, adrese bağlanabilir).
- **İş bileşenleri:** kuş bakışı (`kmHeatmap`, gün × hafta; hücre kaydın rengiyle ya da değer düzeyiyle), sürüklenir
  açık / kapalı liste (`kmSortList`), satır tekrarlayıcı (`kmRepeater`), günlük paneli (`kmLog`), renk seçici
  (`kmColor`). App ve yönetim sayfalarında kayıtlı; paket şablonunda `<!--km:heatmap|sortlist|log|color-->`.
- **Takvim:** `kmCalendar`'a noktalı görünüm (`variant: 'dots'`, nokta kaydın rengi), yıl-ay paneli (`aside: 'months'`)
  ve seçilen günün listesi (`panel: true`); ay ve gün adları arayüzün dilinde.
- **Tablo:** `kmGrid`'in Görünüm menüsüne kart görünümü (kişi başına saklanır), tümünü göster (1000 kayda kadar,
  sayfalama gizlenir; `showAll: false` kapatır), tam ekran ve yazdır (yalnızca tablo, tüm kayıtlarla; `printTitle`).
- **App menüsünde başlık:** paketin app sayfasına `group` (metin ya da dil → metin); paketin bölümleri menüde bu
  başlığın altında toplanır, başlık varsa çatının sondaki bölümleri "Diğer" altında.
- **App bileşen vitrini:** geliştirme derlemesinde `/_ui/app/` (sol menü, tema canlı değişir, bütün yeni bileşenler).

## 1.2.0 — 2026-12-17

### Düzeltildi

- **Yönetim canlıda 404:** `kodmob-frontend/public/.htaccess` projenindir, güncelleme yenilemez; 6.0'dan önce kurulan
  projelerde eski kopya kalınca `/yonetim/` (ve `/manage/`) canlıda 404 veriyordu (yerel sunucu `.htaccess` kullanmadığı
  için görünmüyordu). Paketleyici artık eski kopyada durur; sunucu denetimi (kurulum adresi, Sistem Sağlığı › Kurulum)
  "Yönetim adresi" hatası verir.
- **Kurulum adresinin panel bağlantısı:** 5.x'in `/panel/`'i yerine yönetimin kökü (`/yonetim/` ya da `/manage/`),
  kurulumun açıldığı alan adında.

### Eklendi

- **Temiz kurulum (kurulum adresi):** kurulmuş siteyi baştan kurar; önce bütün verinin yedeği, sonra veritabanı
  baştan, isteğe bağlı yüklenen görseller silinir; onay için alan adı yazılır. Ardından ilk kurulum formu (yönetici ve
  paketle gelen içerik). Ayrıntı: [06 Yayın › Temiz kurulum](docs/gelistirici/06-yayin.md#temiz-kurulum).

### Yükseltme

- `kodmob-frontend/public/.htaccess` 6.0'dan önceki kopyaysa (`RewriteRule ^panel/…` var, `^(yonetim|manage)/…` yok)
  paket üretilmez: çatının kopyasını alın, projeye özel satırları ona taşıyın.

## 1.1.1 — 2026-12-14

### Düzeltildi

- **Canlı paket yeniden alınıyor:** `node build.mjs` paketlemede "dist/panel/index.html yok" diye duruyordu; yönetimin
  kabuğu 6.0'dan beri `/yonetim/`'de, denetim oraya bakıyor.

### Eklendi

- **Görevler 3.2.1 (paket):** yeni görev adresten planlı işiyle açılır (`?yeni=1&is=<işin anahtarı>&p_<ayar>=…&saat=…`;
  modülün "Planlı oluştur" düğmesi). Olmayan iş yeniden denenirken son durumu korunur: iş kaldığı yerden sürer.

## 1.1.0 — 2026-12-14

### Eklendi

- **JS denetimi:** `npm run lint` (ESLint, önerilen kurallar; `kodmob-frontend/eslint.config.js`); CI ve sürüm aracı
  çalıştırır. İlk taramada çıkan kullanılmayan içe aktarım ve değişkenler kalktı.
- **Test kapsamı CI'da:** SQLite işi PHPUnit'i pcov ile çalıştırır, `app/`'in kapsam özeti işin sonuç sayfasında.
  Eşik yok: kapsam görünür olsun, düşen kapsam CI'yı durdurmasın.
- **Keşfet'in sayfası:** [kodmob.github.io/kodmob-explore](https://kodmob.github.io/kodmob-explore/) bir vitrin:
  modüller (ne eklediği, kurulum komutu, fiyatı, uyumu; ayrıntısı yan panelde), paketlerin ve çatının sayfa blokları,
  çatıyla gelen modüller; arama, süzgeç ve sayfalama. Alpine.js ve Tailwind CSS, Kodmob'un yazı tipi ve paketlerin
  panel ikonları. Keşfet deposunun CI'ı her katalog güncellemesinde verisini yeniden üretir. Belgelerin üst
  menüsünde, ana sayfasında ve README'lerde bağlantısı var.
- **Belgelerin ana sayfası yeniden:** "Gelecek burada. Yapay zekâ ile konuşabilen sistemler inşa edeceğiz." girişi,
  Jarvis'in onay kartıyla çalıştığı örnek konuşma, yapay zekânın üç yeri (site, panel, kod), Keşfet ve 1.0 sözü
  bölümleri; 1.0 öncesinin sürüm çizelgesi kalktı. Belgeler sitesinin yazı tipi panelinkiyle aynı (Google Sans Flex).
- **Araç Pazarı'ndan araca:** kurulu ve açık aracın "⋮" menüsünde "Yönetimde aç" (ilk panel sayfası) ve "Sitede gör"
  (varsayılan dildeki ilk site sayfası). `/api/v1/tools` her araç için `panel` (sayfa anahtarı) ve `site` (adres)
  döndürür. Tablonun satır işleminde `menu: true`: işlem satıra çıkmaz, yalnızca "⋮" menüsündedir.
- **Planlanabilir işler (kanca):** modül, kişinin bir zamana ya da tekrara bağlayabileceği işlerini bildirir
  (`plannedActions()`, `Core\Hooks\ProvidesPlannedActions`; `Core\Planning\PlannedAction`, `PlannedResult`). Çatı
  yalnızca sözleşmedir: listeyi, yetki süzmesini ve bir turluk çalıştırmayı verir (`Core\Planning\PlannedActions`);
  saklayan ve zamanlayan planlayıcı pakettir (Görevler). Uzun iş durumunu taşır (`running`), `local: true` iş
  yalnızca yerel kurulumda çalışır. Kancayı kullanan paket `kodmob >=1.1` ister.
- **Zamanlanmış görevler yerelde de:** `npm start` ve masaüstü programı açıkken dakikada bir `schedule:run`
  çalıştırır (sunucuda cron'un yaptığı; planlı işler, kuyruk, temizlik). `KM_SCHEDULE=0` yerel sunucuda kapatır.
- **Görevler 3.2.0 (paket):** planlı iş: görev açık modüllerin işlerinden birini ayarlarıyla taşır, gün ve saatinde
  kendiliğinden yapılır (dakikalık zamanlanmış görev); sonuç görevin yorumuna yazılır, olmayan iş iki kez yeniden
  denenir, üçüncüde açana bildirim. Tekrar (her gün, birkaç günde bir, haftanın günleri): görev bitince sıradaki aynı
  saatle açılır, geride kalan zamanlar atlanır. Formda teslim saati; pano, liste ve takvimde planlı işin durumu.
  Çatı 1.0'da planlı iş görünmez, tekrar çalışır.

### Değişti

- **Belgeler 1.0'a göre:** Bilinen sınırlar (`docs/dikkat.md`) konuya göre baştan yazıldı; yalnızca bugünkü sınırlar,
  1.0 öncesinin geçiş notları geçiş rehberlerinde. Başvuru ve rehberlerdeki iç sürüm etiketleri ("6.0", karar
  numaraları) kalktı; eskiyen kancaların kalkacağı sürüm 2.0 diye düzeltildi. Araç paketi belgesine tanımın `site` ve
  `types` alanları eklendi; paketin site sayfası ve blokları derlemesiz geldiği için "bugün olmayanlar"dan çıktı.
  `build.md`'nin klasör ağacı bugünkü yapıya göre. Geçiş rehberleri (4.x → 5.0, 5.x → 6.0) menüde "1.0 öncesinden
  geçiş" altında.
- **Statik analiz seviye 6:** yöntemlerin parametre ve dönüş türleri yazılı (komutların `handle()`'ı, uzak depo,
  şifreli dosya). Dizinin değer türü istenmez (`missingType.iterableValue`, PHPStan'ın belgelediği seçim). Domain
  arama 2.1.2: kelime listesi bölünemezse boş liste.
- **İç düzen (davranış aynı):** panelin tablo bileşeni `grid.js` süzgeç, hücre ve satır parçalarına bölündü
  (`grid-filter-state.js`, `grid-cells.js`, `grid-rows.js`); SEO sayfasının yönlendirme ve IndexNow araçları
  `seo-tools.js`'e, düzenleyicinin kayıt aktarımı `editor-transfer.js`'e, derlemenin dil denetimi ve manifest
  parçaları `vite/i18n-check.js` ve `vite/page-manifest.js`'e taşındı. Dışa aktarılan adlar değişmedi. Çatıda büyük
  sınıflar aynı ad alanında trait'lere bölündü, yöntemleri ve görünürlükleri aynı (alt sınıf yine ezer): `ContentType`
  (`ContentTaxonomy`, `ContentLanguages`, `ContentSeo`, `ContentTransfer`), `BlogPosts` (`BlogTranslations`), `Renderer`
  (`SiteFeeds`: site haritası, RSS, llms.txt), `ActionEngine` (`ActionRollback`; `execute` adımlara bölündü).
  80 satırı aşan yöntemler adımlarına bölündü: sayfa çizimi, yedek alma ve geri yükleme, yükseltme komutu, blog
  listesi, site haritası, llms.txt, güvenlik denetimi, MCP aracı, alan temizliği, site sihirbazı, OpenAPI, doğrulama
  orakılı, Remote bileti, Jarvis dökümü.
- **README İngilizce:** ana `README.md` İngilizce, Türkçesi `README.tr.md`; ikisi birbirine bağlantı verir.
- **SECURITY.md:** 1.0'a giden geliştirme sürümlerinin (iç numaralar 2.4–6.3) yolu 1.0'a yükseltme; düzeltmeler 1.x'te.
  1.0.0'ın notlarında kalan eski destek satırı (6.x, 5.x) düzeldi.

### Kaldırıldı

- Kullanılmayan kod: ön yüzde `buildMenu`, `panelLocale`, `unwrap`, `APP_NAME`, `DEBUG` ve `vite/route-locales.js`;
  `.env` örneklerinde okunmayan `VITE_APP_NAME`, `VITE_DEBUG_MODE`; çatıda `SettingsService::resetAll`,
  `TokenService::revokeAll` (oturumları `Sessions::endAll` kapatır), `CausalContext::toActionContext`,
  `RemoteTicketVerifier::signEd25519`. Hiçbiri korunan yüzeyde değil.

### Düzeltildi

- MySQL'de sekme sayısı olan listeler (ör. Şikâyetler) "Veritabanı işlemi tamamlanamadı" veriyordu: sayım sorgusu
  temel sorgunun seçtiği sütunları (`s.*`) taşıyordu, `only_full_group_by` reddediyordu. `ListResult::fromQuery`
  sayımda seçimi yeniden kurar.
- Uçtan uca testlerde panele giriş yavaş makinede 20 sn'de düşüyordu: giriş sayfasından dönüş ve kabuğun açılışı ayrı
  beklenir (45 sn), düşerse hangi aşama olduğu yazar.
- Uçtan uca testte onay penceresinin düğmesi pencerenin içinde aranır (app fotoğrafı kaldırma, geçiş anahtarı silme):
  sayfadaki aynı adlı düğmeyi yakalayıp CI'da düşüyordu.

### Yükseltme

- Statik analiz seviye 6'da: projenin kendi kodunda (`app/Project`, kendi paketi) yeni uyarı çıkarsa düzeltin ya da
  projenin eski uyarı listesine alın: `vendor/bin/phpstan analyse --memory-limit=1G --generate-baseline phpstan-project.neon`.

## 1.0.0 — 2026-12-13

- **İlk kararlı sürüm:** kararlılık sözü ([11 Kararlılık](docs/gelistirici/11-kararlilik.md)) bu sürümle başlar.
  Aşağıdaki 2.4–6.3, 1.0 öncesi geliştirme döneminin iç numaralarıdır (Kasım–Aralık 2026); 6.x'ten 1.0.0'a geçiş
  kırıcı değildir (`php artisan kodmob:upgrade`).

### Eklendi

- **Erişilebilirlik ölçümü:** uçtan uca `a11y.spec` (axe-core, WCAG 2.1 A ve AA) sitenin ana sayfasını, girişi,
  yönetimin ve app'in Genel bakış'ını tarar; bulgular `.e2e/a11y.json`'da, kritik ve ciddi bulgu testi düşürür. Çıkan
  bulgular düzeltildi, dört sayfa da temiz: ikincil metnin rengi (`--color-muted` #7A86A1 → #64708C, açık zeminlerde
  4,5:1; sitenin alt bilgisi ve giriş ekranı), dil düğmesinin ve kullanıcı menüsünün erişilebilir adı görünen yazıyı
  içerir (WCAG 2.5.3), Genel bakış'ın ilerleme çubuklarının adı var.
- **İngilizce temel belgeler:** [docs/en](docs/en/index.md): genel bakış, hızlı başlangıç (15 dakikalık turla),
  kavramlar, paket yazma (Keşfet'e girme dahil) ve kararlılık sözü; belge sitesinde "English" bölümü, README'nin
  İngilizce özeti oraya bağlanır. Uzun başvuru Türkçe kalır.
- **İlk 15 dakika ve kavram haritası:** [İlk proje](docs/rehber/ilk-proje.md) kurulumdan sonra 10 dakikalık turla
  sürer (panelden sayfa, yeni içerik türü, roller, araç ve Sistem Sağlığı); [00 Kavram haritası](docs/gelistirici/00-kavramlar.md)
  çatı, proje, profil, modül, paket, blok, yetki ve yüzeyleri tek sayfada, "hangi soruda hangi kavram" tablosuyla gösterir.
- **Kararlılık sözü ve Eski kullanım kartı:** [docs/gelistirici/11-kararlilik.md](docs/gelistirici/11-kararlilik.md)
  korunan yüzeyi (paket tanımı, kancalar, kayıtlar, uçlar, bloklar, profil, komutlar), sürüm numarasının anlamını ve
  bir şeyin nasıl kalktığını yazar: ara sürümde duyurulur, ana sürüm boyunca çalışır, sonrakinde kalkar. Kalkacak şeyin
  kurulumdaki kullanımı Sistem Sağlığı'nda **Eski kullanım** kartında (`Core\Support\Deprecations`; `kodmob:health`):
  eski içerik adresleri (`v1/admin/content`…; `deprecated:` ara katmanı, son 30 gün), portal kancaları, paket tanımının
  `account` / `portal` bölümü; üçü de 7.0'da kalkar. Eski adresler sözleşmede ve OpenAPI'de `deprecated`.
- **Bloklarda ortak başlık alanları:** Sık sorulanlar, Özellik kartları, Son yazılar, Rakamlar, Adımlar, Yorumlar,
  Metin ve Görsel + metin bloklarına eksik olan "Başlığın vurgulu devamı" ve / veya "Açıklama" alanları eklendi
  (karşılama ve iletişim bloklarındaki gibi). Boş bırakılınca görünmez; var olan sayfalar değişmez.
- **Profil çatının bloğuna görünüm ekler:** `src/profiles/<ad>/block-variants.json` (blok → değer → ad) bloğa
  "Görünüm" seçimi ekler; seçilince sarmalayıcıda `data-km-variant`, stil profilin `site.css`'inde. Yalnızca görünüm
  için kopyalanan profil blokları yerine çatının bloğu kalır: düzeltmesi ve yeni alanları projeye gelir
  (docs/gelistirici/08-bloklar.md › Bloğun yeri).
- **Paketin ayar dosyası:** paket `config/<ad>.php` taşıyabilir; çatı onu `config('<ad>')` olarak birleştirir. `.env`
  değerleri burada `env()` ile okunur ve canlıda kendiliğinden kurulan ayar önbelleğine girer (paketin başka
  dosyasındaki `env()` önbellekte boş döner). Statik analiz `env()`'i yalnızca çatının ve paketlerin `config/`
  klasöründe kabul eder ([docs/arac-paketi.md](docs/arac-paketi.md) §2).

### Değişti

- **Sürüm numarası 1.0.0:** paketlerin uyum aralığı `">=1.0 <2"` (Kodmob'un 22 paketi ve modülleri birer yama
  ilerledi); kullanımdan kalkanlar 2.0'da kalkar. Desteklenen sürüm 1.x; 1.0'a giden geliştirme
  sürümlerindeki proje 1.0'a yükseltilir ([SECURITY.md](SECURITY.md)).

- **Güvenlik politikası güncel:** [SECURITY.md](SECURITY.md) "son ana sürüm (3.x)" diyordu. Artık yanıt süreleri
  (ilk yanıt 7 gün, kritik ve yüksek açıkta 14 gün içinde yama sürümü), desteklenen sürüm (1.x; 1.0'a giden
  geliştirme sürümleri 1.0'a yükseltilir) ve kapsamda Kodmob'un Keşfet'teki paketleri.
- **Paket tanımının `account` / `portal` bölümleri okunmaz:** 5.x'in Hesabım ve portal sayfaları 6.0'dan beri
  kullanılmıyordu ama hâlâ denetleniyordu; iki paket aynı hesap sayfası anahtarını verince ikincisi yüklenmiyordu.
  Bölümler artık yok sayılır, `kodmob:tool check` uyarır (sayfalar `app` listesine).
- **Blok tanımının denetimi derlemede ve çalışma anında aynı:** `block.json` + `block.html` iki yerde denetleniyor
  (derlemede çatının ve profilin blokları, çalışma anında paketlerinki); kurallar ortak örnek dosyasıyla
  (`tests/fixtures/blocks/definitions.json`) kilitlendi. Derleme artık şablonda olay özniteliğini de (`onclick=`…)
  reddeder; paketlerde zaten reddediliyordu.
- **Panel ve app sayfası aynı biçimleri kabul eder:** paket tanımında adres `path` + `en` ya da
  `{"tr": …, "en": …}`, ad düz metin ya da dil → metin, iki yüzeyde de (önceden panel yalnızca ilkini, app yalnızca
  ikincisini alıyordu). App sayfasının düz metin adı da panel sayfasınınki gibi paketin `messages.en.json`'undan
  çevrilir (önceden İngilizce app'te Türkçe kalıyordu).
- **Paket tanımının denetimi bölümlere ayrıldı** (`Core\Extensions\Manifest`: panel, site, app, rehber, yasal,
  sürüm koşulu): `ToolManifest::read` 216 satırdan ~50'ye; kurallar ve hata metinleri aynı.
- **Çatının komutları sınıf oldu:** `routes/console.php`'deki 27 `kodmob:*` kapanışı (1151 satır)
  `app/Modules/System/Console/<Ad>Command.php`'ye taşındı (`bootstrap/app.php` bulur). Adlar, seçenekler ve çıktılar
  aynı; statik analiz artık her komutun gövdesini görüyor.
- **Sayfa düzenleyicinin kodu parçalara ayrıldı:** panelin `builder.js`'i 1183 satırdan ~590'a; blok işlemleri,
  alanlar, yayın ve Jarvis `src/panel/builder/` altında ayrı dosyalarda (aynı bileşenin yöntemleri). Davranış aynı.
- **Yapay zekâ motorları sadeleşti:** `ActionEngine::execute` 321 satırdan 167'ye (plan, TOCTOU denetimi, çalıştırma
  ve doğrulama hatası ayrı yöntemlerde), `AutonomyPolicyEngine::evaluateExecution` seviye başına bir yönteme. Kararlar
  ve metinler aynı; önce davranışı kilitleyen test (`AiNativeEngineTest`: 29 durumluk karar tablosu ve yürütmenin hata
  yolları). Reddetme gerekçeleri artık mesaj kataloğunda: İngilizce panelde İngilizce döner.

### Düzeltildi

- **Eski üye tabloları MySQL ve PostgreSQL'de de kalkar:** 6.1'in `drop_legacy_members` migration'ı Mesajlar 2.x ve
  Sosyal 2.x'in tabloları `members`'a bağlıyken duruyordu (o tabloları silen paket migration'ları sırada sonra;
  testler SQLite'ta ve eski tablolar olmadan koştuğu için görülmedi). Bu tablolara giden bağlar önce kalkar
  (`Sql::foreignKeysTo`, tek sorgu: Laravel'in tablo başına sorgusu MySQL'de 99 tabloda on dakikayı aşıyordu).
- **Statik analizin eski uyarı listesi boş (34 → 0) ve paketler de taranıyor:** baseline'daki uyarılar düzeltildi
  (çoğu gereksiz `array_values` / `??`, `'strlen'` geri çağrısı, eksik tür açıklaması); `StaticAnalysisTest` artık
  listenin boş kalmasını ister. `TableRepository` kayıt türünü bildirir (`@extends TableRepository<Brief>`; find / get
  / save o türü döndürür). Bu depoda paketler kaynaklarına bağlantı olduğu için tam taramaya hiç girmiyordu: sürüm
  aracı (`tools/surum.mjs`) testlerden sonra çatıyı paketlerle birlikte tarar; çıkan altı bulgu da düzeltildi
  (domains, netgsm).
- **Çöp kutusu paketin kendi içerik türünde çökmüyor:** Kayıtlar'daki sil / geri al / tür adı yalnızca çatının içerik
  türlerinde çalışır; paketin düzenlenebilir türü (`EditableContent`) 500 yerine 404 alır.
- **Lisans kilidi canlıda `.env`'i görür (lisans kilidi 3.2.0):** kilit `.env`'i doğrudan `env()` ile okuyordu;
  6.2'den beri canlıda kendiliğinden kurulan ayar önbelleğinde `env()` boş döner ve README'deki gibi `.env`'e yazılan
  kilit ilk istekten sonra kapalı kalırdı. Değerler artık paketin ayar dosyasında okunur. Kilidi kullanan ürün yoktu.
- **Statik analiz yeniden temiz:** 6.2–6.3'te giren beş bulgu (Genel bakış kartının `surface`'i hook tipinde yoktu,
  `ListResult` stdClass satırları belgelemiyordu, `CursorQuery::encode`'da gereksiz `array_values`, ilişki seçicisi
  türü daraltmadan `postType()` çağırıyordu). Davranış aynı.
- **Topluluk paketinin Keşfet'e girme yolu belgede doğru:** [docs/arac-paketi.md](docs/arac-paketi.md) §5 elle
  yazılan `download` / `sha256` girdisini anlatıyordu; Keşfet'te paket klasörü `tools/<anahtar>/`'a çekme isteğiyle girer,
  zip'i ve `catalog.json`'u CI üretir. Beş adım (hazırla, `build-catalog.mjs --check`, çekme isteği, birleşme,
  `verified.json`), kontrol listesi Keşfet deposunun çekme isteği şablonunda.
- **Paketteki yinelenen rota adı yükseltmede testte durur:** rota adlarının tekilliği (`route:cache` aynı adı iki uçta
  kabul etmez) paketsiz koşan çatı testindeydi; projenin kendi paketindeki çakışma ancak canlıda önbellek kurulurken
  görülüyordu. Denetim kurulu paketleri yükleyen `ArchitectureTest`'e taşındı.

## 6.3.0 — 2026-12-12

### Eklendi

- **Akışlar imleçle (`cursor`):** kronolojik listeler sayfa numarası yerine sunucunun imleciyle dilim dilim gelir:
  yanıt `{ items, next }`, "Daha fazla göster" `?cursor=<next>` ister; araya yeni kayıt girse de dilimler kaymaz.
  Ortak parçalar `CursorQuery` (ara katman doğrular, hatalı imleç ya da boy 422) ve `CursorResult::fromQuery()`
  (birden çok sütunlu sıralama, yön sütun başına). Testlerde `ListContract` `cursor` ucunun `next` döndürdüğünü denetler.
- **Bildirimler ve Duyurular imleçle:** Bildirimler sayfası (yönetim ve app) sayfa düğmeleri yerine "Daha fazla
  göster"; süzgeç sayıları yalnızca sayfa isteyince (`counts=1`), zil istemez. App'in Duyurular sayfası "Daha fazla
  göster"; açılır pencere yalnızca kendisine düşenleri ister (`popup=1`), okunmamış sayısı listenin dışında sayılır.
- **Paketlerin akışları imleçle:** Mesajlar'ın konuşma listesi, Sosyal akış ve gönderinin yorumları ("Önceki
  yorumlar": ilk dilim en yeniler), Mağaza'nın Siparişlerim'i "Daha fazla göster" ile; eski `before` / `more` biçimi
  `cursor` / `next` oldu. Mesajlar ve Sosyal 3.2.0, Mağaza 2.2.0 (6.3 ister).

### Düzeltildi

- **App'teki iş sayfası yönetimdeki paket sayfasına bağlanır:** app'te açılan Görevler'de ekin "Haritada göster"i
  "Harita araçları bu projede kapalı" diyordu (Harita araçları yönetim sayfası). App'in SDK'sı (`href`, `hasRoute`)
  paketlerin yalnızca yönetimde olan sayfalarını da bilir; adres sayfa yenilenerek açılır.
- **Varsayılan Hızlı İşlemler:** app'e taşınan Talepler yerine Ortam kitaplığı (yönetimde beş kart görünüyordu).

### Değişti

- **Değişiklik akışı (`changes`) `bounded`:** `since` ile ileri giden eşitleme, yanıtı `Changes::LIMIT` ile kesilir.

### Yükseltme

- `GET /notifications`'ın `page` / `per_page` biçimi kalktı (`total`, `pages` yok): `cursor`, `limit`, `counts=1`.
  Yalnızca bu uca kendi istemcisiyle sayfa soran varsa güncellemeli; zil biçimi (`items`, `unread`) aynı.

## 6.2.0 — 2026-12-12

### Eklendi

- **Liste uçları sözleşmeli (sayfalama):** `items` döndüren her GET ucu artık üç türden biri: büyüyebilen liste
  `paged` (sunucuda sayfa, arama `q`, süzgeç, sıralama, sayım; hatalı sayfa ya da bilinmeyen sıralama 422), sınırlı
  küme `bounded`, kronolojik akış `cursor` (en çok 500 satır). Testlerde `ListContract` işaretsiz liste ucunu düşürür;
  bütün tabloyu tek yanıtta gönderen liste geri gelemez. Sayfalanan uçlar: içerik listeleri (blog dahil), Son
  değişenler, SEO içerik ve bağlantı raporları, yönlendirmeler, 404'ler, Silinenler, duyuru yönetimi, kullanıcılar,
  güvenlik olayları, oturumlar ve IP engelleri, ortam kitaplığı. Paneldeki tablolar sunucudan okur (SDK'da
  `serverSource`).
- **İçerik listesi sunucuda:** durum, arama ve çeviri durumu (eksik, güncellenmeli, tam) süzgeçleri ve sayımları
  sunucuda; çeviri durumu dil indeksinden (`content_locales.state`), blogda gövde okunmadan metin özetinden
  (`posts.text_hash`). Blog listesi her çeviri grubu için tek satır, satırda dillerin durumu.
- **Sırala kipi:** elle sıralanan türlerde liste "Sırala" ile bütün kayıtları (en çok 500, yalnızca başlık) sürükle
  bırak sıralar; normal liste sayfalı kalır.
- **Kayıt seçici aranır:** ilişki alanının seçenekleri en çok 50, fazlası aramayla; seçili kayıtlar her zaman gelir.
- **Paketlerin listeleri de sunucuda:** Siparişler, Kuponlar, Rezervasyonlar, Bülten'in aboneleri ve bültenleri
  ("Daha fazla" ile), Şikâyetler, Gönderiler, Görevler (pano her durumdan en çok 100 ve toplamı; takvim kendi
  aralıklı ucundan). Birleşimli SQL listeleri için `ListResult::fromQuery()`. Paketler 6.2 ister (Rezervasyon,
  Mağaza, Domain arama 2.1.0; Talepler, Mesajlar, Haber kaynakları, Bülten, Sosyal, Görevler 3.1.0;
  Kurumlar, Engelleme ve şikâyet 1.1.0).
- **Rota ve ayar önbelleği kendiliğinden (her istek ~40–50 ms kısa):** canlıda Laravel'in rota ve ayar önbelleği ilk
  istekten sonra kurulur, her sitenin kendi depolamasında (alt site kendi veritabanı ve yollarıyla). Damgası dosyaların
  değişme zamanından: ayar, rota, paket, `.env`, site kaydı ya da sitenin modülleri değişince silinir. Elle
  `php artisan kodmob:optimize` (`--clear`). Çok sitede `config:cache` yasağı kalktı.

### Değişti

- **Açılış hızlandı (her istek, ölçüm: sağlayıcıların açılışı ~316 ms → ~160 ms, geliştirme makinesinde):** kayıt
  SEO'su uçlarının (`seo/meta/{type}/{id}`) rota deseni sayfası olan kayıt türlerinin listesiydi; listeyi kurmak her
  istekte paketlerin site sayfalarını tarıyordu (~100 ms). Desen artık genel, tür uçta denetlenir (bilinmeyen tür
  yine 404). Carbon'un Laravel sağlayıcısı yüklenmiyor (`composer.json` → `dont-discover`): her istekte Carbon'un
  dil dosyalarını tarıyordu (~35 ms); çatı tarihi çevirirken dili zaten açıkça veriyor. Tanımı olan modül klasörü
  içi taranmadan modül sayılıyor.

### Yükseltme

- Paketin liste uçları işaretlenmeli (`paged`, `bounded`, `cursor`; docs/arac-paketi.md "Liste uçları"): işaretsiz
  uç canlıda çalışır, paketin kendi testinde düşer. İşaretleri kullanan paket `"kodmob": ">=6.2 <7"` ister. İçerik
  listesini okuyan özel kod `GET content/{type}` yanıtında artık sayfa alır (`per_page` en çok 100); bütün kayıtlar
  gerekiyorsa sayfaları gezin. Ürünün kendi uçları (`App\Project`) denetlenmez.
- Rota adları tekil olmalı (rota önbelleği; test düşürür): aynı olayı yazan ikinci uç adsız,
  `->defaults('event', 'x.y')`. Eski `admin/…` takma adlarının rota adları `legacy.` önekli; işlem geçmişinin olay
  türü değişmedi (`LogActivity::eventOf`).

### Düzeltildi

- **Bağımlılıkların güvenlik yamaları:** `composer audit` 7 pakette 27 uyarı veriyordu; ikisi yüksek (Laravel: özel
  hazırlanmış JSON gövdesi ve uç değerli sayı doğrulamasıyla hizmet dışı bırakma). Laravel 12.73 → 12.77, Guzzle
  7.18, CommonMark 2.10.12, Carbon 3.15.2, Symfony 7.4.26 (uyum aralıkları aynı); uyarı kalmadı.

## 6.1.0 — 2026-12-11

### Eklendi

- **`TRUSTED_PROXIES=cloudflare`:** Cloudflare'in vekil aralıklarına güvenir (`Core\Http\TrustedProxies`); IP ve CIDR
  listesiyle birlikte yazılabilir. `*` her adrese güvendiği için sunucu doğrudan da açıksa `X-Forwarded-For` ile IP
  uydurulup giriş kilidi ve güvenlik duvarı aşılabiliyordu; `.env` örneği artık `*` önermiyor, Güvenlik denetimi
  `cloudflare`'i öneriyor.

### Değişti

- **Paket tanımları her istekte denetlenmiyor:** denetim dosya sistemini tarıyordu (24 pakette ~90 ms). Sonuç
  `bootstrap/cache/kodmob-extensions.php`'de; paket yalnızca tanım dosyası ya da klasörü değişince (kurma, kaldırma,
  güncelleme), hepsi çatının sürümü değişince yeniden denetlenir.

### Kaldırıldı

- **Site üyeliğinden kalan köprü (6.0'da çatıya katıldı):** taşıma eşlemesi `member_moves`, `Modules\Users\MemberMove`,
  Site üyeliğinin eski tabloları (`members`, `member_*`; 6.0 boyunca salt okunurdu) ve eski kullanıcı adıyla gelen
  profil adresinin yönlenmesi (artık 404). Paketlerin kopyalama kodu da kalktı (Mesajlar 3.0.1, Sosyal 3.0.1,
  Kurumlar 1.0.1, Engelleme ve şikâyet 1.0.1, Nöbet 1.0.1); Mesajlar ve Sosyal 2.x'in eski tablolarını siler.
  Testlerin eski şema kopyası (`tests/fixtures/members-5x`, `Tests\Support\LegacyMembers`) da.

### Yükseltme

- **Üyesi olan 5.x sitesi önce 6.0.x'e:** taşıma orada. Üyeleri taşınmamış sitede 6.1'in migration'ı durur (paketlerin
  eski üye kimliği başka kişininkiyle çakışmasın).
- `.env`'de `TRUSTED_PROXIES=*` varsa: site Cloudflare arkasındaysa `TRUSTED_PROXIES=cloudflare`, değilse satırı silin.

### Düzeltildi

- **İlişki seçicisi başkasının taslaklarını da listeliyordu (6.0):** `GET /options/{type}` türün bütün kayıtlarını
  döndürüyordu. "Herkesin içeriği" yetkisi olmayan kişi artık yayındaki kayıtları ve kendi kayıtlarını görür.

## 6.0.2 — 2026-12-11

### Düzeltildi

- **App'in üst çubuğunda geniş ekranda zil ve kullanıcı sağa yaslanmıyordu:** ortak kabuğun boşluğu geniş ekranda
  gizliydi, o genişliği yalnızca yönetimin arama kutusu dolduruyordu. Arama bloğunun (`topbarSearch`) varsayılanı artık
  geniş ekranda boşluk; aramayı koyan yüzey onu değiştirir (`tests/shell-topbar.test.mjs`).
- **Kapsam politikası iki yerde atlanıyordu (6.0):** Genel bakış › Son değişenler bütün türlerin kayıtlarını, Silinenler'e
  taşıma (`POST /records/hide`) başkasının kaydını da kabul ediyordu. "Herkesin içeriği" yetkisi olmayan kişi artık
  yalnızca düzenleyebildiği türlerde kendi kayıtlarını görür ve siler; başkasınınki yokmuş gibi (404). Hazır rollerde
  açık yoktu (silme ve Genel bakış yetkisi Editör'de, o da herkesin içeriğini görür); elle kurulan rollerde vardı.

## 6.0.1 — 2026-12-10

### Düzeltildi

- **Kendi modülü ya da rolü olan projede dil testleri düşüyordu (6.0.0):** `PanelLanguageTest` projenin yetki ve ayar
  adlarının da İngilizcesini istiyordu (projenin İngilizcesi isteğe bağlı: `app/Project/messages.en.json`, eksik olan
  Türkçe kalır) ve mesaj kataloğunu projenin rollerinin adları olmadan karşılaştırıyordu (`kodmob:messages` onları
  `config/project.php`'den yazar). Çatının metinlerinin İngilizcesi yine eksiksiz istenir.
- **Geçiş rehberinde (5.x → 6.0) adımların sırası:** önce paketler, sonra tek `php artisan migrate` (komut satırındaki
  `kodmob:add` tablo kurmaz; migration'lar tarih sırasıyla koşar, çatının üye taşıması paketlerinkinden önce).
- **Aynı anda koşan iki projenin testleri geçici klasörde çakışabiliyordu:** testlerin geçici klasör adı daha seyrek
  çakışan `uniqid('', true)` ile (`node tools/yay.mjs` iki ürünü birlikte sınar; `mkdir(): File exists`).

## 6.0.0 — 2026-12-10

- **Kırıcı sürüm: tek giriş, yönetim ve app.** Sitenin üyeleri yönetimin kullanıcılarıyla tek kimlikte (Site üyeliği
  paketi kalktı, üyeler yükseltmede kişiye taşınır); herkesin hesabı ve işleri app'te (`/app/`), yönetim `/yonetim/`'de
  ve sadeleşti; üyeliğin işleri paket (Kurumlar, Engelleme ve şikâyet, Google / Apple / SMS ile giriş); yönetimin
  ekranları ve sunucunun mesajları İngilizce de; Kodmob'un paketleri yalnızca 6.x'te (yeni ana sürümleriyle). Geçiş
  adım adım [Rehber › 5.x'ten 6.0'a geç](docs/rehber/gecis-6.md)'de, yapılacaklar **Yükseltme**'de.

### Eklendi

- **App sayfasına kişiye göre koşul (6.0 aşama 5c1, K97):** paket, app sayfasını kişiye göre gösterir ya da gizler
  (`AppPageGates::define('<anahtar>', fn (User $u) => …)`, modülün `boot()`'unda; ör. "kişinin eczanesi var mı").
  `/auth/me` koşulların sonucunu `app_pages`'te verir; app menüsü ve adresleri koşulu tutmayan sayfayı gizler. Site
  üyeliğinin `AccountPages::gate`'inin app'teki karşılığı.
- **Paket sözlüğü (6.0 aşama 5b1, K96):** paketin metinlerinin (sunucu mesajları, modül kayıtlarının adları, tanımın
  adı, açıklaması, sayfaların adı, rehberi ve ipucu) İngilizcesi paketin kendi `messages.en.json`'unda (kod → metin);
  sunucu çatınınkiyle birleştirir, yönetim ve app menüsündeki paket sayfalarının adı isteğin dilinde gelir.
  `php artisan kodmob:messages --packages` kurulu paketlerin dosyasını günceller (var olan İngilizce kalır, eksik boş).
  Kodmob'un 22 paketinin `messages.en.json`'u dolu (5b2; 585 metin): adlar, açıklamalar, yetkiler, ayarlar, menü ve
  sunucu mesajları İngilizce arayüzde İngilizce. Paketlerin ekran şablonlarındaki metinler Türkçe kalır.
- **Paketlerin bağlantıları app'te (6.0 aşama 5a, K95):** `AppUrl` yönetimin `surface: app` iş sayfalarını da tanır
  ve kimlik alır (`AppUrl::to('briefs', id: 12)` → `/app/talepler/12`). Talepler 3.0.0, Görevler 3.0.0 ve Mağaza
  2.0.0'ın bildirimleri, e-postaları ve yönetimin aramasındaki sonuçları app'in adresini verir (yönetimden geçmez);
  iş sayfalarının İngilizce adresi (`briefs`, `tasks`, `calendar`, `approvals`, `orders`). Üçünün `kodmob` aralığı
  `>=5.0 <7`.
- **Duyurular app'te (6.0 aşama 4g2, K39, K94):** yayına giren duyuru giriş yapmış herkese açılır pencereyle çıkar
  (kabukta; açık sekmede dakikada bir ve sekmeye dönünce yoklar), kapatınca okundu sayılır. Bildirimler bölümünde
  Duyurular sayfası (`/app/duyurular`; sabitlenen üstte, okunmamış işaretli, "Hepsini okundu say"). Yayına girince anlık
  bildirimi açık cihazlara gider (dokununca Duyurular sayfası); zamanlanan duyurunun bildirimi beş dakikalık görevle
  (`announcements:announce`), her duyuru bir kez.
- **Duyurular (6.0 aşama 4g1, K39, K93):** çatının yeni modülü `Modules\Announcements`; yönetimde Duyurular sayfası
  (`/yonetim/duyurular`, İçerik bölümü, `km_manage_announcements`): başlık, metin, isteğe bağlı bağlantı, sabitleme,
  yayın zamanı (geleceğe zamanlanabilir) ve son gün; kartta durum ve kaç kişinin okuduğu. Uçlar: yönetim
  `GET /announcements/manage`, `POST /announcements`, `PUT|DELETE /announcements/{id}`; kişi `GET /announcements`
  (yayındakiler, `read`, `popup`) ve `POST /announcements/read`. Telefon uygulamasının Firebase servis hesabı Sistem
  Ayarları › Anlık bildirim'den Duyurular › Ayarlar'a taşındı (anahtar aynı: `push.fcm_credentials`). App tarafı 4g2'de.

- **Jarvis app'te (6.0 aşama 4f3, K21, K25, K92):** `/app/jarvis` (`/app/jarvis/<kimlik>` sohbeti açar; menüde kendi
  bölümü, `km_use_jarvis` olana), yönetimle aynı görünüm. Jarvis uçları yönetime giriş istemez (yönetime giremeyen
  personel de kullanır). App'teki sohbette araçlar kişinin çalışma alanıyla sınırlı: yönetimin uçlarının araçları
  (SEO, yönlendirme, sistem) ve sistem yetenekleri verilmez, içerik aracı verilir (`SkillRegistry::allowed`, istek
  yüzeyi `X-Kodmob-Surface`). Jarvis rehberi iki yüzeyin Kılavuz'unda (`surface: both`).

- **Paketin Kılavuz rehberi tanımından (6.0 aşama 4f2b, K20, K91):** `kodmob-tool.json` `guides` (yüzeyi, adı, özeti,
  koşulu, dil başına `guides/<ad>.{lang}.html`; `ToolManifest`), `GET /extensions` `guides`; rehber kendi yüzeyinin
  Kılavuz'una düşer. Talepler rehberi Talepler paketine taşındı (2.4.0; app'in Kılavuz'unda); çatının rehberi artık
  "Jarvis: yapay zekâ asistanı" (yönetimde), üye kayıtlarının onayı "App'e başlarken"e geçti. Eski
  `/yonetim/kilavuz/talepler` adresi rehber listesini açar.

- **App'in Kılavuz'u (6.0 aşama 4f2a, K20, K90):** `/app/kilavuz` (`/en/app/guide`; kullanıcı menüsünde), app'in
  rehberleriyle: "App'e başlarken" (Genel bakış, içerik ve görseller, bildirimler, Hesabım, İşlemlerim). Rehber yolla
  açılır (`/app/kilavuz/app`), bağlantıları app'in adresleri; tur yok. Rehberler yüzeye göre kayıtlı (`surface`):
  liste ve okuyucu iki yüzeyde ortak (`shell/guides.js`, `pages/panel/_guide-body.njk`), tur yönetimde.

- **İşlemlerim iki yüzeyde (6.0 aşama 4f1, K19, K89):** işlem kaydı işlemin nerede yapıldığını tutar (`events.surface`:
  `manage` ya da `app`; ön yüz `X-Kodmob-Surface` başlığıyla gönderir, `Core\Http\UiSurface`). Yönetimin İşlemlerim'i
  yönetimde yapılanları (eski ve başlıksız kayıtlar da), app'in yeni İşlemlerim'i (`/app/hesabim/islemlerim`,
  `/en/app/account/activity`; Hesabım'ın sekmesi, işlemi yazılan kişiye) app'te yapılanları gösterir; Tüm İşlemler
  hepsini (gizli "Nerede" sütunu). Son işlemlerim kartı kendi yüzeyininkini gösterir. `GET /history…` uçları oturumlu
  herkese açık (kapsam aynı; kişi listesi yalnızca Tüm İşlemler'i görene). `/auth/me` `activity`.

- **Siparişlerim app'te (6.0 aşama 4d3, K84):** Mağaza paketinin app sayfası `/app/siparislerim` (`/en/app/my-orders`;
  e-postası doğrulanmış kişiye): kişinin doğrulanmış e-postasıyla verilmiş siparişler (numara, tarih, durum, tutar). Uç
  `GET /v1/shop/my-orders` (oturum). Site üyeliği kalkınca yoktu.

- **Görevler, Rezervasyonlar ve Siparişler app'te (6.0 aşama 4d2, K81–K83):** Görevler 2.2.0 (`/app/gorevler`,
  `/app/takvim`, `/app/onaylar`; İş bölümünde), Rezervasyon 1.1.0 (`/app/rezervasyonlar`) ve Mağaza 1.1.0
  (`/app/siparisler`; Gelenler bölümünde) sayfaları app'te de açılır; uçları yönetime giriş yetkisi istemez. Kuponlar
  yönetimde kalır (K70).

- **İş sayfaları app'te (6.0 aşama 4d1, K81–K83):** paketin yönetim sayfası tanımında `"surface": "app"` varsa sayfa
  app'te de açılır: aynı betik ve şablon (tablo, takvim, ekler), adres `path` / `en`'den parametresiyle
  (`/app/talepler/12`), menüde Gelenler ya da İş bölümünde. App'in paket SDK'sı yönetiminkiyle aynı araçlar
  (`src/shell/sdk.js`: durum rozetleri, silme penceresi, dil adları, harita, grafik…); `GET /v1/extensions`'ın
  sayfalarında `surface`. Silme planı ve gizleme (`GET /v1/records/plan`, `POST /v1/records/hide`) yönetime giriş
  yetkisi istemez (tür yetkisi denetleyicide). İlk sayfa Talepler (`briefs` 2.2.0: `/app/talepler`; uçları
  `km_access_panel` istemez).

- **Medya app'te (6.0 aşama 4c, K78–K80):** yönetimin Medya sayfası app'te de (`/app/medya`, `/en/app/media`; aynı
  görünüm), İçerik bölümünde türlerden sonra. Görsel yönetimi yetkisi olan (kapsamıyla: herkesin içeriği yetkisi
  yoksa kendi görselleri) ve kısa formla kayıt giren kişi açar. `PUT /v1/media/{id}`, `GET …/usage`, `DELETE …` artık
  `km_submit_content` ile de (kişinin kendi görseli); kullanılan görseli zorla silmek, adresten indirme ve toplu temizlik
  `km_manage_media` ister (yetkisi olmayana 409: "önce oradan kaldırın"). Kullanıldığı yer içerik kaydıysa `type` ve
  `id` de döner; bağlantıyı yüzey kurar (app'te app'in düzenleyicisi ya da Kayıtlarım).

- **Kayıtlarım app'te (6.0 aşama 4b2, K69, K76–K77):** türün yetkisi olmayan kişi, üye girişli türde
  (`memberEntry()`) aynı adreste (`/app/icerik/<tür>`, `/app/olustur/<tür>`, `/app/icerik/<tür>/<kimlik>`) kısa formla
  çalışır: kendi kayıtları (durum, bitiş, ret gerekçesi, sitedeki adresi), sınır, yeni kayıt, düzenleme, yenileme,
  silme; görsel yüklemesi kotayla (`src/app/entries.js`, `pages/app/_entries.njk`). Menüde İçerik bölümünde.
  `GET /v1/auth/me` kişinin kısa formla girdiği türleri döndürür (`entry_types`). Onay ya da ret kaydın sahibine app'in
  zilinde kişisel bildirimle (`content.reviewed`, gerekçe iletide; bağlantı app'teki liste: `Account\AppUrl::content`,
  `PanelUrl::typeSlug`). Site üyeliği kalkınca bu karar sahibine ulaşmıyordu.

- **App'te içerik (6.0 aşama 4b1, K72–K75):** yönetimin içerik listesi ve kayıt düzenleyicisi app'te de açılır, aynı
  görünümler ve şablonlarla (kopya yok): `/app/icerik/<tür>`, kayıt `/app/icerik/<tür>/<kimlik>`, yeni kayıt
  `/app/olustur/<tür>` (İngilizcede `/en/app/content/…`, `/en/app/create/…`); türün adres parçası yönetimin kuralıyla
  (Türkçede `slug`'ı: `/app/icerik/blog`; İngilizcede adı: `/en/app/content/posts`).
  App'in menüsünde İçerik bölümü kişinin açabildiği türlerden (türün yetkisi); görsel seçme penceresi de app'te.
  Görünümler adresi yüzeyden alır (`src/shell/nav.js` `useNav`); türler `src/panel/content-types.js`, dil ve durum
  yardımcıları `src/panel/content-meta.js` (`panel/meta.js` yeniden dışa açar), yükleyicileri
  `src/panel/content-views.js`. App'in `href(ad, parametreler, sorgu)`'su yönetiminkiyle aynı biçim (parametresiz
  sayfada ikinci değişken sorgu, paketlerin SDK'sı değişmez); app'in `$store.session.can()` yetkiye bakar.
  `GET /v1/auth/me` yönetimin `/me`'siyle aynı adlarla `languages`, `seo`, `translator` da döndürür
  (`Core\Content\Languages::forPanel()`). Yönetimin liste ve düzenleyicisi 4e'ye dek yerinde (K73).

- **Üyenin içerik girmesi çekirdekte (6.0 aşama 4a2, K69):** yeni yetki "Kendi kayıtlarını girme"
  (`km_submit_content`, hazır rol Üye'de; yükseltmede kayıtlı Üye rolüne de). Türün yetkisi olmayan kişi üye girişli
  türde (`memberEntry()`) aynı içerik uçlarında (`v1/content/{tür}…`, `v1/schema/{tür}`) kısa formla çalışır
  (`Modules\Content\MemberEntry`; Site üyeliğinin Kayıtlarım kuralları: kapalı alanlar, tek dil, sınır, onay, kendi
  görselleri, görsel kotası); görsel yüklemesi `POST v1/media` kotayla. Ayarlar Üyelik'te: "Üye kayıtları onaydan
  geçsin" (`account.content_review`), "Üye başına görsel" (`account.media_limit`); Site üyeliğinin seçimleri yükseltmede
  taşınır. Onay bildirimi `content.pending`; kullanılmayan kısa form yüklemelerini günlük görev siler. App'teki sayfası
  4b2'de (Kayıtlarım).

- **Herkese açık profil çekirdekte (6.0 aşama 3g5a, K65):** sitenin `/uye/<kullanıcı-adı>/` sayfası (öbür dillerde
  `/member/…`; çatının rotası `profile`, kabuk `pages/profile`) kişinin hesabından: ad, kullanıcı adı, fotoğraf, katılma
  ayı; "Hakkında", telefon ve projenin alanları kişi Hesabım › Gizlilik'te açtıysa; e-posta hiçbir zaman. Profil
  kapalıysa sayfa yok, aranabilir değilse ya da bölümü yoksa arama motorlarına kapalı. Yönetime girebilen kişinin
  profili kendisi açana dek kapalı. Bölümler: kişinin yayındaki kayıtları (yeni ayar Üyelik › "Profilde kişinin
  kayıtları", Site üyeliğinin seçimi kopyalanır) ve paketlerin bölümleri (`PublicProfile::section()`; Sosyal:
  Gönderileri). Düğmeler yuvada (`profile.actions`): Mesaj gönder (Mesajlar), Engelle ve Şikâyet et (Engelleme ve
  şikâyet; paketin ilk site parçası). Kısa kart `PublicProfile::cards()` (Sosyal'in yazar adı profile bağlanır).
  Site üyeliğinden taşınırken adı değişen kişinin eski adresi yenisine 301. Site üyeliğinin profil sayfası kalktı.
- **Yönetimin arayüzü İngilizce, anahtarlı sözlükten (6.0, K24; ilk adım):** Türkçe ve İngilizce çatıyla gelir
  (`src/shell/lang/`), kullanıcı menüsünde içe aktarma olmadan seçilir. Kişi dil seçmemişse arayüz sitenin varsayılan dilinde
  (Türkçe sitede Türkçe, diğerlerinde İngilizce). Sözlük Alpine başlamadan iner: ekran baştan seçilen dilde çizilir,
  önce Türkçe görünüp sonra çevrilmez. Şablonda `x-t` / `$t`, betikte `t()`; eksik çeviri derlemeyi durdurur
  (`vite/ui-dictionary.js`). Anahtara geçenler: kabuk (üst çubuk, menü, bölüm ve sayfa adları, arama, bildirimler,
  kullanıcı menüsü, yetki uyarısı), ortak bileşenler (tablo, onay penceresi, silme ve geri yükleme), Genel Bakış, İşlemlerim,
  Tüm İşlemler, Kullanıcılar, Roller ve İzinler, Güvenlik, Medya (kitaplık, görsel seçici, dosya ekleri),
  Araç Pazarı, Geliştiriciler, Sistem Sağlığı, Asistan (Jarvis), Yasal belgeler, Sistem Ayarları (bütün sekmeler: yedekleme
  ve aktarım dahil) ve Proje Ayarları'nın formu, SEO (bütün sekmeler ve düzenleyicideki SEO kutusu),
  Projeler (alt site kurulumu ve Site Sihirbazı), Çoklu Dil (genel bakış, diller, adresler, ziyaretçi, sağlık),
  Sayfalar listesi, içerik düzenleyici (dil sekmeleri, yayın durumu, üye kaydı onayı, blog çevirileri, JSON içe / dışa
  aktarma, metin düzenleyici), form alanları (görsel, galeri, etiket, satırlar), içerik listeleri,
  Sayfa düzenleyici (üst çubuk, bölümler, blok kitaplığı, blok ayarları, Jarvis, yeni sayfa, yayın geçmişi), Tüm İşlemler
  ve Hızlı İşlemler'in kartları, panel aramasının sayfa ve ayar adları, panelin giriş ekranı (şifremi unuttum, yeni şifre,
  geçiş anahtarı mesajları), takvim, grafik ve harita bileşenleri, görünüm yoğunluğu düğmesi, Kullanım Kılavuzu'nun
  ekranı, menü turu ve rehber belgeleri (dil başına dosya, `panel/guides/<dil>/`), durum adları (içerik, kullanıcı,
  güvenlik kaydı, yönlendirme, 404, SEO notu), göreli tarih ve süreler ("3 dk önce", "dün", "6 sa 8 dk"), çatının içerik
  türleri (Blog, Blok sayfaları; projenin türleri profilin `panel.js`'inde, paketlerinki sunucudan), Bildirimler sayfası ve Profilim: çatının
  bütün ekranları. Sitedeki tablo sayfa
  Türkçeyse Türkçe, diğer dillerde İngilizce (önceden her dilde Türkçeydi).
  Oturumla gelen dil açılıştakinden farklıysa sayfa bir kez yenilenir.
- **Sunucunun mesajları arayüzün dilinde (6.0, K41):** hata mesajları ve form alanı hataları kişinin seçtiği dilde
  döner. İngilizcesi çatıyla gelir (`resources/messages.en.json`); içe aktarılan dilin mesaj çevirileri de sunucuda
  kullanılır, çevrilmemiş mesaj İngilizce. Sitede sayfanın dilinde: İngilizce sayfada form hatası İngilizce (önceden
  her dilde Türkçeydi). Dil ön yüzden `X-Kodmob-Lang` başlığıyla gelir (`Core\Http\UiLanguage`); yeni sabit mesajın
  İngilizcesi `messages.en.json`'a yazılır (test kilitli). Ayarların adı, açıklaması, birimi, seçenekleri ve grubu
  da (Proje Ayarları, Sistem Ayarları, Güvenlik, SEO): tanım Türkçe yazılır, `kodmob:messages` onları da kataloğa
  alır; ayarın yanıtında grup Türkçe anahtar olarak kalır, ekrandaki adı `group_label`. Projenin kendi metinlerinin
  İngilizcesi `app/Project/messages.en.json`'a (isteğe bağlı; eksik olan Türkçe kalır). Yetkilerin adı ve grubu,
  hazır rollerin adı ve açıklaması (Roller ve İzinler, Kullanıcılar, Profilim) da; kişinin verdiği rol adı olduğu
  gibi kalır. Sunucuda yanıta giden sabit metin `MessageCatalog::text('…')` ile yazılır, katalog onu da toplar.
  İşlem Geçmişi de (başlık, ayrıntı, sekmeler): kayıt Türkçe tutulur, okunurken çevrilir. Değişkenli metin
  `MessageCatalog::format('{count} kayıt', ['count' => $n])` ile yazılır (çevirinin çoğulu `|` ile:
  `"{count} record|{count} records"`). Sistem Sağlığı kartları da (çekirdeğin ve modüllerin kartları);
  `UiLanguage::using($dil, fn)` metinleri istekten bağımsız bir dilde kurar (e-posta, bildirim). Güvenlik
  denetimi, kurulum denetimi ve Çoklu Dil › Sağlık da; `kodmob:deploy` ve kurulum ekranı Türkçe kalır. İçerik
  türlerinin adları (`labels()`; projenin türünün İngilizcesi `app/Project/messages.en.json`'a) ve Genel Bakış
  (kartlar, Sıradaki adımlar) da. Sayfa düzenleyicinin blok kitaplığı da (blokların ve alanlarının adları,
  kategoriler, bölge adları; katalog `kodmob-frontend`'in `block.json`'larını ve şablonlarını tarar). Sayfaların adı
  (derleme `km-blocks.json`'a sitenin her dilindekini yazar: `pages[].names`) ve yasal belgelerin adı da. Çatının
  e-postaları alıcının panel dilinde: şifre yenileme (SMS de), şifre değişti, yeni cihaz uyarısı, aylık sağlık raporu,
  deneme e-postası (`UiLanguage::of($user)` / `ofEmail()`; `UiLanguage::using()` içinde kurulur). Bildirimler okuyanın
  dilinde: `NotificationService::notifyCapable()` / `create()` başlık ve iletiyi `Core\Http\Translatable::of(kalıp,
  değerler)` olarak da alır; kalıp saklanır, zilde okuyanın, anlık bildirimde alıcının dilinde kurulur (düz metin
  olduğu gibi). `NotificationService::KINDS` kalktı (tür süzgecinin adı çevrilerek verilir). Modüllerin adı ve
  açıklaması da (Araç Pazarı; katalog `kodmob-tool.json`'ları toplar). Ayarların, rollerin ve Araç Pazarı'nın
  değişkenli mesajları da ("{label}: tam sayı olmalı."; `MessageCatalog::format`); alanın hazır mesajları ("Bu alan
  gerekli.") artık katalogda. Kalan değişkenli mesajlar da (alt siteler, medya, SMS ve NetGSM'in hata kodları, uzak
  depo, kişilere mesaj, yapay zekâ, giriş kilidi); dış kaynağın hata metni geldiği gibi kalır. İçerik türünün
  yetki adı da ("Adding and editing {type}"; işlem kaydına Türkçesi yazılır). İçerik düzenleyicisinin alanları da
  (ad, yardım, seçenekler, bölüm adı; bölümün Türkçe adı `sectionKey`'de); mesaj taraması yorumları atlar. SMS
  ayarları, güvenlik kaydının türleri, girişin yanıt mesajları, uzaktan erişimin kısayolları, yapay zekâ
  sağlayıcısının, aramanın gruplarının, aktarma parçalarının ve arka plan işlerinin adları da.

- **Sayfalar'da etkin / pasif ve silme:** satırın menüsünden profilin derlenmiş sayfası (İletişim, Blog, yasal
  metinler…) pasife alınır: sitede 404, site haritasında ve llms.txt'te yok, ona giden bağlantılar (menü, alt bilgi,
  düğmeler) gizli; yeniden etkinleştirilir. Derlemede olduğu için silinmez. Blok sayfası yayından kaldırılır (yalnızca
  durumu değişir) ya da silinir. Ana sayfa, bulunamadı sayfası ve kayıt şablonu bu işlemleri almaz. Uç `PUT
  /admin/site-pages/{ad}` `{ active }` (`km_manage_pages`), işlem geçmişinde "Sayfa açıldı ya da kapatıldı"
  (`Site\Pages\PageSwitch`, `Renderer::routeOff`; 08-bloklar › Sayfayı kapatmak).

- **İletişim ve Blog Sayfa düzenleyicide:** iki sayfa ana sayfa gibi bölgeden çizilir (`contact.main`, `blog.main`);
  üst etiketi, başlığı, vurgusu, açıklaması ve öteki metinleri düzenleyicide yazılır, bölüm eklenir, sıralanır. Yeni
  çatı blokları: **İletişim** (`contact`: başlık, doğrudan iletişim kartı, Talepler'in formu) ve **Blog listesi**
  (`post-list`: yazılar, kategori hapları, RSS, boş liste yazısı). Karşılama bloğuna **Sayfa başlığı boyu**
  (`compact`). Başlangıç profilinin ilk blokları eski sözlük anahtarlarından (`@contact.hero.title`…): Metinler'de
  değiştirilmiş metin bloğun ilk haline taşınır.

- **Tek kimlik, ilk adım (6.0 aşama 3a, K8):** `users` siteye kayıt olan kişiyi de taşır: e-posta ve şifre boş
  olabilir (telefonla ya da dış hesapla gelen kişi; e-posta yine tekil), doğrulama ve onay zamanları
  (`email_verified_at`, `phone_verified_at`, `consent_at`), dil (`locale`), fotoğraf (`avatar_id`), profil ve gizlilik.
  Dış hesaplar yeni `user_identities` tablosunda (yöntem + dış kimlik tekil). Var olan kullanıcıların e-postası
  doğrulanmış sayılır. Hazır rol **Üye** (`member`): yönetimin yetkisi yok, yeni kaydın varsayılan rolü olacak.
  Üyelerin taşınması, giriş ve app sonraki adımlarda.
- **Üyeler kişiye taşınır (6.0 aşama 3b):** yükseltme Site üyeliği paketinin üyelerini `users`'a taşır
  (`Modules\Users\MemberMove`). Doğrulanmış e-postalı üye aynı e-postalı kullanıcıyla birleşir (kullanıcının rolü ve
  şifresi değişmez, boş alanları dolar); e-postası doğrulanmamış üye birleşmez, e-postasız ayrı kişi olur. Şifre, bağlı
  Google / Apple hesabı, telefon, dil, profil, kayıtları, görselleri, anlık bildirim abonelikleri ve bildirimleri
  taşınır; üye bir kez yeniden giriş yapar. Portal rolü bu projede rolse o verilir, değilse Üye. Rapor
  `users.member_move` seçeneğinde (ayrılan e-postalar, karşılıksız ya da ikinci roller). Eşleme `member_moves`
  tablosunda (paketler kendi tablolarını bununla çevirir); eski üye tabloları 6.0 boyunca silinmez. Kaydın sahibi
  artık kişi (`owner_type = 'user'`); eski yedekteki üye sahipliği taşınmış kişiye bulunur.
- **Kapsam politikası (6.0 aşama 3c):** kişi içeriğin yalnızca kendi kayıtlarını görür ve değiştirir; bütün içeriği
  görmek yeni **Herkesin içeriği** yetkisi (`km_all_content`: Editör, Yönetici, Sistem Yöneticisi). Panelde eklenen
  kaydın sahibi ekleyen kişi; blog yazısının sahibi yazarı. Liste, kayıt, kaydetme, silme, onay, çeviri bağlama, genel
  bakış, panel araması, kaydın SEO alanları (SEO yetkisi yoksa) ve görsel kitaplığı (görselin sahibi yükleyen;
  temizlik de kendi görselleri) bu kurala uyar; başkasının kaydı yokmuş gibi döner (404). Sıralama herkesin
  kayıtlarına dokunduğu için yalnızca bu yetkiyle. **Yazar** artık yalnızca kendi yazılarını ve görsellerini görür.
  Yükseltmede yetkileri değiştirilmiş ya da projede eklenmiş, içerik düzenleyen rollere bu yetki verilir (Yazar
  hariç), davranışları değişmez.
- **Herkesin girişi ve girişten sonraki zincir (6.0 aşama 3d):** yeni çekirdek modül **Üyelik** (`account`). Üye de
  yönetimin kullanıcısı da aynı uçlardan girer (`auth/token`, `auth/passkey`; kullanıcı adı, e-posta ya da doğrulanmış
  telefonla); yanıtın `next`'i sonraki adımı söyler (e-posta doğrulama, zorunlu iki adımlı doğrulamayı açma, yönetim ya
  da app), yönetimin uçları rolün yetkisiyle kapalı kalır. Giriş yöntemi sözleşmesi `ProvidesLoginMethods` (şifre ve
  geçiş anahtarı yerleşik; Google, Apple, SMS paketlerden gelecek), yöntem listesi `GET /auth/methods`. İki adımlı
  doğrulama her yöntemde zincirin adımı: kod istenince yanıt bir bilet verir, kod bilete `POST /auth/two-factor` ile
  (5 dk, 5 deneme). Onay bekleyen hesap girmez (`km_account_pending`). Zorunlu iki adımlı doğrulamaya **Yönetime
  girenler için** seçeneği geldi; **Herkes için** artık üyeleri de kapsar, kayıtlı "Herkes için" yükseltmede "Yönetime
  girenler için" olur. Panelin giriş ekranı yönetime giremeyen hesabın oturumunu kapatıp siteye yönlendirir.
- **Kayıt ve e-posta doğrulama (6.0 aşama 3d):** Ayarlar › Üyelik › **Kayıt**: kapalı (varsayılan; hesapları yönetim
  açar), açık, onaylı. Kayıt `POST /auth/register` (tuzak alan, doldurma süresi, onay kutusu, şifre kuralı; rol Üye):
  açıkta kişi hemen girer, onaylıda yönetime bildirim gider ve kişi Kullanıcılar'da **Etkinleştir** ile onaylanınca
  e-posta alır (listede yeni durum "Onay bekliyor"). Her kayıtta e-postaya 6 haneli kod ve bağlantı gider (kod 60 dk,
  5 deneme; bağlantı 24 saat; saatte 3 gönderim): `POST /auth/verify`, `GET /auth/verify`, `POST /auth/verify/resend`.
  `GET /auth/me` kişinin özetini ve sonraki adımını verir. Site üyeliği paketi kurulu ve üyesi olan sitede yükseltme
  kaydı açık yapar.
- **Giriş sayfaları (6.0 aşama 3e):** kök dizinde, ziyaretçinin dilinde, yalın sayfalar (sitenin menüsü yok; logo,
  dil seçici, kart): `/giris/`, `/kayit-ol/`, `/sifremi-unuttum/`, `/sifre-yenile/`, `/e-posta-dogrula/` (İngilizcesi
  `/en/login/`, `/en/register/`, `/en/forgot-password/`, `/en/reset-password/`, `/en/verify-email/`). Şifre, iki
  adımlı doğrulama, geçiş anahtarı, kayıt (ayar kapalıysa açıklama), şifremi unuttum, e-posta doğrulama (şimdilik
  geçilebilir). Proje bir kartı ya da kabuğu kendi profilinde değiştirir. Şifre yenileme e-postasının bağlantısı bu
  sayfaya kişinin dilinde gider, e-postalar ve SMS "panel şifreniz" demez; e-posta doğrulama bağlantısı doğrulama
  sayfasına döner. `GET /auth/methods` kayıt ayarını ve şifrenin en kısa uzunluğunu da verir.
- **Yönetimin giriş ekranı kalktı (6.0 aşama 3e):** yönetim oturumsuzken sitenin giriş sayfasına gider ve girişten
  sonra istenen sayfaya döner; oturumu düşen sayfa da oraya gider. Yönetime giremeyen hesapla (Üye) yönetim açılırsa
  giriş sayfası nedenini yazar, başka hesapla girilebilir. E-postadaki eski şifre yenileme bağlantısı (`?sifirla=`)
  yeni şifre sayfasına yönlenir. Yönetime girebilen kişi e-posta doğrulama adımını beklemez (eskisi gibi doğrudan
  yönetime); adım Üye içindir. Panel sözlüğünün `login.*` metinleri kalktı (`login.pk.*` kalır).
- **App (6.0 aşama 3f, K5, K51, K52):** herkesin hesabı ve işleri `/app/`'te (diğer dillerde `/en/app/` gibi).
  Yönetimle aynı kabuk (üst çubuk, başlatıcı menü, telefonda alt menü, tema ve yoğunluk), kendi menüsü ve sayfaları:
  şimdilik Genel bakış (e-postası doğrulanmamışsa uyarı; Hesabım'a, siteye ve yönetebilene yönetime kısayol) ve
  Hesabım'ın hesap bilgileri (ad, kullanıcı adı, e-posta, rol; düzenleme sonraki adımda). Arayüz adresin dilinde, çatının
  sözlüğünde olmayan dilde İngilizce. Üye girişten sonra (istenen sayfa yoksa) app'e gider; yönetime girebilen kişi
  eskisi gibi yönetime. Oturumsuz açılan app giriş sayfasına gider ve girişten sonra aynı sayfaya döner. Sayfa adı öbür
  dilinkiyle yazılırsa (`/app/account`) doğrusuna döner. Sunucu kökün altındaki her adreste o dilin kabuğunu verir
  (rota `spa`; sayfa önbelleğine girmez, arama motorlarına kapalı). Şablonda adresi `url('app')`.
- **Hesabım app'te, herkesin (6.0 aşama 3f3a, K54, K55):** iki sekme. **Profil** (`/app/hesabim/profil`,
  `/en/app/account/profile`): fotoğraf (yüklenen görsel, Medya'da kişinin; yoksa baş harfler, üst çubukta da), ad ve
  e-posta, yönetime girebilene Yetkilerim. **Giriş yöntemleri** (`/app/hesabim/giris-yontemleri`, `/en/app/account/sign-in`):
  şifre, iki adımlı doğrulama, geçiş anahtarları, açık oturumlar. Yeni e-posta adresi doğrulanınca geçer: kod yeni
  adrese gider, kod girilene dek şu anki adres geçerli (onunla girilir), geçince eski adrese "e-posta adresiniz
  değişti" gider; kod yeniden istenebilir, değişiklikten vazgeçilebilir. Hesabın uçları (`PUT /me`, `me/password`,
  `me/two-factor/*`, `me/passkeys*`, `me/sessions*`, yeni `me/avatar`, `me/email/confirm|resend`, `DELETE me/email`)
  oturumu olan herkese açık; `GET /me` yönetimin açılış verisi olarak yönetime girebilene kalır. `GET /auth/me` hesabın
  tamamını verir (fotoğraf, bekleyen e-posta, iki adımlı doğrulama, yetkiler). Üye'nin kendi hesabındaki işlemleri
  İşlem Geçmişi'ne yazılmaz (girişi gibi); yönetebilenin değişiklikleri yazılır (`profile.email_changed` yeni).
  Yeni cihaz e-postasının bağlantısı Giriş yöntemleri'ne gider. Yönetimin araması (şifre, iki adımlı doğrulama, geçiş
  anahtarları, oturumlar, fotoğraf) app'teki yerini açar.
- **App'te bildirimler (6.0 aşama 3f3b, K56):** app'in üst çubuğunda zil ve Bildirimler sayfası (`/app/bildirimler`,
  `/en/app/notifications`; durum ve tür süzgeci, okundu / okunmadı, sil, bu cihazda anlık bildirim). Bildirimin yeri
  gönderilişinden: `NotificationService::notifyCapable()` (yetkiye) yönetimin zilinde, `->create()` (kişiye) app'in
  zilinde; yeni `notifications.surface` sütunu. Uçlar `?surface=manage|app` ile (verilmezse ikisi, eski istemciler
  gibi); "hepsini okundu say" ve "okunmuşları sil" yüzeyinde kalır. Bildirim ve anlık bildirim uçları oturumu olan
  herkese açık (Üye de). Bağlantısız bildirimin anlık bildirimi dokununca kendi yüzeyinin Bildirimler sayfasını açar;
  service worker bildirimin adresini aynı yüzeyin açık penceresinde açar. Ortak mantık `src/shell/notifications.js`
  (`panel/notifications-page.js` kalktı); app'in zili açık sekmede dakikada bir ve sekmeye dönünce yenilenir.
- **Hesabım: telefon ve hesabı silme (6.0 aşama 3f4a, K57, K58):** Profil'de telefon kartı. SMS sağlayıcısı ayarlı
  sitede yeni numaraya kod gider, kod girilince numara değişir ve doğrulanmış sayılır (girişte kullanılır); bugünkü
  doğrulanmamış numara "Doğrula" ile aynı yoldan. SMS'siz sitede numara doğrulanmadan kaydedilir (girişte sayılmaz).
  Doğrulanmış numara tekil; e-postası olmayan kişinin doğrulanmış numarası kaldırılamaz. Uçlar `PUT /me/phone`,
  `POST /me/phone/confirm|resend`, `DELETE /me/phone/pending`. **Hesabı sil** (`DELETE /me`, KVKK): yönetime giremeyen
  kişi şifre ve onay sözcüğüyle (SİL / DELETE) siler; oturumlar, jetonlar, geçiş anahtarları, dış hesaplar, bildirimler,
  anlık bildirim cihazları, fotoğraf, kullanılmayan yüklemeler ve Jarvis konuşmaları gider, içerik kayıtları
  Silinenler'e taşınıp kişiden ayrılır. Yönetime girebilen hesap app'ten silinemez (açıklama görünür). Yeni kancalar
  `Core\Hooks\ProvidesPersonalData` (`personalData()`: kişinin verisi, dışa verme için) ve `ErasesPersonalData`
  (`erasePersonalData()`: hesap silinirken): kişiye bağlı satır tutan modül ve paket uygular. `GET /auth/me` yeni
  `phone_pending`, `sms`, `can_delete`. İşlem geçmişinde `profile.phone_changed` (yönetebilenin).
- **Hesabım: Gizlilik ve İletişim tercihleri (6.0 aşama 3f4b, K59, K60):** iki yeni sekme. **Gizlilik**
  (`/app/hesabim/gizlilik`, `/en/app/account/privacy`): herkese açık profil açık / kapalı, arama motorlarına açık mı,
  profil bilgileri (Hakkında ve projenin `member_fields` alanları) ve her birinin profilde görünmesi, telefonun
  görünmesi; **Verimi indir** (`GET /me/export`: hesabın bilgileri, giriş yöntemleri, oturumlar ve modüllerin
  `personalData()`'sı tek JSON dosyasında, gizli değer yok). Ayarlar `users.privacy`, değerler `users.profile`'da
  (`GET|PUT /me/privacy`); taşınan üyelerin düz biçimli açıklıkları okunur. Herkese açık profil sayfası paket emekli
  olurken çekirdeğe gelir. **İletişim tercihleri** (`/app/hesabim/iletisim`, `/en/app/account/communication`;
  `GET|PUT /me/contact`): duyuru ve bilgilendirme iletileri için e-posta ve SMS izni (varsayılan açık), iletilerin dili.
  Kullanıcılar › SMS / e-posta gönderimi izni kapalı kişiyi atlar ("İletişim izni yok"); güvenlik ve hesap iletileri
  izinden bağımsız. `UiLanguage::of()` önce kişinin ileti dilini (`users.locale`; kayıtta sayfanın dili) okur, sonra
  panel dilini; `UiLanguage::choices()` seçilebilen diller.
- **Google, Apple ve SMS ile giriş paketleri (6.0 aşama 3g1, K61):** dış hesapla girişin ortak akışı çekirdekte
  (`Account\ExternalLogin`): sağlayıcıya gidiş, durum çerezi, dönüşte tek kullanımlık anahtarla giriş sayfası,
  `POST /auth/external` ile girişten sonraki zincir (iki adımlı doğrulama dahil). Kişi bağlı hesabıyla ya da sağlayıcının
  doğruladığı e-postayla (yalnızca o e-postayı doğrulamış hesapla) bulunur, yoksa kayıt açıksa Üye olarak açılır.
  Yeni paketler: **Google ile giriş** (`google-login`), **Apple ile giriş** (`apple-login`), **SMS ile giriş**
  (`sms-login`: "Telefonla gir", numaraya gelen kodla giriş, numaranın hesabı yoksa ad ve onayla hesap). Site
  üyeliği paketinin Google ve Apple ayarları paketlere taşınır (migration). Hesabım › Giriş yöntemleri'nde **Bağlı
  hesaplar** (bağla, kaldır; son giriş yöntemi kaldırılamaz; `GET|POST|DELETE /me/identities`). Giriş ve kayıt
  sayfalarında yöntemlerin düğmeleri.
- **Paketlerin app sayfaları (6.0 aşama 3g2, K63):** paket `kodmob-tool.json`'da `app` listesiyle app'e sayfa ekler
  (yönetimin `panel` sayfaları gibi): adres ve ad dil başına (`{"tr": "kurumlarim", "en": "organizations"}`), menüdeki
  bölümü ve sırası, kimin göreceği (`can`: oturumu olan herkes, `verified` ya da bir yetki), derlemesiz betik
  (`app/*.js`) ve dil başına şablon (`app/orgs.{lang}.html`). `GET /v1/extensions` `app` listesini verir, app açılırken
  sayfaları adreslere ve menüye ekler, sayfa açılınca yükler. Panel SDK'sı (`/panel/sdk.js`) app'te de çalışır
  (`surface: 'app'`). Sunucu paketin app sayfasının adresini `AppUrl::to('<anahtar>')` ile kurar.
- **Kurumlar paketi (6.0 aşama 3g2, `orgs`):** kişiler kurumlara (oda, hastane, okul, ekip) sahip, yönetici ya da üye
  olarak bağlanır; davet e-postayla ya da telefonla (SMS). app'te **Kurumlarım**: kurumlarım, davetler (katıl, reddet),
  davet bağlantısı (`/app/kurumlarim?davet=`), kurum açma ("Kim kurum açar" ayarı izin veriyorsa, e-postası doğrulanmış
  kişi), yönetici ve sahibe kurumun kişileri (davet, rol, unvan, çıkarma, bekleyen davetler). Yönetimde Gelenler ›
  **Kurumlar** (Site üyeliği paketindekinin yerine; görmek `km_view_users`, değiştirmek `km_manage_users`). Uçlar
  `v1/orgs/*` ve `v1/admin/orgs/*`; tabloları `orgs`, `org_members` (kişi: `user_id`), `org_invites`. Kurulurken Site
  üyeliğinin kurumları, taşınmış üyeleriyle (`member_moves`), süresi dolmamış davetleri ve "Kim kurum açar" ayarı kopyalanır.
  Hesap silinirken son sahiplik kurumdaki en eski yöneticiye (yoksa en eski kişiye; kimse yoksa kurum silinir) geçer;
  kişinin verisinde kurumları; yedekte kendi bölümü.
- **Engelleme ve şikâyet paketi (6.0 aşama 3g3, `safety`):** kişi istemediği kişiyi kullanıcı adıyla engeller, app'te
  **Hesabım › Engellediklerim**'de görür ve kaldırır (engellenen bunu öğrenmez). Profili ve araçların içeriğini (mesaj,
  gönderi, yorum; araçlar 3g4'te bağlanır) şikâyet eder: neden, isteğe bağlı açıklama, şikâyet anındaki metnin kopyası;
  günde en çok 20, aynı içeriğe tek açık şikâyet. Yönetimde Gelenler › **Şikâyetler** (yeni yetki `km_moderate_reports`):
  gerek yok, içeriği kaldır (aynı içeriğin öteki şikâyetleri de kapanır), kişiyi kapat (pasife alır, oturumlarını
  kapatır; yönetime girebilen kişi buradan kapatılmaz). Yeni şikâyet yetkisi olanlara yönetimin zilinde. Uçlar
  `v1/blocks`, `v1/reports`, `v1/admin/reports`; tabloları `safety_blocks`, `safety_reports`. Kurulurken Site
  üyeliğinin engelleri ve şikâyetleri taşınmış üyelerle kopyalanır. Kişinin verisinde engelledikleri ve şikâyetleri;
  hesabı silinince engeller gider, şikâyetle bağı kalkar. Araçlar için `Blocks::between()` ve `Reports::subject()`.
- **Paketin app sayfası Hesabım'ın sekmesi olabilir (K63'ün eki):** `section: "account"` ve adres `hesabim/…`
  (İngilizcesi `account/…`).
- **`Sql::resetSequence($tablo)`:** kimliği verilerek yazılan satırlardan sonra PostgreSQL'in sayacı en büyük
  kimliğin üstüne (yedekten geri yükleme ve veritabanı taşıma da bunu kullanır; paketlerin kopyalama migration'ları için).

### Kaldırıldı

- **Site üyeliği paketi (`members`), kırıcı (6.0 aşama 3g5c, K65, K67):** hesap, Hesabım, herkese açık profil, giriş
  yöntemleri, kurumlar, mesajlar, sosyal, engelleme ve şikâyet çatıya ya da kendi paketlerine geçti; paketin kaynağı
  kalktı. Çatı `members` anahtarlı paketi yüklemez ve kurmaz (`Extensions::RETIRED`; Paketler'de nedeniyle görünür).
  Üyeler ve kayıtları yükseltmede kişilere taşınır, eski tablolar 6.0 boyunca salt okunur (6.1'de silinir). Kalkanlar:
  Gelenler › Üyeler ve Üye şikâyetleri, `kodmob:users-to-members`, `km_member` oturumu, portalın kayıt defteri
  (`Core\Portal\PortalRegistry`; `ProvidesPortal*` kancaları ve tanımın `account` / `portal` alanları 7.0'a dek
  etkisiz), `Router::portal()`, e-ticaret tarifindeki `members`. Çatının Apple test anahtarı genel adıyla
  (`tests/fixtures/keys/p256-test.p8`); eski üye şeması taşıma testleri için `tests/fixtures/members-5x`
  (`Tests\Support\LegacyMembers`). Kayıtlarım ve Siparişlerim 4. aşamada app'e gelir.

- **Site üyeliği › yönetimdeki Kurumlar sayfası (paketin 2.1.0'ı; 6.0 aşama 3g2):** yerine Kurumlar paketinin sayfası
  (aynı adres, `/yonetim/kurumlar`). Uçları `v1/admin/member-orgs/*` kalktı (yeni: `v1/admin/orgs/*`). Site üyeliğinin
  üye kurumları (Hesabım › Kurumlarım, `v1/members/orgs/*`) Nöbet için 3g5'e dek yerinde.

- **3. Arayüz Portalı'nın ön yüzü, kırıcı (6.0, K53):** `/app/`'te artık app. `site.config.js` `portal` seçeneği ve
  profilin `portal.js`'i yok sayılır; derleme portalı üretmez, Hesabım (`/hesap/`) portala yönlenmez. Paketlerin portal
  sayfaları (`kodmob-tool.json` `portal`, `ProvidesPortalPages`) ve sunucunun portal uçları üyeliğin taşınmasına (3g)
  dek kalır ama ön yüzü yok: portalda sayfası olan paketin bu sayfaları o zamana dek açılmaz. Sitenin üye bileşeninde
  (`$store.member`) `portalUrl()` kalktı; `can()` aynı (`src/ui/site/member-access.js`).
- **Yükseltme:** profil şablonunda `$store.member.portalUrl(…)` varsa app'in adresine çevrilir (`url('app')`); profilin
  `portal.js`'i silinebilir.
- **Yönetimin Profilim'i, kırıcı (6.0, K55):** hesap app'te (Hesabım). `/yonetim/profilim` ve yönetimdeki bağlantıları
  app'in Hesabım › Profil'ine gider; kullanıcı menüsünde "Hesabım". Panelin dili kullanıcı menüsünde (tema ve
  yoğunluğun yanında). Zorunlu iki adımlı doğrulamada yönetim kişiyi app'in Giriş yöntemleri'ne gönderir. Gravatar
  kalktı: `GET /me`'nin `avatar_url`'ü ve Kullanıcılar listesinin `avatar_url`'ü yok, `GET /me` `avatar` (yüklenen
  fotoğraf ya da null) verir; `capability_groups` `GET /auth/me`'de. `PUT /me` telefonu artık değiştirmez (SMS
  doğrulamasıyla 3f4'te). Panelin `src/panel/profile.js`'i kalktı, `two-factor.js` ve `passkeys.js` `src/app/account/`'ta.
- **Yükseltme:** projenin panel sayfası `href('profile')` ile Profilim'e bağlantı veriyorsa bağlantı çalışır (app'e
  döner); doğrudan `accountUrl()` (`src/panel/account-link.js`) kullanılabilir.
- **Panelin ekranda çeviren katmanı (`src/panel/i18n.js`), kırıcı (6.0, K40):** çatının bütün ekranları anahtarlı
  sözlükte. Panel dili dosyası anahtarlı (`kodmob-panel-lang/2`): her anahtar Türkçesi ve İngilizcesiyle, çevirisi
  `text`'te (çoğul biçim nesne). Derleme `km-panel-strings.json`'a sözlüğün kataloğunu yazar (önceden şablonlardan
  toplanan Türkçe metinler). İçe aktarılan dilin çevirileri oturumla iner, çatının sözlüğünün (yoksa İngilizcenin)
  üstüne yazılır ve tarayıcıda saklanır; çevrilmeyen anahtar İngilizce kalır (önceden Türkçe). Eski dosya
  (`kodmob-panel-lang/1`) da içe aktarılır, saklanmış eski diller okunurken bir kez dönüştürülür: Türkçe metin
  sözlükteki anahtarına eşlenir. Ön yüzün mesaj çevirisi (`useMessageTranslator`) kalktı (sunucu çevirir, K41).
  Panel SDK'sının `pt()`'si metni olduğu gibi döndürür (uyumluluk). Paketlerin panel sayfaları Türkçe kalır (kendi
  sözlükleri 5. aşamada).
- **Çoklu Dil › Metinler sayfası:** sayfa metinlerinin tek düzenleme yeri Sayfa düzenleyici. Uçlar `GET|PUT
  /admin/texts`, `POST /admin/texts/translate` ve yetki `km_manage_texts` kalktı (rollerde kalan değer yok sayılır).
  Eski adres `/panel/diller/metinler` ve hızlı işlemdeki / rol menüsündeki "Sayfa metinleri" Sayfa düzenleyiciye
  açılır. Kayıtlı metinler (`Content\PageTexts`) silinmez: `tx()` ile basılan eski sayfalarda ve blokların ilk halinde
  sürer; yedek, dışa aktarım ve site sihirbazı onları taşımaya devam eder.
- **Yükseltme:** projenin kendi sayfası `tx()` kullanıyorsa (profilin kopyalanmış İletişim / Blog'u gibi) metinleri
  panelde artık düzenlenmez; sayfa bölgeye çevrilir (`{{ zone('contact.main', 'İletişim') }}`, ilk bloklar
  `site.config.js` `zones`'una; 08-bloklar › Sayfa metninden bloğa geçiş).

### Düzeltildi

- **App'te yönetime giremeyen kişinin tablosu (6.0 aşama 4f2b):** ortak tablo canlı şerit için yönetimin değişiklik
  ucunu (`/changes/cursor`) istiyordu, yönetime giremeyen personelde 403 ve konsol hatası. Canlı şerit yönetime
  girebilene açık (liste kendiliğinden tazelenmez, dikkat.md).
- **İçerik listesinde arama varken sürükleyerek sıralama açık kalıyordu:** 6.0'ın "herkesin içeriği" koşulu (3c)
  tablonun arama, süzgeç ve sıralama denetimlerinin yerine geçiyordu; aramada süzülmüş kayıtların sırası
  kaydedilebiliyordu. Tablonun sıralama koşulu (`reorder.when`) artık ek koşul: arama ya da süzgeç varken sıralama kapalı,
  ipucu görünür; koşulu tutmayan kişiye ipucu çıkmaz.
- Uçtan uca senaryolarda kayıt kaydetme ve sıralama bekleyişleri içerik uçlarının 6.0 adresini (`/v1/content/…`)
  de tanır (4a1'den beri yönetim yeni adresi kullanıyordu; `saveEditor`, Tablo senaryosu).

- **Yöneticinin değiştirdiği telefon doğrulanmış kalmıyor:** Kullanıcılar'da numara değişince doğrulaması düşer
  (`UserService::update`). Önceden doğrulanmış numaranın yerine yazılan yeni numara doğrulanmış sayılıyor, girişte
  kullanılabiliyordu (6.0 aşama 3d1'den beri telefonla giriş var).
- **Bloğun içindeki yuva dolar:** `<!--km:slot …-->` artık bölgeler çizildikten sonra doldurulur (`Renderer`);
  önceden bir bloğun şablonundaki yuva boş kalıyordu.
- **İşlem geçmişinde Sayfa düzenleyici "Site" grubunda:** düzen yayınlama, taslak atma, blok kitaplığı ve sayfa açma /
  kapama "Diğer" yerine "Site"de (`EventGroups`).

- **İçi boş modül klasörü açılışı durdurmaz:** eski bir sürümden boş kalan `app/Modules/<Klasör>/` (git boş klasörü
  izlemez; ör. 4.x'in `Briefs`, `License` klasörü) modül sayılmaz (`Modules::moduleDirs`). 5.0.0–5.0.1'de "Çatının
  modülünün tanımı yok ya da bozuk" diye açılış duruyordu. Dosyası olup tanımı olmayan klasör yine hata verir.

- **Site üyeliği 2.0.1:** paketin testi Mağaza paketi kurulu olmayan projede de geçer (Siparişlerim'in örnek siparişi
  yalnızca `commerce_orders` tablosu varsa yazılır). Kod aynı.

- **Bağlantıyla kurulu paketi kaldırmak kaynağını silmez:** Araç Pazarı › Paketi kaldır, paket klasörü bir bağlantıysa
  (çatının deposu, `tools/paketler.mjs bagla`) yalnızca bağlantıyı kaldırır; önceden Linux ve macOS'ta bağlantının
  içine girip kaynağı (`paketler/<anahtar>/`) siliyordu (`ToolInstaller::remove`).

### Değişti

- **Kodmob'un paketleri 6.x'te, kırıcı (6.0 aşama 5d):** uyum aralığı `>=6.0 <7` (5.x sürümleri 6.0'da yüklenmez,
  6.0 sürümleri 5.x'te). 6.0'da değişmeyenler ana sürümle: Rezervasyon, Domain arama, Teklif hesaplayıcı, Oteller
  2.0.0; Birlikte çalışma, Harita, NetGSM SMS, Haber kaynakları, Bülten, PayTR, Stripe, Lisans kilidi 3.0.0 (Lisans
  kilidinin İngilizcesiyle); Merhaba 0.3.0. 6.0'da ana sürüm alanlar (Talepler, Görevler, Mesajlar, Sosyal 3.0.0;
  Mağaza 2.0.0) ve yeniler (Kurumlar, Engelleme ve şikâyet, Google / Apple / SMS ile giriş 1.0.0) sürümlerinde.
  Nöbet 1.0.0: eczacı app'te (Nöbetlerim), oda Kurumlar paketinde (Oda yönetimi). Örnek aralıklar (`ToolManifest`,
  belgeler) `>=6.0 <7`. Çatıyla gelen katalog (`resources/marketplace/catalog.json`) Keşfet'in 6.0 sürümleriyle.
- **Yönetime giriş rolde açılıp kapanır (6.0 aşama 4e3, K88):** rol düzenleyicisi her role "Yönetime giriş"i eklemiyor;
  yetkisi olmayan personel rolü app'te çalışır (içerik, görseller, iş sayfaları, Genel bakış kartları), yönetime
  giremez, işlemleri İşlem Geçmişi'ne yazılır (yalnızca hazır Üye rolününkiler yazılmaz). Genel bakış kartlarının uçları
  (`GET /admin/dashboard`, `PUT|DELETE /me/dashboard`) yönetime giriş istemez, `km_view_overview` ister. Eski
  `admin/content…` adresleri yönetim yetkisi istemeye devam eder (K68). Yükseltmede rollerin yetkisi değişmez.

- **Genel bakış ikiye ayrıldı (6.0 aşama 4e2, K87):** yönetimin Genel bakış'ı sistemin özeti (Sıradaki adımlar, Proje
  modülleri, Jarvis, alan adı, haber ve bülten kartları); içerik ve iş kartları (İçerik, Son değişenler, İçerik durumu,
  Hızlı taslak, Talepler, Satış, Son siparişler, görev kartları) ile "Yeni görev" ve "İçerik ekle" app'in Genel
  bakış'ında, yönetime girebilen ve Genel bakış yetkisi olan kişiye. Son işlemlerim ve Bildirimler ikisinde. Kartın
  tanımında `surface` (`manage` | `app` | `both`), uç `GET /admin/dashboard?surface=app`, kişinin düzeni yüzey başına
  (`PUT|DELETE /me/dashboard?surface=app`). Paket sürümleri: Talepler 2.3.0, Görevler 2.3.0, Mağaza 1.2.0.

- **Yönetim sadeleşti (6.0 aşama 4e1, K85–K86):** içerik türlerinin listesi ve kaydı, Medya ve app'te açılan iş
  sayfaları (Talepler, Görevler, Takvim, Onaylar, Siparişler, Rezervasyonlar) yönetimin menüsünden, rol menüsü
  kataloğundan ve mobil alt menüden kalktı; eski adresleri (yer imi, e-posta, bildirim) app'teki karşılığına gider
  (`/yonetim/blog/12` → `/app/icerik/blog/12`, `/yonetim/talepler/3` → `/app/talepler/3`). Blok sayfaları (Sayfalar,
  Sayfa düzenleyici) yönetimde kalır. Yönetimin üst barında ve kullanıcı menüsünde "App'e git". Paketlerin her sayfadaki
  parçaları (`panel_shell`; Birlikte çalışma) ve değişiklik nabzı (listelerin canlı şeridi) yönetime girebilene app'te
  de çalışır. Onay bekleyen üye kaydının
  bildirimi app'teki kaydı açar (`AppUrl::content($tür, $dil, $kimlik)`).

- **İçerik, şema, görsel ve ek uçları kaynağın adresinde (6.0 aşama 4a1, K37, K68):** `v1/content/{tür}…`,
  `v1/schema/{tür}`, `v1/options/{tür}`, `v1/translate/{tür}`, `v1/media…`, `v1/attachments…`; oturum ve türün yetkisi
  yeterli, yönetime giriş yetkisi aranmaz (app de aynı uçları çağırır), kapsam `ContentScope`'tan. Eski `v1/admin/…`
  adresleri 6.x boyunca takma ad (yönetime giriş yetkisiyle; paketlerin yönetim sayfaları, mobil uygulama, projelerin
  kodu), 7.0'da kalkar. Yönetimin ön yüzü, Jarvis'in araçları ve modül iskeletinin testi yeni adreste.

- **Sitenin kullanıcı menüsü çatının oturumundan; `/hesap/` app'e (6.0 aşama 3g5b, K66), kırıcı:** `userMenu` ve
  `bottomNav` (site.config.js) Site üyeliğine bağlı değil: kişinin adı, fotoğrafı ve okunmamış bildirimi `/auth/me` ve
  app'in zilinden, menünün bağlantıları app'in sayfalarına (Genel bakış, Hesabım'ın sekmeleri, Bildirimler; paketlerin
  app sayfaları menü ilk açılınca), "Giriş yap" giriş sayfasına bu sayfaya dönmek üzere, "Kayıt ol" kayıt sayfasına,
  "Profili gör" herkese açık profile. `account: '<anahtar>'` app'in o sayfasına (Site üyeliğinin eski anahtarları da:
  `profile`, `security`, `privacy`). Okunmamış mesaj rozeti Mesajlar paketinden. Site üyeliğinin Hesabım adresi
  (`/hesap/`, `/en/account/`, `/de/konto/`) app'in köküne 301; e-postalardaki `?sayfa=orgs&davet=…` app'te Kurumlarım'a
  çevrilir. Profilin aynı adreste kendi sayfası varsa o çizilir. Kaldırılan: `km_member_hint` çerezinin ön yüzdeki
  okuması, menünün kurum grubu, `ui/site/member-hint.js` (baş harfler `ui/site/initials.js`); uçtan uca `members`,
  `member-orgs`, `phone-signup` senaryoları (Site üyeliğinin Hesabım'ı; karşılıkları `app`, `orgs`, `sms-login`).
- **Sosyal kişiye (paketin 3.0.0'ı; 6.0 aşama 3g4b), kırıcı:** Akış'ta paylaşım, beğeni ve yorum kullanıcı
  hesaplarıyla (Üye de; sitede girişten sonra oturum Akış'ta da geçerli). Uçlar `v1/members/social…` yerine
  `v1/social…`; okumak yine herkese açık, oturum jetonu gelirse "beğendim" işareti ve okuyan (`viewer`). Görsel paketin
  kendi ucuyla (`POST v1/social/images`; saatte 30, toplam 200). Yazmak için e-posta ya da telefon doğrulanmış olmalı.
  Bildirimler app'in zilinde. Engel ve gönderi / yorum şikâyeti Engelleme ve şikâyet paketinden, kuruluysa. Paket Site
  üyeliğine bağlı değil; profildeki "Gönderileri" bölümü herkese açık profille (3g5) döner. Tablolar
  `social_feed_posts`, `social_feed_likes`, `social_feed_comments`: kurulurken eski gönderiler taşınmış üyelerle,
  gönderi ve yorum kimlikleriyle kopyalanır; eski tablolar 6.0 boyunca salt okunur kalır. Kişinin verisinde gönderileri
  ve yorumları; hesabı silinince gönderileri, görselleri, yorumları ve beğenileri gider, başkasının gönderisindeki
  sayılar düzelir.
- **Mesajlar kişiye (paketin 3.0.0'ı; 6.0 aşama 3g4a), kırıcı:** yazışma kullanıcı hesapları arasında (Üye de);
  app'te **Mesajlar** (`/app/mesajlar`, `?yaz=<kullanıcı adı>` yeni mesaj, `?konusma=<kimlik>` konuşma). Uçlar
  `v1/members/messages…` yerine `v1/messages…` (oturum hesabın, çerez değil); yeni mesaj bildirimi app'in zilinde. Yazmak
  için e-posta ya da telefon doğrulanmış olmalı. Engel ve mesaj şikâyeti Engelleme ve şikâyet paketinden, kuruluysa
  (yoksa düğmeler görünmez); şikâyet yönetimde Gelenler › Şikâyetler. Paket Site üyeliğine bağlı değil; Hesabım ›
  Mesajlar kalktı, profildeki "Mesaj gönder" app'e götürür. Tablolar `message_conversations`, `message_participants`,
  `message_entries`: kurulurken eski yazışmalar taşınmış üyelerle, konuşma ve mesaj kimlikleriyle kopyalanır; eski
  tablolar 6.0 boyunca salt okunur kalır. Kişinin verisinde gönderdiği mesajlar.
- **Site üyeliği › Şikâyetler → Üye şikâyetleri (paketin 2.2.0'ı; 6.0 aşama 3g3):** adres `/yonetim/uye-sikayetleri`;
  `/yonetim/sikayetler` artık Engelleme ve şikâyet paketinin. Mesajlar ve Sosyal kişiye geçene dek (3g4) üyelerin
  şikâyetleri burada.
- **Kişiye gönderilen bildirim app'in zilinde (6.0 aşama 3f3b, K56), paketler için kırıcı olabilir:**
  `(new NotificationService)->create($userId, …)` artık yönetimin zilinde değil, app'inkinde (görev atandı gibi
  kişisel bildirimler). Yetkisi olanlara döngüyle `create()` gönderen paket `notifyCapable()`'a geçmeli. Eski
  bildirimler yönetimde kalır; site üyeliğinden taşınanlar (aşama 3b) app'e geçer. Yönetimin Genel bakışındaki
  Bildirimler kutusu yalnızca yönetimin bildirimlerini sayar.
- **Yönetimin kabuğu ortak tabanda (6.0 aşama 3f, K51):** üst çubuk, başlatıcı menü, alt menü, bildirim zili,
  kullanıcı menüsü ve gezinme (sayfa yenilenmeden geçiş, kaydedilmemiş değişiklik uyarısı, çıkış) yönetime özgü
  olmaktan çıktı: iskelet `src/shell/layout.njk`, davranış `src/shell/surface.js`. Yönetim bu iskeleti kendi menüsü,
  adres tablosu ve ekranlarıyla doldurur (`pages/panel/index.njk` bloklar); app de aynısını yapacak. Yönetimin
  görünümü ve davranışı değişmedi (derlenen sayfa aynı).
- **Yönetim `/yonetim/` (Türkçe site) ya da `/manage/` (diğerleri), kırıcı (6.0):** `/panel/` kalktı. Kök ve sayfa
  adları derlemede sitenin varsayılan dilinden, kişinin arayüz dilinden değil (Türkçe sitede `/yonetim/sayfalar`,
  İngilizce sitede `/manage/pages`). Yeniden adlananlar: Diğer İşlemler `tum-islemler` / `all-actions`, Çoklu Dil
  `coklu-dil` / `polyglot`, Sistem Ayarları `sistem-ayarlari` / `system-settings`, Sayfalar `sayfalar` / `pages`;
  Kılavuzun rehberi adreste (`kilavuz/<anahtar>`, eskisi `?rehber=`). Eski `/panel/…` adresleri (e-postalar, yer imleri,
  bildirimler) 301 ile yenisine (render.php), eski adlar ve öbür dilin adları yönetimin içinde yenisine çevrilir
  (`routes.js` `match().canonical`, `PanelUrl::normalize`). Panel SDK'sı `/panel/sdk.js`'te kalır. Paketin sayfası
  İngilizce adresini tanımında verebilir (`panel[].en`; verilmezse anahtar + parametreler). Robots, web uygulaması
  manifesti, uzaktan erişim, alt sitenin yönetim bağlantısı, masaüstü uygulaması ve mobil uygulama bağlantıları yeni
  kökte; `yonetim`, `manage` ve `app` ayrılmış adlar (dil öneki, SEO yönlendirmesi olamaz).

- **Talepler ve Görevler 2.1.0: temel yapı değil.** İki paketin türü `base` → `tool`: Araç Pazarı › Kurulu'dan proje
  başına kapatılır ve açılır, paket kaldırılabilir. Önceden "temel bir yapı: projede hep açıktır" diye kapatılamıyordu.
  Başlangıç profili ikisini yine açık getirir; Talepler kapalıyken İletişim sayfasında form görünmez.

- **Yerel kurulumun kişisel ayarında kısa şifre:** `~/.kodmob/yerel.json`'daki yönetici şifresi kısa olabilir (en az 4
  karakter; ör. bilgisayarın deneme kurulumları için `admin`). `kodmob:install` onu `kodmob:admin --weak` ile kurar.
  Komut satırındaki `--password` ve canlının kurulum adresi yine en az 10 karakter ister (`LocalDefaults::password`).

- **Geçiş rehberi (4.x → 5.0):** 4.12 ve öncesinden gelen projenin iletişim sayfası adımı (`@/features/contact-form.js`
  4.13'te kalktı; form Talepler paketinin yuvasıyla gelir).

### Yükseltme

Adım adım: [Rehber › 5.x'ten 6.0'a geç](docs/rehber/gecis-6.md).

- `kodmob:upgrade`'den sonra Kodmob'un her paketi `php artisan kodmob:add <anahtar> --update`; `extensions/members`
  silinir. Üyeliğin kurumlarını, engelleme / şikâyetini, Google / Apple / SMS girişini kullanan site `orgs`, `safety`,
  `google-login`, `apple-login`, `sms-login` paketlerini kurar.
- Sonra bir kez `php artisan migrate` (komut satırındaki `kodmob:add` tablo kurmaz): önce çatınınki Site üyeliğinin
  üyelerini kişiye taşır (rapor `users.member_move` seçeneğinde), sonra paketlerinki kendi verisini çevirir (kurumlar
  kısa adla kopyalanır); üyesi olan sitede Ayarlar › Üyelik › Kayıt açık olur.
- Kendi paketin: `"kodmob": ">=6.0 <7"` ve ana sürüm; üyeye bağlı verisi `member_moves`'la kişiye, portal sayfaları
  tanımın `app` listesine.
- Profil: `$store.member.portalUrl(…)` → `url('app')`; `tx()` kullanan sayfa bölgeye; koddaki `/panel/…` adresleri
  `/yonetim/…`.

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
