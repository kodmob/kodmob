<?php

namespace App\Modules\Account;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Http\MessageCatalog;
use App\Core\Http\UiLanguage;
use App\Core\Security\OneTimeCode;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsSettings;
use App\Core\Support\Clock;
use App\Core\Support\Phone;
use App\Modules\Auth\Models\User;
use App\Modules\Site\SiteProfile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kişinin kendi telefonu (6.0, K57; Hesabım › Profil). SMS ile doğrulama sitede varsa (sağlayıcı ayarlı; Sistem
 * Ayarları › SMS) yeni numara `pending_phone`'da bekler, ona 6 haneli kod gider; kod girilince asıl numara olur ve doğrulanmış
 * sayılır (girişte kullanılır). Bugünkü doğrulanmamış numarayı doğrulamak da aynı yol (numara aynı yazılır). SMS yoksa
 * numara doğrudan, doğrulanmamış kaydedilir: girişte sayılmaz.
 *
 * Doğrulanmış telefon tekildir (iki kişi aynı numarayla giremez); tablo düzeyinde değil, burada denetlenir (3a).
 * E-postası olmayan kişide doğrulanmış numara tek giriş kimliğidir: kaldırılamaz (yenisi doğrulanarak değişir). Kod
 * kişiye ve numaraya bağlı özetlenir, 10 dakika, 5 yanlış denemede düşer; gönderim kişi ve numara başına saatte 3.
 */
final class PhoneChange
{
    public const CODE_MINUTES = 10;

    private const TRIES = 5;

    private const SENDS_PER_HOUR = 3;

    private const PURPOSE = 'phone';

