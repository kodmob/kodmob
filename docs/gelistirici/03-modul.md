# 03 Modül ve içerik türü

## İçerik türü (en sık iş)

Panelden yönetilen bir liste (Kurslar, Ekip, Referanslar; ürün satışı için Mağaza paketi var):

```bash
cd kodmob-core
php artisan kodmob:module courses --label=Kurslar --singular=Kurs [--slug=kurslar] [--icon=book] [--no-order]
```

Üretilenler (hepsi projenin dosyası): tür sınıfı `app/Project/Courses/CourseType.php`, kaydı
`config/project.php` `content_types`, profilde açılması (`site.config.js` `profile.contentTypes`), panel tanımı
(profilin `panel.js` `TYPES`), test `tests/Project/CoursesContentTest.php`. Panelde liste, form, sıralama,
çeviri, silinenler, yedek, arama, yetki (`km_manage_courses`) ve işlem geçmişi kendiliğinden gelir.

**Niyet dosyasından:** alanları ve amacı tek JSON dosyasında anlatın (yapay zekâ yazabilir ya da inceleyebilir),
üretici kodu aynı biçimde kurar. Örnek: [docs/sablonlar/modul-niyeti.json](../sablonlar/modul-niyeti.json).

```bash
php artisan kodmob:module --intent=kurslar.intent.json [--dry-run]
```

Alan türleri: `text`, `textarea`, `html`, `url`, `bool`, `int`, `money`, `date`, `select` / `multiselect` (`options`
gerekli), `icon`, `image`, `gallery`, `list`; anahtarlar `type`, `label`, `help`, `section`, `width`, `max`, `min`,
`options`. Bilinmeyen tür ya da anahtar hatadır (uydurulmuş alan sessizce geçmez). `title` ve `slug` dil başına
alandır; yazılmazsa eklenir. `purpose` tür sınıfının açıklamasına yazılır. Komut satırındaki seçenek niyet dosyasını
ezer. Rezervasyonlu türde (`bookable`) alanlar profilden gelir, `fields` ile birlikte verilmez.

