<?php

namespace App\Modules\Auth\Services;

use App\Core\Events\Event;
use App\Core\Events\EventBus;
use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Mail\SendMail;
use App\Core\Mail\SiteMail;
use App\Core\Security\OneTimeCode;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsSettings;
use App\Core\Support\Clock;
use App\Core\Support\PanelUrl;
use App\Core\Support\SiteManifest;
use App\Core\Support\UserAgent;
use App\Modules\Auth\Models\User;
use App\Modules\Security\SecurityLog;
use App\Modules\Site\SiteProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Şifremi unuttum (docs/done-giris-kurtarma-raporu.md; 6.0: herkes, sitenin giriş sayfalarından). Üç yol:
 *
 *   bağlantı      e-postaya tek kullanımlık bağlantı (30 dk): sitenin yeni şifre sayfası (`/sifre-yenile/?token=`,
 *                 kişinin dilinde; derleme yoksa yönetimin `?sifirla=`'sı)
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
            $url = rtrim((string) config('app.url'), '/').self::linkPath($user, $token);
            try {
                // E-posta ve SMS kişinin panel dilinde (6.0, K41).
                $lang = UiLanguage::of($user);
                SendMail::to((string) $user->email, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('Şifrenizi yenileyin'), [
                    MessageCatalog::format('Merhaba {name},', ['name' => $name]),
                    MessageCatalog::format('Şifrenizi yenilemek için aşağıdaki düğmeyi kullanın. Bağlantı {count} dakika geçerlidir ve bir kez kullanılır.', ['count' => self::LINK_MINUTES]),
                    MessageCatalog::format('İsteyen: {device} · IP {ip}. Siz istemediyseniz bu e-postayı yok sayın; şifreniz değişmez.', ['device' => UserAgent::describe((string) $request->userAgent()), 'ip' => (string) $request->ip()]),
                ], [], ['label' => MessageCatalog::text('Yeni şifre belirle'), 'url' => $url], mailLocale: $lang)), 'auth.password_reset');
            } catch (Throwable) {
                // e-posta gönderilemedi (yerelde ya da ayarsız): SMS ve doğrulayıcı yolu açık kalır
            }
        }
        if ((string) $user->phone !== '' && self::smsAvailable()) {
            $code = OneTimeCode::digits();
            self::store((int) $user->id, 'sms', self::smsHash((int) $user->id, $code), '+'.self::SMS_MINUTES.' minutes');
            try {
                Sms::send([['to' => (string) $user->phone, 'name' => $name]], MessageCatalog::format('{site} şifre yenileme kodunuz: {code}. {count} dakika geçerlidir, kimseyle paylaşmayın.', [
                    'site' => SiteProfile::name(), 'code' => $code, 'count' => self::SMS_MINUTES,
                ], UiLanguage::of($user)), 'auth.password_reset');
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
        if (! $user || ! $user->isActive()) {
            throw ValidationException::field('token', 'Bağlantı geçersiz ya da süresi dolmuş. Giriş ekranından yeniden isteyin.');
        }
        PasswordPolicy::assert($password, (string) $user->username);

        return self::change($user, $password, static fn (string $lang) => MessageCatalog::text('e-posta bağlantısı', $lang), $request);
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

        return self::change($user, $password, static fn (string $lang) => MessageCatalog::text('SMS kodu', $lang), $request);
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

        $left = TwoFactor::remainingRecoveryCodes($user);

        return self::change($user, $password, static fn (string $lang) => $method === 'recovery'
            ? MessageCatalog::format('yedek kod (kalan {count})', ['count' => $left], $lang)
            : MessageCatalog::text('doğrulayıcı uygulama', $lang), $request);
    }

    // ---------------------------------------------------------------- iç

    private static function find(string $login): ?User
    {
        $login = mb_strtolower(trim($login));
        if ($login === '') {
            return null;
        }
        $user = User::query()->where('username', $login)->orWhere('email', $login)->first();

        return $user && $user->isActive() ? $user : null;
    }

    /**
     * Şifre değişir; bekleyen anahtar / kodlar silinir, oturumlar kapanır, kişiye e-posta, kayıtlar. `$via`: yöntemin
     * adı verilen dilde (kayıtlara Türkçesi, e-postaya kişinin dilindeki).
     *
     * @param  \Closure(string): string  $via
     */
    private static function change(User $user, string $password, \Closure $via, Request $request): User
    {
        $how = $via('tr');
        $user->password = $password;
        $user->password_changed_at = Clock::now();
        $user->save();
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', ['reset', 'sms'])->delete();
        $ended = Sessions::endAll((int) $user->id);
        SecurityLog::record(SecurityLog::PASSWORD_RESET, $request, 'Yöntem: '.$how.' · kapatılan oturum: '.$ended, (string) $user->username, (int) $user->id);
        (new EventBus)->publish(new Event('auth.password_reset', 'user', (int) $user->id, ['via' => $how, 'device' => UserAgent::describe((string) $request->userAgent())], [], (int) $user->id, null, null, (string) $user->display_name));
        if ((string) $user->email !== '') {
            try {
                $lang = UiLanguage::of($user);
                SendMail::to((string) $user->email, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('Şifreniz değiştirildi'), [
                    MessageCatalog::format('Merhaba {name},', ['name' => (string) ($user->display_name ?: $user->username)]),
                    MessageCatalog::format('Şifreniz {via} ile yenilendi ve açık oturumlarınız kapatıldı.', ['via' => $via($lang)]),
                    MessageCatalog::text('Bunu siz yapmadıysanız hemen yöneticinize haber verin.'),
                ], mailLocale: $lang)), 'auth.password_reset');
            } catch (Throwable) {
            }
        }

        return $user;
    }

    /** Rastgele anahtar (URL'de güvenli), özetiyle saklanır; düz hali yalnızca e-postaya gider. */
    /**
     * E-postadaki bağlantının yolu: sitenin yeni şifre sayfası kişinin sitedeki dilinde (`users.locale`; yoksa varsayılan
     * dil). Derlemede giriş sayfaları yoksa (eski derleme) yönetimin `?sifirla=`'sı: yönetim onu bu sayfaya yönlendirir.
     */
    private static function linkPath(User $user, string $token): string
    {
        $page = SiteManifest::page('authReset', (string) ($user->locale ?? '') ?: null);

        return $page !== '' ? $page.'?token='.$token : PanelUrl::to('overview').'?sifirla='.$token;
    }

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
