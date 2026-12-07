# Paketler

Bu klasördeki her alt klasör bir pakettir (`<anahtar>/kodmob-tool.json`). Paketler ne çatının ne projenin
dosyalarıdır: `kodmob:upgrade` dokunmaz, `kodmob:add` kurar. Kodmob'un yayımladığı paketler (talepler, görevler,
üyeler, bülten…) de topluluk paketleri gibi Keşfet kataloğundan kurulur; yayımcıya göre ayrıcalık yok.

```
php artisan kodmob:tool new stok-takibi --label="Stok takibi"   # yeni paket iskeleti
php artisan kodmob:add briefs                                    # Keşfet'ten kur (anahtar, klasör ya da zip)
php artisan kodmob:add briefs --update                           # yeni sürümüne güncelle
php artisan kodmob:tool list                                     # kurulu ve yüklenemeyen paketler
```

Kurulu paket açıktır; Araç Pazarı'nda her projede ayrı kapatılır. Panel sayfaları derlemesiz gelir; paketin site
sınıfları (Tailwind) bir sonraki derlemede sitenin stiline girer. Paketin testleri kendi `tests/` klasöründedir
(`php artisan test` onları da koşar). Paket biçimi, kurallar ve katkı kontrol listesi: `docs/arac-paketi.md`.

Çatının deposunda bu klasör Kodmob'un paketlerinin kaynaklarına bağlantı tutar (git dışı; `node tools/paketler.mjs
bagla`): değişiklik kaynağa yazılır.
