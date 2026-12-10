<?php

namespace App\Modules\Account;

use App\Core\Hooks\Boots;
use App\Core\Hooks\ProvidesLoginMethods;
use App\Core\Hooks\ProvidesSettings;
use App\Core\Module;
use App\Core\Security\LoginMethod;
use App\Core\Settings\SettingDefinition;
use App\Modules\Content\MemberEntry;
use App\Modules\Content\PageData;

/**
 * Üyelik (çekirdek; 6.0 §8, K30, K33): herkesin girişi. Kimlik altyapısı (oturum, jeton, iki adımlı doğrulama, geçiş
 * anahtarı, şifre yenileme) `Modules\Auth`'ta kalır; bu modül kişinin gördüğünü taşır: giriş yöntemleri, girişten
 * sonraki zincir (LoginChain), kayıt ve hesap. Şifre ve geçiş anahtarı yerleşik yöntemlerdir; Google, Apple, SMS ile
 * giriş paketlerden aynı sözleşmeyle (Core\Hooks\ProvidesLoginMethods) gelir. Sitedeki herkese açık profil de burada
 * (PublicProfile; rota `profile`).
 */
final class AccountModule extends Module implements Boots, ProvidesLoginMethods, ProvidesSettings
{
    public const PASSWORD = 'password';

    public const PASSKEY = 'passkey';

    public const GROUP = 'Üyelik';

    public function settings(): array
    {
        return [
            new SettingDefinition(Registration::SETTING, 'string', Registration::CLOSED, 'Kayıt', self::GROUP,
                'Ziyaretçi sitede hesap açabilsin mi. Kapalıyken hesapları yönetim açar (Kullanıcılar). Onaylıda kayıt, yönetim Kullanıcılar\'da etkinleştirince açılır; kişi e-postayla haber alır. Yeni kaydın rolü Üye; e-posta doğrulaması her kayıtta istenir.',
                null, null, '', [Registration::CLOSED => 'Kapalı', Registration::OPEN => 'Açık', Registration::APPROVAL => 'Onaylı']),
            new SettingDefinition(PublicProfile::SHOW_CONTENT, 'bool', true, 'Profilde kişinin kayıtları', self::GROUP,
                'Herkese açık profilde kişinin sitede yayında olan kayıtları (kişinin girebildiği içerik türleri) görünür.'),
            new SettingDefinition(MemberEntry::REVIEW, 'bool', true, 'Üye kayıtları onaydan geçsin', self::GROUP,
                'Üyenin eklediği ya da düzenlediği kayıt (ilan, gönderi) içerik yetkisi olan biri onaylayınca yayına girer. Kapalıysa doğrudan yayına girer (türün kendi kuralı önce gelir).'),
            new SettingDefinition(MemberEntry::MEDIA_LIMIT, 'int', 100, 'Üye başına görsel', self::GROUP,
                'Kendi kayıtlarını giren bir kişinin yükleyebileceği en çok görsel sayısı (her biri en çok 10 MB).', 0, 5000, 'görsel'),
        ];
    }

    public function boot(): void
    {
        // Herkese açık profil (sitenin `/uye/<ad>/` sayfası; kabuk derlemede, veri burada).
        PageData::provide(PublicProfile::ROUTE, static fn (string $locale, string $slug) => PublicProfile::page($slug, $locale));
    }

    public function loginMethods(): array
    {
        return [
            new LoginMethod(self::PASSWORD, 'Şifre', 'key', 'form', order: 10),
            new LoginMethod(self::PASSKEY, 'Geçiş anahtarı', 'fingerprint', 'passkey', strong: true, order: 20),
        ];
    }
}