Tür sınıfı alanları tanımlar (`shared()`: dilden bağımsız, `localized()`: dile göre) ve sitede ne görüneceğini
(`publicItem()`). Alanın `label`, `help`, `placeholder`, `section` metinleri ve seçeneklerin adları Türkçe yazılır;
düzenleyiciye panelin dilinde gider (`Fields::schema`; İngilizcesi projenin `app/Project/messages.en.json`'unda).
Bölümün Türkçe adı `sectionKey` olarak da gider: yan sütundakiler `Genel`, `Görseller`, `Yayın`. Türe özgü davranış
kancalardadır (`App\Core\Content\ContentType`):

| Kanca | Ne için |
|---|---|
| `seoDefaults()`, `seoText()` | kayıt sayfasının varsayılan başlık / açıklaması |
| `structuredData()` | kayıt sayfasının schema.org verisi |
| `llmsText()` | `llms.txt` satırı |
| `searchItem()` | site içi arama sonucu |
| `imagesOf()` | site haritasındaki görseller |
| `parentField()` | kategori türünde üst kategori alanı (hiyerarşi) |

**Kendi sayfası olan tür:** profilin rotasında `dynamic: '<kayıt adı>'` (ör. `{ name: 'course', dynamic:
'course', paths: { tr: '/kurslar/:slug/' }, … }`). Adres geçmişi (301), site haritası, SEO, IndexNow, 404
önerileri ve arama bu listeyi (`Types::paged()`) dolaşır. Sayfanın içerik ihtiyacı rotanın `needs`'inde
(`needs: ['courses']`; ilk n kayıt: `needs: ['courses:6']`). Bkz. [04 Sayfalar](04-sayfalar.md).

**Çok parçalı adres** (ör. hizmet / il / ilçe sayfaları: `/drone-olcumu/yozgat/sorgun/`): rotada `deep: true` ve
kalıp `/:slug/` (dil önekiyle `/en/:slug/`), türün adres alanında `path: true` (`Text::path`: her parça ayrı
sadeleşir, tekillik son parçaya sayı ekler). Kökte duran kalıp `last: true` ister; birden çok `last` kalıp aynı adresi
tutarsa rota sırasıyla denenir: ilkinde kayıt yoksa sıradaki (projenin rotası, sonra blok sayfaları). Adresi değişen
kayıt sıradakine düşmeden yeni adresine 301 alır; blok sayfası, önündeki türün kaydı olan adresi alamaz.
Varsayılan dilde adresi olmayan kayıtlar (ör. yalnızca İngilizce sayfalar) için aktarım anahtarı
`ContentType::transferKey($data)` (boşsa varsayılan dildeki adres). Hedefe ait kalan alanlar `transferKeeps()` (`status`
ya da ortak alan adı; karşılaştırmaya girmez, var olan kayıtta hedefinki korunur) ve yeni kaydın başlangıç değeri
`transferDefaults()` (ör. yerelde denenen yayın canlıya taşınmasın: `['status' => 'draft']`).

**Kategori (taksonomi):** kategori de bir içerik türüdür: adı, adresi, sırası, çevirileri, çöp kutusu, yedeği ve
(istenirse) kendi sayfası öteki türler gibi. Üst kategori, kendi türüne bağlanan bir `post` alanıdır; tür bunu
`parentField()` ile bildirir. Başka tür onu `terms` alanıyla bağlar:

```php
// Kategori türü (ör. App\Project\Categories\CategoryType)
public function shared(): array
{
    return ['parent' => ['type' => 'post', 'label' => 'Üst kategori', 'postType' => self::POST_TYPE]];
}
public function parentField(): ?string { return 'parent'; }

// Bağlanan tür (ör. ilan)
'categories' => ['type' => 'terms', 'label' => 'Kategoriler', 'postType' => CategoryType::POST_TYPE, 'max' => 3],
```

Değer kayıtta kategori kimlikleridir (JSON); çatı onu `content_terms`'e de yazar (`Core\Content\ContentIndex`).
Sitede alanın çıktısı kategorinin o dildeki adı ve adresidir (`[{ id, slug, title }]`). Kategori değişince onu
gösteren sayfalar önbellekten düşer.

**Filtre alanı:** ortak alana `'filter' => true` (türler: `int`, `money`, `bool`, `select`, `multiselect`, `text`,
`slug`, `url`, `date`). Değeri `content_values`'a türetilir (sayı `num`, ötekiler `str`); WordPress'in `postmeta`'sı
gibi ama yalnızca işaretli alanlar, tipli ve indeksli. Var olan türe sonradan eklenince `php artisan kodmob:reindex`.

Süzme, sıra ve sayım (hepsi türün tanımından denetlenir; bilinmeyen alan ve biçim atılır):

```php
$type->publicList($locale, 24, 0, [
    'categories' => [12],                       // kategori: alt kategorileriyle, biri
    'city' => ['konya', 'izmir'],               // filtre: değer ya da liste (biri)
    'price' => ['min' => 100000, 'max' => 500000], // aralık (para kuruş)
], '-price');                                   // sıra: filtre alanı, azalan için '-'
$type->publicCount($locale, $filter);
$type->termCounts($locale, 'categories', $filter); // kategori → kayıt (üst kategori alt kategorilerinkini bir kez)
$type->valueStats($locale, 'city', $filter);       // değer → kayıt; sayı alanında min / max
```

Alanlar arasında hepsi geçerli; sayımda alanın kendi seçimi hariç öteki alanların seçimi uygulanır.

### Sayfalı liste (sitede)

Liste sayfasının rotasına `list` yazılır (profilin `routes.config.js`):

```js
{ name: 'listings', paths: { tr: '/ilanlar/', en: '/listings/' }, ...page('listings'),
  list: { type: 'listings', perPage: 24, terms: 'categories', facets: ['city', 'price'] } },
{ name: 'listing', dynamic: 'listing', fallback: 'listings', paths: { tr: '/ilanlar/:slug/', en: '/listings/:slug/' }, ...page('listing') },
```

| Adres | Ne gelir | Önbellek |
|---|---|---|
| `/ilanlar/`, `/ilanlar/sayfa/2/` | o sayfanın kayıtları | önbellekte |
| `/ilanlar/meyve/`, `/ilanlar/meyve/sayfa/2/` | kategorinin (alt kategorileriyle) kayıtları; başlıkta kategorinin adı, site haritasında | önbellekte |
| `/ilanlar/meyve/?city=konya&price=1000-5000&sort=-price` | süzülmüş liste; arama motoruna kapalı (noindex, canonical süzmesiz adres) | girmez |

- Sayfa sözcüğü dilin sözlüğünden (`pager.segment`: sayfa, page, seite); rotada `page: { tr: 'sayfa' }` ile değişir.
  `/sayfa/1/` liste adresine 301, son sayfadan sonrası 404.
- Kategori adresi kayıt adresiyle aynı yerde olabilir (`/ilanlar/:slug/`): önce kategori aranır, yoksa kayıt sayfası.
- Adresteki süzme: alan adı = değer (virgülle birden çok), sayı alanında `min-max` (`1000-`, `-5000`; para alanı para
  biriminde), kategori alanında kategorinin adresi, `sort=-alan`, `q=` arama (aşağıda). Türde olmayan ya da
  `filter: true` olmayan alan atılır.
- Şablonda `{% include "ui/pager/pager.njk" %}`: bağlantıları sunucu yazar (JavaScript gerekmez). Türün listesi
  (`$store.km.listings`) yalnızca o sayfanın kayıtlarıdır; `$store.km.list`: `page`, `pages`, `total`, `perPage`,
  `term`, `query`, `counts` (kategori sayımları), `terms` (kategori hapları: ad, adres, üst, sayı), `facets` (filtre
  alanlarının değerleri, aralığı, adı, biçimi `choice` | `range`, seçeneklerin etiketi), `base`, `root`
  (kategorisiz adres), `word`.
- Süzme arayüzü: `{% include "ui/list-filter/list-filter.njk" %}` listenin üstüne (arama kutusu, kategori hapları,
  seçim hapları, aralık, sıralama). Etiketler alan tanımından (`label`, `options`); çok dilli sitede alanın etiketi
  tek dildedir.
- `type: 'posts'` blogu sayfalar (kategorisi yok).

### Arama (sunucuda)

Kaydın her dildeki metni dil indeksinde sadeleştirilmiş durur (`content_locales.search`: küçük harf, aksansız;
"Çiğ süt" → `cig sut`). Hangi metin: `ContentType::searchText($data, $locale)` (varsayılan: o dilin metin alanları,
ortak metin alanları, seçimin etiketi); tür daraltabilir. Sorgu `Core\Database\Sql::search`: MySQL / MariaDB
FULLTEXT, PostgreSQL GIN (`simple`), SQLite LIKE. Sözcüklerin hepsi, ön ekle ("elm" → elma).

- Listede: `?q=süt` (süzmeyle birlikte; önbelleğe girmez), `publicList($locale, …, ['q' => 'süt'])`.
- Sitenin araması (Ctrl+K): tarayıcı dizini (`/search-index`) tür başına 500 kayıtla sınırlı; daha büyük tür dizinin
  `server` listesine girer ve ayrıca sunucuda aranır (`GET /site-search?q=&locale=&types=`).
- Alanı değişen türde (yeni metin alanı) `php artisan kodmob:reindex`.

### İlişkiler, görseller ve görüntülenme

Kayıt yazılınca bağları da türetilir (`content_links`, `Core\Content\ContentLinks`): `post` alanı başka kayda,
`image` / `gallery` alanı, tablo sütunundaki görsel ve metindeki (`html`) kitaplık görseli görsele. Çöpteki kaydın
bağı kalır; kalıcı silinince gider.

- **Ters yön:** `$type->linkedTo('ilan', $id)`: bu türün `ilan` alanıyla o kayda bağlanan kayıtlar ("bu ilanın
  teklifleri"), JSON çözmeden.
- **Görsel nerede kullanılıyor:** `Modules\Media\MediaUsage` (`where`, `inUse`, `unused`, `purge`). İçerik türleri,
  blog, SEO, sayfa düzenleyici ve `format: 'image'` ayarlar hazır; görselini başka yerde tutan modül `boot()`'unda
  `MediaUsage::register('ad', fn () => kullanılan kimlikler, fn (int $id) => [['source' => …, 'title' => …, 'url' => …]])`.
  Panelde İçerik › Medya: yerler, silme (kullanılan da onayla silinir: `DELETE …?force=1`, `MediaUsage::release()` görsel
  ayarlarını varsayılana döndürür, kaynağın `release` kapanışı başvurusunu bırakır; kayıttaki kimlik kalır ve sayfada
  `MediaPayload::shown()` "resim yok" görselini verir), Kullanılmayanlar ve toplu silme. App'te aynı sayfa (`/app/medya`);
  kısa formla kayıt giren kişi kendi görselinin alt metnini yazar ve kullanılmayanı siler (kullanılanı zorla silmek ve
  toplu silme `km_manage_media`). İçerik kaydındaki yerde `type` ve `id` de var: bağlantıyı yüzey kurar.
- **Görüntülenme:** kendi sayfası olan kayıtta `render.php` görüntülemeyi dosyaya yazar (önbellekteki sayfada da; bot,
  önceden yükleme, önizleme sayılmaz), görev 5 dakikada bir `content_stats`'e (kayıt × gün) toplar
  (`Core\Content\ContentStats`: `views`, `daily`, `popular`). Panelde düzenleyicide son 30 gün.

### Üyenin girdiği tür (ilan, gönderi, envanter)

Yönetime giremeyen kişi (hazır rol Üye; yetkisi "Kendi kayıtlarını girme", `km_submit_content`) türde kendi kaydını
ekler ve düzenler; tür `memberEntry()` ile açar:

```php
public function memberEntry(): ?array
{
    return ['days' => 30, 'limit' => 20];   // 30 gün yayında, kişi başına 20 kayıt; 'review' => false: onaysız
}
```

- **Durumlar:** `pending` (onay bekliyor), `publish`, `rejected` (ret gerekçesi kişiye), `expired` (süresi doldu;
  zamanlanmış görev 15 dakikada bir), `draft`. Sütunlar: `owner_type` / `owner_id`, `published_at`, `expires_at`,
  `review_note`. Yayındaki kaydı düzenlemek onayı yeniler; süresi dolanı düzenleyip göndermek yeniler.
- **Onay:** Üyelik › "Üye kayıtları onaydan geçsin" (`account.content_review`, varsayılan açık; türün `review`'i önce
  gelir). Düzenleyicide Onayla / Reddet (yayınlama yetkisi), Genel bakış'ta "Onay bekleyen üye kayıtları" kartı, türün
  yetkisi olanlara bildirim (`content.pending`).
- **Uçlar (6.0, K69):** içerik uçlarının kendisi (`/content/{tür}…`, `/schema/{tür}`, görsel `POST /media`); türün
  yetkisi olmayan kişi için ikinci strateji `Modules\Content\MemberEntry`: şema kısa form (`entry: true`, alanlar,
  `limit`, `active`, `days`, `review`, `verified`), gövde `{ status: publish | draft, values }`, dil `?locale=`. Sıralama,
  onay, seçenek, çeviri türün yetkisini ister. Kişi kendi kaydını siler (Silinenler'e).
- **App'te (4b2):** kişi türü app'in İçerik bölümünde görür (`/auth/me` `entry_types`); liste ve kayıt adresleri
  (`/app/icerik/<tür>`, `/app/olustur/<tür>`) ona Kayıtlarım'ı (kısa form) açar, türün yetkisi olana yönetimle aynı
  düzenleyiciyi. Onay ya da ret sahibine app'in zilinde bildirilir (`content.reviewed`; ret gerekçesi iletide).
- **Form:** türün alanları; alan tanımında `member: false` olan alan kişiye görünmez, kişi değiştiremez (öne çıkan,
  iç not). `post`, `slug`, `rows`, `icon` alanları kapalı. Kayıt tek dilde (istekteki `locale`) yazılır.
- **Sınırlar:** e-postası ya da telefonu doğrulanmış kişi; yayında + onay bekleyen kayıt `limit`'i; görsel kotası
  (Üyelik › "Üye başına görsel", `account.media_limit`); görsel alanında yalnızca kişinin yüklediği görseller.
- Hesabı silinen kişinin kayıtları çöpe gider (`ErasesPersonalData`); kısa formdan yüklenip iki günden eski, hiçbir
  kayda bağlanmamış görselleri günlük görev siler (`content:member-orphans`). Yedekte sahip e-postasının özetiyle
  taşınır; geri yüklemede bu sitede aynı e-postalı kişi varsa ona bağlanır, yoksa kayıt sahipsiz kalır.

### Herkese açık profil (kullanıcı adı, fotoğraf, projenin alanları)

Kişinin profili çatıda (6.0, `App\Modules\Account\PublicProfile`): kullanıcı adı, fotoğraf, "hakkında" ve projenin
alanları (Hesabım › Profil ve Gizlilik):

```php
// config/project.php
'member_fields' => [
    'farm' => ['type' => 'text', 'label' => 'Çiftlik adı', 'public' => true],
    'city' => ['type' => 'select', 'label' => 'İl', 'options' => ['konya' => 'Konya', 'izmir' => 'İzmir']],
],
```

- **Sayfa:** çatının rotası `profile` (`/uye/<kullanıcı-adı>/`). Her zaman ad, kullanıcı adı ve fotoğraf; "hakkında" ve
  alanlar yalnızca kişi Gizlilik'te açarsa (alanın `public`'i ilk değer). E-posta hiçbir zaman. Bölümü olmayan profil
  noindex; site haritasında yok.
- **Bölümler (kişinin paylaştıkları):** kişinin girdiği içerik türleri çatıda (Üyelik › "Profilde kişinin kayıtları").
  Başka modül kendi bölümünü `boot()`'unda ekler, görünürlüğü kendi bool ayarıyla:
  `PublicProfile::section('posts', 'Gönderileri', fn (int $userId, string $locale) => [['title' => …, 'url' => …, 'text' => …]], 'social.profile')`.
- Sayfanın verisi ve <head>'i modülden: `PageData::provide('profile', fn ($locale, $slug) => …)`. Aynı kayıtla başka
  modül de içerik türü olmayan bir sayfa verebilir (`_head`, `_tags`, `_ssr`, `_redirect`; PageData).
- Uçlar: `PUT /me` (ad, kullanıcı adı), `GET` / `PUT /me/privacy` (gizlilik ve alanların değerleri).

### Rezervasyonlu tür (tur, otel, kiralama, transfer…)

Mağaza ve Rezervasyon paketleri kuruluyken (Araç Pazarı › Keşfet ya da `php artisan kodmob:add commerce`, `booking`)
bir tür rezerve edilebilir olur: `Bookable` uygular ve bir **rezervasyon profili** verir. Fiyat alanları, kurallar,
sepet satırı, sitedeki rezervasyon kutusu ve sayfa bölümleri profilden türer (Rezervasyon paketinin `Kodmob\Booking`
sınıfları).

```
php artisan kodmob:module cars --label=Araçlar --singular=Araç --bookable=day
```

```php
public function bookingProfile(): BookingProfile
{
    return new BookingProfile(BookingProfile::DAY, ['packages', 'seasons', 'early', 'capacity'], ['highlights', 'faq']);
}
public function shared(): array { return BookingFields::shared($this->bookingProfile()) + ['cover' => …]; }
public function localized(): array { return ['title' => …, 'slug' => …] + BookingFields::localized($this->bookingProfile()); }
protected function publicItem(array $item, string $locale): array { return BookingView::item($this->bookingProfile(), $item, $locale) + […]; }
```

| Birim | Fiyat | Ziyaretçi seçer | Kapasite |
|---|---|---|---|
| `person` | yetişkin / çocuk / bebek fiyatı | tarih, kişi sayıları | günlük kişi |
| `day` | günlük fiyat × gün × adet | alış – teslim tarihi, adet | günlük adet (aralığın her günü) |
| `fixed` | rezervasyon başı sabit | tarih, kişi (en çok `max_persons`) | günlük rezervasyon |
| `night` | gecelik oda fiyatı × gece × oda (oda tipi × pansiyon) | giriş – çıkış, oda, yetişkin / çocuk, oda tipi ve pansiyon | her gece oda: toplam (`capacity`) ve oda tipi başına (`rooms[].stock`) |

Gece biriminde paket yerine **oda tipleri** (`rooms`: kısa ad, kişi, adet, pansiyon başına gecelik fiyat
`price_ro|bb|hb|fb|ai`; adları dile göre `room_texts`). Fiyatı boş pansiyon o odada sunulmaz; hiç oda tipi yoksa
`price_night` ile tek seçenek. Oda başına kişi oda tipinin `persons`'ı, yoksa `room_persons`. Hazır bir tür de var:
**Oteller** paketi (`hotels`, Rezervasyon'a takılı; `HotelType`, sitedeki sayfaları paketin `site/`'ında).

Özellikler: `packages` (fiyat temel fiyatın yerine geçer; adları dile göre `package_texts`), `groups` (yalnızca
kişi başı), `seasons`, `early`, `capacity`, `dates` (gün biriminde yok). Sayfa bölümleri: `highlights`,
`itinerary`, `includes`, `excludes`, `faq`, `meeting`, `languages`. Sayfa şablonunda Rezervasyon paketinin yuvaları:
`<!--km:slot booking.sections-->` ve `<!--km:slot booking.box-->` (betiği ve metinleri parçayla iner; örnek paketin
`site/src/tour.njk`'si). Fiyatı her zaman sunucu hesaplar (`/shop/bookings/quote`).

## Modül

Bir alanın uygulamaya katkısı: `App\Core\Module` alt sınıfı. Taban sınıf boştur; modül her katkısını bir arayüzle
bildirir (`App\Core\Hooks`) ve yöntemini yazar: uygulanan arayüzün yöntemi çağrılır, uygulanmayan kanca yoktur.
Projenin modülü `app/Project/<Ad>/<Ad>Module.php`'de yazılır, `config/project.php` `modules`'e eklenir; uçları
`routes/project.php`.

```php
final class ReportsModule extends Module implements Boots, ProvidesBackup, ProvidesCapabilities, ProvidesContentTypes,
    ProvidesEvents, ProvidesHealth, ProvidesSchemas, ProvidesSearch, ProvidesSettings, ProvidesWidgets, Schedules
{
    public function capabilities(): array   // yetkiler (rol düzenleyicide, cap: ara katmanında)
    {
        return ['km_view_reports' => ['label' => 'Raporları görme', 'group' => 'Proje']];
    }

    public function settings(): array       // panelde kendiliğinden çizilir ve aranır
    {
        return [new SettingDefinition('reports.weekly', 'bool', true, 'Haftalık rapor', 'Raporlar', 'Her pazartesi e-posta.')];
    }

    public function events(): array         // olaylar ve İşlem Geçmişi başlıkları
    {
        return ['reports.sent' => ['Rapor gönderildi', 'success']];
    }

    public function schedule(Schedule $schedule): void   // zamanlanmış görev (alt projelerde de çalışır)
    {
        $schedule->call(fn () => Reports::weekly())->name('reports:weekly')->weeklyOn(1, '08:00');
    }

    public function contentTypes(): array { return [ReportType::class]; }                // modülün içerik türleri
    public function health(): array { return [/* Core\Health\Health::section(...) */]; }  // Sistem Sağlığı kartı
    public function search(): array { return [/* SearchProvider */]; }                    // panel araması
    public function backup(): array                                                      // yedeğe giren tablolar
    {
        return [new BackupPart('reports', 'Raporlar', ['reports', 'report_rows'], personal: false)];
    }
    public function boot(): void {}                                                       // dinleyiciler, Jarvis araçları
    public function schemas(): array                                                     // istek şemaları (OpenAPI)
    {
        return ['POST /v1/reports' => [ReportsController::class, 'schema']];
    }
    public function widgets(): array                                                     // Genel bakış kartları
    {
        return [['key' => 'reports', 'label' => 'Raporlar', 'icon' => 'bar-chart', 'type' => 'stats', 'size' => 'md',
            'can' => 'km_view_reports', 'link' => ['route' => 'reports', 'label' => 'Tümü'],
            'data' => fn (array $ctx) => ['items' => [['label' => 'Bu hafta', 'value' => Reports::weekCount()]]]]];
    }
}
```

Kancalar (yöntem → arayüz; `Module::HOOKS`): `capabilities` `ProvidesCapabilities`, `contentTypes`
`ProvidesContentTypes`, `settings` `ProvidesSettings`, `events` `ProvidesEvents`, `search` `ProvidesSearch`, `health`
`ProvidesHealth`, `legal` `ProvidesLegal`, `backup` `ProvidesBackup`, `steps` `ProvidesSteps`, `widgets`
`ProvidesWidgets`, `schemas` `ProvidesSchemas`, `overview` `ProvidesOverview`, `aiOverview` `ProvidesAiOverview`,
`badges` `ProvidesBadges`, `csp` `ProvidesCsp`, `aiCapabilities` `ProvidesAiCapabilities`, `oracles`
`ProvidesOracles`, `portalRoles` / `portalGroups` / `portalPages` `ProvidesPortalRoles` / `ProvidesPortalGroups` /
`ProvidesPortalPages` (6.0'dan etkisiz: portal Site üyeliğiyle kalktı, kişinin sayfaları app'te; 7.0'da kalkar), `panelNotices` `ProvidesPanelNotices`, `loginMethods` `ProvidesLoginMethods`, `personalData`
`ProvidesPersonalData`, `erasePersonalData` `ErasesPersonalData`, `boot` `Boots`, `schedule` `Schedules`. Her arayüzün
belgesi kendi dosyasında (`app/Core/Hooks/`). Yöntemi yazılıp arayüzü bildirilmeyen kanca çağrılmazdı: böyle paket
yüklenmez (Araç Pazarı nedenini yazar), çatının ve projenin modülünü `ArchitectureTest` durdurur. Kancayı uygulayan
açık modüller: `Modules::with(Arayüz::class)`.

İstek şeması (`schemas()`): sözleşmeye (`kodmob:contracts`, OpenAPI) çatının ve projenin modülleri girer; paketler
girmez.

Genel bakış kartı: `type` `stats` (sayılar: `label`, `value`, `sub`, `route` / `params`), `list` (satırlar: `title`, `meta`,
`time`, `badge` `[metin, ton]`, `route` / `params` ya da `url`; `empty`, `note`) ya da `custom` (panelde anahtarına özel
şablon). Kişi kartları sıralar, boyutlandırır (`sm` | `md` | `lg`), gizler; düzen kişiye saklanır. Panel kodu gerekmez.

Yedek: içerik türleri ve ayarlar kendiliğinden girer; modülün kendi tabloları `backup()` ile (satırlar kimlikleriyle,
geri yüklemede tablo yedektekiyle değişir; içerik kaydına bağlanan sütun `contentLinks` ile yeni kimliğe taşınır).
Kişisel veri taşıyan tablo (`personal: true`: sipariş, talep, abone) indirilen yedeğe ve geri yüklemeye ayrıca seçilerek
girer; uzak depoya giden yedek her zaman şifrelidir.

Jarvis aracı: `boot()`'ta `SkillRegistry::requires('km_view_reports', new Skill…)`; sohbet kuralı
`SkillRegistry::guide()`. Yapay zekâ sağlayıcısı: `AiProvider` + `Ai::PROVIDERS`.

## Hangisini seçmeli

| İhtiyaç | Yol |
|---|---|
| Panelden yönetilen liste | içerik türü (`kodmob:module`) |
| Bu projeye özel ekran, uç, ayar | projenin modülü + profilin `panel.js` `PAGES` |
| Başka projelerde de kullanılacak, açılıp kapanan araç | araç paketi ([arac-paketi.md](../arac-paketi.md)) |
| Her projede olması gereken temel yetenek | çatıya katkı (isteğe bağlı modül: `app/Modules/<Klasör>/` + `kodmob-tool.json` + modül sınıfı + `module:<ad>`) |

**Modülün modülü:** isteğe bağlı modül başka bir modüle takılabilir (tanımında `requires: ["commerce"]`; çatının
modülünde de paketinkinde de). Takıldığı modül kapalıyken o da yüklenmez; Araç Pazarı'nda "Mağaza kapalı
olduğu için çalışmıyor" görünür ve açılamaz; takıldığı modül yeniden açılınca kendi durumuyla döner.
