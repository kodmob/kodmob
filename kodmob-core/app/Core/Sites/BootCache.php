<?php

namespace App\Core\Sites;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Rota ve ayar önbelleği (Laravel `route:cache`, `config:cache`), site başına (docs/inceleme-6-raporu.md S5–S6).
 *
 * - Dosyalar sitenin depolamasında (`framework/cache/kodmob-routes.php`, `kodmob-config.php`); Laravel yolları
 *   `APP_ROUTES_CACHE` / `APP_CONFIG_CACHE`'ten okur. Alt sitenin veritabanı ve modülleri kendi dosyasına girer.
 * - Damga dosyaların değişme zamanından: ayar önbelleği çatının ayar dosyaları, `.env`, site kaydı ve bağımlılıklar
 *   değişince (Laravel açılmadan, bootstrap/app.php); rota önbelleği ayrıca rota dosyaları, paketler, sitenin açık
 *   modülleri ve derleme tanımı değişince (ilk sağlayıcıda) silinir. O istek önbelleksiz açılır.
 * - Canlıda (production) eksik önbellek yanıt gittikten sonra kurulur; kurulamazsa aynı damgada yeniden denenmez.
 *   Geliştirme ve uçtan uca kurulum önbelleği kendiliğinden kurmaz (elle: `kodmob:optimize`); testler hiç okumaz.
 */
final class BootCache
{
    private const CONFIG = 'kodmob-config.php';

    private const ROUTES = 'kodmob-routes.php';

    private const FAILED = 'failed:';

    /** Laravel açılmadan: yollar ve ayar damgası (bayatsa iki önbellek de gider). */
    public static function prepare(string $core, array $site): void
    {
        $dir = self::dir($site);
        // Testler önbelleği okumaz: elle kurulmuş önbellek olsa da var olmayan dosyaya bakar.
        $off = self::env('APP_ENV') === 'testing' ? '.testing-off' : '';
        self::setEnv('APP_CONFIG_CACHE', $dir.'/'.self::CONFIG.$off);
        self::setEnv('APP_ROUTES_CACHE', $dir.'/'.self::ROUTES.$off);
        if ($off === '' && is_file($dir.'/'.self::CONFIG) && self::stored($dir, self::CONFIG) !== self::configStamp($core, $site)) {
            self::clear($site);
        }
    }

    /** İlk sağlayıcıda (ayarlar okunmuşken): rota damgası; bayatsa rota önbelleği gider. */
    public static function check(string $core, array $site, string $manifest): void
    {
        $dir = self::dir($site);
        if (is_file($dir.'/'.self::ROUTES) && self::stored($dir, self::ROUTES) !== self::routesStamp($core, $site, $manifest)) {
            self::remove($dir, self::ROUTES);
        }
    }

    /** Önbellek eksik mi (ve bu damgada kurulamamış değil mi): canlıda yanıttan sonra kurulur. */
    public static function missing(string $core, array $site, string $manifest): bool
    {
        $dir = self::dir($site);

        return (! is_file($dir.'/'.self::CONFIG) && self::stored($dir, self::CONFIG) !== self::FAILED.self::configStamp($core, $site))
            || (! is_file($dir.'/'.self::ROUTES) && self::stored($dir, self::ROUTES) !== self::FAILED.self::routesStamp($core, $site, $manifest));
    }

    /**
     * Eksik önbellekleri kurar (önce ayar, sonra rota). Aynı anda tek süreç kurar; kuramayan damgayı "kurulamadı"
     * diye yazar ki her istek yeniden denemesin (dosya değişince damga da değişir).
     *
     * @return array<string,string> önbellek => kuruldu | vardı | hata metni
     */
    public static function warm(string $core, array $site, string $manifest, bool $force = false): array
    {
        $dir = self::dir($site);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return ['config' => 'Klasör açılamadı: '.$dir];
        }
        $lock = @fopen($dir.'/kodmob-cache.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | ($force ? 0 : LOCK_NB))) {
            return [];
        }
        $out = [];
        try {
            foreach (['config' => [self::CONFIG, 'config:cache'], 'routes' => [self::ROUTES, 'route:cache']] as $key => [$file, $command]) {
                if (! $force && is_file($dir.'/'.$file)) {
                    $out[$key] = 'vardı';

                    continue;
                }
                // Damga kurmadan önce: kurulurken değişen dosya bir sonraki istekte önbelleği yeniden siler.
                $stamp = $key === 'config' ? self::configStamp($core, $site) : self::routesStamp($core, $site, $manifest);
                try {
                    if (Artisan::call($command) !== 0 || ! is_file($dir.'/'.$file)) {
                        throw new \RuntimeException(trim(Artisan::output()) ?: $command);
                    }
                    file_put_contents($dir.'/'.$file.'.stamp', $stamp, LOCK_EX);
                    $out[$key] = 'kuruldu';
                } catch (\Throwable $e) {
                    @unlink($dir.'/'.$file);
                    file_put_contents($dir.'/'.$file.'.stamp', self::FAILED.$stamp, LOCK_EX);
                    Log::warning('[Kodmob] '.$command.' kurulamadı: '.$e->getMessage());
                    $out[$key] = $e->getMessage();
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return $out;
    }

    /** İki önbelleği ve damgalarını siler (`kodmob:optimize --clear`, bayat ayar). */
    public static function clear(array $site): void
    {
        $dir = self::dir($site);
        self::remove($dir, self::CONFIG);
        self::remove($dir, self::ROUTES);
    }

    public static function configStamp(string $core, array $site): string
    {
        return self::hash([
            ...(glob($core.'/config/*.php') ?: []),
            ...(glob($core.'/extensions/*/config/*.php') ?: []),
            $core.'/.env',
            $core.'/bootstrap/app.php',
            $core.'/vendor/composer/installed.json',
            $site['main_storage'].'/sites.json',
        ]);
    }

    public static function routesStamp(string $core, array $site, string $manifest): string
    {
        $files = [...(glob($core.'/routes/*.php') ?: []), $core.'/extensions', $site['storage'].'/framework/modules.json', $manifest];
        foreach (glob($core.'/extensions/*', GLOB_ONLYDIR) ?: [] as $dir) {
            array_push($files, $dir, $dir.'/kodmob-tool.json', $dir.'/php/routes.php');
        }

        return self::configStamp($core, $site).':'.self::hash($files);
    }

    private static function dir(array $site): string
    {
        return rtrim((string) $site['storage'], '/\\').'/framework/cache';
    }

    private static function stored(string $dir, string $file): string
    {
        return is_file($dir.'/'.$file.'.stamp') ? (string) @file_get_contents($dir.'/'.$file.'.stamp') : '';
    }

    private static function remove(string $dir, string $file): void
    {
        @unlink($dir.'/'.$file);
        @unlink($dir.'/'.$file.'.stamp');
    }

    /** @param  list<string>  $files */
    private static function hash(array $files): string
    {
        $parts = [];
        foreach ($files as $file) {
            $parts[] = $file.'@'.(int) @filemtime($file).':'.(int) @filesize($file);
        }

        return md5(implode('|', $parts));
    }

    private static function env(string $name): string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) ? trim($value) : '';
    }

    private static function setEnv(string $name, string $value): void
    {
        $_SERVER[$name] = $_ENV[$name] = $value;
    }
}
