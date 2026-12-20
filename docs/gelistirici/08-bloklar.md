# 08 Bloklar ve sayfa düzenleyici

Panelin **Sayfa düzenleyici**si (`/yonetim/sayfa-duzenleyici`, İngilizce sitede `/manage/builder`) sitenin gerçek sayfasını çerçevede gösterir; kullanıcı
bölümleri (blokları) sürükleyip sıralar, yazıya çift tıklayıp yazar, Jarvis'e yazdırır ve yayınlar. Geliştirici iki
şey verir: **bloklar** (hazır bölümler) ve şablonda **bölgeler** (blokların konabileceği yerler).

## Bölge

Şablonda `{{ zone('anahtar', 'Etiket') }}`. Her sayfada dört bölge hazırdır (`kodmob-frontend/src/layouts/base.njk`):
`site.top` / `site.bottom` (bütün sayfalar) ve `<sayfa>.top` / `<sayfa>.bottom` (yalnızca o sayfa; kayıt sayfasında
bütün kayıtlarda ortak). Kendi bölgeniz:

```njk
{# pages/home/index.njk #}
{% block content %}
{{ zone('home.main', 'Ana sayfa bölümleri') }}
{% endblock %}
```

Bölgenin ilk blokları profilin `site.config.js`'inde (`@anahtar` sözlükten; verilmeyen alan bloğun varsayılanı):

```js
zones: {
    'home.main': [
        { type: 'hero', data: { title: '@home.hero.title', lead: '@home.hero.lead' } },
        { type: 'posts' },
    ],
},
```

