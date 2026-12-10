# 09 · Yasal belgeler

Gizlilik politikası, KVKK aydınlatma metni, çerez politikası ve kullanım koşulları her projede vardır (çatının
belgeleri). Paketler kendi belgelerini `legal/` klasöründe getirir: Mağaza mesafeli satış sözleşmesini, ön
bilgilendirme formunu, teslimat ve iade koşullarını ve müşteri aydınlatma metnini, Rezervasyon rezervasyon koşullarını,
Talepler iletişim aydınlatma metnini, Bülten ticari ileti onayını. Paket projede kapalıyken belgesi 404 döner,
listelerde ve site haritasında görünmez; Araç Pazarı'ndan eklenince derlemesiz gelir.

Genel belgeler modül bilmez: modülün paragrafı (KVKK'nın veri tablosunda Talepler'in satırı, aktarımda Stripe'ın
maddesi, gizlilik politikasında "Alışveriş yaptığınızda") belgenin bir **yerine** gelen **parçadır**; modül açıkken
görünür.

## Adresler

| Sayfa | tr | en | de |
|---|---|---|---|
| Özet (rota `legal`) | `/yasal/` | `/en/legal/` | `/de/rechtliches/` |
| Belge (rota = belgenin adı) | `/yasal/<slug>/` | `/en/legal/<slug>/` | `/de/rechtliches/<slug>/` |

Rota adları kalıcıdır (çatının `privacy`, `kvkk`, `cookies`, `terms`; paketlerin `shopTerms`, `preInformation`,
`delivery`, `returns`, `orderNotice`, `bookingTerms`, `contactNotice`, `newsletterConsent`): şablonda `url('privacy')`.
Paketin belgesi derlemede olmadığından şablon ona `km://route/contactNotice` ile bağlanır (sunucu sayfayı çizerken adrese
çevirir; belge yoksa dilin ana sayfası). Adres değişirse adres geçmişi eskisini 301 ile yeniye yönlendirir.

## Belge yazmak

```
kodmob-frontend/src/legal/<ad>/doc.json      { "group": "general", "order": 10, "module": null, "updated": "2026-10-21",
                                  "paths": { "tr": "gizlilik-politikasi", "en": "…", "de": "…" } }
kodmob-frontend/src/legal/<ad>/tr.html       şablon (blokların şablon dili: {{yol}}, {{{yol}}}, {{#yol}}…{{/yol}}, {{^yol}}…{{/yol}})
kodmob-frontend/src/legal/<ad>/en.html …
```

- Başlık, açıklama ve sayfa girişi sözlükte: `legal.<ad>.title`, `.description`, `.lead` (kodmob-frontend/src/i18n;
  paketin belgesinde tanımda).
- Şablon modül adı yazmaz: modülün metni yerine gelir (`{{{parts.recipients}}}`; aşağıda).
- Bölümler `<h2>`: sunucu kimlik verir, içindekileri ve numaraları üretir. Tablo `<div class="table-wrap">` içinde.
- Grup: çatının belgeleri `general` (`legal.groups.general`); paketin belgesi kendi grubunda, etiketi paketin
  `legal/legal.json` `groups`'unda (Mağaza `commerce`, Rezervasyon `booking`, Talepler `contact`).
- Satır içi stil ve betik olamaz (CSP); derleme hatalı tanımda durur (`vite/legal.js`).

**Profil** aynı adlı klasörle çatının belgesini değiştirir (doc.json alanları üstüne yazar, şablon dil başına) ya da
yeni belge ekler (`kodmob-frontend/src/profiles/<ad>/legal/<belge>/`). Profil rotalarında aynı adla kendi sayfasını yazarsa çatının
rotası alınmaz. Paketin belgesiyle aynı adlı profil belgesi paketinkinin yerine geçer.

## Yerler ve parçalar

