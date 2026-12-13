# İlk proje (15 dakika)

**Sonunda:** bilgisayarında çalışan bir site ve panel, panelde oturum açık, ilk değişikliğin sitede görünüyor
(5 dakika); sonra 10 dakikalık turla Kodmob'un üç temel işi: panelden sayfa, yeni bir liste, kim neyi yapar.

## Gerekenler

- [ ] **Node.js 20+** (`node -v`)
- [ ] **PHP 8.4** ve eklentileri `pdo_sqlite`, `mbstring`, `openssl`, `zip`, `gd` (`php -v`). PHP PATH'te değilse
  yolunu `KM_PHP` ile ver (Windows MAMP: `C:/MAMP/bin/php/php8.4.1/php.exe`).
- [ ] **Composer** (`composer -V`)

Veritabanı kurmana gerek yok: yerelde SQLite dosyası kullanılır. Eksik olanı sihirbaz zaten söyler.

## Adımlar

**1. Kodmob'u indir**

```bash
git clone https://github.com/kodmob/kodmob.git benim-projem
cd benim-projem/kodmob-frontend
```

**2. Sihirbazı çalıştır** (Windows'ta kök klasördeki `new.cmd`'ye çift tıklamak da olur)

```bash
npm run new
```

Üç soru sorar, gerisini kendisi yapar (composer, tablolar, ilk yönetici, profil, derleme):

| Soru | Ne seçmeli |
|---|---|
| Nerede çalışacak? | Çoğunlukla **Web**. İnternetsiz Windows programı için Masaüstü. |
| Mobil uygulama da olsun mu? | Şimdi emin değilsen **Hayır**: sonra `npm run new` menüsünden eklenir. |
| Ne tür bir uygulama? | Başlangıç tarifi: hangi araçların açık geleceği. Sonra Araç Pazarı'ndan değişir. |

**3. Başlat**

```bash
npm run start
```

**4. Panele gir**

```bash
cd ../kodmob-core && php artisan kodmob:login
```

Tarayıcı panelde oturum açık açılır. Kalıcı bir yerel şifre için bir kez `~/.kodmob/yerel.json` yaz
(`{ "admin": "…", "email": "…", "password": "…" }`): her yeni projede aynı yönetici kurulur, hiçbir depoya girmez.

## Oldu mu?

- `http://127.0.0.1:8090/` site açılıyor.
- `http://127.0.0.1:8090/yonetim/` (İngilizce varsayılan dilde `/manage/`) yönetim açılıyor, sol üstteki noktalı düğme menüyü getiriyor.
- Panelde **Proje Ayarları › Kimlik**'te site adını değiştir: sayfayı yenileyince sitede görünür (derleme gerekmez).

## İlk değişiklik

Senin klasörün `kodmob-frontend/src/profiles/<proje>/`:

| Dosya | Ne için |
|---|---|
| `site.config.js` | canlı adres, açık araçlar, kurum bilgisi |
| `i18n/tr.json` | sitedeki metinler |
| `pages/` | sayfalar (Nunjucks şablon + küçük betik) |
| `panel.js` | projeye özel panel sayfaları ve içerik türlerinin paneli |

Ön yüzde anlık yenileme için `npm run dev` (5173; istekler 8090'a gider).

## 10 dakikalık tur

Her adım bir kavramı gösterir; hepsi bir arada: [Kavram haritası](../gelistirici/00-kavramlar.md).

**1. Sayfayı panelden değiştir (2 dk).** Yönetimde **Sayfalar**'ı aç, ana sayfanın satırına tıkla: sayfa düzenleyici
açılır. Soldaki **Ekle**'den bir bloğu sayfaya sürükle, yazısına çift tıklayıp değiştir, **Yayınla**. Site derlemeden
değişti: sayfanın iskeleti profilde, bölgelerdeki bloklar veritabanında. *Kavram: bölge ve blok.*

**2. Yeni bir liste ekle (4 dk).**

```bash
cd ../kodmob-core && php artisan kodmob:module courses --label=Kurslar --singular=Kurs
cd ../kodmob-frontend && npm run start
```

App'te (`/app/`) **İçerik › Kurslar**: bir kayıt ekle. Form, çeviri, arama, yedek ve işlem geçmişi kendiliğinden
geldi; türün kodu ve testi senin klasöründe (`app/Project/Courses/`, `tests/Project/`). *Kavram: içerik türü, proje
kodu.*

**3. Kim neyi yapar (2 dk).** Yönetimde **Roller ve İzinler**: Kurslar'ın izni de orada. Bir role ver ya da al; o
roldeki kişi listeyi görür ya da görmez. Her adres bir izinle korunur. *Kavram: yetki ve rol.*

**4. Bir araç aç ve sağlığa bak (2 dk).** **Araç Pazarı**'nda kapalı bir aracı aç (ör. Jarvis): kendi sayfası ve
ayarıyla gelir, kapatınca gider; Keşfet'ten paket de aynı biçimde kurulur. Sonra **Sistem Sağlığı**: sunucu, veritabanı, yedek ve yayına hazırlık tek ekranda. *Kavram:
modül, kanca.*

Sonra testler: `cd ../kodmob-core && php artisan test --filter=Courses` ve `cd ../kodmob-frontend && npm test`.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| "PHP 8.4 gerekli (şu an 8.0)" | PATH'teki PHP eski. `KM_PHP`'yi 8.4'ün yoluna ayarla. |
| "PHP eklentileri eksik: pdo_sqlite" | `php.ini`'de `extension=pdo_sqlite` satırının başındaki `;`'yi kaldır. |
| Sihirbaz "Profil zaten var" demiyor, menü açıyor | Bu klasörde kurulu bir proje var. Yeni proje için menüden "Yeni bir proje başlat" ya da `npm run new -- --new`. |
| Telefondan da açmak istiyorum | `KM_HOST=0.0.0.0 npm run serve:local` (yalnızca güvendiğin ağda; bağlantı HTTP). |

## Sonra

[İçerik türü ekle](icerik-turu.md) · [Panel sayfası ekle](panel-sayfasi.md) · [Yayına al](yayina-alma.md)
