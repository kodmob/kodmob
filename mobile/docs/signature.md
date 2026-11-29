# Uygulama Imzalama Rehberi

Store'a yuklenen tum uygulamalar dijital olarak imzalanmak zorundadir. Bu rehber Android ve iOS icin tum imzalama adimlarini kapsar.

---

## Android Imzalama

Android uygulamalari `.jks` veya `.keystore` uzantili bir anahtar deposu (keystore) ile imzalanir. Bu dosya uygulamanizin kimligidir ve kaybederseniz guncelleme yayinlayamazsiniz.

### 1. Keystore Olusturma (Tek Seferlik)

```bash
keytool -genkeypair \
  -v \
  -storetype JKS \
  -keyalg RSA \
  -keysize 2048 \
  -validity 10000 \
  -keystore release-key.jks \
  -alias my-app-key
```

Komut calistiginda sirasiyla soracaklari:

| Soru | Ornek | Aciklama |
|------|-------|----------|
| Keystore sifresi | `GucluSifre123!` | Keystore dosyasinin sifresi |
| Adiniz soyadiniz | `Hakan Yilmaz` | Gelistirici adi |
| Organizasyon birimi | `Mobil` | Departman |
| Organizasyon | `Sirket Adi` | Sirket |
| Sehir | `Istanbul` | Sehir |
| Eyalet/Il | `Istanbul` | Il |
| Ulke kodu | `TR` | 2 harfli ulke kodu |
| Key sifresi | `GucluSifre123!` | Key icin ayri sifre (ayni olabilir) |

Sonuc: Bulundugunuz klasorde `release-key.jks` dosyasi olusur.

### 2. Keystore Bilgilerini Projeye Tanimlama

`android/` klasorune `keystore.properties` dosyasi olusturun:

```properties
storeFile=../release-key.jks
storePassword=GucluSifre123!
keyAlias=my-app-key
keyPassword=GucluSifre123!
```

Ardindan `android/app/build.gradle` dosyasinda `android {` blogunun icine su satirlari ekleyin:

```groovy
// Dosyanin en ustune ekleyin (apply plugin satirinin altina)
def keystorePropertiesFile = rootProject.file("keystore.properties")
def keystoreProperties = new Properties()
if (keystorePropertiesFile.exists()) {
    keystoreProperties.load(new FileInputStream(keystorePropertiesFile))
}

android {
    // ... mevcut ayarlar ...

    signingConfigs {
        release {
            storeFile file(keystoreProperties['storeFile'] ?: 'release-key.jks')
            storePassword keystoreProperties['storePassword'] ?: ''
            keyAlias keystoreProperties['keyAlias'] ?: ''
            keyPassword keystoreProperties['keyPassword'] ?: ''
        }
    }

    buildTypes {
        release {
            signingConfig signingConfigs.release
            minifyEnabled false
            proguardFiles getDefaultProguardFile('proguard-android.txt'), 'proguard-rules.pro'
        }
    }
}
```

### 3. Imzali Build Alma

```bash
npm run build:android:release
```

Bu komut artik otomatik olarak imzali AAB ve APK uretir. Ciktilar `dist/` klasorunde olusur.

### 4. Manuel Imzalama (Opsiyonel)

Gradle'a tanimlamadan, mevcut bir unsigned APK/AAB'yi manuel imzalamak icin:

#### apksigner ile (Onerilen)

```bash
# APK imzalama
apksigner sign \
  --ks release-key.jks \
  --ks-key-alias my-app-key \
  --out dist/app-signed.apk \
  dist/app-release-unsigned.apk

# AAB imzalama
jarsigner \
  -verbose \
  -sigalg SHA256withRSA \
  -digestalg SHA-256 \
  -keystore release-key.jks \
  dist/app-release.aab \
  my-app-key
```

> `apksigner` Android SDK'nin `build-tools/` klasorunde bulunur.
> Tam yol ornegi: `%LOCALAPPDATA%\Android\Sdk\build-tools\34.0.0\apksigner.bat`

#### Imzayi Dogrulama

```bash
# APK dogrulama
apksigner verify --verbose dist/app-signed.apk

# AAB dogrulama
jarsigner -verify -verbose dist/app-release.aab
```

### 5. Google Play App Signing (Onerilen)

Google Play, 2021'den itibaren yeni uygulamalar icin **Play App Signing** kullanir. Bu durumda:

1. Siz **upload key** ile imzalarsiniz (yukaridaki adimlar)
2. Google, uygulamanizi kendi **app signing key**'i ile yeniden imzalar
3. Kullanicilara Google'in imzaladigi surum ulasir

Avantajlari:
- Upload key kaybederseniz Google'dan sifirlanmasini isteyebilirsiniz
- Daha guclu anahtar yonetimi
- Otomatik optimizasyon

Play Console'da etkinlestirme:
1. Play Console > Uygulamaniz > Kurulum > Uygulama imzalama
2. "Google Play App Signing'i kullan" secenegini aktif edin
3. Upload key'inizi yukleyin

