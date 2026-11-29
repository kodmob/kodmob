# Uygulama Yayinlama Checklist

Yeni bir uygulama yayinlamadan once tamamlanmasi gereken tum adimlar.

---

## Ortak Hazirlik (Android & iOS)

### Config Dosyasi

- [ ] `appId` belirlendi (orn: `com.sirketadi.uygulamaadi`)
- [ ] `appName` belirlendi
- [ ] `url` belirlendi ve HTTPS olarak calisiyor
- [ ] `version` ayarlandi (orn: `1.0.0`)
- [ ] `versionCode` ayarlandi (orn: `1`)
- [ ] `theme` renkleri duzenlendi
- [ ] `permissions` gereken izinler acildi
- [ ] `display.orientation` secildi

### Ikon Gorselleri

| Dosya | Boyut | Format | Aciklama |
|-------|-------|--------|----------|
| `resources/common/marka/logo.png` | seffaf PNG | PNG | Logo kaynagi (ikon + splash buradan uretilir) |
| `resources/common/icon-only.png` | 1024x1024 px | PNG | Ana ikon, alfasiz (uretilir) |
| `resources/android/icon-foreground.png` | 1024x1024 px | PNG | Adaptive ikon on plan (uretilir) |
| `resources/android/icon-background.png` | 1024x1024 px | PNG | Adaptive ikon arkaplan (uretilir) |

- [ ] Logo kaynaklari `resources/common/marka/` klasorunde, `npm run brand` calistirildi
- [ ] `npm run icons` ile tum boyutlar uretildi
- [ ] Ikon cihazda test edildi (kucuk boyutlarda okunakli mi?)

### Splash Gorseli

| Dosya | Boyut | Format | Aciklama |
|-------|-------|--------|----------|
| `resources/common/splash.png` | 2732x2732 px | PNG | Acilis ekrani (uretilir) |
| `resources/common/splash-dark.png` | 2732x2732 px | PNG | Karanlik tema (uretilir) |
| `resources/android/splash-icon.png` | 1152x1152 px | PNG | Android 12+ acilis ikonu (uretilir) |

- [ ] Logo/icerik merkezde, kenarlardan yeterince uzakta
- [ ] Splash gorselleri `resources/common/` klasorunde

### Icerik & Yasal

- [ ] Gizlilik politikasi sayfasi hazirlandi (URL gerekli)
- [ ] Kullanim kosullari sayfasi hazirlandi (URL opsiyonel ama onerilen)
- [ ] Destek/iletisim e-posta adresi belirlendi
- [ ] Destek web sitesi URL'i belirlendi (opsiyonel)

### Test

- [ ] Uygulama acildiginda dogru URL yukleniyor
- [ ] Sayfa ici navigasyon calisiyor
- [ ] Geri butonu dogru calisiyor
- [ ] Offline durumda uygun mesaj/davranis gosteriyor
- [ ] Izinler dogru calisiyor (kamera, konum vs.)
- [ ] Splash ekrani gorunuyor ve kapaniyor
- [ ] Ekran yonu kilidi dogru calisiyor
- [ ] Push: `resources/android/google-services.json` ve `resources/ios/GoogleService-Info.plist` yerinde, APNs anahtari Firebase'e yuklu
- [ ] Push: wp-admin → Push Bildirimleri → "Kendi cihazima test gonder" iki platformda geldi, dokununca dogru sayfa acildi

---

## Android - Google Play Store

### Build

- [ ] `npm run build:android:release` ile AAB olusturuldu
- [ ] Keystore olusturuldu ve guvenli yerde sakladin
  ```
  keytool -genkey -v -keystore my-release-key.jks \
    -keyalg RSA -keysize 2048 -validity 10000 -alias my-alias
  ```
- [ ] AAB dosyasi imzalandi
- [ ] Imzali AAB cihazda test edildi

### Google Play Console Hesabi

- [ ] Google Play Developer hesabi acildi (25$ tek seferlik)
- [ ] Uygulama olusturuldu (Play Console > Tum uygulamalar > Uygulama olustur)

### Store Listesi - Metinler

| Alan | Limit | Zorunlu | Aciklama |
|------|-------|---------|----------|
| Uygulama adi | 30 karakter | Evet | Store'da gorunen ad |
| Kisa aciklama | 80 karakter | Evet | Arama sonuclarinda gorunur |
| Tam aciklama | 4000 karakter | Evet | Uygulama detay sayfasi |
| Guncelleme notlari | 500 karakter | Hayir | Her surumde neler degisti |

