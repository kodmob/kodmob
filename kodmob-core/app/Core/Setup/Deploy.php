<?php

namespace App\Core\Setup;

use App\Core\Content\PageCache;
use App\Core\Sites\SiteRegistry;
use App\Core\Sites\Sites;
use App\Core\Support\Paths;
use App\Modules\I18n\I18nConfig;
use App\Modules\Seo\Services\SeoConfig;
use App\Modules\Site\Render\ModulePages;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Canlıya yüklemeden sonraki adımlar (docs/gelistirici/06-yayin.md): kurulum adresi (/api/v1/setup), alt projelerin
 * "Tabloları güncelle"si ve `php artisan kodmob:deploy` aynı yerden çalışır.
 *
 * Paket (kodmob-frontend/scripts/package-release.mjs) iki yarısına aynı derleme kimliğini yazar:
 * `kodmob-core/km-build.json` ve `public_html/km-manifest.json` `build`. DeployCheck ikisini karşılaştırır: zip'in
 * bir yarısı açılmadıysa ya da başka paketten kaldıysa görünür.
 */
final class Deploy
{
    /** Paketin çekirdek yarısındaki derleme bilgisi (kodmob-core kökünde). */
    public const BUILD_FILE = 'km-build.json';

    /** Bulunulan sitede: tablolar (çatının ve paketlerin), render.php'nin okuduğu SEO ve dil yapılandırması. */
    public static function migrateHere(): string
    {
        $output = new BufferedOutput;
        Artisan::call('migrate', ['--force' => true], $output);
        SeoConfig::compile();
        I18nConfig::compile();

        return trim($output->fetch());
    }

    /**
     * Yüklemeden sonra: ana sitenin ve (ana sitedeyken) alt projelerin tabloları, derlenen yapılandırmalar, modüllerin
     * site rotaları tablosu (render.php'nin Laravel'siz okuduğu; paket yeri değişmiş olabilir); sayfa önbelleği boşalır
     * (eski sürümün varlık adreslerini taşıyan sayfalar kalmasın).
     *
     * @return array{main:string,sites:list<array{key:string,ok:bool,output:string}>}
     */
    public static function apply(): array
    {
        $main = self::migrateHere();
        $sites = Sites::isMain() ? SiteRegistry::migrate() : [];
        ModulePages::syncAll();
        PageCache::flush();

        return ['main' => $main, 'sites' => $sites];
    }

    /**
     * Çekirdek yarısının derleme bilgisi; geliştirme kurulumunda (paketten gelmeyen) null.
     *
     * @return array{id:string,product:string,version:string,commit:string,dirty:bool,built_at:string,content:bool}|null
     */
    public static function coreBuild(): ?array
    {
        return self::read(base_path(self::BUILD_FILE));
    }

    /**
     * Site yarısının derleme bilgisi (km-manifest.json `build`); yoksa null.
     *
     * @return array<string,mixed>|null
     */
    public static function siteBuild(): ?array
    {
        $manifest = self::json(Paths::manifest());

        return is_array($manifest['build'] ?? null) ? $manifest['build'] : null;
    }

    /** @return array<string,mixed>|null */
    private static function read(string $file): ?array
    {
        $data = self::json($file);

        return is_array($data) && is_string($data['id'] ?? null) ? $data : null;
    }

    /** @return array<string,mixed>|null */
    private static function json(string $file): ?array
    {
        if (! is_file($file)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }
}
