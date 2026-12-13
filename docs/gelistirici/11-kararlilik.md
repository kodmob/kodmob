# 11 Kararlılık (sürüm sözü)

Kodmob'u kullanan proje ve paket, çatı güncellenince neyin bozulmayacağını bilmeli. Bu sayfa o sözdür: sürüm
numarası ne anlatır, hangi yüzey korunur, bir şey nasıl kalkar. İngilizcesi: [en/stability.md](../en/stability.md).

## Sürüm numarası

`ANA.ARA.YAMA` (semver). Sürüm notları [CHANGELOG](../../CHANGELOG.md)'da; projeye alma [07 Güncelleme](07-guncelleme.md).

| Sürüm | Ne gelir | Projede |
|---|---|---|
| Yama (1.0.1) | Hata ve güvenlik düzeltmesi | `php artisan kodmob:upgrade`; kod değişmez |
| Ara (1.1.0) | Yeni özellik; korunan yüzey bozulmaz | `kodmob:upgrade`; CHANGELOG'un "Kullanımdan kalkıyor" satırlarına bakın |
| Ana (2.0.0) | Kırıcı değişiklik | Geçiş rehberiyle |

Ana sürüm en çok yılda bir çıkar. **Söz 1.0.0 ile başlar** (13 Aralık 2026): CHANGELOG'daki 2.4–6.3, 1.0 öncesi
geliştirme sürümlerinin iç numaralarıdır; o dönemin kırıcı geçişleri ([4.x'ten 5.0'a](../rehber/gecis-5.md),
[5.x'ten 6.0'a](../rehber/gecis-6.md)) eski projeler için durur, 6.x'ten 1.0.0'a geçiş kırıcı değildir. Hangi sürümün güvenlik düzeltmesi aldığı: [SECURITY.md](../../SECURITY.md).

## Korunan yüzey

Bir ana sürüm boyunca (ör. bütün 1.x) adı, biçimi ve anlamı değişmeyenler. Proje ve paket yalnızca bunlara güvenir:

| Yüzey | Ayrıntı |
|---|---|
| Paket tanımı `kodmob-tool.json` | Alanlar ve kuralları ([Araç paketi](../arac-paketi.md)) |
| Modül sınıfı ve kancaları | `App\Core\Module`, `App\Core\Hooks\*`; [10 Kayıtlar](10-kayitlar.md)'daki kayıtlar (yetki, ayar, işlem geçmişi, bildirim, CSP…) |
| İçerik türü ve alanlar | `ContentType`, alan tanımı, `Core\Http\Schema` + `Field`, `DomainException` ve hata kodları (`km_…`) |
| HTTP uçları | [docs/contracts/openapi.json](../contracts/openapi.json)'daki adres, yöntem, yetki ve gövde. Yanıta alan eklenebilir, çıkarılmaz; yeni zorunlu alan kırıcıdır |
| Bloklar | `block.json`, şablon dili, `block-variants.json` ([08 Bloklar](08-bloklar.md)); bloğun dış öğesi (`data-km-block`, `data-km-variant`) |
| Profil | `profile.js`, `routes.config.js`, `panel.js` `PAGES`, şablonlardaki `zone()` ve `t()` |
| Proje kodunun yeri | `app/Project`, `config/project.php`, `routes/project.php`, `tests/Project` |
| Komutlar | `kodmob:*` adları ve seçenekleri; README'deki `npm` betikleri |
| Veri | Yükseltme veriyi kendisi taşır (migration); elle veri işi gerekirse geçiş rehberinde yazar |

Korunmayanlar her sürümde değişebilir: yukarıda olmayan `App\Core` ve `App\Modules` sınıfları ve yöntemleri,
panelin ve app'in ön yüz kodu (`kodmob-frontend/src/`), blokların iç HTML'i ve sınıfları, veritabanı tablolarının
biçimi (çatının tablosuna doğrudan SQL yazan kod kendi sorumluluğundadır), arayüz metinleri ve düzeni.

## Bir şey nasıl kalkar

1. **Duyuru:** kalkacak şey bir ara sürümde CHANGELOG'un "Kullanımdan kalkıyor" başlığına, yerine geçenle yazılır.
2. **Çalışmayı sürdürür:** o ana sürüm boyunca eski yol çalışır. Kurulumda kullanılıyorsa Sistem Sağlığı'nda
   **Eski kullanım** kartı çıkar: ne kalkıyor, hangi sürümde, kim kullanıyor, yerine ne (`php artisan kodmob:health`
   de gösterir). Eski uç OpenAPI'de `deprecated: true`.
3. **Kalkar:** bir sonraki ana sürümde; geçiş rehberinde adımıyla.

2.0'da kalkacaklar (1.0 öncesinde, iç numarayla 6.0'da duyuruldu):

| Ne | Ne zamandan beri | Yerine |
|---|---|---|
| Eski içerik adresleri `v1/admin/content`, `schema`, `options`, `translate`, `media`, `attachments` | 1.0 | Kaynağın adresi: `v1/content/…`, `v1/schema/…`, `v1/media…` |
| `ProvidesPortalPages`, `ProvidesPortalRoles`, `ProvidesPortalGroups` kancaları (etkisiz) | 1.0 | Paket tanımının `app` listesi |
| Paket tanımının `account` / `portal` bölümü (okunmuyor) | 1.0 | Paket tanımının `app` listesi |

## Çatıyı geliştirenler için

Korunan yüzeyi değiştiren iş ya ana sürümü bekler ya da eskiyi korur ve kalkışını duyurur:

- Eski yol çalışmayı sürdürür (takma ad, eski alanı da okuyan kod).
- `Core\Support\Deprecations::entries()`'e bir giriş: anahtar, ne zamandan beri, hangi sürümde kalkar, metin ve
  yerine ne (metinler `MessageCatalog::text()`, İngilizcesi `resources/messages.en.json`).
- Kullanımı bulan: eski uç rota grubuna `deprecated:<anahtar>` ara katmanı, kod yolunda
  `Deprecations::seen('<anahtar>', '<yer>')`, kurulumdan okunan şey (paket tanımı, modülün kancası) `found()`'da.
- CHANGELOG "Kullanımdan kalkıyor" satırı ve bu sayfanın tablosu.

Uç değişikliğini sözleşme testi yakalar (`php artisan kodmob:contracts`, ContractsTest); kancanın ve kaydın
değişikliğini mimari testi (`ArchitectureTest`).
