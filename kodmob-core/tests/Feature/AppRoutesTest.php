<?php

namespace Tests\Feature;

use App\Modules\Site\Render\Router;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * App (6.0; K5, K23): manifestte `spa` işaretli rota tek sayfadır; kökünün (her dilde `app`, dil önekiyle) altındaki her
 * adres o dilin app kabuğu, adresi ön yüz çözer (src/app/routes.js). render.php kabuğu önbelleksiz, arama motorlarına
 * kapalı verir (uçtan uca: app.spec.js).
 */
class AppRoutesTest extends TestCase
{
    private string $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = $this->storage.'/site-app';
        File::copyDirectory(base_path('tests/fixtures/site'), $this->site);
        $file = $this->site.'/km-manifest.json';
        $manifest = json_decode((string) file_get_contents($file), true);
        array_unshift($manifest['routes'],
            ['name' => 'app', 'locale' => 'tr', 'path' => '/app/', 'spa' => true, 'shell' => 'tr/index.html', 'needs' => [], 'sitemap' => false],
            ['name' => 'app', 'locale' => 'en', 'path' => '/en/app/', 'spa' => true, 'shell' => 'en/index.html', 'needs' => [], 'sitemap' => false],
        );
        file_put_contents($file, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function test_every_address_under_the_root_is_the_app_of_that_language(): void
    {
        $router = Router::load($this->site);

        foreach (['/app/' => 'tr', '/app/hesabim' => 'tr', '/app/hesabim/guvenlik' => 'tr', '/en/app/account' => 'en'] as $path => $locale) {
            $match = $router->match($path);
            $this->assertSame('page', $match['kind'], $path);
            $this->assertSame('app', $match['route']['name'], $path);
            $this->assertSame($locale, $match['locale'], $path);
            $this->assertTrue($match['route']['spa'], $path);
        }
        // Kök sondaki `/` ile (yönetimin kökü gibi).
        $this->assertSame(['kind' => 'redirect', 'location' => '/app/', 'code' => 301], $router->match('/app'));
        // Benzer adlar app değil.
        $this->assertNotSame('app', $router->match('/apple/')['route']['name'] ?? null);
        $this->assertSame('home', $router->match('/')['route']['name']);
    }

    /** Site üyeliğinin (5.x) Hesabım adresi app'in o dildeki köküne (K65); sorgu render.php'de eklenir, app çevirir. */
    public function test_old_account_address_moves_to_the_app(): void
    {
        $router = Router::load($this->site);
        foreach (['/hesap/' => '/app/', '/hesap' => '/app/', '/en/account/' => '/en/app/'] as $path => $target) {
            $this->assertSame(['kind' => 'redirect', 'location' => $target, 'code' => 301], $router->match($path), $path);
        }

        // Paket kuruluyken de (rotası `account`): app'e.
        $file = $this->site.'/km-manifest.json';
        $manifest = json_decode((string) file_get_contents($file), true);
        $manifest['routes'][] = ['name' => 'account', 'locale' => 'tr', 'path' => '/hesap/', 'shell' => 'tr/index.html', 'needs' => []];
        // Profilin aynı adreste kendi sayfası varsa o çizilir.
        $manifest['routes'][] = ['name' => 'konto', 'locale' => 'tr', 'path' => '/konto/', 'shell' => 'tr/index.html', 'needs' => []];
        file_put_contents($file, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $router = Router::load($this->site);
        $this->assertSame('/app/', $router->match('/hesap/')['location'] ?? null);
        $this->assertSame('konto', $router->match('/konto/')['route']['name'] ?? null);
    }
}
