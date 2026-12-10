<?php

namespace Tests\Feature;

use App\Core\Security\Csp;
use Tests\TestCase;

/**
 * İçerik Güvenliği Politikası (Core\Security\Csp): temel politika render.php ve .htaccess ile aynı; modül / kayıt
 * yalnızca izinli yönergeleri ve geçerli kaynakları genişletir; .htaccess satırı eşitlenir.
 */
class CspTest extends TestCase
{
    protected function tearDown(): void
    {
        Csp::reset();
        parent::tearDown();
    }

    public function test_base_policy_matches_the_deployed_htaccess_and_render_php(): void
    {
        $base = Csp::basePolicy();
        $htaccess = (string) file_get_contents(base_path('../kodmob-frontend/public/.htaccess'));
        $this->assertStringContainsString('Header always set Content-Security-Policy "'.$base."; frame-ancestors 'none'\"", $htaccess);
        $this->assertStringContainsString('$csp = "'.$base.'";', (string) file_get_contents(public_path('render.php')));
    }

    public function test_sources_are_validated(): void
    {
        $this->assertTrue(Csp::valid('img-src', 'https://tile.openstreetmap.org'));
        $this->assertTrue(Csp::valid('img-src', 'https://*.basemaps.cartocdn.com'));
        $this->assertTrue(Csp::valid('connect-src', 'https://api.ornek.com:8443/v1'));
        $this->assertTrue(Csp::valid('worker-src', 'blob:'));
        $this->assertFalse(Csp::valid('connect-src', 'blob:'));
        // Çerçevede yalnızca panelin ürettiği blob (PDF önizleme / yazdırma); data: çerçeve değil.
        $this->assertTrue(Csp::valid('frame-src', 'blob:'));
        $this->assertFalse(Csp::valid('frame-src', 'data:'));
        $this->assertFalse(Csp::valid('script-src', 'https://cdn.ornek.com'));
        $this->assertFalse(Csp::valid('style-src', 'https://fonts.ornek.com'));
        $this->assertFalse(Csp::valid('img-src', 'http://tile.ornek.com'));
        $this->assertFalse(Csp::valid('img-src', '*'));
        $this->assertFalse(Csp::valid('img-src', "'unsafe-inline'"));
        $this->assertFalse(Csp::valid('img-src', 'https://ornek.com"; script-src *'));

        $this->assertSame('https://*.tile.ornek.com', Csp::origin('https://{s}.tile.ornek.com/{z}/{x}/{y}.png'));
        $this->assertSame('https://tile.openstreetmap.org', Csp::origin('https://tile.openstreetmap.org/{z}/{x}/{y}.png'));
        $this->assertNull(Csp::origin('http://tile.ornek.com/{z}/{x}/{y}.png'));
    }

    public function test_registered_sources_extend_only_allowed_directives_and_reach_htaccess(): void
    {
        Csp::allow('img-src', 'https://tile.ornek.com', 'https://tile.ornek.com', 'javascript:alert(1)');
        Csp::allow('worker-src', 'blob:');
        Csp::allow('script-src', 'https://kotu.ornek.com');
        $directives = Csp::directives();
        $this->assertSame(["'self'", 'data:', 'blob:', 'https://tile.ornek.com'], $directives['img-src']);
        $this->assertSame(["'self'", 'blob:'], $directives['worker-src']);
        $this->assertSame(Csp::BASE['script-src'], $directives['script-src']);

        $file = sys_get_temp_dir().'/km-csp-'.uniqid('', true).'.htaccess';
        file_put_contents($file, "<If x>\n        Header always set Content-Security-Policy \"".Csp::basePolicy()."; frame-ancestors 'none'\"\n</If>\n");
        $this->assertTrue(Csp::syncHtaccess($file, Csp::policy()));
        $text = (string) file_get_contents($file);
        $this->assertStringContainsString("img-src 'self' data: blob: https://tile.ornek.com;", $text);
        $this->assertStringContainsString("worker-src 'self' blob:; frame-ancestors 'none'\"", $text);
        $this->assertSame(1, substr_count($text, 'Content-Security-Policy'));
        $this->assertNull(Csp::syncHtaccess($file.'.yok', Csp::policy()));
        @unlink($file);

        $result = Csp::sync();
        $this->assertTrue($result['file']);
        $this->assertSame(Csp::policy(), json_decode((string) file_get_contents(Csp::file()), true)['policy']);
    }
}
