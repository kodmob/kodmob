<?php

namespace App\Modules\Users;

use App\Core\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * Boş kullanıcı adı (kayıt, taşıma, dış hesapla gelen kişi): istenen ad biçime uyuyor ve boşsa o; değilse addan, o da
 * olmazsa e-postanın başından; sonuna sayı eklenerek tekil yapılır.
 */
final class Usernames
{
    public const PATTERN = '/^[a-z0-9._-]{3,40}$/';

    public static function free(string $wanted, string $name, string $email, string $fallback = 'uye'): string
    {
        $wanted = trim($wanted);
        if (preg_match(self::PATTERN, $wanted) && ! self::taken($wanted)) {
            return $wanted;
        }
        $base = substr(trim(Text::slug($name), '-'), 0, 30);
        if (strlen($base) < 3) {
            $base = substr(trim(Text::slug((string) strstr($email, '@', true)), '-'), 0, 30);
        }
        if (strlen($base) < 3) {
            $base = $fallback;
        }
        $candidate = $base;
        for ($n = 2; self::taken($candidate); $n++) {
            $candidate = $base.'-'.$n;
        }

        return $candidate;
    }

    private static function taken(string $username): bool
    {
        return DB::table('users')->where('username', $username)->exists();
    }
}
