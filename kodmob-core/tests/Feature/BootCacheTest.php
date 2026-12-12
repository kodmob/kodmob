<?php

namespace Tests\Feature;

use App\Core\Activity\LogActivity;
use App\Core\Sites\BootCache;
use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * Rota ve ayar önbelleği (Core\Sites\BootCache): damga dosyalar değişince değişir, bayat rota önbelleği silinir;
 * takma ad ve ikinci uçlar işlem geçmişine aynı olay türüyle yazılır (rota adları tekil).
 */
class BootCacheTest extends TestCase
{
    public function test_stale_route_cache_is_removed_when_a_dependency_changes(): void
    {
        $storage = sys_get_temp_dir().'/kodmob-bootcache-'.uniqid();
        mkdir($storage.'/framework/cache', 0777, true);
        $site = ['key' => 'main', 'storage' => $storage, 'main_storage' => $storage];
        $manifest = $storage.'/km-manifest.json';
        file_put_contents($manifest, '{}');
        $routes = $storage.'/framework/cache/kodmob-routes.php';
        file_put_contents($routes, '<?php return [];');
        file_put_contents($routes.'.stamp', BootCache::routesStamp(base_path(), $site, $manifest));

        BootCache::check(base_path(), $site, $manifest);
        $this->assertFileExists($routes);

        // Sitenin modülleri değişti (Araçlar'dan aç / kapat): önbellek gider, istek rotaları baştan kurar.
        file_put_contents($storage.'/framework/modules.json', '{"disabled":["blog"]}');
        BootCache::check(base_path(), $site, $manifest);
        $this->assertFileDoesNotExist($routes);
        $this->assertTrue(BootCache::missing(base_path(), $site, $manifest));

        array_map('unlink', glob($storage.'/framework/*.json') ?: []);
        array_map('unlink', glob($storage.'/framework/cache/*') ?: []);
        @unlink($manifest);
    }

    public function test_route_names_are_unique_for_the_route_cache(): void
    {
        // Laravel `route:cache` aynı adı iki rotada kabul etmez (canlıda önbellek kurulamaz). Aynı işi yapan ikinci uç
        // adsız kalır, olay türü `->defaults('event', …)` ile.
        $seen = [];
        foreach (app('router')->getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name !== '' && ! str_ends_with($name, '.')) {
                $seen[$name][] = implode('|', $route->methods()).' '.$route->uri();
            }
        }
        $this->assertSame([], array_filter($seen, static fn ($uris) => count($uris) > 1));
    }

    public function test_route_event_survives_unique_names(): void
    {
        $alias = (new Route(['POST'], 'v1/admin/media', []))->name(LogActivity::LEGACY.'media.uploaded');
        $second = (new Route(['POST'], 'v1/x/reject', []))->defaults('event', 'remote.approval_decided');
        $generated = (new Route(['GET'], 'v1/x', []))->name(LogActivity::LEGACY.'generated::abc');

        $this->assertSame('media.uploaded', LogActivity::eventOf($alias));
        $this->assertSame('remote.approval_decided', LogActivity::eventOf($second));
        $this->assertNull(LogActivity::eventOf($generated));
        $this->assertNull(LogActivity::eventOf((new Route(['GET'], 'v1/y', []))->name(LogActivity::LEGACY)));
    }
}
