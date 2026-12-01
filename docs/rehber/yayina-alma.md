# Yayına al

**Sonunda:** site ve panel paylaşımlı hostingde (Hostinger gibi) çalışıyor; sunucuda derleme, SSH ya da komut satırı
gerekmeden.

## Gerekenler

- [ ] Hosting: PHP 8.4, MySQL ya da MariaDB veritabanı, dosya yöneticisi (FTP de olur)
- [ ] Alan adı hostinge yönlendirilmiş
- [ ] Testleri geçen proje (paket, testler geçmezse üretilmez)

## İlk kurulum

**1. Paketi üret** (proje kökünde)

```bash
node build.mjs --no-content
```

`release/` altında:

| Dosya | Nereye |
|---|---|
| `kodmob-site-v<sürüm>.zip` | `public_html/` içine aç |
| `kodmob-core-v<sürüm>.zip` | `public_html`'in **yanına** aç (`kodmob-core/` klasörü olur) |
| `ilk-kurulum/.env` | yalnızca ilk kurulumda `kodmob-core/.env` olarak koy |

::: danger `ilk-kurulum/.env` gizli
Canlının anahtarları (`APP_KEY`, `JWT_SECRET`, `SETUP_TOKEN`) bu dosyada. Hiçbir depoya girmez; paylaşma, güvenli
bir yere yedekle. `APP_KEY` değişirse panelden girilen şifreler (SMTP, SMS, API anahtarları) açılamaz.
:::

**2. `.env`'yi doldur:** veritabanı adı, kullanıcısı ve şifresi (`DB_…` satırları).

**3. Hosting panelinde PHP 8.4** seç; eklentiler: `pdo_mysql`, `mbstring`, `gd`, `curl`, `fileinfo`, `openssl`.

**4. Kurulum adresini aç**

```
https://alanadin.com/api/v1/setup?token=<.env'deki SETUP_TOKEN>
```

Sunucuyu denetler, tabloları kurar, ilk yöneticiyi sorar. Bitince `.env`'de `SETUP_TOKEN=` satırını boşalt.

**5. Cron (önerilir):** hosting panelinde her dakika

```
php /home/<kullanıcı>/…/kodmob-core/artisan schedule:run
```

## Oldu mu?

- Site açılıyor, `/panel/`'den giriş yapılıyor.
- Panelde **Sistem Sağlığı** kırmızı uyarı göstermiyor; cron kurduysan bir dakika sonra "Arka plan: çalışıyor".
- Arama motorlarına açmak için `kodmob-frontend/.env.production`'da `SITE_INDEXABLE=true` (yoksa bütün sayfalar
  `noindex`), sonra yeniden paket.

## Yeni sürümü yüklemek

1. `node build.mjs --no-content` (sürümü artırmak için `--bump patch | minor`).
2. İki zip'i aynı yerlere, üzerine yazarak aç. `kodmob-core/.env`, `kodmob-core/storage/` ve `public_html/media/`
   korunur: **bu klasörleri silme.**
3. Panelde Sistem Sağlığı "tablo güncellemesi bekliyor" diyorsa kurulum adresini bir kez aç.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| 500 hatası, boş sayfa | PHP sürümü 8.4 değil ya da `.env`'de veritabanı bilgisi yanlış. |
| Kurulum adresi "geçersiz anahtar" | `SETUP_TOKEN` boşaltılmış ya da yanlış kopyalanmış. |
| E-postalar geç gidiyor | Cron yok: e-posta yanıttan sonra aynı istekte gider, başarısızsa yeniden denenmez. Cron kur. |
| Alt alan adı (demo.site.com) | Alan adını hostingde aynı `public_html`'e yönlendir; panelde Projeler › Yeni proje. |

## Ayrıntı

[Başvuru › Yayın](../gelistirici/06-yayin.md) · paketin içi [build.md](../build.md) · paketle gelen `OKUBENI.txt`