- [ ] Uygulama adi yazildi
- [ ] Kisa aciklama yazildi
- [ ] Tam aciklama yazildi (ozellikler, ne ise yarar)

### Store Listesi - Gorseller

| Gorsel | Boyut | Format | Zorunlu | Adet |
|--------|-------|--------|---------|------|
| Uygulama ikonu | 512x512 px | PNG (32-bit, alfa kanalli) | Evet | 1 |
| Ozellik gorseli | 1024x500 px | PNG / JPEG | Evet | 1 |
| Telefon ekran goruntusu | 16:9 veya 9:16, min 320px, max 3840px | PNG / JPEG | Evet | 2-8 |
| 7" tablet ekran goruntusu | 16:9 veya 9:16, min 320px, max 3840px | PNG / JPEG | Hayir | 0-8 |
| 10" tablet ekran goruntusu | 16:9 veya 9:16, min 320px, max 3840px | PNG / JPEG | Hayir | 0-8 |

Onerilen ekran goruntusu boyutlari:
- Telefon: **1080x1920 px** (portrait) veya **1920x1080 px** (landscape)
- 7" tablet: **1200x1920 px**
- 10" tablet: **1600x2560 px**

- [ ] 512x512 uygulama ikonu yuklendi
- [ ] 1024x500 ozellik gorseli yuklendi
- [ ] En az 2 telefon ekran goruntusu yuklendi
- [ ] Tablet ekran goruntuleri yuklendi (opsiyonel ama onerilen)

### Store Listesi - URL'ler & Iletisim

| Alan | Zorunlu | Aciklama |
|------|---------|----------|
| Gizlilik politikasi URL'i | Evet | Tum uygulamalar icin zorunlu |
| Web sitesi URL'i | Hayir | Gelistirici/sirket sitesi |
| E-posta adresi | Evet | Destek e-postasi |
| Telefon numarasi | Hayir | Destek telefonu |

- [ ] Gizlilik politikasi URL'i eklendi
- [ ] E-posta adresi eklendi
- [ ] Web sitesi URL'i eklendi (opsiyonel)

### Icerik Derecelendirme

- [ ] Icerik derecelendirme anketi dolduruldu (Play Console > Icerik derecelendirme)
- [ ] Yas siniflandirmasi alindi

### Hedefleme & Dagitim

- [ ] Hedef ulkeler secildi
- [ ] Uygulama kategorisi secildi (orn: Araclar, Yasam Tarzi, Is)
- [ ] Ucretsiz/ucretli secimi yapildi
- [ ] Reklam iceriyor mu belirtildi

### Son Kontrol

- [ ] AAB dosyasi yuklendi (Uretim > Yeni surum olustur)
- [ ] Tum uyarilar ve hatalar giderildi
- [ ] Incelemeye gonderildi

---

## iOS - Apple App Store

### Build

- [ ] macOS + Xcode kurulu
- [ ] `npm run open:ios` ile Xcode'da acildi
- [ ] Signing & Capabilities'den Team secildi
- [ ] Bundle Identifier dogrulandi
- [ ] CocoaPods yuklendi (`pod install` calisti)
- [ ] Product > Archive ile arsiv olusturuldu
- [ ] Distribute App > App Store Connect ile yuklendi

### Apple Developer Hesabi

- [ ] Apple Developer Program'a kayit olundu (99$/yil)
- [ ] App Store Connect'te uygulama olusturuldu
- [ ] Bundle ID, Certificates, Provisioning Profile hazirlandi

### Store Listesi - Metinler

| Alan | Limit | Zorunlu | Aciklama |
|------|-------|---------|----------|
| Uygulama adi | 30 karakter | Evet | Store'da gorunen ad |
| Altyazi (Subtitle) | 30 karakter | Hayir | Adin altinda gorunen kisa metin |
| Tanitim metni | 170 karakter | Hayir | Aciklama ustunde, inceleme olmadan guncellenebilir |
| Aciklama | 4000 karakter | Evet | Detayli uygulama aciklamasi |
| Anahtar kelimeler | 100 karakter | Hayir | Virgul ile ayrilmis, aramada kullanilir |
| Guncelleme notlari | 4000 karakter | Evet | Her surumde neler degisti |
| Destek URL'i | - | Evet | Kullanici destek sayfasi |
| Pazarlama URL'i | - | Hayir | Urun tanitim sayfasi |

