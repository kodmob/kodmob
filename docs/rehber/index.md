# Ne yapmak istiyorsun?

Her rehber tek bir işi baştan sona bitirir: gerekenler, kopyalanabilir komutlar, "oldu mu?" kontrolü ve sık
sorunlar. Kavramlar ve ayrıntı Başvuru bölümünde.

::: tip Tek komut
Ne yapacağını bilmiyorsan `cd kodmob-frontend && npm run new`. Boş klasörde yeni proje kurar, kurulu projede durumu
gösterir (masaüstü, mobil) ve menüden ekleme yapar.
:::

## Başlamak

| Rehber | Ne zaman |
|---|---|
| [İlk proje (15 dakika)](ilk-proje.md) | Kodmob'u ilk kez açıyorsun ya da yeni bir proje başlatıyorsun; sonunda 10 dakikalık tur |
| [Kavram haritası](../gelistirici/00-kavramlar.md) | Çatı, proje, profil, modül, paket, blok, yetki: hepsi bir sayfada |

## Projeyi büyütmek

| Rehber | Ne zaman |
|---|---|
| [İçerik türü ekle](icerik-turu.md) | Panelden yönetilecek yeni bir liste: Kurslar, Ekip, Referanslar |
| [Panel sayfası ekle](panel-sayfasi.md) | Projeye özel bir ekran: rapor, hesaplayıcı, harita |
| [Mobil uygulama](mobil-uygulama.md) | Siteyi Android ve iOS uygulaması olarak mağazaya koymak (yeni ya da var olan projede) |
| [Masaüstü programı](masaustu-programi.md) | İnternetsiz çalışan Windows programı (yeni ya da var olan projede) |

## Yayın ve bakım

| Rehber | Ne zaman |
|---|---|
| [Yayına al](yayina-alma.md) | Paylaşımlı hostinge (Hostinger) ilk kurulum ya da sürüm yükleme |
| [Çatıyı güncelle](guncelleme.md) | Kodmob'un yeni sürümünü projeye almak (`kodmob:upgrade`) |
| [4.x'ten 5.0'a geç](gecis-5.md) | (1.0 öncesi) 4.x'teki projeyi 5.0'a taşımak (kırıcı sürüm: paketler, modül sınıfları, canlıya yeni kurulum) |
| [5.x'ten 6.0'a geç](gecis-6.md) | (1.0 öncesi) 5.x'teki projeyi 6.0'a taşımak; 6.x'ten 1.0.0'a [Güncelle](guncelleme.md) (kırıcı sürüm: tek giriş, app, Site üyeliğinin paketleri) |

## Hangi dosya kimin?

Her işte aynı soru: dosyayı değiştirince Kodmob güncellemesi onu ezer mi?

| Senin (güncelleme dokunmaz) | Kodmob'un (güncellemeyle yenilenir) |
|---|---|
| `kodmob-frontend/src/profiles/<proje>/`: site, panel sayfaları, mobil ve masaüstü ayarı | `kodmob-core/app/Core`, `app/Modules`, `modules/` |
| `kodmob-core/app/Project/`, `config/project.php`, `routes/project.php`, `tests/Project/` | `kodmob-frontend/src` (profiller dışında), `vite/`, `scripts/` |
| `kodmob-core/extensions/` (araç paketleri) | `mobile/`, `desktop/` (kabuklar) |

Kodmob'un bir dosyasını değiştirmen gerekiyorsa önce bir kanca ya da kayıt ara ([Mimari](../gelistirici/02-mimari.md));
yoksa önerini çatıya taşı.