Derleme bu blokları kabuğa yazar (JavaScript'siz ve geliştirme sunucusunda da görünür). Panelde yayınlanan düzen
bunların yerine geçer; boş liste bölgeyi boşaltır.

## Blok

Klasör: `kodmob-frontend/src/blocks/<ad>/` (çatı), `kodmob-frontend/src/profiles/<ad>/blocks/<ad>/` (proje; aynı adla çatınınkinin yerine
geçer) ya da araç paketinde `blocks/<ad>/`. Hangisine yazılır: [Bloğun yeri](#blogun-yeri).

```
block.json    etiket, açıklama, kategori, ikon, alanlar
block.html    şablon
block.css     (isteğe bağlı, çatının bloğu) src/blocks/blocks.css'e bir satırla eklenir; profilin bloğu stilini
              profilin site.css'ine yazar (src/profiles/<ad>/site.css, sitenin stilinin en sonunda)
block.js      (isteğe bağlı) export function init(el) { …; return () => {/* bırak */} }
preview.webp  (isteğe bağlı) Araç Pazarı › Sayfa blokları ve düzenleyicideki küçük resim: bloğun ekran görüntüsü
              (`npm run blocks:previews`, yerel site açıkken; 640×360). Elle çizilmiş preview.svg de olur
              (betik onu ezmez). Derlemede ayrı dosya (assets/blocks/), km-blocks.json'a yalnızca adresi girer
```

`block.json`:

```json
{
  "label": "Sık sorulanlar",
  "description": "Açılır kapanır sorular.",
  "category": "content",
  "icon": "help",
  "library": true,
  "needs": [],
  "module": null,
  "fields": [
    { "name": "title", "type": "text", "label": "Başlık", "localized": true, "max": 120, "default": "@blocks.faq.title" },
    { "name": "items", "type": "rows", "label": "Sorular", "localized": true, "max": 12, "columns": [
      { "name": "q", "type": "text", "label": "Soru" },
      { "name": "a", "type": "textarea", "label": "Yanıt" }
    ], "default": "@blocks.faq.items" },
    { "name": "tone", "type": "select", "label": "Zemin", "options": { "plain": "Sade", "soft": "Açık" }, "default": "plain" }
  ]
}
```

- `category`: `section` (Bölümler), `content` (İçerik), `animation` (Animasyon), `commerce` (Mağaza), `entry` (Kayıt
  sayfası). Keşfet ve kitaplık bu kategoriyle süzer.
- Ad, açıklama, alan adı, `help` ve seçenek adları Türkçe yazılır; panel kişinin dilinde gösterir. Blok eklenince ya da
  bu metinler değişince `php artisan kodmob:messages` (katalog `block.json`'ları ve şablonlardaki bölge adlarını tarar);
  İngilizcesi çatının bloğu için `kodmob-core/resources/messages.en.json`'a, projenin bloğu için
  `app/Project/messages.en.json`'a. Varsayılan içerik (`default`) sitenin dilindendir, panelinkinden değil.
- `library: false`: blok kitaplıkta başlamaz; Araç Pazarı › Sayfa blokları'ndan ya da düzenleyicide ilk kullanımda eklenir.
- `needs`: bloğun sayfa verisi ihtiyacı (ör. Son yazılar `["posts"]`); sunucu sayfanınkine ekler.
- `module`: modül kapalıyken blok görünmez.
- Alan türleri: `text`, `textarea`, `html` (HtmlSanitizer'dan geçer), `link` (`route:<rota>` sitenin sayfası, `/yol`,
  `#çapa`, `https://`, `mailto:`, `tel:`), `bool`, `int`, `select`, `icon` (sprite), `image` (medya), `rows` (sütunları
  bunlardan). `localized: true` alan dil başınadır; diğerleri her dilde aynı.
- `default`: düz değer ya da `@sözlük.anahtarı` (çatı sözlüğü `kodmob-frontend/src/i18n/<dil>.json` → `blocks.*`; profilin
  sözlüğü de olur). Eksik çeviri derlemeyi durdurur.

`block.html` küçük bir Mustache alt kümesidir (sunucuda `Modules\Site\Blocks\Template`, derlemede
`kodmob-frontend/src/blocks/template.js`; ikisi aynı örneklerle sınanır):

```html
<section class="container-site section-sm">
  <h2 class="h2" data-km-field="title">{{title}}</h2>
{{#items.length}}
  <div class="mt-6 flex flex-col gap-3">
{{#items}}
    <details class="card"><summary data-km-field="items.{{@index}}.q">{{q}}</summary><p data-km-field="items.{{@index}}.a">{{a}}</p></details>
{{/items}}
  </div>
{{/items.length}}
</section>
```

- `{{alan}}` kaçışlı; `{{{alan}}}` yalnızca `html` alanı için. `{{#liste}}…{{/liste}}` döngü (`@index`, `@number`,
  `@first`, `@last`), nesnede bir kez, doğru değerde bir kez; `{{^alan}}` boşsa. `{{#liste.length}}` sarmalayıcıyı bir
  kez yazar.
- `data-km-field="yol"`: düzenleyicide çift tıkla yerinde yazma (satırda `items.{{@index}}.q`). Ziyaretçiye gitmez.
- Satır içi `style` ve `<script>` yok (CSP; derleme reddeder). Değişken görünüm sınıfla: `is-{{tone}}`.
- Derlenmiş sayfada etiketler arası boşluk silinir: iki öğe arasında boşluk gerekiyorsa `&#32;`.
- Tailwind sınıfları `block.html`'den kendiliğinden toplanır; ikon `<use href="#i-ad"/>`.

Blok sunucuda çizilir (`<div class="km-block" data-km-block data-km-id>` sarmalayıcısıyla) ve sayfa önbelleğine girer;
sitede yalnızca sayfadaki blokların `block.js`'i iner (`kodmob-frontend/src/blocks/index.js`). Düzenleyici bloğu değiştirince
`km:blocks` olayıyla `init` yeniden çağrılır; `init`'in döndürdüğü işlev eski öğeyi bırakır.

## Bloğun yeri

Blok, gösterdiğinin sahibinin yanında durur:

| Yer | Hangi blok |
|---|---|
| Çatı (`kodmob-frontend/src/blocks/<ad>/`) | Her sitenin işine yarayan bölüm (karşılama, rakamlar, logolar, sık sorulanlar…) ya da çatının modülünün verisi (Son yazılar, `module: "blog"`) |
| Paket (`blocks/<ad>/`) | Paketin modülünün verisi (`module` paketin anahtarı): modülle kurulur, onunla gider (Mağaza'nın ürünleri, Rezervasyon'un kayıt sayfası blokları) |
| Profil (`kodmob-frontend/src/profiles/<ad>/blocks/<ad>/`) | Projenin kendi türüne ya da markasına bağlı, başka sitede anlamı olmayan bölüm |

**Profilin bloğu çatı bloğunun işini yapmaz.** Profilde yazılacak blok çatıdaki bir bloğun işini yalnızca başka bir
görünümle yapıyorsa (logolar ızgara yerine liste, rakamlar ölçekli, karşılama iki sütunlu…) ayrı blok olmaz: profil
çatının bloğuna **görünüm** ekler. İçerik bloklar arasında taşınmaz, düzenleyicide tek blok görünür, çatının bloktaki
düzeltmesi ve yeni alanı projeye de gelir. Çatının bloğuyla aynı adı alan profil bloğu onun yerine geçer, ama görünüm
için kullanılmaz: çatının o bloktaki düzeltmesi ve yeni alanı projeye gelmez.

Görünüm profilin `block-variants.json`'unda (blok → değer → Türkçe ad):

```json
{ "stats": { "scale": "Ölçekli" }, "hero": { "topo": "Pafta" } }
```

Derleme bloğa "Görünüm" seçim alanı ekler (`variant`; ilk seçenek "Varsayılan"); seçilince bloğun sarmalayıcısına
`data-km-variant="<değer>"` yazılır. Stil profilin `site.css`'inde:

```css
[data-km-block="stats"][data-km-variant="scale"] .stat-value { font-size: 3.5rem; }
```

- Görünüm yalnızca çatının ve profilin bloklarına (derlemedekilere); paketin bloğuna değil. Olmayan blok, zaten
  `variant` alanı olan blok ya da geçersiz değer derlemeyi durdurur.
- Görünüm adı panelde kişinin dilinde: İngilizcesi `app/Project/messages.en.json`'a (`php artisan kodmob:messages`
  profilin dosyasını da tarar).
- Görünüm yeni alan gerektiriyorsa (ör. karşılamada pafta, koordinat) o artık başka bir bloktur: profilin bloğu olur.
  Her sitenin işine yarayacak bir alan ise çatının bloğuna eklenir ve sürümle gelir
  ([Rehber › Çatı koruması](../rehber/guncelleme.md#catı-koruması)).

Var olan profil blokları toplu birleştirilmez; kural yeni blokta uygulanır, var olan profil bloğu ise proje o bölümü
yeniden ele aldığında görünüm seçeneğine dönüşür.

## Sunucu

`kodmob-core/app/Modules/Site/Blocks`: `BlockLibrary` (km-blocks.json), `BlockData` (temizleme), `BlockRenderer`,
`Layouts` (taslak / yayın / geçmiş; tablo `page_layouts`), `ZoneSsr` (bölgeye yazma), `PreviewToken`, `BlockAssist`
(Jarvis). Uçlar `/admin/layouts*` ve `/admin/blocks*` (yetki `km_edit_layout`; Araç Pazarı'nda `km_manage_settings` da).
`PanelZones` (app'in Genel bakış bölgesi ve veri blokları). Yedek bölgeleri taşır. Testler: `tests/Feature/BlocksTest.php`,
`BlockPagesTest.php`, `PanelZonesTest.php`, `kodmob-frontend/tests/blocks.test.mjs`,
`panel-builder.test.mjs`, `e2e/specs/builder.spec.js`.

## Kayıt sayfası blokları

`block.json`'da `"scope": "entry"`: içeriği sayfadaki kayıttan (`$store.km.entry`) alan blok; düzenleyici onu yalnızca
kayıt sayfası şablonlarında (rotada `dynamic`) kitaplıkta gösterir, Jarvis sayfa önerisine almaz. Rezervasyon
paketininkiler "Kayıt sayfası" kategorisinde (`entry`): `entry-facts` (bilgiler), `entry-highlights`,
`entry-amenities`, `entry-itinerary`, `entry-includes`, `entry-faq`. Başlıkları düzenlenir; kayıtta o bölüm boşsa
görünmez. Tur ve otel sayfasının bölgesi `tour.sections` / `hotel.sections` (bütün kayıtlarda ortak).

Şablon bölgeye ilk blokları kendisi verebilir (profilin `zones`'u yoksa geçerli):

```njk
{{ zone('tour.sections', 'Tur bölümleri', ['entry-facts', 'entry-highlights', 'entry-itinerary']) }}
```

## Pano blokları (app'in Genel bakış'ı)

App'in Genel bakış'ı da bir bölgedir: `app.overview` (`PanelZones`; düzenleyicide sayfa **App › Genel bakış**,
`?sayfa=app-overview`). Düzen yönetimin sayfa düzenleyicisinde yapılır, app yalnızca gösterir. Bölge yayımlanmadıkça
app eski kart düzenini (kişinin kendi sırası) kullanır; yayımlanınca herkes bölgenin düzenini görür.

- **Pano bloğu:** `block.json`'da `"scope": "panel"`, kategori `panel` ("Pano"). Düzenleyici onu yalnızca pano
  bölgesinde kitaplıkta gösterir, site bloğunu da pano bölgesinde göstermez; Jarvis sayfa önerisine ve Keşfet
  vitrinine girmez. Çatınınkiler: `panel-text`, `panel-faq`, `panel-link`. Kart görünümü panelin sınıflarıyla
  (`card pn-widget`, `pn-card-head`, `pn-widget-title`, `pn-card-foot`).
- **Veri bloğu:** `app` yüzeyindeki her Genel bakış kartı (`ProvidesWidgets`, `surface: app | both`) kendiliğinden
  bir bloktur: tür `widget.<anahtar>`, kategori `data` ("Veri"), şablonu yok. Sunucu yalnızca kabuğu yazar
  (`data-km-widget`), app kartı kendi verisiyle içine çizer; kart kişinin yetkisinde değilse blok görünmez. Yeni kart
  için ayrı blok yazılmaz.
- **Genişlik:** pano bloğunun `data.size`'ı `sm` (Dar) | `md` (Orta) | `lg` (Geniş); sayı kartının varsayılanı dar,
  diğerlerininki kartın `size`'ı.
- **Görünürlük:** bloğun `roles`'u (rol anahtarları) boşsa herkes görür (varsayılan); doluysa yalnızca o roller.
  Düzenleyicide bloğun Görünürlük bölümünden seçilir; önizlemede gizli blok da görünür.

Uç: `GET /admin/dashboard?surface=app` yanıtında bölge yayımlıysa `zone: { key, blocks: [{ id, type, widget, html }] }`;
`preview=<anahtar>` (düzenleyicinin önizleme anahtarı, `km_edit_layout`) taslağı ve bütün blokları verir.

## Sayfa metninden bloğa geçiş

`tx()` ile yazılmış sayfanın metni panelde düzenlenmez; sayfa bloklara çevrilir (başlangıç profilinin İletişim'i çatının
`contact` bloğuyla, Blog'u sayfa başlığı boyunda `hero` (`compact`) ve `post-list` bloğuyla). Bloğun içindeki yuva
(`<!--km:slot contact.form-->`) bölgeler çizildikten sonra dolar.

`tx()` ile yazılmış bir sayfa bloklara çevrilirken (ör. kodmob.com ana sayfası) bölgenin ilk blokları metinlerini
aynı sözlük anahtarlarından alır (`@home.hero.title`). Derleme her ilk bloğa `texts` yazar (alan yolu → anahtar:
`title` → `home.hero.title`, satırda `checks.0.text` → `home.hero.checks.0`; düz metin listesi tek metin sütunlu
satırlara dönüşür). Sunucu panelde değiştirilmiş metinleri (`Content\PageTexts`) bununla ilk bloklara taşır
(`Blocks\ZoneDefaults`): bölge düzenlenmemişse sitede, düzenleyicide de ilk halinde görünürler.

## Blok sayfası

Panelden açılan, içeriği yalnızca bloklardan oluşan sayfa (kampanya, etkinlik…): içerik türü `pages`
(`Modules/Site/Pages/PageType`; her projede). Şablonu çatının `kodmob-frontend/src/pages/page/index.njk`'si; tek bölgesi
`page.main` ve her kayıt kendi bölgesini kullanır: `page.main@<kimlik>`. Düzenleyicinin uçları bu adı alır
(`PUT /admin/layouts/page.main@12`); bölge yalnızca o kayıt varken yazılır.

- Adres kökte (`/kampanya/`, `/en/campaign/`): rota `page`, kalıp `/:slug/`, `last: true`. Sunucu `last` kalıbını
  en son dener (`Router::findLast`), böylece sitenin sayfaları ve eski adres yönlendirmeleri önce eşlenir. Kayıt
  yoksa sayfa üretimi 404 verir.
- Sitenin sayfasının, klasörlerinin (`LanguageService::RESERVED`) ve dil öneklerinin adresi verilemez
  (`PageType::validate`).
- Bağlantı alanında blok sayfası `page:<kimlik>`: `BlockRenderer` o dildeki yayındaki adrese çevirir; sayfa o dilde
  yayında değilse bağlantı boştur.
- Düzenleyici `GET /admin/layouts` yanıtında blok sayfalarını `pages` listesinde `page@<kimlik>` adıyla (`record`:
  kimlik, durum, diller) ve bölgelerini `zones`'da verir; `POST /admin/layouts/publish` `{ pages: [kimlik] }` taslak
  sayfayı da yayına alır.
- Sayfanın üst / alt bölgesi (`<rota>.top|bottom`) temel düzenin `zoneTop` / `zoneBottom` bloklarındadır; blok
  sayfası şablonu bunları boşaltır (içeriği zaten bloklar).

## Sayfayı kapatmak (etkin / pasif)

Panel › Sayfalar satırdan sayfa kapatır: `PUT /admin/site-pages/{ad}` `{ active }` (yetki `km_manage_pages`).

- **Profilin derlenmiş sayfası** (`contact`, `blog`, yasal metinler…) silinmez, sitede kapanır
  (`Modules/Site/Pages/PageSwitch`; liste sitenin `site_pages_off` seçeneğinde). Kapalı sayfa ziyaretçiye 404'tür,
  site haritasında ve llms.txt'te yoktur (`Renderer::routeOff`: modülü kapalı rota da aynı yerden), bağlantı alanındaki
  `route:<ad>` boşalır ve çizilen sayfadaki `<a href="<adresi>">` bağlantılarına `hidden` eklenir
  (`PageSwitch::hideLinks`): kabuktaki menü elle değiştirilmez. Ana sayfa ve bulunamadı sayfası kapatılamaz
  (`PageSwitch::LOCKED`), kayıt şablonu (`/blog/:slug/`) de.
- **Blok sayfası** (`page@12`) yayından kalkar (taslak) ya da yayına alınır; yalnızca durum değişir, alanlar kalır
  (`PageType::publish` / `unpublish`; yayınlama yetkisi gerekir). Silmek içerik ucuyla: `DELETE
  /content/pages/{kimlik}`.
- `GET /admin/layouts` kapalı derlenmiş sayfaları `off` listesinde verir (Sayfalar'da durum "Pasif").
