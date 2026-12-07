<?php

namespace App\Core\Security;

use App\Core\Hooks\ProvidesCsp;
use App\Core\Modules;
use App\Core\Support\Paths;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * İçerik Güvenliği Politikası (Content-Security-Policy): tek kaynak. Temel politika dışarıya kapalıdır; bir modül
 * dış kaynağa (harita altlığı, video, yazı tipi servisi) ihtiyaç duyarsa `ProvidesCsp` ile bildirir:
 *
 *     public function csp(): array
 *     {
 *         return ['img-src' => ['https://tile.openstreetmap.org'], 'connect-src' => ['https://api.ornek.com']];
 *     }
 *
 * Yalnızca EXTENDABLE yönergeleri genişler; betik ve stil (`script-src`, `style-src`) genişlemez (XSS'e kapı
 * açılmasın). Kaynak `https://alan.adı[:port][/yol]`, `https://*.alan.adı` ya da (yalnızca uygun yönergede) `blob:` /
 * `data:` olabilir; geçersiz kaynak atılır ve günlüğe yazılır.
 *
 * Politika iki yerde uygulanır, ikisini de `sync()` eşitler:
 * - Sayfalar (`public/render.php`, Laravel açılmadan): `storage/framework/csp.json` `policy` (yoksa temel politika).
 * - Statik dosyalar ve panel (site kökündeki `.htaccess`): `Header always set Content-Security-Policy "…"` satırı.
 *
 * `sync()` çağrılır: açılışta dosya yoksa ya da açık modüllerin listesi dosyadakinden farklıysa (`ensure()`; araç
 * eklenip kaldırılınca), ayar kaydedilince (SettingsService; altlık adresi gibi ayara bağlı kaynak) ve zamanlanmış
 * görevde (yükleme `.htaccess`'i yenilediyse). `php artisan kodmob:csp` elle eşitler ve gösterir.
 */
final class Csp
{
    public const FILE = 'framework/csp.json';

    /** Temel politika (frame-ancestors hariç: render.php önizlemeye göre, .htaccess `'none'` ekler). */
    public const BASE = [
        'default-src' => ["'self'"],
        // Alpine ifadeleri için 'unsafe-eval' (Function()); sayfa ön yüklemesi için 'inline-speculation-rules'.
        'script-src' => ["'self'", "'unsafe-eval'", "'inline-speculation-rules'"],
        'style-src' => ["'self'"],
        'img-src' => ["'self'", 'data:', 'blob:'],
        'font-src' => ["'self'"],
        'connect-src' => ["'self'"],
        'media-src' => ["'self'", 'blob:'],
        'manifest-src' => ["'self'"],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
    ];

    /**
     * Genişleyebilen yönergeler → `blob:` / `data:` kabul eder mi (`true` ikisi, liste yalnızca sayılanlar).
     * `frame-src` yalnızca `blob:`: panelin kendi ürettiği PDF'i çerçevede gösterip yazdırmak için (`data:` çerçeve değil).
     *
     * @var array<string,bool|list<string>>
     */
    public const EXTENDABLE = [
        'img-src' => true,
        'connect-src' => false,
        'font-src' => true,
        'media-src' => true,
        'frame-src' => ['blob:'],
        'worker-src' => true,
    ];

    /** @var array<string,list<string>> kodla eklenenler (ProvidesCsp dışında; ör. ayara bağlı kaynak) */
    private static array $extra = [];

    /** Kayıt: `Csp::allow('img-src', 'https://tile.openstreetmap.org')` (modülün `boot()`'unda; ayara bağlıysa). */
    public static function allow(string $directive, string ...$sources): void
    {
        foreach ($sources as $source) {
            self::$extra[$directive][] = $source;
        }
    }

    public static function reset(): void
    {
        self::$extra = [];
    }

    /**
     * Geçerli kaynak mı: `https://alan.adı[:port][/yol]`, `https://*.alan.adı`; yönerge izin veriyorsa `blob:` / `data:`.
     * `'self'` dışında tırnaklı anahtar sözcük (`'unsafe-inline'`), `*`, `http:` kabul edilmez.
     */
    public static function valid(string $directive, string $source): bool
    {
        if (! array_key_exists($directive, self::EXTENDABLE)) {
            return false;
        }
        if ($source === "'self'") {
            return true;
        }
        if (in_array($source, ['blob:', 'data:'], true)) {
            $allowed = self::EXTENDABLE[$directive];

            return $allowed === true || (is_array($allowed) && in_array($source, $allowed, true));
        }

        return (bool) preg_match('#^https://(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+(:\d{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $source);
    }

    /** Bir adresin (şablon olabilir: `https://{s}.tile.ornek.com/{z}/{x}/{y}.png`) CSP kaynağı; geçersizse null. */
    public static function origin(string $url): ?string
    {
        $url = preg_replace('/\{[a-z0-9_-]+\}/i', 'x', trim($url)) ?? '';
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }
        $host = strtolower((string) $parts['host']);
        // `{s}` alt alan adı (a., b., c.) → bütün alt alan adları.
        if (str_starts_with($host, 'x.')) {
            $host = '*.'.substr($host, 2);
        }

        return 'https://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * Yönergeler: temel + modüllerin + kayıtlılar (tekrarsız, geçersizler atılmış).
     *
     * @return array<string,list<string>>
     */
    public static function directives(): array
    {
        $out = self::BASE;
        $add = static function (string $directive, string $source, string $from) use (&$out): void {
            if (! self::valid($directive, $source)) {
                Log::warning("[Kodmob CSP] {$from}: geçersiz kaynak atlandı ({$directive} {$source}).");

                return;
            }
            $out[$directive] ??= ["'self'"];
            if (! in_array($source, $out[$directive], true)) {
                $out[$directive][] = $source;
            }
        };
        foreach (Modules::with(ProvidesCsp::class) as $module) {
            foreach ($module->csp() as $directive => $sources) {
                foreach ((array) $sources as $source) {
                    $add((string) $directive, (string) $source, $module::class);
                }
            }
        }
        foreach (self::$extra as $directive => $sources) {
            foreach ($sources as $source) {
                $add($directive, $source, 'Csp::allow');
            }
        }

        return $out;
    }

    /** Politika metni (frame-ancestors hariç). */
    public static function policy(): string
    {
        return self::render(self::directives());
    }

    /** Temel politika metni (render.php'nin dosya yokken kullandığıyla aynı). */
    public static function basePolicy(): string
    {
        return self::render(self::BASE);
    }

    /** @param  array<string,list<string>>  $directives */
    private static function render(array $directives): string
    {
        $parts = [];
        foreach ($directives as $directive => $sources) {
            $parts[] = $directive.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }

    /** Açık modüllerin imzası: liste değişince politika yeniden hesaplanır. */
    private static function signature(): string
    {
        return md5(implode(',', Modules::classes()));
    }

    /** @return array{sig?:string,policy?:string} */
    private static function stored(): array
    {
        $path = self::file();
        if (! is_file($path)) {
            return [];
        }
        // Windows'ta yazan isteğin kilidi (LOCK_EX) okumayı "Permission denied" ile düşürür: kısa aralıkla yeniden dene.
        for ($try = 0; $try < 5; $try++) {
            $text = @file_get_contents($path);
            if ($text !== false) {
                return (array) json_decode($text, true);
            }
            usleep(20000);
        }

        return [];
    }

    public static function file(): string
    {
        return storage_path(self::FILE);
    }

    /** Açılışta: dosya yoksa ya da modül listesi değiştiyse eşitle (ucuz: bir dosya okuması). */
    public static function ensure(): void
    {
        if ((self::stored()['sig'] ?? null) !== self::signature()) {
            self::sync();
        }
    }

    /**
     * Dosyayı ve `.htaccess`'i eşitler. Hata siteyi durdurmaz (temel politika geçerli kalır).
     *
     * @return array{policy:string,file:bool,htaccess:?bool} htaccess: null dosya yok / satır yok, false yazılamadı
     */
    public static function sync(): array
    {
        $policy = self::basePolicy();
        $file = false;
        $htaccess = null;
        try {
            $policy = self::policy();
            $path = self::file();
            $stored = self::stored();
            $sig = self::signature();
            if (($stored['policy'] ?? null) !== $policy || ($stored['sig'] ?? null) !== $sig) {
                @mkdir(dirname($path), 0775, true);
                $file = file_put_contents($path, json_encode(['sig' => $sig, 'policy' => $policy], JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
            } else {
                $file = true;
            }
            $htaccess = self::syncHtaccess(Paths::siteRoot().'/.htaccess', $policy);
        } catch (Throwable $e) {
            Log::warning('[Kodmob CSP] eşitlenemedi: '.$e->getMessage());
        }

        return ['policy' => $policy, 'file' => $file, 'htaccess' => $htaccess];
    }

    /** `.htaccess`'teki CSP satırını politikaya çevirir (frame-ancestors 'none' korunur). */
    public static function syncHtaccess(string $path, string $policy): ?bool
    {
        if (! is_file($path)) {
            return null;
        }
        $text = (string) file_get_contents($path);
        $line = 'Header always set Content-Security-Policy "'.$policy."; frame-ancestors 'none'\"";
        $new = preg_replace('/Header always set Content-Security-Policy "[^"]*"/', $line, $text, 1, $count);
        if (! $count || $new === null) {
            return null;
        }
        if ($new === $text) {
            return true;
        }

        return file_put_contents($path, $new, LOCK_EX) !== false;
    }
}
