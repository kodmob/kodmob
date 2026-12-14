# 07 Güncelleme (çatının yeni sürümünü projeye almak)

Projeniz Kodmob'un bir kopyasından başlar; çatının yeni sürümü dosya listesi ve parmak iziyle alınır. Git geçmişi
gerekmez.

```
kodmob.json        çatının dosyaları: framework (desenler), project (projenin; dokunulmaz), exclude
kodmob.lock.json   projede kurulu çatı sürümü ve her çatı dosyasının sha256 özeti (satır sonundan bağımsız)
```

## Adımlar

```bash
cd kodmob-core
php artisan kodmob:lock                                 # bir kez: kurulu sürümü işaretle (değiştirilmemiş kurulumda)
php artisan kodmob:upgrade --from=kodmob-1.1.0.zip --dry-run   # ne olacağını göster
php artisan kodmob:upgrade --from=kodmob-1.1.0.zip      # uygula (Git'te kaydedilmemiş değişiklik varken çalışmaz; --force)
```

| Durum | Sonuç |
|---|---|
| Çatı dosyası projede değişmemiş | yenisi yazılır |
| Projede değiştirilmiş | yenisi yanına `<dosya>.kodmob-new` yazılır, uyarı verilir (elle birleştirin) |
| Yeni sürümde eklenen dosya | eklenir |
| Sürümden kalkan, projede değişmemiş dosya | silinir |
| Projenin dosyası (`project` desenleri), araç paketleri (`kodmob-core/extensions/`) | dokunulmaz (`!` ile başlayan desen istisnadır: `!kodmob-frontend/src/profiles/starter/**` başlangıç profilini çatıda tutar) |
| Birleştirilen dosya (`merge`: `.gitignore`'lar) | çatının eksik satırları bölümüyle sona eklenir; projenin satırları kalır |
| Üretilen dosya (`generated`: `resources/messages.json`) | çakışma çıkmaz, yenisi yazılır; sonra `php artisan kodmob:messages` |

Adım adım ve çakışma çözme: [Rehber › Çatıyı güncelle](../rehber/guncelleme.md). 1.x içinde güncelleme kırıcı
değildir ([11 Kararlılık](11-kararlilik.md)). 1.0 öncesi (iç numaralı) projenin kırıcı geçişleri: [4.x'ten 5.0'a](../rehber/gecis-5.md),
[5.x'ten 6.0'a](../rehber/gecis-6.md); 6.x'ten 1.0.0'a geçiş kırıcı değildir.

Araç paketinin `kodmob-tool.json` `"kodmob"` aralığı yeni sürümü kapsamalı (ör. `">=1.0 <2"`): kapsamayan paket
yüklenmez.

Sonra: `composer install`, `cd kodmob-frontend && npm ci`, testler (`php artisan test`, `npm test`), derleme ve yayın
([06 Yayın](06-yayin.md)). Sürüm notları ve yükseltme adımları [CHANGELOG](../../CHANGELOG.md)'da.

## Çatı paketi üretmek (çatıyı geliştirenler için)

```bash
php artisan kodmob:pack        # release/kodmob-<sürüm>.zip: kodmob.json'daki çatı dosyaları + kilit
```

Paket dosyaları **diskten** okur. Çatının dosyalarından commit'lenmemiş (değişmiş, yeni, izlenmeyen, silinmiş) biri
varsa komut listeyi gösterip durur: aynı depoda yarım kalmış bir iş pakete ve onu alan projelere sızmasın.
Commit'leyin ya da sürümün temiz kopyasından paketleyin:

```bash
git worktree add --detach ../kodmob-paket v1.0.0
php artisan kodmob:pack --root=../../kodmob-paket   # sonra: git worktree remove ../kodmob-paket
```

Bilerek kirli ağaçtan paketlemek için `--allow-dirty`.

## Çatı dosyasını bilerek değiştirdiyseniz

Dosyayı `kodmob.json` `project` listesine ekleyin: güncelleme onu hiç yenilemez (yenisini de yazmaz). Daha iyisi
değişikliği kanca ya da kayıtla yapmak ([02 Mimari](02-mimari.md)); gereken kanca çatıda yoksa önerin.
