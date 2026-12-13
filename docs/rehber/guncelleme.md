# Çatıyı güncelle

**Sonunda:** projen Kodmob'un yeni sürümünde; senin dosyaların (profil, `app/Project`, araç paketleri) olduğu gibi,
testler geçiyor.

Kodmob'un yeni sürümü panelde kendiliğinden görünmez: sürüm notları [CHANGELOG](../../CHANGELOG.md)'da, paket
`kodmob-<sürüm>.zip`. Panelde görünen "güncelle" yalnızca araç paketleri içindir (Araç Pazarı › Kurulu).

::: warning Ana sürüm geçişleri
1.0.0 ilk kararlı sürümdür; 6.x'ten 1.0.0'a geçiş kırıcı değildir (bu rehber). 1.0 öncesinin kırıcı sürümleri (iç
numaralar 5.0 ve 6.0) için [4.x'ten 5.0'a geç](gecis-5.md) ve [5.x'ten 6.0'a geç](gecis-6.md) (tek giriş, app, Site
üyeliğinin paketleri); sonra 1.0.0'a bu rehberle.
:::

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

Kodmob'un deposu bilgisayarındaysa zip gerekmez: `--from=<Kodmob deposunun klasörü>`. Paket deponun commit'lenmiş
halinden üretilir: sürüm etiketi (`v<sürüm>`) varsa ondan, yoksa son commit'ten; başka bir nokta için `--ref=<etiket>`.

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
kapsamalı (ör. `">=1.0 <2"`), yoksa paket yüklenmez.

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
| Commit "çatı dosyası kurulu çatı sürümünden farklı" diye duruyor | Çatı koruması (aşağıda). |

## Çatı koruması

Projede çatının dosyaları yalnızca bu güncellemeyle değişir. `npm install` (kodmob-frontend) depoda bir git kancası açar
(`.githooks/pre-commit`): commit'e alınan çatı dosyası `kodmob.lock.json`'daki özetiyle tutmuyorsa commit durur.
Güncelleme kilidi de yazdığı için güncelleme commit'i geçer.

- Değişiklik her projeye gerekiyorsa çatının kendi deposunda yapılır, sürümle gelir.
- Bu projeye özgü kalacaksa yolu `kodmob.json` `project` listesine ekle (ör. projenin migration'ı:
  `kodmob-core/database/migrations/*_hal_*`). Güncelleme o dosyaya dokunmaz.
- Projenin kendi npm / composer paketi (çatının `package.json` / `composer.json`'ı çatınındır): kökteki
  `kodmob.project.json`'a yaz, sonra `node kodmob-frontend/scripts/project-deps.mjs apply`. Paket çatının dosyasına
  eklenir, kilit yenilenir; koruma o paketleri ayırarak denetler, güncellemede `apply` yeniden ekler.

  ```json
  { "npm": { "dependencies": { "pdf-lib": "1.17.1" } }, "composer": { "require": { "vendor/paket": "^1.0" } } }
  ```

  Hedefler: `npm` (kodmob-frontend), `desktop`, `composer` (kodmob-core). Çatının zaten kullandığı paketin sürümü
  buradan değişmez: çatıya istek yazılır.
- Durum: `node kodmob-frontend/scripts/framework-check.mjs` kilitten ayrılan çatı dosyalarını listeler.
- Acil ve bilerek: `git commit --no-verify`.

## Canlıya

Yeni sürümü yükledikten sonra [Yayına al › Yeni sürümü yüklemek](yayina-alma.md#yeni-surumu-yuklemek).
