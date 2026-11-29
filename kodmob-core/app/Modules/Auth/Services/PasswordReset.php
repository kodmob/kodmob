<?php

namespace App\Modules\Auth\Services;

use App\Core\Events\Event;
use App\Core\Events\EventBus;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Mail\SendMail;
use App\Core\Mail\SiteMail;
use App\Core\Security\OneTimeCode;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsSettings;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\UserAgent;
use App\Modules\Auth\Models\User;
use App\Modules\Security\SecurityLog;
use App\Modules\Site\SiteProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Panelde şifremi unuttum (docs/done-giris-kurtarma-raporu.md). Üç yol:
 *
 *   bağlantı      e-postaya tek kullanımlık bağlantı (30 dk): /panel/?sifirla=<anahtar>
 *   sms           telefonu kayıtlıysa 6 haneli kod (10 dk; SMS aracı açık ve sağlayıcı ayarlıysa)
 *   doğrulayıcı   iki adımlı doğrulaması açık kişide uygulamanın kodu ya da yedek kod (telefona sahip olmak SMS'le
 *                 eşdeğer; yedek kod harcanır)
 *
 * İstek her zaman aynı yanıtı alır (kullanıcının varlığı, e-postası ya da telefonu söylenmez). Anahtar ve kod yalnızca
 * özetiyle saklanır (`user_tokens`), tek kullanımlıktır; SMS ve doğrulayıcıda yanlış denemeler sayılır. Şifre
 * değişince bütün oturumlar kapanır, kişiye e-posta gider, güvenlik günlüğüne ve işlem geçmişine yazılır. Sıfırlama
 * oturum açmaz: kişi yeni şifresiyle (iki adımlı doğrulaması varsa onunla da) girer.
 */
final class PasswordReset
{
    public const LINK_MINUTES = 30;

    public const SMS_MINUTES = 10;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 3;

    /** Sitede hangi yollar açık (kişiye özgü değil; giriş ekranı seçenekleri buna göre gösterir). */
    public static function channels(): array
    {
        return ['email' => true, 'sms' => self::smsAvailable(), 'link_minutes' => self::LINK_MINUTES, 'sms_minutes' => self::SMS_MINUTES];
    }

