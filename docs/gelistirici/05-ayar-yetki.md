# 05 Ayar, yetki, uç

## Ayar

Modülün `settings()`'i `App\Core\Settings\SettingDefinition` listesi döner; panel formu, doğrulama, arama ve
işlem geçmişi kendiliğinden gelir:

```php
new SettingDefinition(
    key: 'reports.weekly_day', type: 'int', default: 1, label: 'Rapor günü', group: 'Raporlar',
    help: '1 = pazartesi', min: 1, max: 7, scope: 'project',
);
```

- `key`: `grup.ad` (küçük harf, rakam, `_`, `.`) · `type`: `int`, `float`, `bool`, `string`
- `options` (seçim listesi), `format: 'color' | 'image'` (renk / görsel seçici), `unit`
- `scope`: `project` (Proje Ayarları) ya da `system` (Sistem Ayarları); verilmezse `Güvenlik` ve `Sistem sağlığı`
  grupları sistem, gerisi proje.
- Okumak: `SettingsService::instance()->get('reports.weekly_day')`.

Yapılandırılmış değer (liste, nesne) için anahtar-değer deposu `App\Core\Support\Options` (`get`, `set`). Gizli
değer `Secret::seal()` ile saklanır ve panele geri gönderilmez (`password_set: true` gibi bir bayrak döner).

## Yetki ve roller

- Modülün yetkisi `capabilities()`'de: anahtar `km_` ile başlar (`km_view_reports`), etiket ve grup Türkçe.
- **Sistem Yöneticisi** (`developer`) bütün yetkilere sahiptir; **Yönetici** (`admin`, müşteriye verilen) çekirdek
  yetkileri (`Capability::CORE`: `km_manage_system`, yapay zekâ, yedek, SMS, sistem sağlığı, siteler, roller, güvenlik)
  dışında hepsine. İkisi de kilitlidir. Çekirdek ekranı ve ucu `km_manage_system` ister; sistem kapsamlı ayar
  (`SettingDefinition` `scope: 'system'`) yalnızca Sistem Yöneticisi'nde görünür ve yazılır. Modülün yetkisi kendiliğinden
  Yönetici'ye de gelir. İlk hesap Sistem Yöneticisi'dir (`kodmob:install`, kurulum adresi, alt site); müşterinin Yönetici'si
  `kodmob:admin <kullanıcı> <e-posta> --manager` ya da panelden. Diğer roller panelde Kullanıcılar ve Roller'den düzenlenir. Hazır rollerdeki
  yeri çatının yetkileri için `Roles::DEFAULTS`.
- **Üye** (`member`, 6.0): siteye kayıt olan kişinin hazır rolü; yönetimin yetkisi yok. Üye ile panel kullanıcısı tek
  kimlikte (`users`; e-postası ve şifresi boş olabilir: telefonla ya da dış hesapla gelen kişi). Dış hesaplar (Google,
  Apple…) `user_identities` tablosunda: yöntem + dış kimlik tekil, kişi silinince gider. Telefon tablo düzeyinde tekil
  değildir; girişte yalnızca doğrulanmış telefon (`phone_verified_at`) sayılır. Kişinin tek rolü vardır.
  6.0'a yükseltmede Site üyeliğinin üyeleri kişiye taşınır (`Modules\Users\MemberMove`); paketin kendi tablosundaki
  eski üye kimliği `MemberMove::userOf($üye)` ile kişiye çevrilir (eşleme `member_moves`, 6.0 boyunca).
