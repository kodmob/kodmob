<?php

namespace Tests\Feature;

use App\Core\Content\Types;
use App\Core\Support\Paths;
use App\Core\Support\Text;
use App\Modules\Content\Transfer\Transfer;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\Areas\AreaType;
use Tests\Support\Portfolio\ProjectType;
use Tests\TestCase;

/**
 * Çok parçalı kayıt adresi (rotada `deep`, adres alanında `path: true`; ör. hizmet / il / ilçe sayfaları) ve kökteki
 * son kalıpların zinciri (Router::findLast): blok sayfalarıyla aynı yeri tutan türde, kayıt yoksa sıradaki kalıp.
 * Test sitesinin kopyasında `areas` rotası blok sayfalarından (`page`) önce gelir (projenin rotaları çatınınkilerden
 * önce); ortak test manifesti gerçek adreslerle aynı kalır (kodmob-frontend tests/site-urls.test.mjs).
 */
class DeepRoutesTest extends TestCase
{
    protected const CONTENT_TYPES = [ProjectType::class, AreaType::class];

    protected function setUp(): void
    {
        parent::setUp();
        $site = $this->storage.'/site-deep';
        File::copyDirectory(base_path('tests/fixtures/site'), $site);
        $manifest = json_decode((string) file_get_contents($site.'/km-manifest.json'), true);
        $at = (int) array_search('page', array_column($manifest['routes'], 'name'), true);
        array_splice($manifest['routes'], $at, 0, [[
            'name' => 'areas', 'locale' => 'tr', 'pattern' => '/:slug/', 'dynamic' => 'area', 'fallback' => 'home', 'last' => true, 'deep' => true,
            'shell' => 'tr/sayfa/__entry/index.html', 'needs' => [], 'sitemap' => false,
        ]]);
        file_put_contents($site.'/km-manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        config(['kodmob.site_root' => $site]);
    }

    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());

