<?php

namespace Kodmob\Members;

use App\Core\Exceptions\DomainException;
use App\Core\Exceptions\ValidationException;
use App\Core\Modules;
use App\Core\Security\OneTimeCode;
use App\Core\Sms\Sms;
use App\Core\Sms\SmsSettings;
use App\Core\Support\Clock;
use App\Modules\Auth\Services\PasswordPolicy;
use App\Modules\Site\SiteProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Telefonla doğrulama ve şifre yenileme (Faz 3.3; SMS aracı `sms` ayarlıysa). 6 haneli kod SMS ile gider, 10 dakika
 * geçerli; yalnızca özeti saklanır (`member_tokens`). Kötüye kullanıma karşı: üye / numara başına saatte 3 gönderim,
 * kod başına 5 deneme (sonra kod geçersiz). Doğrulanmış telefonla giriş de yapılır (Members::login).
 *
 * - `phone`: Hesabım'da yazılan numaranın doğrulanması (numara değişince doğrulama düşer: MemberProfile::save).
 * - `sms-reset`: şifremi unuttum, SMS ile (yalnızca doğrulanmış numaraya; numaranın kayıtlı olup olmadığı söylenmez).
 */
final class MemberPhone
{
    public const MINUTES = 10;

    private const SENDS_PER_HOUR = 3;

    private const TRIES = 5;

    /** Sitede SMS ile doğrulama var mı (araç açık ve sağlayıcı ayarlı). */
    public static function available(): bool
    {
        if (! Modules::enabled('sms')) {
            return false;
        }
        try {
            SmsSettings::gateway();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Üyenin telefonuna doğrulama kodu. */
    public static function sendCode(array $member): void
    {
        $row = DB::table('members')->where('id', $member['id'])->first();
        if ((string) ($row->phone ?? '') === '') {
            throw ValidationException::field('phone', 'Önce telefon numaranızı kaydedin.');
        }
        if ($row->phone_verified_at !== null) {
            throw ValidationException::field('phone', 'Telefonunuz zaten doğrulanmış.');
        }
        self::send((int) $row->id, (string) $row->phone, (string) $row->name, (string) $row->locale, 'phone');
    }

    public static function verify(array $member, string $code): void
    {
        $row = DB::table('members')->where('id', $member['id'])->first();
        if (! self::redeem((int) $row->id, (string) $row->phone, 'phone', $code)) {
            throw ValidationException::field('code', 'Kod hatalı ya da süresi dolmuş.');
        }
        DB::table('members')->where('id', $row->id)->update(['phone_verified_at' => Clock::now(), 'updated_at' => Clock::now()]);
    }

    /** Şifremi unuttum (SMS): numara doğrulanmış bir üyeninse kod gider; değilse sessizce hiçbir şey olmaz. */
    public static function forgot(string $phone): void
    {
        $row = self::verifiedMember($phone);
        if ($row) {
            self::send((int) $row->id, (string) $row->phone, (string) $row->name, (string) $row->locale, 'sms-reset');
        }
    }

    /** @return array<string,mixed> üye */
    public static function reset(string $phone, string $code, string $password): array
    {
        $row = self::verifiedMember($phone);
        if (! $row || ! self::redeem((int) $row->id, (string) $row->phone, 'sms-reset', $code)) {
            throw ValidationException::field('code', 'Kod hatalı ya da süresi dolmuş.');
        }
        PasswordPolicy::assert($password, (string) $row->email);
        DB::table('members')->where('id', $row->id)->update(['password' => Hash::make($password), 'updated_at' => Clock::now()]);
        // Bütün oturumlar kapanır (şifre ele geçmiş olabilir).
        DB::table('member_sessions')->where('member_id', $row->id)->delete();

        return Members::find((int) $row->id) ?? [];
    }

    /** Doğrulanmış numaranın etkin üyesi. */
    public static function verifiedMember(string $phone): ?object
    {
        $phone = MemberProfile::normalizePhone($phone);

        return $phone ? DB::table('members')->where('phone', $phone)->whereNotNull('phone_verified_at')->where('status', 'active')->first() : null;
    }

    private static function send(int $memberId, string $phone, string $name, string $locale, string $purpose): void
    {
        if (! self::available()) {
            throw new DomainException('km_member_sms_off', 'Bu sitede SMS ile doğrulama kapalı.', 409);
        }
        if (! OneTimeCode::allowSend(['km-member-sms|member:'.$memberId, 'km-member-sms|phone:'.$phone], self::SENDS_PER_HOUR)) {
            throw new DomainException('km_member_sms_rate', 'Çok sık kod istendi. Bir saat sonra yeniden deneyin.', 429);
        }
        $code = OneTimeCode::digits();
        DB::table('member_tokens')->where('member_id', $memberId)->where('purpose', $purpose)->delete();
        DB::table('member_tokens')->insert([
            'member_id' => $memberId, 'purpose' => $purpose, 'token_hash' => self::hash($memberId, $phone, $purpose, $code),
            'created_at' => Clock::now(), 'expires_at' => Clock::later('+'.self::MINUTES.' minutes'),
        ]);
        RateLimiter::clear(self::triesKey($memberId, $purpose));
        $site = SiteProfile::name();
        $text = $locale === 'en'
            ? sprintf('%s verification code: %s. Valid for %d minutes. Do not share it.', $site, $code, self::MINUTES)
            : sprintf('%s doğrulama kodunuz: %s. %d dakika geçerlidir, kimseyle paylaşmayın.', $site, $code, self::MINUTES);
        Sms::send([['to' => $phone, 'name' => $name]], $text, 'member.'.$purpose);
    }

    /** Kod doğruysa harcanır; yanlış denemeler sayılır, sınırda kod silinir. */
    private static function redeem(int $memberId, string $phone, string $purpose, string $code): bool
    {
        $key = self::triesKey($memberId, $purpose);
        $code = OneTimeCode::clean($code);
        $hash = self::hash($memberId, $phone, $purpose, $code);
        $found = $code !== '' && ! RateLimiter::tooManyAttempts($key, self::TRIES)
            && DB::table('member_tokens')->where('member_id', $memberId)->where('purpose', $purpose)->where('token_hash', $hash)->where('expires_at', '>', Clock::now())->exists();
        if (! $found) {
            RateLimiter::hit($key, self::MINUTES * 60);
            if (RateLimiter::tooManyAttempts($key, self::TRIES)) {
                DB::table('member_tokens')->where('member_id', $memberId)->where('purpose', $purpose)->delete();
            }

            return false;
        }
        DB::table('member_tokens')->where('member_id', $memberId)->where('purpose', $purpose)->delete();
        RateLimiter::clear($key);

        return true;
    }

    private static function triesKey(int $memberId, string $purpose): string
    {
        return 'km-member-code|'.$purpose.'|'.$memberId;
    }

    private static function hash(int $memberId, string $phone, string $purpose, string $code): string
    {
        return OneTimeCode::bound($code, $memberId, $phone, $purpose);
    }
}
