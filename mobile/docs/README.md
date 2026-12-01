# Mobil uygulama kabuğu

Bu klasör (`mobile/`) Kodmob'un Android ve iOS kabuğudur: canlı siteyi açan bir Capacitor WebView uygulaması.
Kodmob'un dosyasıdır, güncellemeyle yenilenir. **Projenin ayarı burada değil, profilde durur:**

```
kodmob-frontend/src/profiles/<proje>/mobile/
  app.config.json     kimlik, adres, sürüm, renkler, izinler (biçim: mobile/app.config.example.json)
  logo.svg            simge (ya da resources/common/marka/logo.png)
  resources/          marka ve tanıtım görselleri, Firebase dosyaları (depoya girmez)
  native/             elle yönetilen yerel dosyalar (km:elle-yonetilir işaretiyle)
  well-known/         (isteğe bağlı) sitenin /.well-known/ dosyaları
```

`mobile/android`, `mobile/ios`, `mobile/www`, görseller ve çıktılar her kurulumda profilden üretilir, depoya girmez.

## Adım adım

**[Rehber › Mobil uygulama](../../docs/rehber/mobil-uygulama.md)**: projeye eklemek, telefonda denemek, mağazaya
hazırlamak, sık sorunlar.

## Komutlar (kodmob-frontend'den)

| Komut | Ne yapar |
|---|---|
| `npm run new` | kurulu projede menü: "Mobil uygulama ekle" (soru sormadan: `npm run new -- --add=mobile`) |
| `npm run mobile` | ilk kurulum: bağımlılıklar, Android ve iOS projeleri sıfırdan, simge ve açılış ekranı |
| `npm run mobile:setup` | profil değişince (sürüm, renk, izin, logo) |
| `npm run mobile:android` | hata ayıklama APK'sı → `mobile/dist/` |
| `npm run mobile:sign` | bir kez: Play yükleme anahtarı (`mobile/release-key.jks`; **yedekle**, depoya girmez) |
| `npm run mobile:android:pack` | mağaza: AAB + APK |
| `npm run mobile:ios:pack` | iOS paketi (yalnızca macOS) |
| `npm run mobile:open -- android` | Android Studio'da aç (`ios`: Xcode) |

## Gerekenler

| Araç | Sürüm | Not |
|---|---|---|
| Node.js | 22+ | Capacitor 8 |
| Java JDK | 21 | Android Studio ile gelir (`jbr` klasörü) |
| Android SDK | | Android Studio › SDK Manager; `ANDROID_HOME` |
| Xcode + CocoaPods | 26+ | yalnızca macOS, iOS için |

`npm run new` ekledikten sonra bunları denetler ve eksik olanı söyler.

## Daha fazla

| Belge | İçerik |
|---|---|
| [checklist.md](checklist.md) | Mağazaya göndermeden önce kontrol listesi (Play, App Store) |
| [signature.md](signature.md) | İmza anahtarı, Play App Signing, iOS sertifikaları |
| [kabuk.md](kabuk.md) | Kabuğun kendisi: yapılandırmanın bütün alanları, eklentiler, iç komutlar (ileri düzey) |
| [Başvuru › Mobil uygulama](../../docs/gelistirici/01-kurulum.md#mobil-uygulama) | Anlık bildirim, App Links / Universal Links, bilinen sınırlar |