### Keystore Guvenligi

- [ ] `release-key.jks` dosyasi git'e eklenmedi (`.gitignore`'da olmali)
- [ ] `keystore.properties` dosyasi git'e eklenmedi
- [ ] Keystore dosyasinin yedegi guvenli bir yerde saklanmakta
- [ ] Keystore sifresi guvenli bir yerde (sifre yoneticisi vb.) kayitli
- [ ] Keystore bilgileri baska kimseyle paylasildiysa erisim kontrol edildi

**.gitignore dosyaniza ekleyin:**

```
*.jks
*.keystore
keystore.properties
```

---

## iOS Imzalama

iOS imzalama sureci Apple Developer hesabi, sertifika ve provisioning profile ucerine dayanir. Tum islemler macOS uzerinde yapilir.

### Genel Bakis

```
Apple Developer Hesabi
    |
    +-- Certificates (Sertifikalar)
    |     +-- Development  -> Test/gelistirme icin
    |     +-- Distribution -> Store yayini icin
    |
    +-- Identifiers (App ID)
    |     +-- Bundle ID (orn: com.sirket.uygulama)
    |
    +-- Devices (Test Cihazlari)
    |     +-- iPhone/iPad UDID'leri
    |
    +-- Profiles (Provisioning Profile)
          +-- Development  -> Sertifika + App ID + Cihazlar
          +-- Distribution -> Sertifika + App ID (Store icin)
```

### 1. Apple Developer Hesabi (Tek Seferlik)

