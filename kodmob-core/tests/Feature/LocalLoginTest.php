<?php

namespace Tests\Feature;

use App\Core\Setup\LocalDefaults;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Yerel kurulumda şifresiz giriş (`kodmob:giris`: tek kullanımlık geçiş anahtarı, panel `?gecis=`) ve geliştiricinin
 * kişisel yerel ayarı (`LocalDefaults`: ~/.kodmob/yerel.json, kodmob:install'ın yöneticisi).
 */
class LocalLoginTest extends TestCase
{
    private function link(string ...$args): string
    {
        $this->assertSame(0, Artisan::call('kodmob:giris', [...$args, '--yazdir' => true]));

        return trim(Artisan::output());
    }

    public function test_tek_kullanimlik_baglanti_oturum_acar_ikinci_kez_acmaz(): void
    {
        $this->admin('ayse');
        $url = $this->link();
        $this->assertMatchesRegularExpression('#/panel/\?gecis=[0-9a-f]{48}$#', $url);
        $token = substr($url, strrpos($url, '=') + 1);

        $this->postJson('/v1/auth/handoff', ['token' => $token])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/v1/auth/handoff', ['token' => $token])->assertForbidden();
    }

    public function test_belirli_yonetici_yoksa_ve_canlida_calismaz(): void
    {
        $this->admin('ayse');
        $this->assertSame(1, Artisan::call('kodmob:giris', ['username' => 'yok', '--yazdir' => true]));
        $this->app['env'] = 'production';
        $this->assertSame(1, Artisan::call('kodmob:giris', ['--yazdir' => true]));
        $this->assertStringContainsString('canlı', Artisan::output());
    }

    public function test_kisisel_yerel_ayar_okunur_bozuksa_bos(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'kmyerel');
        putenv("KODMOB_YEREL={$file}");
        try {
            file_put_contents($file, json_encode(['admin' => 'ayse', 'email' => 'a@ornek.test', 'password' => 'yerel-sifre-123', 'fazla' => 1]));
            $this->assertSame(['admin' => 'ayse', 'email' => 'a@ornek.test', 'password' => 'yerel-sifre-123'], LocalDefaults::read());
            file_put_contents($file, '{bozuk');
            $this->assertSame([], LocalDefaults::read());
        } finally {
            putenv('KODMOB_YEREL');
            @unlink($file);
        }
    }
}
