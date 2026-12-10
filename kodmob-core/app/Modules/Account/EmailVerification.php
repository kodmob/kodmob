<?php

namespace App\Modules\Account;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Mail\SendMail;
use App\Core\Mail\SiteMail;
use App\Core\Security\OneTimeCode;
use App\Core\Support\Clock;
use App\Modules\Auth\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * E-posta doğrulama (6.0, K49): kayıtta ve istenince kişiye 6 haneli kod ve bağlantı gider; ikisinden biri yeter. Kod
 * kişiye ve adrese bağlı özetlenir (adres değişince eski kod geçmez), 5 yanlış denemede düşer; gönderim saatte 3.
 * Doğrulanmamış e-posta dış hesapla (Google, Apple) birleşmeye sayılmaz (G4).
 */
final class EmailVerification
{
    public const CODE_MINUTES = 60;

    public const LINK_HOURS = 24;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 3;

    /** Kod ve bağlantıyı gönderir. false: e-posta yok, zaten doğrulanmış ya da saatlik sınır dolu. */
    public static function send(User $user): bool
    {
        $email = (string) $user->email;
        if ($email === '' || $user->email_verified_at !== null || ! OneTimeCode::allowSend(['km-verify|'.$user->id], self::SENDS_PER_HOUR)) {
            return false;
        }
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', ['verify', 'verify-link'])->delete();
        $code = OneTimeCode::digits();
        $token = OneTimeCode::token();
        DB::table('user_tokens')->insert([
            ['user_id' => $user->id, 'purpose' => 'verify', 'token_hash' => self::codeHash($user, $code), 'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::CODE_MINUTES.' minutes')],
            ['user_id' => $user->id, 'purpose' => 'verify-link', 'token_hash' => OneTimeCode::hash($token), 'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::LINK_HOURS.' hours')],
        ]);
        $url = rtrim((string) config('app.url'), '/').'/api/v1/auth/verify?token='.$token;
        $name = (string) ($user->display_name ?: $user->username);
        try {
            $lang = UiLanguage::of($user);
            SendMail::to($email, UiLanguage::using($lang, static fn () => new SiteMail(MessageCatalog::text('E-posta adresinizi doğrulayın'), [
                MessageCatalog::format('Merhaba {name},', ['name' => $name]),
                MessageCatalog::format('Doğrulama kodunuz: {code}. Kodu girişteki ekrana yazın ({count} dakika geçerlidir) ya da aşağıdaki düğmeyi kullanın.', ['code' => $code, 'count' => self::CODE_MINUTES]),
                MessageCatalog::text('Bu isteği siz yapmadıysanız e-postayı yok sayın.'),
            ], [], ['label' => MessageCatalog::text('E-postamı doğrula'), 'url' => $url], mailLocale: $lang)), 'account.verify');
        } catch (Throwable) {
            // e-posta gönderilemedi (yerelde ya da ayarsız): kişi yeniden isteyebilir
        }

        return true;
    }

    /** Girişteki ekrana yazılan kod. */
    public static function withCode(User $user, string $code): void
    {
        $row = DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', 'verify')->where('expires_at', '>', Clock::now())->first();
        $code = OneTimeCode::clean($code);
        if (! $row || (int) $row->attempts >= self::TRIES || $code === '' || ! hash_equals((string) $row->token_hash, self::codeHash($user, $code))) {
            if ($row) {
                DB::table('user_tokens')->where('id', $row->id)->increment('attempts');
            }
            throw ValidationException::field('code', 'Kod hatalı ya da süresi dolmuş. Yeni kod isteyin.');
        }
        self::verified($user);
    }

    /** E-postadaki bağlantı; geçerliyse kişi. */
    public static function withLink(string $token): ?User
    {
        $row = $token !== '' ? DB::table('user_tokens')->where('purpose', 'verify-link')->where('token_hash', OneTimeCode::hash($token))->where('expires_at', '>', Clock::now())->first() : null;
        $user = $row ? User::query()->find($row->user_id) : null;
        if ($user === null) {
            return null;
        }
        self::verified($user);

        return $user;
    }

    private static function verified(User $user): void
    {
        $user->email_verified_at = Clock::now();
        $user->save();
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', ['verify', 'verify-link'])->delete();
    }

    private static function codeHash(User $user, string $code): string
    {
        return OneTimeCode::bound($code, 'verify', (int) $user->id, mb_strtolower((string) $user->email));
    }
}