- **Kapsam** (`Core\Content\ContentScope`): kişi içeriğin yalnızca kendi kayıtlarını görür ve değiştirir; hepsini
  görmek `Capability::ALL_CONTENT` (`km_all_content`; Editör ve kilitli roller). Ön yüzde "yöneticiyse göster" dalı
  yazılmaz: liste ve kayıt sunucuda süzülür, başkasının kaydı 404 döner. Kendi türünüz sahipliği
  `Core\Content\OwnedContent` ile bildirir (`ContentType` hazır uygular: sahip `owner_type = 'user'` + `owner_id`,
  panelde ekleyen); uygulamayan tür yalnızca bu yetkiyle açılır. Görsel kitaplığında sahip yükleyen (`media.user_id`).
  Kendi ucunuzda: `ContentScope::assert($kişi, $tür, $id)`, liste için `ContentScope::list($kişi, $tür)`.
- Kapalı modülün yetkisi yoktur: yönetici dahil kimse göremez, menü ve sayfalar kendiliğinden gizlenir.
- Yalnızca ana projede olan özellik: yetkisini `Sites::isMain()` ile süzün.

## Uç (API adresi)

```php
// routes/project.php (/api/v1 altında)
Route::middleware(['auth.jwt', 'activity', 'cap:km_access_panel'])->group(function () {
    Route::get('raporlar', [ReportsController::class, 'index'])->middleware('cap:km_view_reports');
    Route::post('raporlar/gonder', [ReportsController::class, 'send'])->middleware('cap:km_view_reports')->name('reports.sent');
});
```

Kurallar (`ArchitectureTest` denetler):

- Her panel ucu `cap:` ister. Herkese açık uç (form gönderimi gibi) testteki izin listesine gerekçeyle eklenir ve
  istek sınırı (`throttle:`) alır.
- `cap:km_access_panel` yönetimin ucudur: 6.0'dan beri yönetime giriş rolde açılıp kapanır (yetkisi olmayan personel
  yalnızca app'te çalışır). App'te de kullanılacak uç (iş sayfası, içerik) onu istemez, kendi yetkisini ister; o zaman
  `cap:` olmadan oturum grubunda durursa izin listesine gerekçeyle girer.
- Yazma rotasının adı İşlem Geçmişi'nde başlığı olan bir olay olmalı: çatı için `Core\Activity\ActivityCatalog`,
  modül için `events()`.
- İsteğe bağlı modülün rotası `module:<ad>` ile (kapalıyken 404).
- Hata: `throw ValidationException::fields(['alan' => 'Türkçe ileti'])` (422) ya da
  `throw new DomainException('km_kod', 'Türkçe ileti', 409)`; ön yüz kodları `kodmob-frontend/src/domain/errors.js`'te okur.
  İçinde sayı ya da ad geçen ileti birleştirilmez, kalıpla kurulur:
  `MessageCatalog::format('{name} zaten kurulu (v{version}).', ['name' => …, 'version' => …])`. Kalıp kataloğa girer,
  ileti isteğin dilinde kurulur. Ad bir etiketse önce `MessageCatalog::text($etiket)` ile çevrilir.
- Controller dizi döner (JSON); girdi `$this->input($request)`.

## İşlem geçmişi ve olaylar

Adı olan yazma rotası kendiliğinden İşlem Geçmişi'ne düşer (kim, ne zaman, hangi kayıt). Ayrıntı eklemek:
`Activity::subject('tur', $id, 'Başlık')`, `Activity::with([...])`. Bildirim ve canlı şerit olayları modülün
`events()`'inde başlık ve tonla tanımlanır.

## Mesajlar ve çok dilli panel

Kullanıcıya giden her sunucu mesajının sabit bir kodu vardır (`message_code`, metinden türer: `km_m_…`; alan hataları
`details.codes`). İş mantığının kodu (`code`, ör. `km_brief_not_found`) ayrıdır. Yeni sabit mesaj eklenince katalog
yeniden üretilir (test kilitli):

```bash
php artisan kodmob:messages        # resources/messages.json
```

