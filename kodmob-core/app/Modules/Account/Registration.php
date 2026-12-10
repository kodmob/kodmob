<?php

namespace App\Modules\Account;

use App\Core\Content\Locales;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\Translatable;
use App\Core\Http\UiLanguage;
use App\Core\Mail\SendMail;
use App\Core\Mail\SiteMail;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use App\Core\Settings\SettingsService;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Notifications\NotificationService;
use App\Modules\Users\Usernames;
use Throwable;

/**
 * Kayıt (6.0, K9): site başına ayar `account.registration` — kapalı (hesapları yönetim açar), açık, onaylı (kayıt
 * yönetimin onayıyla etkin olur; Kullanıcılar › Etkinleştir). Yeni kaydın rolü Üye. Kayıtta tuzak alan ve süre denetimi
 * (bot), onay kutusu, şifre kuralı; e-postaya doğrulama gider (EmailVerification). Açık kayıtta kişi hemen girer
 * (girişin sonraki adımı doğrulama, K49); onaylıda yönetime bildirim gider, kişi onaylanınca e-posta alır.
 */
final class Registration
{
    public const SETTING = 'account.registration';

    public const CLOSED = 'closed';

    public const OPEN = 'open';

    public const APPROVAL = 'approval';

    /** Formun en kısa doldurulma süresi (ms); daha hızlısı bot sayılır. */
    private const MIN_FILL_MS = 3000;

    public static function mode(): string
    {
        $mode = SettingsService::instance()->string(self::SETTING);

        return in_array($mode, [self::OPEN, self::APPROVAL], true) ? $mode : self::CLOSED;
    }

    /** @param  array<string,mixed>  $input  name, email, password, consent, locale?, website (tuzak), fill_ms (formun doldurulma süresi) */
    public static function register(array $input): User
    {
        $mode = self::mode();
        if ($mode === self::CLOSED) {
            throw new DomainException('km_registration_closed', 'Bu sitede kayıt kapalı.', 403);
        }
        // Süreyi istemci ölçer (iki saat karşılaştırılmaz: saati ileri olan kişi reddedilmesin); gelmezse denetim yok.
        $fill = $input['fill_ms'] ?? null;
        if (trim((string) ($input['website'] ?? '')) !== '' || ($fill !== null && (int) $fill < self::MIN_FILL_MS)) {
            throw new DomainException('km_registration_rejected', 'Kayıt alınamadı. Sayfayı yenileyip tekrar deneyin.', 422);
        }
        $name = mb_substr(Text::field((string) ($input['name'] ?? '')), 0, 120);
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Adınızı yazın.';
        }
        if (! Text::isEmail($email)) {
            $errors['email'] = 'Geçerli bir e-posta adresi yazın.';
        } elseif (User::query()->where('email', $email)->exists()) {
            $errors['email'] = 'Bu e-postayla zaten hesap var. Giriş yapın ya da şifrenizi yenileyin.';
        }
        if (empty($input['consent'])) {
            $errors['consent'] = 'Üye olmak için onay kutusunu işaretleyin.';
        }
        if (! isset($errors['email'])) {
            try {
                PasswordPolicy::assert($password, $email);
            } catch (ValidationException $e) {
                $errors += (array) ($e->details()['fields'] ?? []);
            }
        }
        if ($errors) {
            throw ValidationException::fields($errors);
        }
        $user = User::query()->create([
            'username' => Usernames::free('', $name, $email),
            'display_name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => Roles::MEMBER,
            'status' => $mode === self::APPROVAL ? User::PENDING : User::ACTIVE,
            'consent_at' => Clock::now(),
            'locale' => Locales::normalize((string) ($input['locale'] ?? '')),
        ]);
        EmailVerification::send($user);
        if ($mode === self::APPROVAL) {
            self::notifyPending($user);
        }

        return $user;
    }

    /** Onaylı kayıtta yönetime bildirim (kayıt formu ve dış hesapla gelen; ExternalLogin). */
    public static function notifyPending(User $user): void
    {
        $email = (string) $user->email;
        NotificationService::notifyCapable(Capability::MANAGE_USERS, 'account.pending', Translatable::of('Yeni kayıt onay bekliyor'),
            $email !== ''
                ? Translatable::of('{name} ({email}) üye olmak istiyor. Kullanıcılar\'dan etkinleştirerek onaylayın.', ['name' => (string) $user->display_name, 'email' => $email])
                : Translatable::of('{name} üye olmak istiyor. Kullanıcılar\'dan etkinleştirerek onaylayın.', ['name' => (string) $user->display_name]),
            PanelUrl::to('users'), 'warning', ['user_id' => (int) $user->id]);
    }

    /** Onaylı kayıtta yönetim kişiyi etkinleştirdi: kişiye e-posta (Users\UserService::activate). */
    public static function approved(User $user): void
    {
        if ((string) $user->email === '') {
            return;
        }
        $name = (string) ($user->display_name ?: $user->username);
        try {
            $lang = UiLanguage::of($user);
            SendMail::to((string) $user->email, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('Hesabınız onaylandı'), [
                MessageCatalog::format('Merhaba {name},', ['name' => $name]),
                MessageCatalog::text('Kaydınız onaylandı; artık giriş yapabilirsiniz.'),
            ], [], ['label' => MessageCatalog::text('Siteye git'), 'url' => rtrim((string) config('app.url'), '/').'/'], mailLocale: $lang)), 'account.approved');
        } catch (Throwable) {
            // e-posta gönderilemedi: kişi yine de girebilir
        }
    }
}
