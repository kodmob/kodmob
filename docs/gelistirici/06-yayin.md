# 06 Yayın

Hedef: paylaşımlı hosting (Hostinger gibi), sunucuda derleme yok, SSH olmayabilir. Ayrıntılı adımlar:
[docs/build.md](../build.md) ve paketle gelen `KURULUM.txt`.

## Paket

```bash
node build.mjs --bump minor          # sürümü yükseltir (kodmob-frontend/package.json, config/kodmob.php, kodmob.json), test eder, paketler
node build.mjs --no-content          # içeriksiz güncelleme paketi
```

`release/` altında:

| Dosya | Nereye |
|---|---|
| `<profil>-<sürüm>-canli.zip` | alan adının klasörüne tek seferde: `public_html/` (site, panel, `api/`, `.htaccess`), `kodmob-core/` (Laravel, vendor dahil), `KURULUM.txt` |
| `ilk-kurulum/.env` | yalnızca ilk kurulumda `kodmob-core/.env` (anahtarlar hazır; gizli, zip'e girmez) |

İki yarıya aynı derleme kimliği yazılır (`kodmob-core/km-build.json`, `km-manifest.json` `build`); yarım kalan
yükleme denetimde görünür.

Paket testleri (backend ve ön yüz) ve bağlantı denetimini geçmeden üretilmez.

## İlk kurulum

1. Zip'i alan adının klasörüne açın, `ilk-kurulum/.env`'i `kodmob-core/.env` olarak koyup veritabanı bilgilerini doldurun.
2. PHP 8.4 / 8.5 seçin; eklentiler: `pdo_mysql`, `mbstring`, `gd`, `curl`, `fileinfo`, `openssl`.
3. Kurulum adresi: `https://alanadi/api/v1/setup?token=<SETUP_TOKEN>` → sunucu denetimi, tablolar, ilk yönetici.
4. Bitince `.env`'de `SETUP_TOKEN=` boşaltın.
5. Cron (önerilir), her dakika: `php /home/<kullanıcı>/…/kodmob-core/artisan schedule:run`. Cron yoksa işler panel
   isteklerinde ve yanıttan sonra çalışır.

## Güncelleme

Zip'i aynı yere açın (`.env`, `storage/`, `public_html/media/` zip'te yok, korunur). Sonra SSH varsa
`php artisan kodmob:deploy` (tablolar, alt projeler, derlenen yapılandırmalar, sayfa önbelleği; ardından denetim),
yoksa kurulum adresini bir kez açın. Sürüm notları [CHANGELOG](../../CHANGELOG.md).

## Denetim

`php artisan kodmob:deploy --check`: sunucu (PHP, eklentiler), `.env` (anahtarlar, canlıda `APP_DEBUG` kapalı ve
`https`, kurulum bitince `SETUP_TOKEN` boş), paketin iki yarısı aynı derlemeden mi, tablolar (çatının, paketlerin, alt
projelerin), yazma izinleri, ön yüz dosyaları, cron. Hata varsa çıkış kodu 1; `--json` izleme için. SSH yoksa aynı
denetim panelde: Sistem Sağlığı › Kurulum (Kodmob 4.12).

## Alt projeler

Panelde Projeler > Yeni proje (ya da `php artisan kodmob:site create …`). Alan adı sunucuda ana siteyle aynı
klasöre yönlendirilmelidir (alt alan adı → `public_html`; başka alan adı takma ad olarak). Projeyi ayrı kuruluma
taşımak: `php artisan kodmob:site export <anahtar> --to=<klasör>`.

## Canlıda dikkat

- Rota ve ayar önbelleği canlıda kendiliğinden kurulur, her projenin kendi depolamasında (`storage/framework/cache/kodmob-*.php`;
  alt proje kendi veritabanı ve yollarıyla). Ayar, rota, paket ya da projenin modülleri değişince silinir, ilk istekten sonra
  yeniden kurulur. Elle: `php artisan kodmob:optimize` (`--clear` siler; alt proje `KODMOB_SITE=<anahtar>` ile). Laravel'in
  `config:cache` / `route:cache` komutları da aynı dosyaya yazar.
- `APP_KEY` değişirse mühürlü gizli değerler (SMTP şifresi, API anahtarları, alt projelerin veritabanı şifresi)
  açılamaz: yeniden girilmeli.
- Açık riskler ve bilinen sınırlar: [dikkat.md](../dikkat.md).