Belge şablonu modülün metni için yer açar: `{{{parts.<yer>}}}`. Açık modüllerin o belgenin o yerine verdiği parçalar
sırayla (modülün `legal.json` `order`'ı) eklenir; modül kapalıysa yer boş kalır.

```
<paket>/legal/legal.json · <paket>/legal/<belge>/<yer>.<dil>.html                   ör. briefs/legal/kvkk/data.tr.html
```

| Belge | Yerler |
|---|---|
| `kvkk` | `scope` (kapsam cümlesi), `data` (veri tablosu satırları), `contract` (sözleşme sebebi cümlesi), `grounds` (hukuki sebep maddeleri), `channels` (toplama yöntemi cümlesi), `recipients` (aktarım maddeleri), `retention` (saklama maddeleri) |
| `privacy` | `visit` (ziyaret cümlesi), `sections` (bölümler), `recipients`, `retention`; Mağaza'nın bölümünde `payment` (ödeme kuruluşları) |
| `cookies` | `list` (çerez tablosu satırları), `remembered` (silinince unutulanlar cümlesi) |
| `terms` | `sections` |
| `orderNotice` | `recipients` |

- Parça belgenin verisiyle çizilir (`{{retention.briefs}}`, `{{#links.contactNotice}}`); başka bir yer de açabilir
  (Mağaza'nın paragrafındaki `{{{parts.payment}}}`'e Stripe ve PayTR'nin cümlesi gelir).
- Cümlenin ortasına giren parça boşlukla ya da noktalamayla başlar (`, sitedeki formlarla bize yazan`); dosyanın
  sonundaki boşluk ve satır sonu atılır, baştaki kalır.
- Belgenin şablonu hangi dildeyse parça da o dilden; o dilde parçası olmayan modülün İngilizcesi.
- Modülün kendi belgesi kendi ailesini bayrakla bilebilir: Mağaza'nın sözleşmesinde `{{#modules.booking}}`
  (Rezervasyon Mağaza'ya takılır, birlikte taşınır). Paketin metni her zaman parçadır: çatı paket adı bilmez
  (`tests/framework-layers.test.mjs`).
- `tests/legal.test.mjs` denetler: parça var olan belgenin var olan yerine gider; Kodmob'un paket kaynakları yanında
  (çatının iç deposu) her yeri bir paket doldurur.

## Paketin yasal metni

Paketin `legal/` klasörü (isteğe bağlı) parçalarını ve kendi belgelerini taşır; sunucu çalışma anında katar, sitenin
derlemesi gerekmez:

```
<paket>/legal/legal.json                 { "order": 10, "groups": { "commerce": { "tr": "Alışveriş", "en": "Shopping" } } }
<paket>/legal/<belge>/<yer>.<dil>.html   çatının (ya da başka paketin) belgesine parça
<paket>/legal/<ad>/doc.json              paketin belgesi: { "group": "contact", "order": 10, "updated": "2026-10-21",
                                           "paths": { "tr": "iletisim-aydinlatma-metni", "en": "contact-notice" },
                                           "title": { "tr": "…", "en": "…" }, "description": { … }, "lead": { … } }
<paket>/legal/<ad>/<dil>.html            paketin belgesinin şablonu
```

- Belgenin modülü paketin kendisidir; başlık, açıklama ve giriş tanımda dil başına (sözlükte değil).
- Adres derlemenin yasal özet sayfasının altında (`/yasal/<paths>/`); sayfa derlemenin yasal belge kabuğunda
  (`km-manifest.json` `legalShells`), başlığını ve girişini sunucu yazar. Yan menüde, özette, site haritasında ve
  panelin Yasal sayfasında çatının belgeleri gibi görünür.
- Kurulurken denetlenir (`Core\Extensions\ToolManifest`): dosya adları, tanımın alanları, şablonun bölümleri, satır içi
  stil ve betik yok (CSP). Bozuk klasörlü paket yüklenmez.

## Şablonun verisi

| Yol | Nereden |
|---|---|
| `site.name`, `site.url` | sitenin adı ve adresi |
| `controller.name`, `.address`, `.email`, `.court` | Proje Ayarları › Yasal (boşsa o dilde köşeli parantezli uyarı) |
| `controller.phone`, `.tax`, `.mersis`, `.kep` | Proje Ayarları (boşsa boş: `{{#controller.kep}}…{{/controller.kep}}`) |
| `{{{controllerCard}}}` | veri sorumlusu kutusu (kaçışlı HTML) |
| `modules.<anahtar>` | açık isteğe bağlı modüller (modülün kendi belgesinde ve parçasında, ailesi için) |
| `{{{parts.<yer>}}}` | açık modüllerin o yere parçaları (yukarıda) |
| `links.<belge>` | açık belgenin o dildeki adresi (kapalıysa yok: `{{#links.shopTerms}}…{{/links.shopTerms}}`) |
| `retention.security`, `retention.briefs` | Güvenlik ve Talepler modüllerinin `legal()` kancası |
| `commerce.currency`, `.shippingFee`, `.freeOver`, `.bank`, `.cod`, `.codFee`, `.payments` | Mağaza'nın `legal()` kancası |

Yeni modül metne değer vermek için `legal(string $locale): array` kancasını (`Core\Hooks\ProvidesLegal`) yazar; dönen dizi veriye
birleştirilir (`['retention' => ['orders' => 24]]` → `{{retention.orders}}`).

## Sunucu ve panel

- Derleme `km-legal.json` yazar (çatının ve profilin belgeleri, dillerdeki başlık, açıklama ve giriş, şablonlar). `Modules\Site\Legal`: `LegalDocs` (derlemenin ve paketlerin belgeleri, parçaları, açık olanlar),
  `LegalParts` (yerleri doldurur), `LegalRoutes` (paketin belgesinin rotası), `LegalData` (veri), `LegalPages` (çizim,
  özelleştirme, yedek), `LegalSsr` (sayfanın `<!--km:legal-…-->` işaretleri: gövde, içindekiler, yan menü, tarih,
  özet; paketin belgesinde başlık ve giriş).
- Panel › Ayarlar › **Yasal** (`/yonetim/yasal-belgeler`, İngilizce sitede `/manage/legal`; yetki `km_manage_legal`): belge ve dil başına "Şablon"
  ya da "Özelleştirildi"; Düzenle ile metin o dilde sabitlenir (`legal_documents`), "Şablona dön" siler. Özelleştirilmiş
  metne sonradan açılan modülün bölümü eklenmez.
- Formların onay bağlantıları belgeye gider: iletişim ve brif formu `contactNotice`, Bülten bloğu `newsletterConsent`,
  ödeme adımı `shopTerms` ve `preInformation`.

Şablonlar hukuki görüş değildir; projeyi yayına almadan önce gerçek veri işleme durumuna göre bir hukukçuya kontrol
ettirin.
