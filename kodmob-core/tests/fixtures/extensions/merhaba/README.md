# Merhaba

Kodmob aracı. Ne işe yaradığını, kimin için olduğunu buraya yazın.

## Kurulum

- **Panelden:** Ayarlar › Araç Pazarı › Keşfet › Zip'ten yükle (zip: `php artisan kodmob:tool pack <bu klasör>`).
- **Komutla:** `cd kodmob-core && php artisan kodmob:add <bu paketin klasörü ya da zip'i>`

Derleme gerekmez; tabloları her projede kurulur. Kurulunca Araç Pazarı'nda görünür; her projede ayrı açılıp kapanır.

## Geliştirme

- `php/`: modül (`MerhabaModule`: yetkiler, ayarlar, olaylar), uçlar (`routes.php`), controller'lar
- `database/migrations/`: tablolar (SQLite, MySQL ve PostgreSQL'de çalışacak biçimde)
- `panel/`: sayfalar (tanımın `panel` listesi): hazır ES modülü (panel SDK'sı `/panel/sdk.js`) ve düz HTML + Alpine
  şablon; çok dosyalı kaynak `panel/src/`'de yazılıp `npm run module:build -- <klasör>` ile derlenir
- `site/`: sitedeki sayfa (tanımın `site.routes`'u): dil başına HTML parçası (`merhaba.tr.html`; temanın genel kabuğuna
  yerleşir, `km://route/home` sitenin adresine çevrilir) ve site SDK'sını (`/sdk/site.js`) kullanan betik; Nunjucks
  kaynağı `site/src/` + `npm run module:build`
- `blocks/`: Sayfa düzenleyicinin blokları (`block.json` + `block.html`); varsayılan metin `i18n/<dil>.json`'dan
- `tests/`: `cd kodmob-core && php artisan test --filter=Merhaba`

Kurallar ve katkı kontrol listesi: Kodmob'un `docs/arac-paketi.md` belgesi.

## Lisans

MIT, bkz. LICENSE.
