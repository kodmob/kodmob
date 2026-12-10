<?php

namespace App\Modules\Account;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\UiLanguage;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\UserPreferences;

/**
 * Hesabım › İletişim tercihleri (6.0, K60): duyuru ve bilgilendirme iletileri için e-posta ve SMS izni, iletilerin dili.
 * İzin `users.preferences` › `contact` ({email, sms}; yazılmamışsa açık: eski kayıtlarda ve taşınan üyelerde davranış
 * değişmesin), dil `users.locale` (UiLanguage::of önce onu okur). Güvenlik ve hesap iletileri (kod, şifre, yeni cihaz)
 * izinden bağımsız gider. Anlık bildirim cihaz başına, Bildirimler sayfasında.
 *
 * İzni soran: çatının "kişilere mesaj"ı (Users\MessageController), paketler (Bülten; 5. aşamada) `allows()` ile.
 */
final class ContactPreferences
{
    public const KEY = 'contact';

    public const CHANNELS = ['email', 'sms'];

    /**
     * @return array{email:bool,sms:bool,locale:string,languages:list<array{code:string,name:string}>}
     */
    public static function of(User $user): array
    {
        $saved = self::saved($user);

        return [
            'email' => $saved['email'],
            'sms' => $saved['sms'],
            'locale' => UiLanguage::installed((string) $user->locale) ? (string) $user->locale : '',
            'languages' => UiLanguage::choices(),
        ];
    }

    /** Kişi bu kanaldan duyuru ve bilgilendirme iletisi almak istiyor mu (kayıt ya da satır). */
    public static function allows(object $user, string $channel): bool
    {
        $raw = $user->preferences ?? null;
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $raw;
        $contact = is_array($data) && is_array($data[self::KEY] ?? null) ? $data[self::KEY] : [];

        return (bool) ($contact[$channel] ?? true);
    }

    /** @param array<string,mixed> $input email?, sms?, locale? */
    public static function save(User $user, array $input): void
    {
        $saved = self::saved($user);
        foreach (self::CHANNELS as $channel) {
            if (array_key_exists($channel, $input)) {
                $saved[$channel] = (bool) $input[$channel];
            }
        }
        if (array_key_exists('locale', $input)) {
            $locale = (string) $input['locale'];
            if ($locale !== '' && ! UiLanguage::installed($locale)) {
                throw ValidationException::field('locale', 'Geçersiz seçim.');
            }
            $user->locale = $locale;
            $user->save();
        }
        UserPreferences::set($user, self::KEY, $saved);
    }

    /** @return array{email:bool,sms:bool} */
    private static function saved(User $user): array
    {
        $contact = UserPreferences::get($user, self::KEY);
        $contact = is_array($contact) ? $contact : [];

        return ['email' => (bool) ($contact['email'] ?? true), 'sms' => (bool) ($contact['sms'] ?? true)];
    }
}
