<?php

namespace App\Modules\Account;

use App\Core\Activity\LogActivity;
use App\Core\Content\Languages;
use App\Core\Content\MediaPayload;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Auth\Services\TwoFactor;
use App\Modules\Content\MemberEntry;
use App\Modules\I18n\ContentTranslator;
use App\Modules\Security\RequireTwoFactor;
use App\Modules\Seo\Seo;

/**
 * Kişinin kendi hesabı (6.0, Hesabım; `GET /auth/me` ve hesabın uçlarının yanıtı): herkese aynı biçim. Yönetimin açılış
 * verisi ayrı (`GET /me`: modüller, menü, sürüm, modül uyarıları; yalnızca yönetime girebilene). Dil kaydı, SEO
 * durumu ve çevirici ikisinde de: içerik görünümleri iki yüzeyde aynı alanı okur (K75).
 */
final class AccountView
{
    /** @return array<string,mixed> */
    public static function of(User $user): array
    {
        $avatar = $user->avatar_id ? MediaPayload::image((int) $user->avatar_id, 'thumbnail') : null;
        $twoFactor = TwoFactor::enabled($user);

        return [
            'id' => (int) $user->id,
            'username' => (string) $user->username,
            'name' => (string) $user->display_name,
            'email' => (string) $user->email,
            'email_verified' => $user->email_verified_at !== null,
            // Doğrulanmayı bekleyen yeni adres (K54); kod girilene dek asıl adres `email`.
            'email_pending' => $user->pending_email ?: null,
            'phone' => (string) $user->phone,
            'phone_verified' => $user->phone_verified_at !== null,
            // SMS ile doğrulanmayı bekleyen yeni numara (K57); `sms`: sitede SMS ile doğrulama var mı.
            'phone_pending' => $user->pending_phone ?: null,
            'sms' => PhoneChange::available(),
            'avatar' => $avatar['src'] ?? null,
            'role' => ['slug' => (string) $user->role, 'label' => Roles::shownLabel((string) $user->role)],
            'can_manage' => $user->canAccessPanel(),
            // İşlemleri yazılıyor mu (personel; K88): app'in İşlemlerim'i yalnızca ona (K89).
            'activity' => LogActivity::records($user),
            // Hesabını kendisi silebilir mi (K58): yönetime giremeyen kişi.
            'can_delete' => ! $user->canAccessPanel(),
            'next' => LoginChain::next($user),
            // Şifresi olmayan kişi (telefonla ya da dış hesapla gelen): şifre değiştirme yerine şifre belirleme (3f4 / 3g).
            'has_password' => (string) $user->getAuthPassword() !== '',
            'password_changed_at' => Clock::local($user->getRawOriginal('password_changed_at')),
            'password_min' => PasswordPolicy::minLength(),
            'two_factor' => ['enabled' => $twoFactor, 'recovery_left' => $twoFactor ? TwoFactor::remainingRecoveryCodes($user) : 0, 'required' => RequireTwoFactor::pending($user)],
            // Yetkilerim (Hesabım; K55): rolün verdiği işlemler, okunur adlarıyla, gruplu.
            'capability_groups' => Capability::grouped($user->capabilities()),
            // Yetki adları: app'te paketin sayfasının koşulu (`can`; K63) ve içerik türlerinin menüsü (4b).
            'capabilities' => $user->capabilities(),
            // Paketlerin app sayfalarının kişiye göre koşulu (5c, K97): anahtar → görünür mü; kaydı olmayan sayfa `can`'la.
            'app_pages' => (object) AppPageGates::for($user),
            // İçerik görünümleri (liste, kayıt düzenleyicisi; K75): yönetimin `/me`'siyle aynı adlarla.
            'languages' => Languages::forPanel(),
            'seo' => Seo::state(),
            'translator' => ContentTranslator::available(),
            // Kişinin kısa formla girdiği türler (K69; app'te Kayıtlarım, 4b2): türün yetkisi yok, tür üye girişine açık.
            'entry_types' => array_keys(MemberEntry::types($user)),
        ];
    }
}
