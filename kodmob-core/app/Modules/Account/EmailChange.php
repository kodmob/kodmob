<?php

namespace App\Modules\Account;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Mail\SendMail;
use App\Core\Mail\SiteMail;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use App\Core\Support\Text;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kişinin kendi e-posta değişikliği (6.0, K54): yeni adres `pending_email`'de bekler, ona 6 haneli kod gider; kod
 * girilince asıl adres olur (doğrulanmış), eski adrese "e-postanız değişti" bilgisi gider, eski adrese gönderilmiş
 * şifre sıfırlama ve doğrulama bağlantıları düşer. O zamana dek giriş ve şifre sıfırlama eski adresle: yanlış yazılan
 * adres hesabı kilitlemez. Kod kişiye ve yeni adrese bağlı özetlenir, 5 yanlış denemede düşer; gönderim saatte 3.
 * Yönetimin Kullanıcılar ekranında yönetici başkasının adresini doğrudan değiştirir (bu akış kişinin kendisi için).
 */
final class EmailChange
{
    public const CODE_MINUTES = 60;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 3;

    private const PURPOSE = 'email';

    /**
     * Yeni adresi bekletir ve kodu gönderir. Bugünkü ya da zaten bekleyen adres bir şey değiştirmez (form adı
     * kaydederken adresi de gönderir); vazgeçmek `cancel()`.
     */
    public static function start(User $user, string $email): void
    {
        $email = Text::email($email);
        if ($email === '') {
            throw ValidationException::field('email', 'Geçerli bir e-posta adresi yazın.');
        }
        if ($email === mb_strtolower((string) $user->email) || $email === (string) $user->pending_email) {
            return;
        }
        if (self::taken($user, $email)) {
            throw ValidationException::field('email', 'Bu e-posta başka bir kullanıcıda kayıtlı.');
        }
        self::send($user, $email);
        $user->pending_email = $email;
        $user->save();
    }

    /** Bekleyen adrese kodu yeniden gönderir. */
    public static function resend(User $user): void
    {
        $email = (string) $user->pending_email;
        if ($email === '') {
            throw ValidationException::field('code', 'Bekleyen bir e-posta değişikliği yok.');
        }
        self::send($user, $email);
    }

    /** Yeni adrese gelen kod: doğruysa adres değişir. Eski adres (varsa) döner. */
    public static function confirm(User $user, string $code): string
    {
        $email = (string) $user->pending_email;
        $row = $email !== '' ? DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->where('expires_at', '>', Clock::now())->first() : null;
        $code = OneTimeCode::clean($code);
        if (! $row || (int) $row->attempts >= self::TRIES || $code === '' || ! hash_equals((string) $row->token_hash, self::hash($user, $email, $code))) {
            if ($row) {
                DB::table('user_tokens')->where('id', $row->id)->increment('attempts');
            }
            throw ValidationException::field('code', 'Kod hatalı ya da süresi dolmuş. Yeni kod isteyin.');
        }
        // Kod giderken boş olan adresi bu arada başkası almış olabilir.
        if (self::taken($user, $email)) {
            self::cancel($user);
            throw ValidationException::field('email', 'Bu e-posta başka bir kullanıcıda kayıtlı.');
        }
        $old = (string) $user->email;
        $user->email = $email;
        $user->email_verified_at = Clock::now();
        $user->pending_email = null;
        $user->save();
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', [self::PURPOSE, 'verify', 'verify-link', 'reset'])->delete();
        if ($old !== '') {
            self::notifyOld($user, $old, $email);
        }

        return $old;
    }

    /** Bekleyen değişiklikten vazgeçer. */
    public static function cancel(User $user): void
    {
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->delete();
        if ($user->pending_email !== null) {
            $user->pending_email = null;
            $user->save();
        }
    }

    private static function taken(User $user, string $email): bool
    {
        return User::query()->where('email', $email)->where('id', '<>', $user->id)->exists();
    }

    private static function send(User $user, string $email): void
    {
        if (! OneTimeCode::allowSend(['km-email|'.$user->id], self::SENDS_PER_HOUR)) {
            throw ValidationException::field('email', 'Kısa sürede çok kod istendi. Biraz sonra yeniden deneyin.');
        }
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->delete();
        $code = OneTimeCode::digits();
        DB::table('user_tokens')->insert([
            'user_id' => $user->id, 'purpose' => self::PURPOSE, 'token_hash' => self::hash($user, $email, $code),
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::CODE_MINUTES.' minutes'),
        ]);
        $name = (string) ($user->display_name ?: $user->username);
        try {
            $lang = UiLanguage::of($user);
            SendMail::to($email, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('E-posta adresinizi doğrulayın'), [
                MessageCatalog::format('Merhaba {name},', ['name' => $name]),
                MessageCatalog::format('Hesabınızın e-posta adresini bu adresle değiştirmek için doğrulama kodunuz: {code} ({count} dakika geçerlidir).', ['code' => $code, 'count' => self::CODE_MINUTES]),
                MessageCatalog::text('Bu isteği siz yapmadıysanız e-postayı yok sayın.'),
            ], mailLocale: $lang)), 'account.email_change');
        } catch (Throwable) {
            // e-posta gönderilemedi (yerelde ya da ayarsız): kişi yeniden isteyebilir
        }
    }

    private static function notifyOld(User $user, string $old, string $new): void
    {
        $name = (string) ($user->display_name ?: $user->username);
        try {
            $lang = UiLanguage::of($user);
            SendMail::to($old, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('E-posta adresiniz değişti'), [
                MessageCatalog::format('Merhaba {name},', ['name' => $name]),
                MessageCatalog::format('Hesabınızın e-posta adresi {email} olarak değiştirildi.', ['email' => $new]),
                MessageCatalog::text('Bunu siz yapmadıysanız hemen şifrenizi yenileyin ve site yöneticisine haber verin.'),
            ], mailLocale: $lang)), 'account.email_changed');
        } catch (Throwable) {
            // bilgi e-postası gitmezse değişiklik yine geçerli
        }
    }

    private static function hash(User $user, string $email, string $code): string
    {
        return OneTimeCode::bound($code, self::PURPOSE, (int) $user->id, $email);
    }
}