    /** SMS sağlayıcısı ayarlı mı (çekirdeğin SMS ayarı; Sistem Ayarları › SMS). */
    public static function smsAvailable(): bool
    {
        try {
            return SmsSettings::enabled();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Kullanıcı adı ya da e-posta: kayıtlıysa e-postasına bağlantı, telefonu varsa ve SMS açıksa kod. Hiçbir durumda
     * kişinin varlığı yanıtta görünmez; çok sık istek kişi başına sınırlanır (sessizce).
     */
    public static function request(string $login, Request $request): void
    {
        $user = self::find($login);
        if (! $user) {
            return;
        }
        if (! OneTimeCode::allowSend(['km-pw-reset|'.$user->id], self::SENDS_PER_HOUR)) {
            return;
        }
        $name = (string) ($user->display_name ?: $user->username);
        if ((string) $user->email !== '') {
            $token = self::issue((int) $user->id, 'reset', '+'.self::LINK_MINUTES.' minutes');
            $url = rtrim((string) config('app.url'), '/').PanelUrl::to('overview').'?sifirla='.$token;
            try {
                SendMail::to((string) $user->email, new SiteMail('Panel şifrenizi yenileyin', [
                    'Merhaba '.$name.',',
                    'Panel şifrenizi yenilemek için aşağıdaki düğmeyi kullanın. Bağlantı '.self::LINK_MINUTES.' dakika geçerlidir ve bir kez kullanılır.',
                    'İsteyen: '.UserAgent::describe((string) $request->userAgent()).' · IP '.$request->ip().'. Siz istemediyseniz bu e-postayı yok sayın; şifreniz değişmez.',
                ], [], ['label' => 'Yeni şifre belirle', 'url' => $url]), 'auth.password_reset');
            } catch (Throwable) {
                // e-posta gönderilemedi (yerelde ya da ayarsız): SMS ve doğrulayıcı yolu açık kalır
            }
        }
        if ((string) $user->phone !== '' && self::smsAvailable()) {
            $code = OneTimeCode::digits();
            self::store((int) $user->id, 'sms', self::smsHash((int) $user->id, $code), '+'.self::SMS_MINUTES.' minutes');
            try {
                Sms::send([['to' => (string) $user->phone, 'name' => $name]], sprintf('%s panel şifre yenileme kodunuz: %s. %d dakika geçerlidir, kimseyle paylaşmayın.', SiteProfile::name(), $code, self::SMS_MINUTES), 'auth.password_reset');
            } catch (Throwable) {
                // SMS gönderilemedi: e-posta ve doğrulayıcı yolu açık kalır
            }
        }
    }

    /** E-postadaki bağlantıyla yeni şifre. */
    public static function withLink(string $token, string $password, Request $request): User
    {
        $row = DB::table('user_tokens')->where('purpose', 'reset')->where('token_hash', OneTimeCode::hash($token))->where('expires_at', '>', Clock::now())->first();
        $user = $row ? User::query()->find($row->user_id) : null;
        if (! $user || ! $user->canAccessPanel()) {
            throw ValidationException::field('token', 'Bağlantı geçersiz ya da süresi dolmuş. Giriş ekranından yeniden isteyin.');
        }
        PasswordPolicy::assert($password, (string) $user->username);

        return self::change($user, $password, 'e-posta bağlantısı', $request);
    }

    /** SMS koduyla yeni şifre (kullanıcı adı ya da e-posta + kod). */
    public static function withSms(string $login, string $code, string $password, Request $request): User
    {
        $user = self::find($login);
        $code = OneTimeCode::clean($code);
        $row = $user ? DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', 'sms')->where('expires_at', '>', Clock::now())->first() : null;
        if (! $user || ! $row) {
            throw new DomainException('km_reset_code_invalid', 'Kod hatalı ya da süresi geçmiş. Yeniden kod isteyin.', 422);
        }
        if (! hash_equals((string) $row->token_hash, self::smsHash((int) $user->id, $code))) {
            self::wrong((int) $row->id, (int) $row->attempts);
            throw new DomainException('km_reset_code_invalid', 'Kod hatalı ya da süresi geçmiş. Yeniden kod isteyin.', 422);
        }
        PasswordPolicy::assert($password, (string) $user->username);

        return self::change($user, $password, 'SMS kodu', $request);
    }

    /** Doğrulayıcı uygulamanın kodu ya da yedek kodla yeni şifre (yalnızca iki adımlı doğrulaması açık kişide). */
    public static function withAuthenticator(string $login, string $code, string $password, Request $request, LoginThrottle $throttle): User
    {
        $throttle->ensureNotLocked($login, $request);
        $user = self::find($login);
        // Şifre kuralı koddan önce: kural hatası yedek kodu harcamasın.
        if ($user && TwoFactor::enabled($user)) {
            PasswordPolicy::assert($password, (string) $user->username);
        }
        $method = $user && TwoFactor::enabled($user) ? TwoFactor::check($user, $code) : null;
        if (! $user || $method === null) {
            $throttle->failed($login, $request, 'Şifre yenilemede doğrulayıcı kodu hatalı');
            throw new DomainException('km_reset_code_invalid', 'Kod hatalı ya da süresi geçmiş. Hesabınızda iki adımlı doğrulama açık olmalı.', 422);
        }
        $throttle->clear($login, $request);

        return self::change($user, $password, $method === 'recovery' ? 'yedek kod (kalan '.TwoFactor::remainingRecoveryCodes($user).')' : 'doğrulayıcı uygulama', $request);
    }

    // ---------------------------------------------------------------- iç

    private static function find(string $login): ?User
    {
        $login = mb_strtolower(trim($login));
        if ($login === '') {
            return null;
        }
        $user = User::query()->where('username', $login)->orWhere('email', $login)->first();

        return $user && $user->canAccessPanel() ? $user : null;
    }

    /** Şifre değişir; bekleyen anahtar / kodlar silinir, oturumlar kapanır, kişiye e-posta, kayıtlar. */
    private static function change(User $user, string $password, string $via, Request $request): User
    {
        $user->password = $password;
        $user->password_changed_at = Clock::now();
        $user->save();
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', ['reset', 'sms'])->delete();
        $ended = Sessions::endAll((int) $user->id);
        SecurityLog::record(SecurityLog::PASSWORD_RESET, $request, 'Yöntem: '.$via.' · kapatılan oturum: '.$ended, (string) $user->username, (int) $user->id);
        (new EventBus)->publish(new Event('auth.password_reset', 'user', (int) $user->id, ['via' => $via, 'device' => UserAgent::describe((string) $request->userAgent())], [], (int) $user->id, null, null, (string) $user->display_name));
        if ((string) $user->email !== '') {
            try {
                SendMail::to((string) $user->email, new SiteMail('Panel şifreniz değiştirildi', [
                    'Merhaba '.($user->display_name ?: $user->username).',',
                    'Panel şifreniz '.$via.' ile yenilendi ve açık oturumlarınız kapatıldı.',
                    'Bunu siz yapmadıysanız hemen yöneticinize haber verin.',
                ]), 'auth.password_reset');
            } catch (Throwable) {
            }
        }

        return $user;
    }

    /** Rastgele anahtar (URL'de güvenli), özetiyle saklanır; düz hali yalnızca e-postaya gider. */
    private static function issue(int $userId, string $purpose, string $ttl): string
    {
        $token = OneTimeCode::token();
        self::store($userId, $purpose, OneTimeCode::hash($token), $ttl);

        return $token;
    }

    /** Kişinin o amaçtaki önceki anahtarı / kodu silinir (son gönderilen geçerli); süresi geçenler temizlenir. */
    private static function store(int $userId, string $purpose, string $hash, string $ttl): void
    {
        DB::table('user_tokens')->where('user_id', $userId)->where('purpose', $purpose)->delete();
        DB::table('user_tokens')->where('expires_at', '<', Clock::now())->delete();
        DB::table('user_tokens')->insert(['user_id' => $userId, 'purpose' => $purpose, 'token_hash' => $hash, 'attempts' => 0, 'created_at' => Clock::now(), 'expires_at' => Clock::later($ttl)]);
    }

    /** SMS kodunun özeti kişiye bağlı (6 hane tek başına tahmin edilebilir; özet tablosundan geri çözülmesin). */
    private static function smsHash(int $userId, string $code): string
    {
        return OneTimeCode::bound($code, $userId);
    }

    private static function wrong(int $id, int $attempts): void
    {
        if ($attempts + 1 >= self::TRIES) {
            DB::table('user_tokens')->where('id', $id)->delete();
        } else {
            DB::table('user_tokens')->where('id', $id)->update(['attempts' => $attempts + 1]);
        }
    }
}