Mesaj isteğin dilinde döner (6.0): Türkçe kaynaktır, İngilizcesi elle `resources/messages.en.json`'a yazılır (her
kodun İngilizcesi olmalı: `PanelLanguageTest`); içe aktarılan dilin mesaj çevirisi ondan önce gelir. Dil ön yüzden
`X-Kodmob-Lang` başlığıyla gelir (`Core\Http\UiLanguage`; tarayıcının `Accept-Language`'ı okunmaz). Yüzey
(yönetim ya da app) `X-Kodmob-Surface` ile gelir (`Core\Http\UiSurface`): işlem kaydı nerede yapıldığını tutar. Hata yanıtı
kendiliğinden çevrilir; başka bir yanıtta kullanıcıya giden sabit metin `MessageCatalog::text($metin)`. Ayar
tanımının metinleri (ad, grup, açıklama, birim, seçenekler) de kataloğa girer ve yanıtta çevrilir: tanım Türkçe
yazılır, `kodmob:messages`'tan sonra İngilizcesi `messages.en.json`'a. Ayarın yanıtında `group` Türkçe anahtardır
(sekmenin adresi), ekrandaki adı `group_label`. Yetkinin adı ve grubu (`ProvidesCapabilities`) ve hazır rolün adı
ve açıklaması da öyle: rolün yanıtı `Roles::shown($rol)` ile çevrilir, kayıt Türkçe kalır. Projenin kendi
metinlerinin (`app/Project`, projenin modülleri, `config/project.php` `roles`)
İngilizcesi `app/Project/messages.en.json`'a yazılır; eksik olan Türkçe kalır, test zorunlu tutmaz.

Panelin metinleri anahtarlı sözlükte (`kodmob-frontend/src/shell/lang/`; 10-kayitlar › Arayüz metinleri). Derleme
sözlüğün kataloğunu yazar (`km-panel-strings.json`: anahtar → Türkçe, İngilizce); Sistem Ayarları › Panel dili bütün
anahtarları ve kodlu mesajları tek dosyada (`frontend-lang.json`, `kodmob-panel-lang/2`) verir, doldurulan dosya içe
aktarılınca dil kurulur; kişi dilini yönetimin kullanıcı menüsünden seçer. Çeviriler ön yüzde çatının sözlüğünün üstüne yazılır
(`src/shell/i18n.js` `useImportedLanguage`), mesajları sunucu çevirir. 6.0 öncesinin dosyası (`kodmob-panel-lang/1`,
Türkçe metin → çeviri) de içe aktarılır: metin sözlükteki anahtarına eşlenir.

## Bildirim ve anlık bildirim

Bildirimin yüzeyi gönderilişinden (6.0): yetkisi olanlara sistem bildirimi **yönetimin** zilinde ve Bildirimler
sayfasında: `NotificationService::notifyCapable(Capability::…, 'tur.olay', 'Başlık', 'metin', PanelUrl::to(...),
'success')`. Tek kişiye kişisel bildirim (görev atandı, talebiniz onaylandı) **app'in** zilinde ve `/app/bildirimler`'de:
`(new NotificationService)->create($userId, 'tur.olay', 'Başlık', …)`. Yüzey seçilmez; yönetenlere de gidecek bildirim
döngüyle `create()` yerine `notifyCapable()` ile gönderilir. Bildirim oluşunca kişinin anlık bildirimi açık cihazlarına
da gider (Web Push; `Core\Push`): ek kod gerekmez; bağlantısız bildirime dokununca kendi yüzeyinin Bildirimler sayfası.
Panel dışında doğrudan göndermek (ör. site üyesine sipariş durumu):

```php
SendPush::to('member', $memberId, ['title' => 'Siparişiniz kargoda', 'body' => 'KM-1042', 'url' => '/hesabim/siparisler/1042']);
```

Gönderim arka planda (`Background`), tek deneme; biten abonelik (404 / 410) kendiliğinden silinir. Şifre RFC 8291, gönderen
kimliği RFC 8292 (VAPID; anahtar çifti proje başına, ilk istekte üretilir). Abonelik adresi yalnızca bilinen itme
servislerinden olabilir (Google, Mozilla, Apple, Microsoft): sunucu başka adrese istek atmaz.

