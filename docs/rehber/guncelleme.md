# Çatıyı güncelle

**Sonunda:** projen Kodmob'un yeni sürümünde; senin dosyaların (profil, `app/Project`, araç paketleri) olduğu gibi,
testler geçiyor.

Kodmob'un yeni sürümü panelde kendiliğinden görünmez: sürüm notları [CHANGELOG](../../CHANGELOG.md)'da, paket
`kodmob-<sürüm>.zip`. Panelde görünen "güncelle" yalnızca araç paketleri içindir (Araç Pazarı › Kurulu).

## Gerekenler

- [ ] Yeni sürümün paketi: `kodmob-<sürüm>.zip` (Kodmob deposunda `php artisan kodmob:pack` üretir)
- [ ] Projede **kaydedilmemiş değişiklik yok** (geri dönebilmek için); varsa commit et ya da `git stash -u`

## Adımlar

**1. Ayrı bir dalda dene**

```bash
git switch -c cati-<sürüm>
cd kodmob-core
php artisan kodmob:upgrade --from=../../kodmob-<sürüm>.zip --dry-run
```

Çıktıdaki satırlar:

| Satır | Anlamı | Ne yapmalı |
|---|---|---|
| `update` / `add` / `delete` | Kodmob'un değişmemiş dosyası yenilenir | Hiçbir şey |
| `merge` | `.gitignore`'a Kodmob'un yeni kuralları eklenir, seninkiler kalır | Hiçbir şey |
| `regenerate` | Üretilen dosya (`messages.json`) yenisiyle yazılır | 4. adımda `kodmob:messages` |
| `keep` | Değiştirdiğin dosya, Kodmob'da aynı | Hiçbir şey |
| `conflict` | İkiniz de değiştirmişsiniz | 3. adım |
| `orphan` | Kodmob'dan kalktı, sende değişmiş | Gerekmiyorsa sil |

**2. Uygula**

```bash
php artisan kodmob:upgrade --from=../../kodmob-<sürüm>.zip
```

**3. Çakışmaları birleştir:** her `<dosya>.kodmob-new` yeni sürümdür. Kendi dosyanla birleştir, `.kodmob-new`'u sil.

- 4.3'ten eski bir paketle `resources/messages.json` çakışırsa birleştirme: `.kodmob-new`'u dosyanın üzerine taşı,
  sonra `php artisan kodmob:messages` (projenin mesajlarıyla yeniden üretir). 4.3 ve sonrası bunu kendisi yapar.
- Değişikliğin Kodmob'da zaten yapılmışsa (sık olur) yeni sürümü al: bir dahaki güncellemede o dosya çakışmaz.

**4. Kur, üret, dene**

```bash
composer install
php artisan migrate
php artisan kodmob:messages && php artisan kodmob:contracts
php artisan test
cd ../kodmob-frontend && npm ci && npm test && npm run start
```

**5. Belgeleri tara:** sürüm notlarındaki **Yükseltme** başlıkları (ör. 4.0'da komut adları İngilizce oldu: kendi
betiklerinde ve CI'da eski adları değiştir). Araç paketlerinin `kodmob-tool.json` `"kodmob"` aralığı yeni sürümü
kapsamalı (ör. `">=4.0 <5"`), yoksa paket yüklenmez.

**6. Birleştir:** `git switch main && git merge cati-<sürüm>`

## Oldu mu?

- `git status`'ta `.kodmob-new` dosyası yok.
- `php artisan test` ve `npm test` geçiyor; panel açılıyor.
- Kilit yeni sürümü gösteriyor: `kodmob.lock.json` → `"version": "<sürüm>"`.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| "Kaydedilmemiş değişiklikler var" | Commit et ya da `git stash -u`; bittikten sonra `git stash pop`. |
| "Projede kodmob.lock.json yok" | Değiştirilmemiş eski bir kurulumda bir kez `php artisan kodmob:lock`. |
| Araç paketinin testleri "sınıf bulunamadı" | Paketin `"kodmob"` uyum aralığı yeni sürümü kapsamıyor. |
| `ContractsTest` düşüyor | `php artisan kodmob:contracts` ve commit. |

## Canlıya

Yeni sürümü yükledikten sonra [Yayına al › Yeni sürümü yüklemek](yayina-alma.md#yeni-surumu-yuklemek).
