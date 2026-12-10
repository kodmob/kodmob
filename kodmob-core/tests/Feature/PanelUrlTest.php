<?php

namespace Tests\Feature;

use App\Core\Support\PanelUrl;
use App\Modules\Seo\Services\SeoConfig;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel adresleri: ön yüzle (kodmob-frontend/src/panel/routes.js) aynı vektörler
 * (tests/fixtures/panel-urls.json). Tablo test manifest'inin `panel` bölümündedir;
 * Ön yüz testi o bölümün gerçek tabloyla aynı olduğunu denetler.
 */
class PanelUrlTest extends TestCase
{
    private array $vectors;

    protected function setUp(): void
    {
        parent::setUp();
        PanelUrl::flush();
        $this->vectors = json_decode((string) file_get_contents(base_path('tests/fixtures/panel-urls.json')), true);
    }

    public function test_routes_match_shared_vectors(): void
    {
        foreach ([...$this->vectors['urls'], ...$this->vectors['fallbacks']] as $v) {
            $this->assertSame($v['url'], PanelUrl::to($v['name'], $v['params'] ?? [], $v['query'] ?? []), $v['name'].' '.json_encode($v['params'] ?? []));
        }
    }

    /** İngilizce varsayılan dilli site (K35): kök /manage, İngilizce adlar; kişinin dili adresi değiştirmez. */
    public function test_english_site_uses_manage_and_english_slugs(): void
    {
        $root = sys_get_temp_dir().'/km-en-'.uniqid('', true);
        mkdir($root);
        $manifest = json_decode((string) file_get_contents(base_path('tests/fixtures/site/km-manifest.json')), true);
        $manifest['panel'] = ['base' => '/manage', 'locale' => 'en'] + $manifest['panel'];
        file_put_contents($root.'/km-manifest.json', json_encode($manifest));
        config(['kodmob.site_root' => $root]);
        PanelUrl::flush();
        try {
            foreach ($this->vectors['urlsEn'] as $v) {
                $this->assertSame($v['url'], PanelUrl::to($v['name'], $v['params'] ?? [], $v['query'] ?? []), 'en '.$v['name'].' '.json_encode($v['params'] ?? []));
            }
            $this->assertSame('/manage', PanelUrl::base());
            $this->assertSame('/manage/briefs/3', PanelUrl::normalize('/panel/briefs/3'), '5.x kökü yenisine');
        } finally {
            @unlink($root.'/km-manifest.json');
            @rmdir($root);
            PanelUrl::flush();
        }
    }

    public function test_legacy_hashes_match_shared_vectors(): void
    {
        foreach ($this->vectors['legacy'] as $v) {
            $this->assertSame($v['url'], PanelUrl::fromLegacyHash($v['hash']), $v['hash']);
            $this->assertSame($v['url'], PanelUrl::normalize($v['hash']), 'normalize '.$v['hash']);
        }
        $this->assertSame('/yonetim/talepler/3', PanelUrl::normalize('/panel/talepler/3'));
        $this->assertNull(PanelUrl::normalize(null));
    }

    public function test_robots_hides_the_admin_root(): void
    {
        $this->assertStringContainsString("Disallow: /yonetim/\n", SeoConfig::defaultRobots());
        $this->assertStringContainsString('Disallow: /yonetim/', SeoConfig::robots());
    }

    public function test_absolute_url_uses_app_url(): void
    {
        $this->assertSame('https://kodmob.test/yonetim/kullanicilar/12', PanelUrl::absolute('users', ['id' => 12]));
    }

    public function test_migration_converts_stored_hash_links_and_role_menus(): void
    {
        DB::table('notifications')->insert(['user_id' => 1, 'type' => 'users.created', 'title' => 'T', 'url' => '#/users?id=5', 'created_at' => now()]);
        DB::table('roles')->updateOrInsert(['slug' => 'sales'], ['label' => 'Satış', 'menu' => json_encode([['key' => 'g1', 'label' => 'Satış', 'items' => ['#/', '#/users', '#/olmayan/alt', 'users']]])]);

        (require base_path('database/migrations/2026_10_15_000300_panel_paths.php'))->up();

        $this->assertSame('/yonetim/kullanicilar/5', DB::table('notifications')->value('url'));
        $this->assertSame(['overview', 'users'], json_decode((string) DB::table('roles')->where('slug', 'sales')->value('menu'), true)[0]['items']);
    }

    public function test_without_manifest_every_link_is_panel_root(): void
    {
        config(['kodmob.site_root' => sys_get_temp_dir().'/km-yok-'.uniqid('', true)]);
        // Çatının rotası manifestten gelir; modül sayfaları (talepler) tanımlarından çözülür, onlar burada sınanmaz.
        $this->assertSame('/panel/', PanelUrl::to('editor', ['type' => 'posts', 'id' => 12]));
    }
}
