<?php

namespace App\Core\Support;

/**
 * Telefon numarasının saklanan biçimi (E.164: `+905320000000`). Doğrulanmış telefon (`users.phone_verified_at`) bu
 * biçimde saklanır; girişte ve aramada yazılan numara da buna çevrilir. Türkiye'nin yurt içi yazımı (0532…) ülke
 * koduyla tamamlanır; `00` öneki `+` sayılır.
 */
final class Phone
{
    /** E.164 ya da geçersizse null (boş girdi boş döner). */
    public static function e164(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
        } elseif (! str_starts_with($raw, '+') && str_starts_with($digits, '0') && strlen($digits) === 11) {
            $digits = '90'.substr($digits, 1);
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? '+'.$digits : null;
    }

    /** Yazılan değer telefona benziyor mu (kullanıcı adı ve e-postadan ayırmak için). */
    public static function looksLike(string $raw): bool
    {
        return (bool) preg_match('/^\+?[0-9 ()\-]{7,22}$/', trim($raw));
    }
}
