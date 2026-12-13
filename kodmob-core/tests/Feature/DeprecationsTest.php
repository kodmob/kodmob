<?php

namespace Tests\Feature;

use App\Core\Health\Health;
use App\Core\Support\Clock;
use App\Core\Support\Deprecations;
use App\Core\Support\Options;
use Tests\TestCase;

/**
 * Kullanımdan kalkan yüzey (docs/gelistirici/11-kararlilik.md): eski adres çalışmayı sürdürür, kullanıldığı Sistem
 * Sağlığı › Eski kullanım'da görünür; sözleşmede `deprecated`.
 */
class DeprecationsTest extends TestCase
{
    public function test_old_content_address_still_works_and_shows_up_in_health(): void
    {
        $admin = $this->admin();
        $this->assertNotContains('deprecations', array_column(Health::report()['sections'], 'key'), 'Kullanım yokken kart çıkmaz.');

        $this->getJson('/v1/content/posts', $admin)->assertOk();
        $this->assertCount(0, Deprecations::found(), 'Yeni adres eski kullanım sayılmaz.');

        $this->getJson('/v1/admin/content/posts', $admin)->assertOk();
        $found = Deprecations::found();
        $this->assertSame(['admin-content'], array_column($found, 'key'));
        $this->assertSame('2.0', $found[0]['removal']);
        $this->assertStringStartsWith('GET /v1/admin/content/{type} (', $found[0]['where'][0]);

        $card = collect(Health::report()['sections'])->firstWhere('key', 'deprecations') ?? [];
        $this->assertSame('warn', $card['level']);
        $this->assertStringContainsString('2.0', $card['flags'][0]['text']);
        $this->assertStringContainsString('v1/content/', $card['flags'][0]['fix']);
    }

    public function test_seen_writes_at_most_hourly_and_old_uses_expire(): void
    {
        Deprecations::seen('admin-content', 'GET /v1/admin/media');
        $first = Options::get('deprecations_seen')['admin-content']['GET /v1/admin/media'];
        Deprecations::seen('admin-content', 'GET /v1/admin/media');
        $this->assertSame($first, Options::get('deprecations_seen')['admin-content']['GET /v1/admin/media']);

        Options::set('deprecations_seen', ['admin-content' => ['GET /v1/admin/media' => Clock::later('-31 days')]]);
        $this->assertCount(0, Deprecations::found(), '30 günden eski kullanım düşer.');
    }

    public function test_contract_marks_old_addresses_deprecated(): void
    {
        $this->artisan('kodmob:contracts', ['--check' => true])->assertSuccessful();
        $openapi = json_decode((string) file_get_contents(base_path('../docs/contracts/openapi.json')), true);
        $this->assertTrue($openapi['paths']['/v1/admin/content/{type}']['get']['deprecated'] ?? false);
        $this->assertArrayNotHasKey('deprecated', $openapi['paths']['/v1/content/{type}']['get']);
    }
}
