<?php

namespace Tests\Unit;

use App\Core\Http\TrustedProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/** TRUSTED_PROXIES: `cloudflare` Cloudflare'in aralıklarına, başka adresten gelen `X-Forwarded-For` yok sayılır. */
class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);
        parent::tearDown();
    }

    private function ip(string $remote): ?string
    {
        return Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => '203.0.113.7'])->getClientIp();
    }

    public function test_cloudflare_keyword_trusts_only_cloudflare(): void
    {
        TrustedProxies::apply('cloudflare, 10.0.0.1');

        $this->assertSame('203.0.113.7', $this->ip('172.64.1.2'));
        $this->assertSame('203.0.113.7', $this->ip('10.0.0.1'));
        $this->assertSame('198.51.100.9', $this->ip('198.51.100.9'));
        $this->assertFalse(TrustedProxies::open('cloudflare'));
        $this->assertTrue(TrustedProxies::open('10.0.0.1, *'));
        $this->assertSame([], TrustedProxies::resolve(''));
    }
}
