<?php

namespace Tests\Feature;

use App\Core\Support\Clock;
use App\Core\Support\Paths;
use App\Modules\Site\Render\Renderer;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RenderTest extends TestCase
{
    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());
        $match = $router->match($path);

        return $match['kind'] === 'page' || $match['kind'] === 'sitemap' ? (new SitePage($router))->render($match, $path) : [0, $match];
    }

    public function test_page_embeds_escaped_data_and_text_overrides(): void
    {
        $h = $this->admin();
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Kapanış </script><b>', 'summary' => 'Özet']]], $h)->assertCreated();
        $this->putJson('/v1/admin/texts', ['values' => ['tr' => ['home.hero.title' => "İlk satır\nİkinci"]]], $h);

        [$status, $html] = $this->render('/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<h1>İlk satır<br>'."\n".'İkinci</h1>', $html);
        $this->assertStringNotContainsString('</script><b>', $html);
        $this->assertStringContainsString('</script>', $html);
        $this->assertFileExists(Paths::pageCache().'/'.SitePage::cacheName('/', 200, 'html'));
    }

    public function test_detail_page_head_and_not_found(): void
    {
        $h = $this->admin();
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman', 'tagline' => 'Tarım', 'summary' => 'Dijital tarım platformu']]], $h);

        [$status, $html] = $this->render('/projeler/harman/');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>Harman · Tarım · Kodmob</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://kodmob.test/projeler/harman/">', $html);
        $this->assertStringContainsString('"@type":"CreativeWork"', $html);

        [$status] = $this->render('/projeler/yok/');
        $this->assertSame(404, $status);
        $this->assertSame(['kind' => 'redirect', 'location' => '/projeler/harman/', 'code' => 301], Router::load(Paths::siteRoot())->match('/projeler/harman'));

        // Kayıt sayfasının yapısal verisi ve kırıntı yolu türün kancasından / rotanın listesinden.
        $this->assertStringContainsString('"headline":"Tarım"', $html);
        $this->assertStringContainsString('"name":"Projeler","item":"https://kodmob.test/projeler/"', $html);
    }

    /** Site araması: her kayıt adresini ve türünü sunucudan getirir (tarayıcı türleri bilmez). */
    public function test_search_index_carries_urls_and_kinds(): void
    {
        $h = $this->admin();
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman', 'tagline' => 'Tarım', 'summary' => 'Özet']]], $h)->assertCreated();
        $this->postJson('/v1/admin/content/services', ['status' => 'publish', 'key' => 'web', 'i18n' => ['tr' => ['title' => 'Web', 'text' => 'Web siteleri']]], $h)->assertCreated();

        $index = $this->getJson('/v1/search-index?locale=tr')->assertOk()->json();
        $this->assertSame(['services', 'projects', 'pages', 'posts', 'server'], array_keys($index));
        $this->assertSame([], $index['server'], 'dizine sığan türler sunucuda aranmaz');
        $this->assertSame(['slug' => 'harman', 'title' => 'Harman', 'text' => 'Tarım · Özet', 'type' => 'project', 'url' => '/projeler/harman/'], $index['projects'][0]);
        // Her sayfada gelen tür kendi adındaki sayfanın bölümüne gider; test manifestinde hizmetler sayfası yok.
        $this->assertSame(['key' => 'web', 'type' => 'service', 'url' => null], array_intersect_key($index['services'][0], ['key' => 1, 'type' => 1, 'url' => 1]));
    }

    public function test_sitemap_lists_static_pages_and_projects(): void
    {
        $h = $this->admin();
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Proje B']]], $h);

        [$status, $xml] = $this->render('/sitemap.xml');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<loc>https://kodmob.test/projeler/proje-b/</loc>', $xml);
        $this->assertStringContainsString('hreflang="x-default"', $xml);
    }

    /** Büyük site: /sitemap.xml parçaların dizini; her parça yalnızca kendi kayıtları (50 bin adres sınırı). */
    public function test_large_sitemap_is_split_into_parts(): void
    {
        $now = Clock::now();
        $rows = [];
        for ($i = 1; $i <= Renderer::SITEMAP_PART + 1; $i++) {
            $rows[] = ['type' => 'km_project', 'status' => 'publish', 'position' => $i, 'title' => "P$i", 'created_at' => $now, 'updated_at' => $now,
                'data' => json_encode(['locales' => ['tr' => ['status' => 'publish', 'source' => null]], 'i18n' => ['tr' => ['title' => "P$i", 'slug' => "p-$i"]]])];
        }
        foreach (array_chunk($rows, 500) as $part) {
            DB::table('contents')->insert($part);
        }

        [$status, $index] = $this->render('/sitemap.xml');
        $this->assertSame(200, $status);
        $this->assertStringContainsString('<sitemapindex', $index);
        foreach (['pages', 'project-1', 'project-2'] as $part) {
            $this->assertStringContainsString('<loc>https://kodmob.test/sitemap-'.$part.'.xml</loc>', $index);
        }
        // Tür parçasında son değişiklik (kayıtlarının en yenisi); sabit sayfalarda tarih uydurulmaz.
        $this->assertStringContainsString('sitemap-project-2.xml</loc><lastmod>', $index);
        $this->assertStringContainsString('sitemap-pages.xml</loc></sitemap>', $index);
        // Tarayıcıda okunabilir görünüm (XSLT yerine betik): dizinde ve parçada; XML geçerli kalır.
        foreach ([$index, $this->render('/sitemap-project-2.xml')[1]] as $xml) {
            $this->assertStringContainsString('<xhtml:script src="/assets/sitemap/sitemap.js" defer="defer" data-site="', $xml);
            $this->assertNotFalse(simplexml_load_string($xml), 'geçerli XML');
        }
        $this->assertFileExists(base_path('../kodmob-frontend/public/assets/sitemap/sitemap.js'));
        $this->assertFileExists(base_path('../kodmob-frontend/public/assets/sitemap/sitemap.css'));

        [, $last] = $this->render('/sitemap-project-2.xml');
        $this->assertSame(1, substr_count($last, '<url>'), 'ikinci parça yalnızca sınırı aşan kayıt');
        $this->assertStringContainsString('/projeler/p-'.(Renderer::SITEMAP_PART + 1).'/', $last);
        [, $pages] = $this->render('/sitemap-pages.xml');
        $this->assertStringContainsString('<loc>https://kodmob.test/projeler/</loc>', $pages);
        $this->assertStringNotContainsString('/projeler/p-1/', $pages);
        $this->assertSame(404, $this->render('/sitemap-yok.xml')[0]);

        // IndexNow'a elle gönderim parçaların değil sayfaların adreslerini alır.
        $urls = (new Renderer(Router::load(Paths::siteRoot())))->sitemapUrls(10000);
        $this->assertContains('https://kodmob.test/projeler/p-'.(Renderer::SITEMAP_PART + 1).'/', $urls);
        $this->assertNotContains('https://kodmob.test/sitemap-pages.xml', $urls);
    }

    /**
     * Seçici önbellek (PageCache::forget): kayıt değişince yalnızca onu gösteren sayfalar gider. Blog sayfası projeyi
     * göstermez, kalır; başka projenin sayfası yeni projeyi yalnızca "benzerler"de gösterir (etiketsiz), kalır.
     */
    public function test_content_change_forgets_only_the_pages_that_show_it(): void
    {
        $h = $this->admin();
        $harman = $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman']]], $h)->json('id');
        $this->postJson('/v1/admin/content/projects', ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Bostan']]], $h);
        $cached = fn (string $path, int $status = 200) => is_file(Paths::pageCache().'/'.SitePage::cacheName($path, $status, 'html'));
        foreach (['/', '/blog/', '/projeler/', '/projeler/harman/', '/projeler/bostan/', '/projeler/yok/'] as $path) {
            $this->render($path);
        }
        $this->assertTrue($cached('/projeler/yok/', 404));

        $this->putJson("/v1/admin/content/projects/$harman", ['status' => 'publish', 'i18n' => ['tr' => ['title' => 'Harman', 'summary' => 'Yeni']]], $h)->assertOk();

        $this->assertFalse($cached('/'), 'ana sayfa projeleri listeler');
        $this->assertFalse($cached('/projeler/'));
        $this->assertFalse($cached('/projeler/harman/'), 'kaydın kendi sayfası');
        $this->assertFalse($cached('/projeler/yok/', 404), '404 sayfaları her değişiklikte (yeni kayıt o adresi almış olabilir)');
        $this->assertTrue($cached('/blog/'), 'projeleri göstermeyen sayfa kalır');
        $this->assertTrue($cached('/projeler/bostan/'), 'başka kaydın sayfası kalır');

        // Blog yazısı: proje sayfaları kalır, blog listesi gider.
        $this->render('/');
        $this->postJson('/v1/admin/content/posts', ['status' => 'publish', 'title' => 'Yazı', 'locale' => 'tr', 'html' => '<p>Metin</p>'], $h)->assertCreated();
        $this->assertFalse($cached('/blog/'));
        $this->assertTrue($cached('/'), 'ana sayfa yazıları göstermiyor (test profilinde)');
        $this->assertTrue($cached('/projeler/bostan/'));
    }

    public function test_content_change_flushes_page_cache(): void
    {
        $this->render('/');
        $this->assertNotEmpty(glob(Paths::pageCache().'/*.html'));
        $this->putJson('/v1/settings', ['values' => ['site.phone' => '1']], $this->admin());
        $this->assertEmpty(glob(Paths::pageCache().'/*.html'));
    }
}