    /** Sitede SMS ile doğrulama var mı. */
    public static function available(): bool
    {
        try {
            return SmsSettings::enabled();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Yeni numara: SMS varsa kod gider ve numara bekler; yoksa doğrudan (doğrulanmamış). Boş numara telefonu kaldırır.
     * Bugünkü doğrulanmış ya da zaten bekleyen numara bir şey değiştirmez.
     */
    public static function start(User $user, string $raw): void
    {
        $phone = Phone::e164($raw);
        if ($phone === null) {
            throw ValidationException::field('phone', 'Telefonu ülke koduyla yazın, ör. +90 532 000 00 00.');
        }
        if ($phone === '') {
            self::remove($user);

            return;
        }
        $current = (string) $user->phone;
        $verified = $user->phone_verified_at !== null;
        if (($phone === $current && ($verified || ! self::available())) || $phone === (string) $user->pending_phone) {
            return;
        }
        if (self::taken($user, $phone)) {
            throw ValidationException::field('phone', 'Bu telefon başka bir hesapta kayıtlı.');
        }
        if (! self::available()) {
            self::assertCanLeave($user);
            $user->phone = $phone;
            $user->phone_verified_at = null;
            $user->save();

            return;
        }
        self::send($user, $phone);
        $user->pending_phone = $phone;
        $user->save();
    }

    /** Bekleyen numaraya kodu yeniden gönderir (süresi içindeyse yedek sağlayıcıdan başlar). */
    public static function resend(User $user): void
    {
        $phone = (string) $user->pending_phone;
        if ($phone === '') {
            throw ValidationException::field('code', 'Bekleyen bir telefon değişikliği yok.');
        }
        self::send($user, $phone, again: true);
    }

    /** Numaraya gelen kod: doğruysa numara asıl ve doğrulanmış olur. Eski numara döner. */
    public static function confirm(User $user, string $code): string
    {
        $phone = (string) $user->pending_phone;
        $row = $phone !== '' ? DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->where('expires_at', '>', Clock::now())->first() : null;
        $code = OneTimeCode::clean($code);
        if (! $row || (int) $row->attempts >= self::TRIES || $code === '' || ! hash_equals((string) $row->token_hash, self::hash($user, $phone, $code))) {
            if ($row) {
                DB::table('user_tokens')->where('id', $row->id)->increment('attempts');
            }
            throw ValidationException::field('code', 'Kod hatalı ya da süresi dolmuş. Yeni kod isteyin.');
        }
        // Kod giderken boş olan numarayı bu arada başkası doğrulamış olabilir.
        if (self::taken($user, $phone)) {
            self::cancel($user);
            throw ValidationException::field('phone', 'Bu telefon başka bir hesapta kayıtlı.');
        }
        $old = (string) $user->phone;
        $user->phone = $phone;
        $user->phone_verified_at = Clock::now();
        $user->pending_phone = null;
        $user->save();
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', [self::PURPOSE, 'sms'])->delete();

        return $old;
    }

    /** Bekleyen değişiklikten vazgeçer. */
    public static function cancel(User $user): void
    {
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->delete();
        if ($user->pending_phone !== null) {
            $user->pending_phone = null;
            $user->save();
        }
    }

    /** Telefonu kaldırır (bekleyen değişiklik de düşer). */
    public static function remove(User $user): void
    {
        if ((string) $user->phone === '' && $user->pending_phone === null) {
            return;
        }
        self::assertCanLeave($user);
        DB::table('user_tokens')->where('user_id', $user->id)->whereIn('purpose', [self::PURPOSE, 'sms'])->delete();
        $user->phone = '';
        $user->phone_verified_at = null;
        $user->pending_phone = null;
        $user->save();
    }

    /** E-postası olmayan kişide doğrulanmış numara tek giriş kimliği: doğrulanmamış bir numarayla değiştirilemez. */
    private static function assertCanLeave(User $user): void
    {
        if ((string) $user->email === '' && $user->phone_verified_at !== null) {
            throw ValidationException::field('phone', 'Telefon numarası giriş kimliğiniz: önce e-posta ekleyin ya da yeni numarayı SMS ile doğrulayın.');
        }
    }

    private static function taken(User $user, string $phone): bool
    {
        return User::query()->where('phone', $phone)->whereNotNull('phone_verified_at')->where('id', '<>', $user->id)->exists();
    }

    private static function send(User $user, string $phone, bool $again = false): void
    {
        if (! self::available()) {
            throw new DomainException('km_account_sms_off', 'Bu sitede SMS ile doğrulama kapalı.', 409);
        }
        if (! OneTimeCode::allowSend(['km-phone|user:'.$user->id, 'km-phone|phone:'.$phone], self::SENDS_PER_HOUR)) {
            throw ValidationException::field('phone', 'Kısa sürede çok kod istendi. Biraz sonra yeniden deneyin.');
        }
        DB::table('user_tokens')->where('user_id', $user->id)->where('purpose', self::PURPOSE)->delete();
        $code = OneTimeCode::digits();
        DB::table('user_tokens')->insert([
            'user_id' => $user->id, 'purpose' => self::PURPOSE, 'token_hash' => self::hash($user, $phone, $code),
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::CODE_MINUTES.' minutes'),
        ]);
        $lang = UiLanguage::of($user);
        $text = UiLanguage::using($lang, static fn () => MessageCatalog::format('{site} doğrulama kodunuz: {code}. {count} dakika geçerlidir, kimseyle paylaşmayın.', [
            'site' => SiteProfile::name(), 'code' => $code, 'count' => self::CODE_MINUTES,
        ]));
        // Yeniden istenen kod yedek sağlayıcıdan başlar: birincil isteği kabul edip göndermemiş olabilir (SmsSettings zinciri).
        Sms::send([['to' => $phone, 'name' => (string) ($user->display_name ?: $user->username), 'id' => (int) $user->id]], $text, 'account.phone', fallbackFirst: $again);
    }

    private static function hash(User $user, string $phone, string $code): string
    {
        return OneTimeCode::bound($code, self::PURPOSE, (int) $user->id, $phone);
    }
}
