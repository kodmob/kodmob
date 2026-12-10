<?php

namespace Tests\Feature;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Extensions\ToolScaffold;
use App\Core\ModuleState;
use App\Core\Support\Paths;
use App\Modules\Site\Blocks\BlockLibrary;
use App\Modules\Site\Render\ModulePages;
use App\Modules\Site\Render\Renderer;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Modüllerin site sayfaları çalışma anında (Site\Render\ModulePages; docs/modul-sozlesmesi-raporu.md M3): modül
 * kurulunca sayfası temanın genel kabuğunda, derleme olmadan; dil önekli adres, <head>, diğer diller, site haritası,
 * bölgeler (Sayfa düzenleyici); modül kapanınca 404; temanın aynı adlı sayfası önce gelir.
 */
class ModulePagesTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/km-test-pages-'.uniqid('', true);
        ToolScaffold::create($this->temp, 'duyuru', 'Duyurular');
        $dir = $this->temp.'/duyuru';
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        $manifest['site'] = ['routes' => [
            [
                'name' => 'announcements', 'page' => 'duyurular',
                'paths' => ['tr' => '/duyurular/', 'en' => '/announcements/'],
                'title' => ['tr' => 'Duyurular', 'en' => 'Announcements'],
                'description' => ['tr' => 'Son duyurular.', 'en' => 'Latest news.'],
                'zones' => ['announcements.main' => ['label' => 'Duyuru sayfası', 'blocks' => [['type' => 'note', 'data' => ['tone' => 'loud']]]]],
            ],
            // Temanın aynı adlı sayfası (`blog`) önce gelir.
            ['name' => 'blog', 'page' => 'duyurular', 'paths' => ['tr' => '/duyuru-blog/'], 'title' => ['tr' => 'X']],
        ]];
        file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::ensureDirectoryExists($dir.'/site');
        file_put_contents($dir.'/site/duyurular.tr.html', '<section class="duyuru" x-data="duyuruPage"><h1>Duyurular</h1><a href="km://route/home">Ana sayfa</a><a href="km://route/project/bir-proje">Proje</a></section><!--km:zone announcements.main--><!--/km:zone-->');
        file_put_contents($dir.'/site/duyurular.en.html', '<section class="duyuru"><h1>Announcements</h1><a href="km://route/home">Home</a></section><!--km:zone announcements.main--><!--/km:zone-->');
        file_put_contents($dir.'/site/duyurular.css', '.duyuru{color:red}');
        file_put_contents($dir.'/site/duyurular.js', "import { component } from '/sdk/site.js';\ncomponent('duyuruPage', () => ({}));\n");
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        ModulePages::sync();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);
        Extensions::forget();
        parent::tearDown();
    }

    public function test_module_page_opens_in_the_theme_shell_without_a_build(): void
    {
        $router = $this->router();
        $match = $router->match('/duyurular/');
        $this->assertSame(['page', 'announcements', 'tr', 'duyuru'], [$match['kind'], $match['route']['name'], $match['locale'], $match['route']['module']]);
        $this->assertSame('/en/announcements/', $router->url('announcements', 'en'));
        $this->assertSame('/blog/', $router->url('blog', 'tr'), 'temanın sayfası önce gelir');
        $this->assertSame('page', $router->match('/duyuru-blog/')['route']['name'], 'modülün çakışan rotası alınmadı (blok sayfası kalıbı)');

        [$status, $html] = $this->render('/duyurular/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<section class="duyuru" x-data="duyuruPage"><h1>Duyurular</h1><a href="/">Ana sayfa</a><a href="/projeler/bir-proje/">Proje</a></section>', $html);
        $this->assertStringContainsString('<body data-route="announcements"', $html);
        $this->assertStringContainsString('<title>Duyurular · Kodmob</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Son duyurular.">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://kodmob.test/duyurular/">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="https://kodmob.test/en/announcements/">', $html);
        $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="https://kodmob.test/duyurular/">', $html);
        $this->assertStringContainsString('<link rel="stylesheet" href="/api/v1/extensions/duyuru/site/duyurular.css?v=0.1.0">', $html);
        // Modülün betiği sitenin betiğinden önce (bileşenini SDK'ya bırakır).
        $this->assertLessThan(strpos($html, '/assets/js/module.js'), strpos($html, '<script type="module" src="/api/v1/extensions/duyuru/site/duyurular.js?v=0.1.0"></script>'));
        $this->assertStringNotContainsString('<!--km:module', $html);
        // Kabuk dilden bağımsız: dil seçici sayfanın diğer dillerdeki adresine (#km-data available); robots kabuğun
        // (sitenin dizinlenme ayarı), `noindex` rotası ya da modülün verdiği <head> kapatır (Bülten testi).
        $this->assertStringContainsString('"available":[{"code":"tr","label":"Türkçe","url":"/duyurular/"},{"code":"en","label":"English","url":"/en/announcements/"}]', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $html);
        // Düzenlenmemiş bölge modülün ilk bloklarıyla.
        $this->assertStringContainsString('<p class="note is-loud">', $html);

        [, $en] = $this->render('/en/announcements/');
        $this->assertStringContainsString('<h1>Announcements</h1><a href="/en/">Home</a>', $en);
        $this->assertStringContainsString('<title>Announcements · Kodmob</title>', $en);

        // Site haritasında; dosyaları modülün adresinden (parça HTML'i verilmez).
        $this->assertStringContainsString('https://kodmob.test/duyurular/', (new Renderer($router))->sitemap());
        $this->get('/v1/extensions/duyuru/site/duyurular.js')->assertOk();
        $this->get('/v1/extensions/duyuru/site/duyurular.tr.html')->assertNotFound();
    }

    public function test_module_zones_are_editable_and_the_page_closes_with_the_module(): void
    {
        $h = $this->admin();
        $page = collect(BlockLibrary::pages())->firstWhere('name', 'announcements');
        $this->assertSame(['Duyurular', 'duyuru', ['tr' => '/duyurular/', 'en' => '/en/announcements/']], [$page['label'], $page['module'], $page['paths']]);
        $this->assertContains('announcements.main', $page['zones']);
        $this->assertSame('Duyuru sayfası', BlockLibrary::zone('announcements.main')['label']);

        $this->putJson('/v1/admin/layouts/announcements.main', ['blocks' => [['type' => 'note', 'i18n' => ['tr' => ['text' => 'Yeni duyuru']]]]], $h)->assertOk();
        $this->postJson('/v1/admin/layouts/publish', [], $h)->assertOk();
        [, $html] = $this->render('/duyurular/');
        $this->assertStringContainsString('Yeni duyuru', $html);

        // Modül kapanınca sayfa 404, tablo tazelenir; açılınca döner.
        $this->putJson('/v1/system/tools/duyuru', ['enabled' => false], $h)->assertOk();
        $this->assertNotSame('announcements', $this->router()->match('/duyurular/')['route']['name']);
        $this->assertSame(404, $this->render('/duyurular/')[0]);
        $this->assertNull(collect(BlockLibrary::pages())->firstWhere('name', 'announcements'));
        $this->putJson('/v1/system/tools/duyuru', ['enabled' => true], $h)->assertOk();
        $this->assertSame('announcements', $this->router()->match('/duyurular/')['route']['name']);
    }

    /**
     * render.php adresi Laravel'siz okunan tabloda arar. Modül tablo yazılmadan açıldıysa (dosyayla kuruldu, modül
     * listesi değişti) eski tabloda sayfası yoktur ve adres genel blok sayfası kalıbına (`/:slug/`, durum 200) düşer;
     * tablo tazelenince yeniden aranmazsa modülün sayfası 404 olur, 404 de önbelleğe girip kalır.
     */
    public function test_module_page_opens_when_the_route_table_was_stale(): void
    {
        $cached = Paths::pageCache().'/'.md5('/duyurular/').'-404.html';
        ModuleState::set('duyuru', false);
        ModulePages::sync();
        $stale = $this->router()->match('/duyurular/');
        $this->assertSame(['page', 'page', 200], [$stale['kind'], $stale['route']['name'], $stale['status']], 'eski tabloda blok sayfası kalıbı');
        $this->assertSame(404, (new SitePage($this->router()))->render($stale, '/duyurular/')[0]);
        $this->assertFileExists($cached, '404 önbelleğe girdi');

        ModuleState::set('duyuru', true);
        $this->assertTrue(ModulePages::sync(), 'tablo değişti');
        $this->assertFileDoesNotExist($cached, 'eski tabloyla üretilen sayfalar silinir');
        $this->assertFalse(ModulePages::sync(), 'tablo aynı');

        $match = ModulePages::rematch($stale, '/duyurular/', $this->router(), true);
        $this->assertSame('announcements', $match['route']['name']);
        $this->assertSame(200, (new SitePage($this->router()))->render($match, '/duyurular/')[0]);
        // Tablo değişmediyse bulunan sayfa olduğu gibi kalır; bulunamayan adres yine yeniden aranır.
        $this->assertSame($stale, ModulePages::rematch($stale, '/duyurular/', $this->router(), false));
        $missing = $this->router()->match('/yok-boyle-bir-sayfa/x/');
        $this->assertSame($missing, ModulePages::rematch($missing, '/yok-boyle-bir-sayfa/x/', $this->router(), false));
    }

    /** Yuva: başka modül sayfaya parça katar (stili ve betiğiyle); kapalıyken gelmez; yuvası boş kalan işaret silinir. */
    public function test_another_module_fills_a_slot_on_the_page(): void
    {
        file_put_contents($this->temp.'/duyuru/site/duyurular.tr.html', '<section class="duyuru"><h1>Duyurular</h1><!--km:slot announcements.extra--><!--km:slot bos.yuva--></section>');
        ToolScaffold::create($this->temp, 'ekler', 'Ekler');
        $dir = $this->temp.'/ekler';
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        $manifest['site'] = ['routes' => [], 'slots' => ['announcements.extra' => 'ek']];
        file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir.'/site/ek.tr.html', '<aside class="ek" x-data="ekPart"><a href="km://route/blog">Blog</a></aside>');
        file_put_contents($dir.'/site/ek.js', "import { component } from '/sdk/site.js';\ncomponent('ekPart', () => ({}));\n");
        Extensions::forget();
        ModulePages::sync();
        $h = $this->admin();

        [, $html] = $this->render('/duyurular/');
        $this->assertStringContainsString('<h1>Duyurular</h1><aside class="ek" x-data="ekPart"><a href="/blog/">Blog</a></aside></section>', $html);
        $this->assertStringNotContainsString('km:slot', $html);
        // Parçanın betiği sitenin betiğinden önce.
        $this->assertLessThan(strpos($html, '/assets/js/module.js'), strpos($html, '<script type="module" src="/api/v1/extensions/ekler/site/ek.js?v=0.1.0"></script>'));

        $this->putJson('/v1/system/tools/ekler', ['enabled' => false], $h)->assertOk();
        [, $off] = $this->render('/duyurular/');
        $this->assertStringContainsString('<h1>Duyurular</h1></section>', $off);
        $this->assertStringNotContainsString('ek.js', $off);

        $manifest['site']['slots'] = ['announcements.extra' => 'yok'];
        file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest));
        $this->assertThrows(fn () => ToolManifest::read($dir), ValidationException::class, 'site.slots');
    }

    /** Bloğun içindeki yuva da dolar (İletişim bloğunun formu, `contact.form`): yuvalar bölgeler çizildikten sonra. */
    public function test_slot_inside_a_zone_block_is_filled(): void
    {
        $duyuru = $this->temp.'/duyuru';
        File::ensureDirectoryExists($duyuru.'/blocks/yuvali');
        file_put_contents($duyuru.'/blocks/yuvali/block.json', json_encode(['label' => 'Yuvalı', 'category' => 'content', 'fields' => []]));
        file_put_contents($duyuru.'/blocks/yuvali/block.html', '<div class="yuvali"><!--km:slot announcements.extra--></div>');
        $manifest = json_decode((string) file_get_contents($duyuru.'/kodmob-tool.json'), true);
        $manifest['site']['routes'][0]['zones']['announcements.main']['blocks'] = [['type' => 'yuvali']];
        file_put_contents($duyuru.'/kodmob-tool.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        ToolScaffold::create($this->temp, 'ekler', 'Ekler');
        $ekler = json_decode((string) file_get_contents($this->temp.'/ekler/kodmob-tool.json'), true);
        $ekler['site'] = ['routes' => [], 'slots' => ['announcements.extra' => 'ek']];
        file_put_contents($this->temp.'/ekler/kodmob-tool.json', json_encode($ekler, JSON_UNESCAPED_UNICODE));
        file_put_contents($this->temp.'/ekler/site/ek.tr.html', '<form class="ek-form"></form>');
        Extensions::forget();
        ModulePages::sync();

        [, $html] = $this->render('/duyurular/');
        $this->assertStringContainsString('<div class="yuvali"><form class="ek-form"></form></div>', $html);
        $this->assertStringNotContainsString('km:slot', $html);
    }

    public function test_site_routes_are_validated(): void
    {
        $dir = $this->temp.'/duyuru';
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        $bad = [
            [['name' => 'X', 'page' => 'duyurular', 'paths' => ['tr' => '/x/'], 'title' => ['tr' => 'X']], 'ad'],
            [['name' => 'ok', 'page' => 'duyurular', 'paths' => ['tr' => '/x/../y/'], 'title' => ['tr' => 'X']], 'adres'],
            [['name' => 'ok', 'page' => 'duyurular', 'paths' => ['tr' => '/x/:slug/'], 'title' => ['tr' => 'X']], 'adres'],
            [['name' => 'ok', 'page' => 'yok', 'paths' => ['tr' => '/x/'], 'title' => ['tr' => 'X']], 'parça'],
            [['name' => 'ok', 'page' => 'duyurular', 'paths' => ['tr' => '/x/']], 'title'],
        ];
        foreach ($bad as [$route, $word]) {
            $manifest['site']['routes'] = [$route];
            file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest));
            $this->assertThrows(fn () => ToolManifest::read($dir), ValidationException::class);
        }
        $manifest['site']['routes'] = [['name' => 'detail', 'dynamic' => true, 'page' => 'duyurular', 'paths' => ['tr' => '/duyuru/:slug/'], 'title' => ['tr' => 'X']]];
        file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest));
        $this->assertSame('detail', ToolManifest::read($dir)->sitePages[0]['name']);
    }

    private function router(): Router
    {
        return Router::load(Paths::siteRoot(), storage_path('framework/i18n/config.json'));
    }

    private function render(string $path): array
    {
        $router = $this->router();

        return (new SitePage($router))->render($router->match($path), $path);
    }
}
