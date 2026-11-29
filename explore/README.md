# Kodmob Keşfet: topluluk paketleri

Çatıdan ayrılan, Araç Pazarı › Keşfet'te "Topluluk" olarak kurulan paketler. Her klasör bir pakettir ve ileride
GitHub'da aynı adla kendi deposu olur (`github.com/kodmob/<klasör>`); katalog (`catalog.json`) kodmob-explore
deposunun biçimindedir.

| Klasör | Anahtar | Ne yapar |
|---|---|---|
| `kodmob-stripe-integration/` | `stripe` | Kartla online ödeme: Stripe'ın ödeme sayfası, imzalı bildirim (Mağaza'ya takılı) |
| `kodmob-paytr-integration/` | `paytr` | Kartla online ödeme (taksit isteğe bağlı): PayTR, hash denetimli bildirim (Mağaza'ya takılı) |

## Komutlar

```
node explore/build.mjs     # dist/<anahtar>-<sürüm>.zip ve catalog.json (sha256 özetleriyle)
node explore/test.mjs      # paketlerin testleri + mimari testi, paketler yüklüyken
```

## Kurma

- **Zip'ten:** `node explore/build.mjs`, sonra panelde Ayarlar › Araç Pazarı › Keşfet › **Zip'ten yükle** →
  `explore/dist/<anahtar>-<sürüm>.zip`. Derleme gerekmez; tabloları her projede kurulur.
- **Komutla:** `cd kodmob-core && php artisan kodmob:add ../explore/<klasör>`.
- **Katalogdan (yayımlandıktan sonra):** Keşfet › Kur.

## Yayımlama (sonra)

1. GitHub'da `kodmob/<klasör>` deposu, paketin klasörü kökte.
2. `node explore/build.mjs` → `dist/<anahtar>-<sürüm>.zip`'i `v<sürüm>` sürümüne (release) dosya olarak yükle.
3. `catalog.json`'daki kaydı kodmob-explore deposuna çekme isteğiyle ekle (indirme adresi ve özet hazır).

Paket biçimi ve kurallar: `docs/arac-paketi.md`.
