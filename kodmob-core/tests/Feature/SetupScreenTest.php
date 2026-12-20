<?php

namespace Tests\Feature;

use App\Core\Setup\DeployCheck;
use App\Core\Setup\SetupController;
use App\Core\Support\PanelUrl;
use App\Modules\Auth\Models\User;
use App\Modules\Content\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kurulum ekranı (/api/v1/setup): panel bağlantısı yönetimin kökü, temiz kurulum (yedek, veritabanı baştan,
 * isteğe bağlı görseller; onay alan adıyla) ve .htaccess'in yönetimi açıp açmadığı.
 */
class SetupScreenTest extends TestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = str_repeat('s9', 16);
        config(['kodmob.setup_token' => $this->token]);
    }

    public function test_panel_baglantisi_eski_panel_degil_yonetimin_koku(): void
    {
        $this->admin();
        $response = $this->get('/v1/setup?token='.$this->token)->assertOk()->assertSee('kurulum daha önce tamamlanmış');
        $response->assertSee('href="'.PanelUrl::base().'/"', false);
        $this->assertStringNotContainsString('/panel/', $response->getContent());
    }

    public function test_kurulumdan_sonra_yonetim_baglantisi(): void
    {
        DB::table('users')->delete();
        $this->post('/v1/setup?token='.$this->token, ['username' => 'gelistirici', 'email' => 'dev@kodmob.test', 'password' => 'Gizli-sifre-2026', 'password_confirmation' => 'Gizli-sifre-2026'])
            ->assertOk()->assertSee('Kurulum tamam.')->assertSee('href="'.PanelUrl::base().'/"', false)->assertDontSee('/panel/', false);
    }

    public function test_temiz_kurulum_onay_yanlissa_hicbir_sey_silinmez(): void
    {
        $this->admin();
        $users = DB::table('users')->count();
        $this->post('/v1/setup?token='.$this->token, ['action' => 'clean', 'confirm' => 'baska.com'])
            ->assertOk()->assertSee('onay için alan adını')->assertSee('kurulum daha önce tamamlanmış');
        $this->assertSame($users, DB::table('users')->count());
        $this->assertSame([], glob(Backup::dir().'/*'.SetupController::CLEAN_SNAPSHOT.'*') ?: []);
    }

    public function test_temiz_kurulum_yedek_alir_veritabanini_bosaltir_ilk_kurulum_formunu_gosterir(): void
    {
        $this->admin();
        DB::table('contents')->insert(['type' => 'page', 'title' => 'Eski', 'status' => 'publish', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        File::ensureDirectoryExists($this->mediaRoot.'/2026/12');
        file_put_contents($this->mediaRoot.'/2026/12/eski.jpg', 'x');
        file_put_contents($this->mediaRoot.'/.htaccess', 'deny');
        // Onay: ekranda yazan alan adı (isteğin alan adı).
        $page = (string) $this->get('/v1/setup?token='.$this->token)->assertOk()->assertSee('Her şeyi sil ve baştan kur')->getContent();
        $this->assertSame(1, preg_match('#alan adını yazın: <code>([^<]+)</code>#', $page, $m));
        $this->assertStringNotContainsString('Bu pakette örnek içerik var', $page);
        $host = $m[1];

        // Görseller işaretlenmezse kalır.
        $this->post('/v1/setup?token='.$this->token, ['action' => 'clean', 'confirm' => $host])
            ->assertOk()->assertSee('Temiz kurulum yapıldı.')->assertSee('Sistem Yöneticisi hesabı')->assertDontSee('Her şeyi sil ve baştan kur');
        $this->assertSame(0, DB::table('users')->count());
        $this->assertSame(0, DB::table('contents')->count());
        $this->assertFileExists($this->mediaRoot.'/2026/12/eski.jpg');
        $snapshots = glob(Backup::dir().'/*'.SetupController::CLEAN_SNAPSHOT.'*.json') ?: [];
        $this->assertCount(1, $snapshots);
        $this->assertSame(Backup::FORMAT, json_decode((string) file_get_contents($snapshots[0]), true)['format'] ?? null);

        // Pakette örnek içerik varsa temizlik bölümü haber verir; temizlikten sonra form yükleme kutusunu gösterir.
        file_put_contents(Backup::dir().'/'.SetupController::SEED, '{}');
        $this->get('/v1/setup?token='.$this->token)->assertOk()->assertSee('Paketle gelen içeriği yükle');

        // Yeniden kurulur, sonra görsellerle birlikte temizlenir.
        $this->post('/v1/setup?token='.$this->token, ['username' => 'gelistirici', 'email' => 'dev@kodmob.test', 'password' => 'Gizli-sifre-2026', 'password_confirmation' => 'Gizli-sifre-2026'])
            ->assertOk()->assertSee('Kurulum tamam.');
        $this->post('/v1/setup?token='.$this->token, ['action' => 'clean', 'confirm' => strtoupper($host), 'media' => '1'])
            ->assertOk()->assertSee('1 görsel dosyası silindi')->assertSee('Paketle gelen içeriği yükle');
        $this->assertFileExists(Backup::dir().'/'.SetupController::SEED);
        $this->assertFileDoesNotExist($this->mediaRoot.'/2026/12/eski.jpg');
        $this->assertDirectoryDoesNotExist($this->mediaRoot.'/2026');
        $this->assertFileExists($this->mediaRoot.'/.htaccess');
        $this->assertSame(0, User::query()->count());
    }

    public function test_temiz_kurulum_yalnizca_jetonla(): void
    {
        $this->admin();
        $users = DB::table('users')->count();
        $this->post('/v1/setup?token=yanlis-jeton', ['action' => 'clean', 'confirm' => 'localhost'])->assertNotFound();
        $this->assertSame($users, DB::table('users')->count());
    }

    public function test_htaccess_yonetimi_aciyor_mu(): void
    {
        $yeni = "RewriteCond %{DOCUMENT_ROOT}/\$1/index.html -f\n    RewriteRule ^(yonetim|manage)/[^.]+$ /\$1/index.html [L]\n";
        $eski = "    RewriteRule ^(panel|_ui)(/|$) - [E=KM_NOINDEX:1]\n    RewriteRule ^panel/[^.]+$ /panel/index.html [L]\n";
        $this->assertTrue(DeployCheck::routesPanel($yeni, 'yonetim'));
        $this->assertTrue(DeployCheck::routesPanel($yeni, 'manage'));
        $this->assertFalse(DeployCheck::routesPanel($eski, 'yonetim'));
        $this->assertTrue(DeployCheck::routesPanel($eski, 'panel'));
        // Yalnızca arama motoru kuralı (yönlendirme değil) yetmez.
        $this->assertFalse(DeployCheck::routesPanel("RewriteRule ^(panel|yonetim|manage|_ui)(/|$) - [E=KM_NOINDEX:1]\n", 'yonetim'));
    }
}
