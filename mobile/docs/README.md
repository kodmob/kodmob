# WebView App Generator

> **Kodmob'da:** bu klasör çatının mobil kabuğudur. Projenin ayarı `app.config.json` olarak burada değil, profilde
> durur (`kodmob-frontend/src/profiles/<ad>/mobile/`); komutlar `kodmob-frontend`'den: `npm run mobile` (= setup),
> `npm run mobile:setup` (= configure + brand + icons), `npm run mobile:android[:paket]`, `npm run mobile:ios:pack`,
> `npm run mobile:sign`. Aşağıdaki `npm run setup / configure / brand / icons` bu klasörün kendi komutlarıdır
> (`mobile/kodmob.mjs` onları çağırır). Sitenin `/.well-known/assetlinks.json` ve `apple-app-site-association`
> dosyalarını Kodmob'un site derlemesi profilden kendisi üretir (`mobile/dist/` kopyası başka sunucular içindir). Özet: [docs/gelistirici/01-kurulum.md](../../docs/gelistirici/01-kurulum.md#mobil-uygulama).


Tek bir JSON config dosyasini degistirerek Android ve iOS icin store-ready WebView uygulamasi ureten cross-platform proje.

**Sifir kod gerektirir.** Config'i duzenle, komutu calistir, APK/AAB/IPA al.

---

## Gereksinimler

| Arac | Minimum Versiyon | Aciklama |
|------|-----------------|----------|
| Node.js | 22+ | `node --version` ile kontrol edin (Capacitor 8) |
| npm | 10+ | Node.js ile birlikte gelir |
| Java JDK | 21 | Android build icin (`java -version`; Android Studio ile gelir) |
| Android Studio | Otter 2025.2.1+ | Release build ve emulator icin (AGP 8.13, Gradle 8.14.3) |
| Xcode | 26+ | iOS build icin (yalnizca macOS). Xcode 27 ile UIScene zorunlu; proje SceneDelegate kullaniyor |
| CocoaPods | - | iOS icin (`sudo gem install cocoapods`) |

---

## Hizli Baslangic

### 1. Config'i Duzenle

`app.config.json` dosyasini acin ve kendi uygulamaniza gore doldurun:

```json
{
  "appId": "com.sirketiniz.uygulamaniz",
  "appName": "Uygulama Adi",
  "url": "https://siteniz.com",
  "version": "1.0.0",
  "versionCode": 1
}
```

### 2. Kurulum

```bash
npm run setup
```

Bu komut:
- Bagimliliklari yukler
- Android ve iOS native projelerini olusturur
- Config'e gore tum ayarlari uygular
- Web asset'lerini senkronize eder

### 3. Build

```bash
# Debug APK (test icin)
npm run build:android

# Release AAB + APK (store icin)
npm run build:android:release
```

Cikti dosyalari `dist/` klasorune kopyalanir.

---

## Ikinci Uygulama Uretmek

Farkli bir uygulama icin yeni bir config dosyasi olusturun:

```bash
# 1. configs/ klasorune yeni config kopyalayin
cp app.config.json configs/ikinci-uygulama.json

# 2. Yeni config'i duzenleyin (appId, appName, url vs.)

# 3. Tek komutla yeni uygulamayi olusturun
npm run setup -- --config configs/ikinci-uygulama.json
```

Bu komut:
- Yeni config'i `app.config.json` olarak kopyalar
- Mevcut Android/iOS projelerini siler
- Yeni config ile sifirdan olusturur

Ornek ikinci uygulama config dosyasi: `configs/example-app2.json`

---

## Tum Komutlar

| Komut | Aciklama |
|-------|----------|
| `npm run setup` | Sifirdan kurulum (platformlari olusturur) |
| `npm run setup -- --config <dosya>` | Baska config ile sifirdan kurulum |
| `npm run configure` | Config degisikliklerini mevcut projeye uygular |
| `npm run sync` | Web asset'lerini native projelere kopyalar |
| `npm run build:android` | Debug APK olusturur |
| `npm run build:android:release` | Release AAB + APK olusturur |
| `npm run build:ios` | Debug iOS build (macOS gerekli) |
| `npm run build:ios:release` | Release iOS build (macOS gerekli) |
| `npm run open:android` | Android Studio'da acar |
| `npm run open:ios` | Xcode'da acar |
| `npm run icons` | Ikon ve splash gorselleri uretir |

### `setup` vs `configure` Farki

- **`setup`**: Platformlari siler ve sifirdan olusturur. `appId` degistiginde veya yeni uygulama uretirken kullanin.
- **`configure`**: Mevcut projeyi gunceller. Versiyon, renk, izin gibi degisikliklerde kullanin (daha hizli).

---

## Config Referansi

`app.config.json` dosyasindaki tum alanlar:

### Temel Alanlar

