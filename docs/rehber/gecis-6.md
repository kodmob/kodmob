# 5.x'ten 6.0'a geç

**Sonunda:** projen Kodmob 6.0'da. Sitenin üyeleri yönetimin kullanıcılarıyla tek kimlikte, herkesin hesabı ve işleri
app'te (`/app/`), yönetim `/yonetim/`'de; Kodmob'un paketleri 6.0 sürümlerinde, testler geçiyor.

6.0 kırıcı bir sürümdür. Kodun geçişi [Çatıyı güncelle](guncelleme.md)'deki gibidir, veri yükseltmede kendiliğinden
taşınır; aradaki farkı aşağıdaki adımlar kapatır. Neyin neden değiştiği: [CHANGELOG](../../CHANGELOG.md) 6.0.0
(**Yükseltme** başlığı bu rehberin özeti).

| 6.0'da | Projede ne demek |
|---|---|
| Site üyeliği paketi (`members`) kalktı: üye artık kişi (`users`), giriş tek | Yükseltme üyeleri ve kayıtlarını taşır (2. adım); üye bir kez yeniden giriş yapar |
| Hesap ve işler app'te: Hesabım, bildirimler, Kayıtlarım, Siparişlerim… | `/hesap/` app'e 301; profilin üye bağlantıları (4. adım) |
| Yönetim `/yonetim/` (öbür dillerde `/manage/`) | Eski `/panel/…` adresleri 301 ile yenisine; kendi kodundaki adresleri yine de değiştir (4. adım) |
| Üyeliğin işleri paket oldu: Kurumlar, Engelleme ve şikâyet, Google / Apple / SMS ile giriş | Kullanıyorsan paketini kurarsın (3. adım) |
| Kodmob'un paketleri yalnızca 6.x'te çalışır | Kurulu paketler 6.0 sürümüne (3. adım); 5.x sürümü 6.0'da yüklenmez |

## Gerekenler

- [ ] Proje 5.x'te ve kilidi var (`kodmob.lock.json`); **kaydedilmemiş değişiklik yok**.
- [ ] Canlının yedeği: tam yedek ve veritabanının dökümü. Geri dönüş bunlarla.
- [ ] 6.0'ın paketi `kodmob-6.0.0.zip` (ya da Kodmob'un deposu, `v6.0.0` etiketi).

## Adımlar

**1. Çatıyı ayrı bir dalda 6.0'a al**

```bash
git switch -c kodmob-6
cd kodmob-core
php artisan kodmob:upgrade --from=../../kodmob-6.0.0.zip --dry-run
php artisan kodmob:upgrade --from=../../kodmob-6.0.0.zip
```

`conflict` (`.kodmob-new`) satırında 6.0'ın dosyasını al; `orphan` satırı `app/Modules/` altındaysa sil.

**2. Paketleri 6.0 sürümüne al**

Kurulu her Kodmob paketi güncellenir (komut yalnızca dosyaları yazar; tablolar 3. adımda):

```bash
php artisan kodmob:add briefs --update
```

`kodmob-core/extensions/members` silinir (çatı yüklemez). Site üyeliğinin işlerini kullanıyorsan paketini kur:

| Kullandığın | Paket |
|---|---|
| Kurumlar (kurumlar ve üyeleri kısa adla kopyalanır) | `php artisan kodmob:add orgs` |
| Engelleme ve şikâyet | `php artisan kodmob:add safety` |
| Google, Apple ya da SMS ile giriş | `google-login`, `apple-login`, `sms-login` |
| Mesajlar, Sosyal (yazışmalar ve akış kişilere taşınır) | `messages --update`, `social --update` (3.0) |

