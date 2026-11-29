<?php

namespace App\Core\Security;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Tek kullanımlık anahtar ve kodların ortak parçaları (docs/cekirdek-yol-haritasi-raporu.md adım 1). Tabloyu kullanan
 * servis tutar (`user_tokens`, `member_tokens`, `handoff_tokens`); burada yalnızca üretme, özetleme ve sınır var:
 *
 *   token() / hex()   bağlantıya giden rastgele anahtar; saklanan `hash()` (sha256), düz hali yalnızca kişiye gider
 *   digits()          SMS'le giden sayı kodu; saklanan `bound()`: kişiye bağlı HMAC (6 hane tek başına tahmin
 *                     edilebilir, özet tablosu ele geçse de geri çözülmesin)
 *   allowSend()       gönderim sınırı (saatte n; kişi ve numara gibi birden çok anahtar birlikte)
 *
 * Deneme sınırı satırda (`attempts`) ya da RateLimiter'da: kullanan servisin tablosuna göre.
 */
final class OneTimeCode
{
    /** URL'de güvenli rastgele anahtar (base64url, dolgusuz; 32 bayt = 43 karakter). */
    public static function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Onaltılık rastgele anahtar (24 bayt = 48 karakter; üye bağlantıları, projeler arası geçiş). */
    public static function hex(int $bytes = 24): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Anahtarın saklanan özeti. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Baştaki sıfırları korunan n haneli sayı kodu. */
    public static function digits(int $length = 6): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /** Yazılan koddan yalnızca rakamlar (boşluk, tire düşer); uzunluk tutmazsa boş. */
    public static function clean(string $input, int $length = 6): string
    {
        $code = preg_replace('/\D/', '', $input) ?? '';

        return strlen($code) === $length ? $code : '';
    }

    /** Kişiye bağlı kod özeti: HMAC-SHA256(app.key, "parça|…|kod"). Parçaların sırası saklanan biçimin parçasıdır. */
    public static function bound(string $code, string|int ...$parts): string
    {
        return hash_hmac('sha256', implode('|', [...$parts, $code]), (string) config('app.key'));
    }

    /**
     * Gönderim sınırı: anahtarların hiçbiri saatlik sınıra ulaşmadıysa hepsi sayılır ve true; biri doluysa false (hiçbiri
     * sayılmaz). Anahtarlar kullanan servisin önekini taşır (`km-member-sms|phone:…`).
     *
     * @param  list<string>  $keys
     */
    public static function allowSend(array $keys, int $perHour): bool
    {
        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, $perHour)) {
                return false;
            }
        }
        foreach ($keys as $key) {
            RateLimiter::hit($key, 3600);
        }

        return true;
    }
}