- [ ] Uygulama adi yazildi
- [ ] Altyazi yazildi (opsiyonel ama onerilen)
- [ ] Tanitim metni yazildi
- [ ] Tam aciklama yazildi
- [ ] Anahtar kelimeler belirlendi
- [ ] Guncelleme notlari yazildi

### Store Listesi - Gorseller

| Gorsel | Boyut (px) | Format | Zorunlu | Adet |
|--------|-----------|--------|---------|------|
| **iPhone 6.9"** ekran goruntusu | 1320x2868 | PNG / JPEG | Evet | 1-10 |
| **iPhone 6.7"** ekran goruntusu | 1290x2796 | PNG / JPEG | Evet | 1-10 |
| **iPhone 6.5"** ekran goruntusu | 1284x2778 veya 1242x2688 | PNG / JPEG | Evet | 1-10 |
| **iPhone 5.5"** ekran goruntusu | 1242x2208 | PNG / JPEG | Evet | 1-10 |
| **iPad Pro 13"** ekran goruntusu | 2064x2752 | PNG / JPEG | Evet* | 1-10 |
| **iPad Pro 12.9"** ekran goruntusu | 2048x2732 | PNG / JPEG | Evet* | 1-10 |
| Uygulama ikonu | 1024x1024 | PNG (alfa kanalsiz) | Evet | 1 |

> *iPad gorselleri: Uygulamaniz iPad'i destekliyorsa zorunlu.

Alternatif landscape boyutlari (opsiyonel):
- iPhone 6.9": 2868x1320
- iPhone 6.7": 2796x1290
- iPad Pro 13": 2752x2064

- [ ] iPhone 6.9" ekran goruntuleri yuklendi
- [ ] iPhone 6.7" ekran goruntuleri yuklendi
- [ ] iPhone 6.5" ekran goruntuleri yuklendi
- [ ] iPhone 5.5" ekran goruntuleri yuklendi
- [ ] iPad Pro 13" ekran goruntuleri yuklendi (iPad destegi varsa)
- [ ] iPad Pro 12.9" ekran goruntuleri yuklendi (iPad destegi varsa)
- [ ] 1024x1024 uygulama ikonu Assets'e eklendi

### Store Listesi - URL'ler & Iletisim

| Alan | Zorunlu | Aciklama |
|------|---------|----------|
| Gizlilik politikasi URL'i | Evet | Tum uygulamalar icin zorunlu |
| Destek URL'i | Evet | Kullanicilarin yardim alabilecegi sayfa |
| Pazarlama URL'i | Hayir | Urun tanitim sayfasi |
| Telif hakki | Evet | Orn: "2026 Sirket Adi" |

- [ ] Gizlilik politikasi URL'i eklendi
- [ ] Destek URL'i eklendi
- [ ] Pazarlama URL'i eklendi (opsiyonel)
- [ ] Telif hakki bilgisi girildi

### Uygulama Bilgileri

- [ ] Kategori secildi (birincil ve ikincil)
- [ ] Yas derecelendirmesi dolduruldu
- [ ] Ucretsiz/ucretli secimi yapildi
- [ ] Lisans sozlesmesi kabul edildi

### App Review Hazirligi

Apple inceleme ekibi WebView uygulamalarini dikkatli inceler. Red riskini azaltmak icin:

- [ ] Uygulama belirgin bir katma deger sunuyor (sadece web sitesi sarmasi degil)
- [ ] URL calisir ve erisime acik durumda
- [ ] Uygulama icerisinde tikanma/bos sayfa yok
- [ ] Gerekiyorsa demo hesap bilgileri hazirlandi (Review Information bolumune yazin)
- [ ] Uygulamanin neden native WebView gerektirdigini aciklayan not hazirlandi
- [ ] Push notification, kamera gibi native ozellikler varsa vurgulandi

### Son Kontrol

- [ ] Build App Store Connect'e yuklendi
- [ ] Tum zorunlu alanlar dolduruldu
- [ ] Ekran goruntuleri tum cihaz boyutlari icin eklendi
- [ ] Incelemeye gonderildi (Submit for Review)

---

## Yayinlama Sonrasi

- [ ] Uygulama store'da gorunuyor
- [ ] Indirme ve kurulum testi yapildi
- [ ] Analytics/crash reporting entegre edildi (opsiyonel)
- [ ] `versionCode` bir sonraki guncelleme icin not edildi (her zaman artirin)
- [ ] Keystore/sertifikalar guvenli yedeklendi