Kendi paketin: `kodmob-tool.json`'da `"kodmob": ">=6.0 <7"`, sürüm ana sürümle artar. Üyeye bağlı verisi varsa
6.0.x'te migration'ı `member_moves`'la kişiye çevirir (eşleme 6.1'de kalktı); kişiye bildirim `create()` (app'in zili), yönetenlere `notifyCapable`;
hesap sayfaları tanımın `app` listesine ([arac-paketi.md](../arac-paketi.md)). Portal sayfaları (`portal`,
`ProvidesPortalPages`) artık açılmaz.

**3. Tabloları kur: üyeler kişiye taşınır**

```bash
composer install
php artisan migrate
```

Migration'lar tarih sırasıyla koşar: önce çatınınki, Site üyeliğinin üyeleri `users`'a taşınır; sonra paketlerinki
kendi verisini bu eşlemeyle çevirir (kurumlar, yazışmalar, akış). Doğrulanmış e-postalı üye aynı e-postalı kullanıcıyla
birleşir; e-postası doğrulanmamış üye ayrı, e-postasız kişi olur. Şifre, Google / Apple bağı, telefon, profil, kayıtlar
ve bildirimler taşınır. Eşleme `member_moves` tablosunda, rapor `users.member_move` seçeneğinde; eski üye tabloları 6.0
boyunca salt okunur kalır. Üyesi olan sitede Ayarlar › Üyelik › Kayıt **açık** olur (yeni sitede kapalı).

**Taşıma 6.0.x'te:** 6.1 eşlemeyi ve eski üye tablolarını kaldırır. Üyesi olan 5.x sitesi önce 6.0.x'e yükseltilir
(taşıma ve paketlerin kopyası orada), sonra 6.1'e. Üyeleri taşınmamış sitede 6.1'in migration'ı durur.

**4. Profili ve projenin kodunu düzelt**

| Nerede | Ne değişir |
|---|---|
| Profil şablonu | `$store.member.portalUrl(…)` → `url('app')`; profilin `portal.js`'i ve `site.config.js` `portal` seçeneği silinir |
| `tx()` kullanan kendi sayfan | Metinler panelde düzenlenmez: sayfayı bölgeye çevir (`{{ zone('contact.main', 'İletişim') }}`; [Bloklar](../gelistirici/08-bloklar.md)) |
| Yönetim adresleri | Kodda, e-postada `/panel/…` → `/yonetim/…` (`PanelUrl` kullanıyorsan değişmez) |
| Panel sayfasından Profilim'e bağlantı | `href('profile')` çalışır (app'in Hesabım'ına); yenisi `accountUrl()` |

**5. Kur, üret, dene**

```bash
php artisan kodmob:messages && php artisan kodmob:contracts
php artisan test
cd ../kodmob-frontend && npm ci && npm test && npm run e2e && npm run start
```

**6. Birleştir:** `git switch main && git merge kodmob-6`

**7. Canlıya** [Yayına al](yayina-alma.md#yeni-surumu-yuklemek)'daki gibi. Canlıda `php artisan migrate` (ya da
`kodmob:deploy`) üyeleri bir kez taşır; eski kodu silip kurmak en temizi (`.env`, `storage/`, `public_html/media/`
kalır, 4.x'ten 5.0'a geçişin 7. adımı).

## Oldu mu?

- `kodmob.lock.json` → `"version": "6.0.0"`; `git status`'ta `.kodmob-new` yok; testler geçiyor.
- Eski bir üye aynı e-posta ve şifreyle giriyor, app'te Hesabım'ı ve kayıtlarını görüyor.
- Yönetimde Araç Pazarı › Kurulu'da sorunlu paket yok.

## Sık sorunlar

| Belirti | Çözüm |
|---|---|
| Araç Pazarı: "Çatının 6.0.0 sürümüyle uyumsuz (paket: >=5.0 <6)" | `kodmob:add <anahtar> --update`; kendi paketinse `">=6.0 <7"` (2. adım). |
| Üye giremiyor | E-postası doğrulanmamış üye e-postasız kişi oldu: raporda (`users.member_move`) bulunur; yönetimden e-posta yazılır, şifre sıfırlanır. |
| Kurumlarım boş | Kurumlar paketi kurulmadı (2. adım); kurulup `migrate` koşunca Site üyeliğinin kurumlarını kopyalar. |
| `ContractsTest` düşüyor | `php artisan kodmob:contracts` ve commit. |
