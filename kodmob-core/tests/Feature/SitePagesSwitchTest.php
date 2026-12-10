<?php

namespace Tests\Feature;

use App\Core\Support\Paths;
use App\Modules\Site\Pages\PageSwitch;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Tests\TestCase;

/**
 * Sayfalar › etkin / pasif (Site\Pages\PageSwitch; K28): profilin derlenmiş sayfası silinmez, kapatılır. Kapalı sayfa
 * ziyaretçiye 404, site haritasında ve llms.txt'te yok, ona giden bağlantılar gizli. Test sitesinin ana sayfası
 * `/blog/`'a bağlanır (tests/fixtures/site/tr/index.html).
 */
class SitePagesSwitchTest extends TestCase
{
    private function render(string $path): array
    {
        $router = Router::load(Paths::siteRoot());

        return (new SitePage($router))->render($router->match($path), $path, '');
    }

    public function test_compiled_page_turns_off_and_on(): void
    {
        $h = $this->admin();
        $this->assertSame(200, $this->render('/blog/')[0]);
        $this->assertStringContainsString('<a href="/blog/"', $this->render('/')[1]);

        $this->putJson('/v1/admin/site-pages/blog', ['active' => false], $h)->assertOk()
            ->assertJsonPath('name', 'blog')->assertJsonPath('active', false);
        $this->assertSame(['blog'], PageSwitch::off());
        $this->assertSame(404, $this->render('/blog/')[0]);
        // Bağlantı gizli; site haritasında ve llms.txt'te yok.
        $this->assertStringContainsString('<a hidden href="/blog/"', $this->render('/')[1]);
        $this->assertStringNotContainsString('<loc>https://kodmob.test/blog/</loc>', $this->render('/sitemap.xml')[1]);
        $this->assertStringNotContainsString('https://kodmob.test/blog/)', $this->render('/llms.txt')[1]);
        // Sayfalar listesi durumu bilir.
        $this->assertSame(['blog'], $this->getJson('/v1/admin/layouts', $h)->assertOk()->json('off'));
        $this->assertDatabaseHas('events', ['event_type' => 'site_pages.toggled', 'subject_label' => 'blog']);

        $this->putJson('/v1/admin/site-pages/blog', ['active' => true], $h)->assertOk()->assertJsonPath('active', true);
        $this->assertSame([], PageSwitch::off());
        $this->assertSame(200, $this->render('/blog/')[0]);
        $this->assertStringContainsString('<loc>https://kodmob.test/blog/</loc>', $this->render('/sitemap.xml')[1]);
    }

    public function test_block_page_is_unpublished_keeping_its_fields_and_can_be_deleted(): void
    {
        $h = $this->admin();
        $id = (int) $this->postJson('/v1/admin/content/pages', ['status' => 'publish', 'locales' => ['tr' => ['status' => 'publish']], 'i18n' => ['tr' => ['title' => 'Yaz Kampanyası', 'description' => 'Yüzde yirmi indirim.']]], $h)
            ->assertCreated()->json('id');
        $this->assertSame(200, $this->render('/yaz-kampanyasi/')[0]);

        $this->putJson("/v1/admin/site-pages/page@{$id}", ['active' => false], $h)->assertOk()->assertJsonPath('active', false);
        $this->assertSame(404, $this->render('/yaz-kampanyasi/')[0]);
        $item = $this->getJson("/v1/admin/content/pages/{$id}", $h)->assertOk();
        $this->assertSame(['draft', 'Yüzde yirmi indirim.'], [$item->json('status'), $item->json('i18n.tr.description')], 'yalnızca durum değişir');
        $this->assertDatabaseHas('events', ['event_type' => 'site_pages.toggled', 'subject_label' => 'Yaz Kampanyası']);

        $this->putJson("/v1/admin/site-pages/page@{$id}", ['active' => true], $h)->assertOk();
        $this->assertSame(200, $this->render('/yaz-kampanyasi/')[0]);
        // Yayınlama yetkisi olmayan yayından kaldıramaz; olmayan sayfa 404.
        $this->putJson("/v1/admin/site-pages/page@{$id}", ['active' => false], $this->as('author'))->assertForbidden();
        $this->putJson('/v1/admin/site-pages/page@999999', ['active' => false], $h)->assertNotFound();

        $this->deleteJson("/v1/admin/content/pages/{$id}", [], $h)->assertNoContent();
        $this->assertNotSame(200, $this->render('/yaz-kampanyasi/')[0]);
    }

    public function test_home_templates_and_unknown_pages_cannot_be_switched(): void
    {
        $h = $this->admin();
        foreach (['home', 'notFound', 'page', 'post', 'olmayan'] as $name) {
            $this->putJson("/v1/admin/site-pages/{$name}", ['active' => false], $h)->assertStatus(422);
        }
        $this->assertSame([], PageSwitch::off());
        // Yetki: sayfaları yönetemeyen düzenleyemez.
        $this->putJson('/v1/admin/site-pages/blog', ['active' => false], $this->as('author'))->assertForbidden();
    }
}