| Alan | Tip | Zorunlu | Aciklama |
|------|-----|---------|----------|
| `appId` | string | Evet | Paket adi (orn: `com.sirket.uygulama`) |
| `appName` | string | Evet | Uygulama adi (store'da gorunur) |
| `url` | string | Evet | WebView'da acilacak site URL'i |
| `version` | string | - | Versiyon (orn: `1.0.0`) |
| `versionCode` | number | - | Build numarasi (her guncelleme icin artirin) |
| `description` | string | - | Uygulama aciklamasi |
| `author` | string | - | Gelistirici adi |

### theme

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `primaryColor` | `#4A90D9` | Ana tema rengi |
| `backgroundColor` | `#FFFFFF` | Arkaplan rengi |
| `statusBarColor` | `#4A90D9` | Status bar rengi |
| `statusBarStyle` | `light` | Status bar ikonu stili (`light` / `dark`) |
| `navigationBarColor` | `#FFFFFF` | Android alt navigasyon bar rengi |

### display

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `orientation` | `portrait` | Ekran yonu: `portrait`, `landscape`, `both`, `auto` |
| `fullscreen` | `false` | Tam ekran modu |
| `splashShowDuration` | `2500` | Splash ekrani suresi (ms) |
| `splashAutoHide` | `true` | Splash ekrani otomatik gizlensin mi |
| `splashBackgroundColor` | `#FFFFFF` | Splash ekrani arkaplan rengi |

### permissions

Izinleri `true` yaptiginizda ilgili platform izni eklenir. Description alanlari iOS icin zorunludur.

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `camera` | `false` | Kamera erisimi |
| `cameraDescription` | - | iOS kamera izin metni |
| `microphone` | `false` | Mikrofon erisimi |
| `microphoneDescription` | - | iOS mikrofon izin metni |
| `geolocation` | `false` | Konum erisimi |
| `geolocationDescription` | - | iOS konum izin metni |
| `notifications` | `false` | Bildirim gonderme izni |

### android

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `minSdk` | `24` | Minimum Android versiyonu (24 = Android 7.0) |
| `targetSdk` | `35` | Hedef SDK (Google Play gereksinimleri icin guncel tutun) |
| `compileSdk` | `35` | Derleme SDK'si |
| `allowCleartext` | `false` | HTTP baglantilarina izin ver (HTTPS degilse `true` yapin) |

### ios

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `deploymentTarget` | `14.0` | Minimum iOS versiyonu |

### navigation

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `allowedDomains` | `["*"]` | Izin verilen domainler (`*` = hepsi) |
| `externalBrowser` | `false` | Harici linkleri tarayicida ac |
| `pullToRefresh` | `true` | Asagi cekerek yenileme |
| `overscroll` | `true` | Kaydirma esnekligi (iOS bounce efekti) |

### advanced

| Alan | Varsayilan | Aciklama |
|------|-----------|----------|
| `userAgent` | `""` | Ozel User-Agent (bos = varsayilan) |
| `appendUserAgent` | `""` | User-Agent'a eklenecek metin |
| `allowFileAccess` | `true` | Dosya erisim izni |
| `allowMixedContent` | `false` | HTTP/HTTPS karisik icerik izni |
| `zoomEnabled` | `false` | Pinch-to-zoom |

---

## Ikon ve Splash Gorselleri

### 1. Gorselleri Hazirlayin

Gorseller `resources/` altinda platforma gore ayrilir: `common/` (ortak), `android/`, `ios/`.
Ayrinti ve dosya listesi: [resources/README.md](../resources/README.md).

Ikon ve splash, `resources/common/marka/` altindaki logo kaynaklarindan uretilir:

### 2. Uretim

```bash
npm run brand    # logo kaynaklarindan ikon/splash PNG'leri
npm run icons    # android + ios native kaynaklar (icons:android / icons:ios)
```

Tum cozunurlukler otomatik olusturulur ve native projelere yerlestirilir.

---

## Push Bildirimleri (Firebase Cloud Messaging)

Android ve iOS bildirimleri FCM uzerinden gider (iOS'ta Firebase, APNs'e iletir).

| Katman | Nerede | Ne yapar |
|---|---|---|
| Uygulama | `@capacitor-firebase/messaging` | izin, FCM token, bildirime dokunma olayi |
| Site | Kodmob site SDK'sı `push.subscribe()` (`src/services/native-push.js`) | FCM jetonunu sunucuya kaydeder (`{ kind: 'fcm', token }`), dokununca `data.url`'e gider |
| Sunucu | Kodmob `Core\Push\Fcm` (Sistem Ayarları › Anlık bildirim: servis hesabı JSON'u) | bildirimlerin telefona kopyası |

### Kurulum (bir kez)

1. [Firebase Console](https://console.firebase.google.com/)'da proje acin.
2. Android uygulamasi ekleyin (`app.config.json > appId`), `google-services.json` dosyasini
   `resources/android/` klasorune koyun.
3. iOS uygulamasi ekleyin (`app.config.json > appId`), `GoogleService-Info.plist` dosyasini
   `resources/ios/` klasorune koyun.
4. Apple Developer → Keys → **APNs** yetkili anahtar (.p8) olusturun; Firebase → Proje Ayarlari →
   Cloud Messaging → Apple uygulamasi → APNs kimlik dogrulama anahtari olarak yukleyin.
5. Firebase → Proje Ayarlari → Hizmet hesaplari → **Yeni ozel anahtar** → JSON'u
   Kodmob panelinde Sistem Ayarları › Anlık bildirim'e yapıştırın.
6. `npm run configure` (dosyalari kopyalar; iOS'ta Xcode projesine ekler) ve yeniden derleyin.
   Xcode'da Signing & Capabilities'de **Push Notifications** gorunmeli (App.entitlements: aps-environment).

Dosyalar yokken uygulama normal calisir; yalniz token alinamaz (site sessizce atlar).

### Davranis

- Bildirim izni ilk acilista **istenmez**. Uye giris yapmisken (misafirde 5 sayfa sonra) once kisa bir
  aciklama karti cikar; "Izin ver" denirse sistem penceresi acilir. "Simdi degil" 30 gun susturur.
  Kullanici Hesap → Iletisim Ayarlari'ndan izin verebilir, bildirim cesitlerini secebilir.
- Android'de bildirime dokununca `kodmob.BILDIRIM_AC` (ya da `<appId>.BILDIRIM_AC`) eylemiyle dogrudan MainActivity
  acilir (OnboardingActivity atlanir; bildirimin verisi kaybolmaz). Sunucu bunu `click_action` olarak yollar: Kodmob
  `kodmob.BILDIRIM_AC`'i her bildirimde yollar (`Core\Push\Fcm::CLICK_ACTION`); kendi sunucusu olan proje ikisinden birini.
- Kucuk bildirim ikonu logodan uretilir: `npm run brand` → `resources/android/bildirim-ikonu.png`,
  `npm run icons:android` → `drawable-*dpi/ic_stat_bildirim.png`.

### Test

```bash
bash test/push-emulator.sh          # Android emulator: izin, getToken, dokunma (acik + soguk baslangic)
# Kodmob: cd kodmob-frontend && node --test tests/native-push.test.mjs
```

---

## Store'a Yayinlama

### Google Play Store

1. Release build alin:
   ```bash
   npm run build:android:release
   ```

2. `dist/` klasorundeki `.aab` dosyasini imzalayin:
   ```bash
   # Keystore olusturun (ilk sefere mahsus)
   keytool -genkey -v -keystore my-release-key.jks -keyalg RSA -keysize 2048 -validity 10000 -alias my-alias

   # AAB'yi imzalayin
   jarsigner -verbose -sigalg SHA256withRSA -digestalg SHA-256 -keystore my-release-key.jks dist/Uygulama_Adi-v1.0.0.aab my-alias
   ```

3. [Google Play Console](https://play.google.com/console)'a gidin ve `.aab` dosyasini yukleyin.

### Apple App Store

1. macOS'te projeyi Xcode'da acin:
   ```bash
   npm run open:ios
   ```

2. Xcode'da:
   - **Signing & Capabilities** sekmesinden Team secinizi yapin
   - **Product > Archive** ile arsivleyin
   - **Distribute App** ile App Store Connect'e yukleyin

3. [App Store Connect](https://appstoreconnect.apple.com)'te uygulamanizi yayin icin gonderin.

---

## Proje Yapisi

```
webview-full/
├── app.config.json           # Ana config dosyasi
├── package.json              # npm komutlari ve bagimliliklar
├── capacitor.config.json     # Otomatik uretilir (duzenlemeyin)
├── configs/                  # Birden fazla uygulama config'leri
│   └── example-app2.json
├── scripts/
│   ├── setup.js              # Sifirdan kurulum scripti
│   ├── configure.js          # Config uygulama scripti
│   ├── brand.js              # Logodan ikon/splash PNG uretimi
│   ├── assets.js             # common + platform birlestirip native ikon/splash uretimi
│   └── build.js              # Build scripti
├── www/
│   └── index.html            # Yukleme sayfasi (otomatik uretilir)
├── resources/                # Ikon/splash/onboarding: common/, android/, ios/
├── android/                  # Android native projesi
├── ios/                      # iOS native projesi
└── dist/                     # Build ciktilari (APK, AAB, IPA)
```

---

## Sik Sorulan Sorular

### Config degistirdim ama uygulama guncellenmedi?
`npm run configure` calistirin. Bu komut degisiklikleri native projelere uygular.

### appId (paket adi) degistirmek istiyorum?
`npm run setup` calistirin. appId degisikligi platformlarin sifirdan olusturulmasini gerektirir.

### HTTP URL kullaniyorum, sayfa yuklenmiyor?
`app.config.json` icinde `android.allowCleartext` degerini `true` yapin ve `npm run configure` calistirin.

### iOS build almak icin macOS sart mi?
Evet. iOS uygulamalari yalnizca macOS + Xcode ile derlenebilir.

### Store icin hangi build komutunu kullanmaliyim?
- **Google Play**: `npm run build:android:release` (`.aab` dosyasi uretir)
- **App Store**: `npm run open:ios` ile Xcode'da Archive alin

### Versiyon guncellerken ne yapmaliyim?
1. `app.config.json` icinde `version` ve `versionCode` degerlerini artirin
2. `npm run configure` calistirin
3. Build alin