        return (new SitePage($router))->render($router->match($path), $path);
    }

    private function area(string $title, string $slug, string $code): int
    {
        return Types::get('areas')->save(null, ['status' => 'publish', 'code' => $code, 'i18n' => ['tr' => ['title' => $title, 'slug' => $slug]]]);
    }

    public function test_path_slug_keeps_its_segments(): void
    {
        $this->assertSame('drone-olcumu/yozgat/sorgun', Text::path(' Drone Ölçümü / Yozgat//Sorgun/ '));
        $this->assertSame(Text::slug('Yaz Kampanyası'), Text::path('Yaz Kampanyası'), 'tek parçada slug ile aynı');

        $id = $this->area('Sorgun', 'Drone Ölçümü/Yozgat/Sorgun', 'tr:yozgat/sorgun');
        $this->assertSame('drone-olcumu/yozgat/sorgun', Types::get('areas')->find($id)->data['i18n']['tr']['slug']);
        // Aynı adres ikinci kez: son parçaya sayı eklenir (adresler tekil).
        $twin = $this->area('Sorgun 2', 'drone-olcumu/yozgat/sorgun', 'tr:yozgat/sorgun-2');
        $this->assertSame('drone-olcumu/yozgat/sorgun-2', Types::get('areas')->find($twin)->data['i18n']['tr']['slug']);

        $router = Router::load(Paths::siteRoot());
        $this->assertSame('/drone-olcumu/yozgat/s%C3%B6r%20gun/', $router->url('areas', 'tr', 'drone-olcumu/yozgat/sör gun'), 'parçalar ayrı kodlanır');
    }

    public function test_deep_address_renders_and_shares_the_root_with_block_pages(): void
    {
        $this->area('Drone ölçümü', 'drone-olcumu', 'hub:drone-olcumu');
        $this->area('Drone ölçümü — Sorgun, Yozgat', 'drone-olcumu/yozgat/sorgun', 'tr:yozgat/sorgun');
        $this->postJson('/v1/admin/content/pages', ['status' => 'publish', 'locales' => ['tr' => ['status' => 'publish']], 'i18n' => ['tr' => ['title' => 'Kampanya']]], $this->admin())->assertCreated();

        [$status, $html] = $this->render('/drone-olcumu/yozgat/sorgun/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Drone ölçümü — Sorgun, Yozgat', $html);
        // Sondaki eğik çizgi (yönlendirmeyi istek katmanı yapar: render.php, SiteController).
        $this->assertSame(['kind' => 'redirect', 'location' => '/drone-olcumu/yozgat/sorgun/', 'code' => 301], Router::load(Paths::siteRoot())->match('/drone-olcumu/yozgat/sorgun'));

        // Tek parçalı adres: önce bölge kaydı (rota sırası), yoksa blok sayfası; ikisi de yoksa 404.
        $this->assertStringContainsString('<title>Kampanya', $this->render('/kampanya/')[1]);
        [$status, $html] = $this->render('/drone-olcumu/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Drone ölçümü', $html);
        $this->assertSame(404, $this->render('/olmayan/')[0]);
        $this->assertSame(404, $this->render('/drone-olcumu/yozgat/olmayan/')[0]);

        // Site haritasında çok parçalı adresiyle.
        $this->assertStringContainsString('<loc>https://kodmob.test/drone-olcumu/yozgat/sorgun/</loc>', $this->render('/sitemap.xml')[1]);

        // Blok sayfası, bölge kaydının tuttuğu adresi alamaz; boştaki adresi alır.
        $page = fn (string $slug) => $this->postJson('/v1/admin/content/pages', ['status' => 'draft', 'i18n' => ['tr' => ['title' => 'Deneme', 'slug' => $slug]]], $this->admin());
        $page('drone-olcumu')->assertStatus(422)->assertJsonValidationErrors(['i18n.tr.slug'], 'details.fields');
        $page('bos-adres')->assertCreated();
    }

    public function test_renamed_address_redirects_even_behind_block_pages(): void
    {
        $id = $this->area('Drone ölçümü', 'drone-olcumu', 'hub:drone-olcumu');
        $type = Types::get('areas');
        $data = $type->find($id)->data;
        $data['i18n']['tr']['slug'] = 'drone-haritalama';
        $type->save($id, ['status' => 'publish'] + $data);

        // Kaydın eski adresi blok sayfasına düşmeden yeni adresine 301 (adres geçmişi; Renderer::page zinciri).
        $this->assertSame([301, '', ['Location' => '/drone-haritalama/']], $this->render('/drone-olcumu/'));
        $this->assertSame(200, $this->render('/drone-haritalama/')[0]);
    }

    public function test_type_gives_its_own_transfer_key(): void
    {
        $this->area('Sorgun', 'drone-olcumu/yozgat/sorgun', 'tr:yozgat/sorgun');
        $rows = (array) (new Transfer)->export(['content:areas'])['units']->{'content:areas'}['rows'];
        $this->assertSame(['tr:yozgat/sorgun'], array_keys($rows));
    }

    /** Türün hedefe ait alanları (transferKeeps): yerelde yayındaki kayıt hedefte taslaksa taslak kalır, yenisi taslak girer. */
    public function test_target_keeps_its_own_publish_state(): void
    {
        $id = $this->area('Sorgun', 'drone-olcumu/yozgat/sorgun', 'tr:yozgat/sorgun');
        $this->area('Saraykent', 'drone-olcumu/yozgat/saraykent', 'tr:yozgat/saraykent');
        $package = json_decode((string) json_encode((new Transfer)->export(['content:areas'])), true);

        // Hedef: Sorgun taslak (kuyrukta), Saraykent hiç yok.
        DB::table('contents')->where('id', $id)->update(['status' => 'draft', 'published_at' => null]);
        Types::get('areas')->delete((int) Types::get('areas')->findBySlug('drone-olcumu/yozgat/saraykent', 'tr')?->id);
        $plan = (new Transfer)->plan($package, ['content:areas'])['units'][0];
        $this->assertSame([1, 0, 1], [$plan['add'], $plan['update'], $plan['same']], 'durum farkı "değişti" saydırmaz');

        (new Transfer)->import($package, ['content:areas']);
        $this->assertSame('draft', DB::table('contents')->where('id', $id)->value('status'), 'hedefin durumu kalır');
        $new = DB::table('contents')->where('type', AreaType::POST_TYPE)->whereNull('deleted_at')->where('id', '!=', $id)->first();
        $this->assertSame(['draft', null], [$new->status, $new->published_at], 'yeni kayıt türün başlangıç değeriyle');
    }
}
