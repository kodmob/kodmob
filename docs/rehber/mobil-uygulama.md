# Mobil uygulama

**Sonunda:** canlı siteni açan Android ve iOS uygulaması: kendi simgesi, açılış ekranı, anlık bildirim, paylaşım,
sitenin bağlantıları uygulamada açılır. Telefonunda denenmiş, mağazaya hazır.

Uygulama bir kabuktur (Capacitor WebView): içeriği canlı siteden gelir. Sitede yaptığın her değişiklik uygulamada
hemen görünür; uygulamayı yeniden yayımlaman yalnızca simge, renk, izin ya da sürüm değişince gerekir.

## Gerekenler

- [ ] Kurulu bir Kodmob projesi ([İlk proje](ilk-proje.md))
- [ ] Sitenin canlı adresi (deneme için geçici bir adres de olur)
- [ ] **Android:** Node.js 22+, Java 21 ve Android SDK. İkisi de [Android Studio](https://developer.android.com/studio) ile gelir.
- [ ] **iOS:** macOS, Xcode ve CocoaPods (`sudo gem install cocoapods`). Windows'ta iOS derlenmez.

Sihirbaz ekledikten sonra bunları denetler ve eksik olanın nasıl kurulacağını yazar.

## Adımlar

**1. Projeye ekle**

```bash
cd kodmob-frontend
npm run new          # menüden "Mobil uygulama ekle"
```

Soru sormadan: `npm run new -- --add=mobile --name="Mağazam"`. Yeni projede sihirbazın "Mobil uygulama da olsun mu?"
sorusuna Evet demek aynı işi yapar.

Profilinde iki dosya oluşur (senin dosyaların, güncelleme dokunmaz):

```
src/profiles/<proje>/mobile/app.config.json   uygulamanın kimliği, adresi, renkleri, izinleri, sürümü
src/profiles/<proje>/mobile/logo.svg          simge (geçici: adın ilk harfi)
```

**2. Ayarı doldur** — `app.config.json`'da en az şunlar:

| Alan | Örnek | Not |
|---|---|---|
| `appId` | `com.sirketim.magazam` | Mağazadaki kimlik; **yayımladıktan sonra değişmez** |
| `appName` | `Mağazam` | Telefonda simgenin altında |
| `url` | `https://magazam.com` | Uygulamanın açtığı site |
| `version` / `versionCode` | `1.0.0` / `1` | Her mağaza yüklemesinde artır |
| `navigation.allowedDomains` | `["magazam.com", "www.magazam.com"]` | Bunların dışı tarayıcıda açılır |

Gerçek logo: `logo.svg`'yi değiştir ya da `resources/common/marka/logo.png` koy. Tam biçim:
`mobile/app.config.example.json`.

**3. İlk kurulum**

```bash
npm run mobile
```

Bağımlılıkları kurar, `mobile/android` ve `mobile/ios` projelerini sıfırdan üretir, simge ve açılış ekranını
oluşturur. Bu klasörler üretilir, depoya girmez: her şey profilden yeniden kurulabilir.

**4. Telefonda dene**

```bash
npm run mobile:android
```

APK `mobile/dist/` altına yazılır; telefona at ve kur (ya da `npm run mobile:open -- android` ile Android Studio'dan
emülatörde çalıştır).

**5. Mağazaya hazırla** (Android)

```bash
npm run mobile:sign            # bir kez: yükleme anahtarı
npm run mobile:android:pack    # AAB (Play'e yüklenir) + APK
```

::: danger Anahtarı yedekle
`mobile:sign` üretilen `mobile/release-key.jks` ve şifreleri **depoya girmez**. Kaybedersen uygulamayı aynı
kimlikle güncelleyemezsin: güvenli bir yere (şifre yöneticisi, şifreli yedek) hemen kopyala.
:::

iOS: macOS'ta `npm run mobile:ios:pack`, sonra Xcode'dan App Store Connect'e.

## Oldu mu?

- Telefonda uygulama açılıyor, açılış ekranından sonra site geliyor.
- Sitedeki bir bağlantıya dokununca uygulamanın içinde kalıyor; başka alan adı tarayıcıda açılıyor.
- Canlı sitede `https://<alan>/.well-known/assetlinks.json` açılıyor (sitenin bağlantıları uygulamada açılsın diye;
  site derlemesi profilden kendisi üretir).

## Değişiklikten sonra

| Ne değişti | Ne yapmalı |
|---|---|
| Sitenin içeriği, sayfası, paneli | Hiçbir şey: uygulama canlı siteyi açar |
| Renk, izin, logo, ad | `npm run mobile:setup`, sonra yeniden paket |
| Mağazaya yeni sürüm | `version` ve `versionCode`'u artır, `npm run mobile:android:pack` |

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| "Profilde mobil ayar yok" | Önce 1. adım: `npm run new -- --add=mobile` |
| `JAVA_HOME` / Gradle hatası | Java 21 gerekli. Android Studio'nun `jbr` klasörünü `JAVA_HOME` yap. |
| "SDK location not found" | `ANDROID_HOME`'u Android SDK klasörüne ayarla (Windows: `%LOCALAPPDATA%\Android\Sdk`). |
| Play'den kurulan uygulamada bağlantılar tarayıcıda açılıyor | Play Console › Uygulama bütünlüğü › Uygulama imzalama sertifikasının SHA-256'sını `android.certFingerprints`'e ekle, siteyi yeniden derle ve yükle. |
| Bildirime dokununca uygulama açılmıyor | Uygulamayı eski bir Kodmob kabuğuyla derlediysen yeniden derle ve yayımla. |
| Uygulama "reklam içerir" uyarısı | AdMob eklentisi pakette; kimlik boşsa reklam gösterilmez ama mağaza beyanını kontrol et. |

## Ayrıntı

Anlık bildirim (Firebase dosyaları), App Links / Universal Links, elle yönetilen yerel dosyalar:
[Başvuru › Mobil uygulama](../gelistirici/01-kurulum.md#mobil-uygulama). Mağaza kontrol listesi
[mobile/docs/checklist.md](../../mobile/docs/checklist.md), imza ayrıntısı [mobile/docs/signature.md](../../mobile/docs/signature.md).
