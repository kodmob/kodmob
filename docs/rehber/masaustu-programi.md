# Masaüstü programı

**Sonunda:** projen Windows'a kurulan, internetsiz çalışan bir program: kendi penceresi, ilk açılışta kurulum
sihirbazı, otomatik yedek. `Kurulum.exe` olarak dağıtılır.

Program; Electron penceresi, taşınabilir PHP 8.4 ve SQLite'tan oluşur. Hostinge gerek yok, veri kullanıcının
bilgisayarında kalır.
Program açıkken zamanlanmış görevleri (planlı işler, temizlik) dakikada bir kendisi çalıştırır; cron gerekmez.

## Gerekenler

- [ ] Kurulu bir Kodmob projesi ([İlk proje](ilk-proje.md))
- [ ] Windows ve Node.js 20+ (taşınabilir PHP ilk derlemede indirilir, sha256 ile denetlenir)

## Adımlar

**1. Projeye ekle**

```bash
cd kodmob-frontend
npm run new          # menüden "Masaüstü programı ekle"
```

Soru sormadan: `npm run new -- --add=desktop --name="Benim Ofisim"`. Profilin `site.config.js`'ine
`desktop: { name, appId, port, icon }` yazılır, panel sık görünüme geçer (yazılı değilse), `desktop/icon.svg` oluşur.

**2. Pencerede dene**

```bash
npm run desktop
```

**3. Kurulum dosyası**

```bash
npm run desktop:pack     # → desktop/dist/<ad>-kurulum-<sürüm>.exe
```

## Oldu mu?

- Program açılınca ilk kurulum sihirbazı işletmenin adını ve yönetici hesabını soruyor, sonra panel geliyor.
- Kapatıp açınca doğrudan panel geliyor; Dosya menüsünde "Yedek al" ve "Yedekten geri yükle" var.
- Uçtan uca deneme: `npm run desktop:test` (gerçek pencerede kurulum → panel → yedek → yeniden açılış).

## Bilmen gerekenler

- Veri `%APPDATA%\<ad>` altında: veritabanı, medya, günlük, otomatik yedekler (günlük ve kapanışta, son 30).
  Programı güncellemek ya da kaldırmak veriyi silmez.
- Projeye özel açılış işi (ör. lisans denetimi): profilin `desktop/proje.mjs`'i,
  `baslat({ app, pencere, veri, env, ayar, log })`.
- Projenin kendi uçtan uca adımları: profilin `desktop/test.mjs`'i.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| "Profilin site.config.js'inde desktop: { name, appId } yok." | Önce 1. adım: `npm run new -- --add=desktop` |
| "PHP indirilemedi" ya da "PHP özeti tutmuyor" | İnternet ya da vekil sunucu; bozuk indirme silinir, kullanılmaz. Yeniden dene. |
| İlk derleme uzun sürüyor | Program, sitenin içeriksiz canlı paketini (`npm run release -- --no-content`) içine alır; testler ve derleme bir kez çalışır. |
| Windows "bilinmeyen yayıncı" uyarısı | Kurulum dosyası imzasız. Dağıtım için kod imzalama sertifikası gerekir. |

## Ayrıntı

 · [Başvuru › Masaüstü programı](../gelistirici/01-kurulum.md#masaustu-programi)
