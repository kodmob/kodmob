<?php

namespace Tests\Feature;

use App\Core\Content\EdgeCache;
use App\Core\Content\PageCache;
use App\Core\Settings\SettingsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kenar önbelleği (A6, Core\Content\EdgeCache): ayar render.php'ye derlenir; sayfa önbelleği silinince Cloudflare istek
 * başına bir kez temizlenir; kapalıyken hiçbir şey gönderilmez.
 */
class EdgeCacheTest extends TestCase
{
    public function test_settings_compile_and_changes_purge_once(): void
    {
        $fail = false;
        Http::fake(['api.cloudflare.com/*' => function () use (&$fail) {
            return $fail ? Http::response(['success' => false], 403) : Http::response(['success' => true]);
        }]);
        $h = $this->admin();

        // Kapalı: başlık yok, temizlik yok.
        PageCache::flush();
        $this->app->terminate();
        Http::assertNothingSent();

        // Panelden açılınca render.php'nin dosyası yazılır (en az 60 sn).
        $this->putJson('/v1/settings', ['values' => [EdgeCache::ENABLED => true, EdgeCache::TTL => 900, EdgeCache::ZONE => 'zone123', EdgeCache::TOKEN => 'gizli-anahtar']], $h)->assertOk();
        $this->assertSame(['ttl' => 900], json_decode((string) file_get_contents(EdgeCache::file()), true));
        // Ayarı kaydetmek sayfaları siler: o isteğin sonunda bir temizlik.
        Http::assertSentCount(1);

        // Bir istekte birden çok silme: istek sonunda tek temizlik.
        PageCache::flush();
        PageCache::content('projects', 'project.1');
        $this->app->terminate();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.cloudflare.com/client/v4/zones/zone123/purge_cache'
            && $r['purge_everything'] === true && $r->hasHeader('Authorization', 'Bearer gizli-anahtar'));

        // Cloudflare hata dönerse sessizce günlüğe (ziyaretçi ve panel etkilenmez).
        $fail = true;
        $this->assertFalse(EdgeCache::purge());

        SettingsService::instance()->set(EdgeCache::ENABLED, false);
        EdgeCache::compile();
        $this->assertSame(['ttl' => 0], json_decode((string) file_get_contents(EdgeCache::file()), true));
    }
}
