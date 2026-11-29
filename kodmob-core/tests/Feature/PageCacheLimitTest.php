<?php

namespace Tests\Feature;

use App\Core\Content\PageCache;
use App\Core\Support\Paths;
use App\Modules\Site\Render\Router;
use App\Modules\Site\Render\SitePage;
use Tests\TestCase;

/**
 * Önbellek şişirme: her farklı bulunamayan adres (/a1, /a2…) önbelleğe ayrı dosya yazıyordu; giriş yapmamış biri
 * milyonlarca adresle paylaşımlı hostingin disk / dosya sayısı kotasını doldurabilirdi. 404 dosyaları sınırlı
 * (PageCache::NOT_FOUND_MAX), içerik değişince sayaç sıfırlanır, süresi geçmiş önbellek her gün silinir.
 */
class PageCacheLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PageCache::flush();
    }

    protected function tearDown(): void
    {
        PageCache::flush();
        parent::tearDown();
    }

    private function render(string $path): int
    {
        $router = Router::load(Paths::siteRoot());

        return (new SitePage($router))->render($router->match($path), $path)[0];
    }

    private function cached(string $path): bool
    {
        return is_file(PageCache::dir().'/'.SitePage::cacheName($path, 404, 'html'));
    }

    public function test_not_found_pages_stop_being_cached_at_the_limit(): void
    {
        $this->assertSame(404, $this->render('/yok-1/'));
        $this->assertTrue($this->cached('/yok-1/'), 'sınırın altında 404 önbelleğe girer (tekrarlanan eski adresler hızlı)');
        $this->assertSame(1, PageCache::notFoundCount());

        // Sınır doldu: sayfa yine 404 döner ama diske yazılmaz.
        file_put_contents(PageCache::dir().'/tags/'.PageCache::NOT_FOUND.'.txt', str_repeat(str_repeat('0', 32)."-404.html\n", PageCache::NOT_FOUND_MAX));
        $this->assertSame(404, $this->render('/yok-2/'));
        $this->assertFalse($this->cached('/yok-2/'), 'sınır aşılınca 404 önbelleğe yazılmaz');

        // İçerik değişince (türetilmiş çıktılar silinir) 404'ler ve sayaç da gider.
        PageCache::content('projects');
        $this->assertFalse($this->cached('/yok-1/'));
        $this->assertSame(0, PageCache::notFoundCount());
        $this->render('/yok-3/');
        $this->assertTrue($this->cached('/yok-3/'));
    }

    public function test_prune_removes_expired_files_and_recounts(): void
    {
        $this->render('/eski/');
        $this->render('/yeni/');
        $old = PageCache::dir().'/'.SitePage::cacheName('/eski/', 404, 'html');
        touch($old, time() - PageCache::MAX_AGE - 60);

        $this->assertSame(1, PageCache::prune());
        $this->assertFileDoesNotExist($old);
        $this->assertTrue($this->cached('/yeni/'));
        $this->assertSame(1, PageCache::notFoundCount(), 'sayaç kalan dosyalara göre');
    }
}
