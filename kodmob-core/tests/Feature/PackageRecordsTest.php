<?php

namespace Tests\Feature;

use App\Core\Content\Types;
use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\ToolManifest;
use App\Core\Extensions\ToolScaffold;
use App\Core\Support\PanelUrl;
use App\Core\Support\Paths;
use App\Core\Support\SiteManifest;
use App\Modules\Site\Render\ModulePages;
use App\Modules\Site\Render\Renderer;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Paketin içerik türü (Mağaza'nın ürünleri gibi): panelde tanımın `types`'ıyla (menü, adres, düzenleyici; GET
 * /extensions, PanelUrl), sitede `site.routes`'taki `dynamic: "<kayıt adı>"` rotasıyla derlenen profilin kayıt
 * sayfası gibi (kayıt verisi, başlık, kanonik adres, site haritası, tarayıcının rota bilgisi). Paket kapanınca
 * tür ve sayfası kalkar.
 */
class PackageRecordsTest extends TestCase
{
    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/km-test-records-'.uniqid('', true);
        ToolScaffold::create($this->temp, 'ilan', 'İlanlar');
        $dir = $this->temp.'/ilan';
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        $manifest['types'] = ['ilanlar' => [
            'label' => 'İlanlar', 'singular' => 'İlan', 'newLabel' => 'Yeni ilan', 'icon' => 'tag', 'slug' => 'ilanlar',
            'record' => 'ilan', 'can' => 'km_manage_ilanlar', 'orderable' => true, 'guide' => 'Sitedeki ilanlar.',
        ]];
        $manifest['site'] = ['routes' => [
            ['name' => 'ilanlar', 'page' => 'ilanlar', 'paths' => ['tr' => '/ilanlar/', 'en' => '/listings/'], 'needs' => ['ilanlar'], 'title' => ['tr' => 'İlanlar', 'en' => 'Listings']],
            ['name' => 'ilan', 'page' => 'ilan', 'dynamic' => 'ilan', 'fallback' => 'ilanlar', 'paths' => ['tr' => '/ilanlar/:slug/', 'en' => '/listings/:slug/'], 'title' => ['tr' => 'İlan', 'en' => 'Listing']],
        ]];
        file_put_contents($dir.'/kodmob-tool.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::ensureDirectoryExists($dir.'/site');
        file_put_contents($dir.'/site/ilanlar.tr.html', '<section class="ilanlar"><template x-for="i in $store.km.ilanlar" :key="i.id" data-km-ssr-list="ilanlar" data-km-ssr-route="ilan"><a :href="i.url" x-text="i.title"></a></template></section>');
        file_put_contents($dir.'/site/ilan.tr.html', '<template x-if="$store.km.entry" data-km-ssr><article class="ilan"><h1 x-text="$store.km.entry.title"><!--km:e:title--></h1></article></template>');
        file_put_contents($dir.'/php/IlanModule.php', <<<'PHP'
            <?php

            namespace KodmobTools\Ilan;

            use App\Core\Hooks\ProvidesContentTypes;
            use App\Core\Module;

            final class IlanModule extends Module implements ProvidesContentTypes
            {
                public function contentTypes(): array
                {
                    return [IlanType::class];
                }
            }
            PHP);
        file_put_contents($dir.'/php/IlanType.php', <<<'PHP'
            <?php

            namespace KodmobTools\Ilan;

            use App\Core\Content\ContentType;

            final class IlanType extends ContentType
            {
                public function postType(): string
                {
                    return 'km_ilan';
                }

                public function name(): string
                {
                    return 'ilanlar';
                }

                public function labels(): array
                {
                    return ['İlanlar', 'İlan'];
                }

                public function shared(): array
                {
                    return [];
                }

                public function localized(): array
                {
                    return [
                        'title' => ['type' => 'text', 'label' => 'Başlık', 'section' => 'İçerik'],
                        'slug' => ['type' => 'slug', 'label' => 'Adres', 'from' => 'title', 'section' => 'İçerik'],
                        'summary' => ['type' => 'textarea', 'label' => 'Özet', 'section' => 'İçerik'],
                    ];
                }

                protected function publicItem(array $item, string $locale): array
                {
                    return ['id' => $item['id'], 'slug' => $item['slug'] ?? '', 'slugs' => $item['slugs'] ?? [], 'title' => (string) ($item['title'] ?? ''), 'summary' => (string) ($item['summary'] ?? '')];
                }
            }
            PHP);
        File::delete(glob($dir.'/php/routes.php') ?: []);
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        Types::forget();
        PanelUrl::flush();
        ModulePages::sync();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);
        Extensions::forget();
        Types::forget();
        PanelUrl::flush();
        parent::tearDown();
    }

    public function test_package_content_type_is_in_the_panel(): void
    {
        $h = $this->admin();
        $types = $this->getJson('/v1/extensions')->assertOk()->json('types');
        $this->assertSame(['tool' => 'ilan', 'label' => 'İlanlar', 'singular' => 'İlan', 'newLabel' => 'Yeni ilan', 'icon' => 'tag', 'slug' => 'ilanlar', 'record' => 'ilan', 'can' => 'km_manage_ilanlar', 'orderable' => true, 'guide' => 'Sitedeki ilanlar.'], $types['ilanlar']);
        $this->assertSame('/yonetim/ilanlar/3', PanelUrl::to('editor', ['type' => 'ilanlar', 'id' => 3]));
        // Tür çatının listesinde (API'nin tür deseni açılışta kurulur; paket kurulunca sonraki istekte): kayıt, yetki.
        $this->assertSame('km_manage_ilanlar', Types::get('ilanlar')?->capability());
        $this->assertContains('ilanlar', explode('|', Types::pattern()));
        $this->record();
        $this->assertSame('İlk ilan', Types::get('ilanlar')->adminList()[0]['title'] ?? null);
    }

    public function test_package_record_page_renders_like_a_profile_record_page(): void
    {
        $h = $this->admin();
        $this->record();
        $this->assertSame('ilan', SiteManifest::pageRoutes()['ilan'] ?? null);
        $this->assertArrayHasKey('ilan', Types::paged());

        [$status, $html] = $this->render('/ilanlar/ilk-ilan/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<h1 x-text="$store.km.entry.title">İlk ilan</h1>', $html);
        $this->assertStringContainsString('<body data-route="ilan" data-dynamic="ilan"', $html);
        $this->assertMatchesRegularExpression('#<title>İlk ilan[^<]*</title>#', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://kodmob.test/ilanlar/ilk-ilan/">', $html);
        $this->assertStringContainsString('"entry":{"id":', $html);
        // Tarayıcının rota bilgisi: kayıt kalıbı, kayıt → rota, liste → kayıt rotası, sayfaların adresleri.
        $info = $this->clientInfo($html);
        $this->assertSame('/ilanlar/:slug/', $info['patterns']['ilan']['tr']);
        $this->assertSame('/en/listings/:slug/', $info['patterns']['ilan']['en']);
        $this->assertSame('ilan', $info['records']['ilan']);
        $this->assertSame('ilan', $info['lists']['ilanlar']);
        $this->assertSame('/ilanlar/', $info['routes']['ilanlar']);

        // Liste sayfası: kayıtlar sunucuda HTML'e, bağlantı kaydın sayfasına.
        [, $list] = $this->render('/ilanlar/');
        $this->assertStringContainsString('href="/ilanlar/ilk-ilan/"', $list);
        $this->assertStringContainsString('"ilanlar":[{"id":', $list);

        // Olmayan kayıt 404; site haritasında kayıt.
        $this->assertSame(404, $this->render('/ilanlar/olmayan/')[0]);
        $this->assertStringContainsString('https://kodmob.test/ilanlar/ilk-ilan/', (new Renderer($this->router()))->sitemap());

        // Paket kapanınca tür ve sayfası kalkar.
        $this->putJson('/v1/system/tools/ilan', ['enabled' => false], $h)->assertOk();
        Types::forget();
        $this->assertArrayNotHasKey('ilan', SiteManifest::pageRoutes());
        $this->assertArrayNotHasKey('ilanlar', (array) $this->getJson('/v1/extensions')->json('types'));
    }

    public function test_manifest_checks_types_and_record_routes(): void
    {
        $dir = $this->temp.'/ilan';
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        foreach ([
            ['types', ['posts' => ['label' => 'X', 'singular' => 'X', 'slug' => 'x', 'record' => 'x', 'can' => 'km_x']]],
            ['types', ['ilanlar' => ['label' => 'İlanlar', 'singular' => 'İlan', 'slug' => 'İlanlar', 'record' => 'ilan', 'can' => 'km_manage_ilanlar']]],
            ['types', ['ilanlar' => ['label' => 'İlanlar', 'singular' => 'İlan', 'slug' => 'ilanlar', 'record' => 'ilan', 'can' => 'yonet']]],
            ['site', ['routes' => [['name' => 'ilan', 'page' => 'ilan', 'dynamic' => 'post', 'paths' => ['tr' => '/ilanlar/:slug/'], 'title' => ['tr' => 'İlan']]]]],
        ] as [$field, $value]) {
            file_put_contents($dir.'/kodmob-tool.json', json_encode([$field => $value] + $manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            try {
                ToolManifest::read($dir);
                $this->fail("{$field} geçmemeliydi: ".json_encode($value));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->details()['fields'] ?? [], json_encode($value));
            }
        }
    }

    private function record(): int
    {
        return Types::get('ilanlar')->save(null, ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'İlk ilan', 'summary' => 'Kısa.']]]);
    }

    /** @return array<string,mixed> */
    private function clientInfo(string $html): array
    {
        preg_match('#<script type="application/json" id="km-i18n">(.*?)</script>#s', $html, $m);

        return (array) json_decode($m[1] ?? '{}', true);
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
