# İçerik türü ekle

**Sonunda:** panelde yeni bir liste (ör. Kurslar): kayıt ekleme formu, sıralama, çeviri, çöp kutusu, arama, yedek,
yetki ve işlem geçmişi. İstersen sitede her kaydın kendi sayfası.

Ürün satışı için içerik türü yazma: Mağaza aracı var (Araç Pazarı). Rezervasyonlu tür için `--bookable` (aşağıda).

## Gerekenler

- [ ] Kurulu bir Kodmob projesi ([İlk proje](ilk-proje.md))
- [ ] Türün adı (çoğul ve tekil) ve alanları

## Adımlar

**1. Türü üret**

```bash
cd kodmob-core
php artisan kodmob:module courses --label=Kurslar --singular=Kurs
```

Alanları da baştan vermek istiyorsan tek bir JSON dosyasında anlat (yapay zekâya yazdırmak da kolay), üretici aynı
biçimde kurar:

```bash
php artisan kodmob:module --intent=kurslar.intent.json --dry-run    # önce ne üreteceğini gör
php artisan kodmob:module --intent=kurslar.intent.json
```

Örnek dosya: [docs/sablonlar/modul-niyeti.json](../sablonlar/modul-niyeti.json). Alan türleri: `text`, `textarea`,
`html`, `url`, `bool`, `int`, `money`, `date`, `select`, `multiselect`, `icon`, `image`, `gallery`, `list`.

**2. Derle ve aç**

```bash
cd ../kodmob-frontend && npm run start
```

Üretilenlerin hepsi senin dosyan:

| Dosya | Ne |
|---|---|
| `kodmob-core/app/Project/Courses/CourseType.php` | alanlar ve sitede ne görüneceği |
| `kodmob-core/config/project.php` | kaydı (`content_types`) |
| `src/profiles/<proje>/site.config.js` | türün açılması (`profile.contentTypes`) |
| `src/profiles/<proje>/panel.js` | paneldeki tanımı (`TYPES`) |
| `kodmob-core/tests/Project/CoursesContentTest.php` | testi |

**3. (İstersen) her kaydın sayfası** — profilin `routes.config.js`'ine:

```js
{ name: 'course', dynamic: 'course', paths: { tr: '/kurslar/:slug/' }, needs: ['courses'] }
```

ve `pages/course/` altında şablon. Site haritası, SEO, 301 adres geçmişi ve site araması bu rotayı kendiliğinden bulur.

## Oldu mu?

- Menüde (sol üstteki noktalı düğme) **İçerik** bölümünde Kurslar var; kayıt ekle, kaydet, listede görünüyor.
- `cd kodmob-core && php artisan test --filter=Courses` geçiyor.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| Menüde Kurslar yok | Derlenmedi: `npm run start` (ya da `npm run dev` açıksa sayfayı yenile). |
| "Bilinmeyen alan türü" | Niyet dosyasında yalnızca yukarıdaki türler; uydurulmuş alan sessizce geçmez, hata verir. |
| Kategoriler gerekiyor | Kategori de bir içerik türüdür: [Başvuru › Kategori](../gelistirici/03-modul.md). |
| Rezervasyon (tur, oda, etkinlik) | `kodmob:module … --bookable=person` (birim `person`, `day`, `fixed`, `night`). |

## Ayrıntı

Tür kancaları (SEO, yapısal veri, arama), kategori, üyenin girdiği tür, süzme ve sıralama:
[Başvuru › Modül ve içerik türü](../gelistirici/03-modul.md).