1. [developer.apple.com](https://developer.apple.com) adresine gidin
2. "Account" > "Enroll" ile kayit olun
3. Yillik 99$ ucret odeyin
4. Onay 24-48 saat surebilir

### 2. Sertifika Olusturma

#### Otomatik (Xcode ile - Onerilen)

1. Xcode'u acin
2. Xcode > Settings > Accounts
3. Apple ID'nizi ekleyin
4. "Manage Certificates" > "+" > "Apple Distribution" secin
5. Xcode sertifikayi otomatik olusturur ve Keychain'e yukler

#### Manuel

1. **CSR (Certificate Signing Request) olusturun:**
   - Keychain Access uygulamasini acin
   - Keychain Access > Certificate Assistant > Request a Certificate from a Certificate Authority
   - E-posta adresinizi girin
   - "Saved to disk" secin
   - `CertificateSigningRequest.certSigningRequest` dosyasi olusur

2. **Apple Developer Portal'da sertifika olusturun:**
   - [developer.apple.com/account/resources/certificates](https://developer.apple.com/account/resources/certificates)
   - "+" butonuna tiklayin
   - "Apple Distribution" secin
   - CSR dosyanizi yukleyin
   - `.cer` dosyasini indirin

3. **Sertifikayi yukleyin:**
   - Indirilen `.cer` dosyasina cift tiklayin
   - Keychain Access'e otomatik yuklenir
   - "login" keychain'inde "My Certificates" altinda gorunur

### 3. App ID (Bundle Identifier) Olusturma

1. [developer.apple.com/account/resources/identifiers](https://developer.apple.com/account/resources/identifiers)
2. "+" > "App IDs" > "App" secin
3. Bilgileri doldurun:
   - Description: `My App`
   - Bundle ID: Explicit secin > `com.sirket.uygulama`
   - Capabilities: Gerekli ozellikleri isaretleyin (Push Notifications vb.)
4. "Register" ile kaydedin

> Bundle ID, `app.config.json` dosyasindaki `appId` ile ayni olmalidir.

### 4. Provisioning Profile Olusturma

#### Otomatik (Xcode ile - Onerilen)

1. Xcode'da projeyi acin: `npm run open:ios`
2. Proje ayarlarindan "Signing & Capabilities" sekmesi
3. "Automatically manage signing" kutusunu isaretleyin
4. Team secinizi yapin
5. Xcode her seyi otomatik olusturur

#### Manuel

1. [developer.apple.com/account/resources/profiles](https://developer.apple.com/account/resources/profiles)
2. "+" > "App Store Connect" secin (dagitim icin)
3. App ID'nizi secin
4. Distribution sertifikanizi secin
5. Profile'a isim verin ve "Generate" tiklayin
6. `.mobileprovision` dosyasini indirin
7. Dosyaya cift tiklayin, Xcode'a otomatik yuklenir

### 5. Xcode'da Imzalama ve Archive

1. **Projeyi acin:**
   ```bash
   npm run open:ios
   ```

2. **Imzalama ayarlarini yapin:**
   - Sol panelde proje adi (App) secin
   - "Signing & Capabilities" sekmesi
   - Team: Apple Developer hesabinizi secin
   - Bundle Identifier: `app.config.json`'daki `appId` ile ayni oldugundan emin olun

3. **Build cihazini secin:**
   - Ust bardaki cihaz secicisinden "Any iOS Device (arm64)" secin

4. **Archive olusturun:**
   - Product > Archive
   - Build tamamlanana kadar bekleyin
   - Organizer penceresi otomatik acilir

5. **App Store'a dagitim:**
   - Organizer'da arsivi secin
   - "Distribute App" tiklayin
   - "App Store Connect" secin
   - "Upload" secin
   - Sonraki adimlari takip edin (sertifika ve profile secimi otomatik yapilir)
   - "Upload" ile App Store Connect'e gonderin

### 6. Komut Satirindan Imzalama (CI/CD icin)

#### Archive Olusturma

```bash
xcodebuild archive \
  -workspace ios/App/App.xcworkspace \
  -scheme App \
  -configuration Release \
  -archivePath dist/App.xcarchive \
  -destination "generic/platform=iOS" \
  CODE_SIGN_IDENTITY="Apple Distribution" \
  DEVELOPMENT_TEAM="TEAM_ID_BURAYA"
```

> `TEAM_ID_BURAYA` yerine Apple Developer hesabinizdaki Team ID'yi yazin.
> Team ID'nizi bulmak icin: [developer.apple.com/account](https://developer.apple.com/account) > Membership Details

#### Export (IPA Olusturma)

Oncelikle `ExportOptions.plist` dosyasi olusturun:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>method</key>
    <string>app-store-connect</string>
    <key>teamID</key>
    <string>TEAM_ID_BURAYA</string>
    <key>uploadBitcode</key>
    <false/>
    <key>uploadSymbols</key>
    <true/>
    <key>destination</key>
    <string>upload</string>
</dict>
</plist>
```

Ardindan export edin:

```bash
xcodebuild -exportArchive \
  -archivePath dist/App.xcarchive \
  -exportPath dist/ \
  -exportOptionsPlist ExportOptions.plist
```

#### altool ile App Store'a Yukleme

```bash
xcrun altool --upload-app \
  --type ios \
  --file dist/App.ipa \
  --apiKey "API_KEY_ID" \
  --apiIssuer "ISSUER_ID"
```

> API Key olusturmak icin: App Store Connect > Users and Access > Integrations > App Store Connect API

### iOS Sertifika & Profile Tipleri Ozeti

| Tip | Kulllanim | Gecerlilik |
|-----|----------|-----------|
| Apple Development | Gelistirme ve test | 1 yil |
| Apple Distribution | App Store ve Ad Hoc dagitim | 1 yil |
| iOS Development Profile | Kayitli cihazlarda test | 1 yil |
| iOS App Store Profile | App Store'a yukleme | 1 yil |
| Ad Hoc Profile | Kayitli cihazlara dagitim (store disinda) | 1 yil |

### iOS Imzalama Guvenligi

- [ ] Distribution sertifikasi Keychain'de mevcut
- [ ] Ozel anahtar (private key) yedeklendi
  - Keychain Access > Sertifikayi sec > File > Export Items > `.p12` olarak kaydet
- [ ] `.p12` dosyasi ve sifresi guvenli yerde sakli
- [ ] Provisioning profile guncelligi kontrol edildi (yillik yenileme)
- [ ] Eski/kullanilmayan sertifikalar iptal edildi (revoke)

---

## Sertifika Yenileme Takvimi

Tum sertifika ve profile'lar yillik yenileme gerektirir:

| Ooge | Yenileme Suresi | Nerede |
|------|----------------|--------|
| Apple Developer Program | Yillik (99$) | developer.apple.com |
| iOS Distribution Certificate | 1 yil | Xcode veya Developer Portal |
| Provisioning Profile | 1 yil | Xcode veya Developer Portal |
| Android Keystore | 10000 gun (~27 yil) | Yerel dosya |
| Google Play Developer | Tek seferlik (25$) | play.google.com/console |

---

## Sorun Giderme

### Android

**"keystore was tampered with, or password was incorrect"**
- Keystore sifresini kontrol edin
- `keystore.properties` dosyasindaki yolu kontrol edin

**"No key with alias found in keystore"**
- `keyAlias` degerini kontrol edin
- Mevcut alias'lari listelemek icin:
  ```bash
  keytool -list -v -keystore release-key.jks
  ```

**Keystore kaybettim, ne yapmaliyim?**
- Google Play App Signing aktifse: Play Console > Uygulama imzalama > Upload key sifirla
- App Signing aktif degilse: Ayni paket adiyla guncelleme yayinlayamazsiniz

### iOS

**"No signing certificate found"**
- Xcode > Settings > Accounts > Apple ID'nizi secin > Manage Certificates
- Yeni Distribution sertifikasi olusturun

**"Provisioning profile doesn't match bundle identifier"**
- Profile'daki Bundle ID ile Xcode'daki Bundle Identifier ayni olmali
- Automatic signing aciksa Xcode bunu otomatik cozer

**"The certificate has been revoked"**
- Developer Portal'dan yeni sertifika olusturun
- Eski profile'lari yeni sertifika ile yeniden olusturun

**Archive butonu gri/pasif**
- Ust bardaki cihaz secicisinden "Any iOS Device" secin (simulator degil)
