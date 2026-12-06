<?php

namespace Tests\Feature;

use App\Core\Extensions\Extensions;
use App\Core\Health\Health;
use App\Core\Setup\Deploy;
use App\Core\Setup\DeployCheck;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Canlıya yüklemeden sonra (Core\Setup\Deploy, DeployCheck; `php artisan kodmob:deploy`): paketin iki yarısı aynı
 * derlemeden mi, canlı ortam ayarları, paketlerin bekleyen tabloları, Sistem Sağlığı'nın Kurulum kartı.
 */
class DeployTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->storage.'/deploy-'.uniqid();
        File::ensureDirectoryExists($this->dir.'/site');
        config(['kodmob.site_root' => $this->dir.'/site']);
    }

    protected function tearDown(): void
    {
        @unlink(base_path(Deploy::BUILD_FILE));
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** İki yarının derleme bilgisi: çekirdeğinki kodmob-core/km-build.json, sitenin km-manifest.json `build`. */
    private function builds(?string $core, ?string $site, ?string $version = null): void
    {
        $build = static fn (string $id) => ['id' => $id, 'product' => 'deneme', 'version' => $version ?? (string) config('kodmob.version'), 'commit' => 'abc1234', 'dirty' => false, 'built_at' => '2026-12-06T10:00:00Z', 'content' => false];
        @unlink(base_path(Deploy::BUILD_FILE));
        if ($core !== null) {
            file_put_contents(base_path(Deploy::BUILD_FILE), json_encode($build($core)));
        }
        file_put_contents($this->dir.'/site/km-manifest.json', json_encode(['siteUrl' => 'http://localhost', 'routes' => []] + ($site !== null ? ['build' => $build($site)] : [])));
    }

    /** @return array<string,array<string,mixed>> anahtar → denetim */
    private function checks(): array
    {
        return array_column(DeployCheck::run(), null, 'key');
    }

    public function test_both_halves_must_come_from_the_same_package(): void
    {
        $this->builds(null, null);
        $this->assertSame('info', $this->checks()['build']['level'], 'geliştirme kurulumu: paket bilgisi yok');

        $this->builds('b1', 'b1');
        $checks = $this->checks();
        $this->assertSame('ok', $checks['build']['level']);
        $this->assertStringContainsString('deneme', $checks['build']['detail']);
        $this->assertSame('ok', $checks['version']['level']);

        // public_html eski paketten kaldı: hata, komut 1 döner.
        $this->builds('b2', 'b1');
        $this->assertSame('error', $this->checks()['build']['level']);
        $this->artisan('kodmob:deploy', ['--check' => true])->expectsOutputToContain('farklı paketlerden')->assertExitCode(1);

        // Yalnızca bir yarı paketten: uyarı.
        $this->builds('b1', null);
        $this->assertSame('warn', $this->checks()['build']['level']);

        // Çekirdeğin dosyaları karışık (paketin sürümü çalışanınkinden farklı).
        $this->builds('b3', 'b3', '0.0.1');
        $this->assertSame('error', $this->checks()['version']['level']);
    }

    public function test_live_environment_settings(): void
    {
        $this->builds('b1', 'b1');
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'app.url' => 'http://localhost']);
        $checks = $this->checks();
        $this->assertSame('error', $checks['app_debug']['level'], 'canlıda hata ayrıntıları açık');
        $this->assertSame('warn', $checks['app_url']['level'], 'canlıda https değil');
        $this->assertSame('ok', $checks['app_env']['level']);

        config(['app.debug' => false, 'app.url' => 'https://ornek.test']);
        $checks = $this->checks();
        $this->assertSame('ok', $checks['app_debug']['level']);
        $this->assertSame('warn', $checks['site_url']['level'], 'site başka adres için derlenmiş');

        // Kurulum bitti (yönetici var) ama jeton dolu: uyarı.
        $this->admin();
        config(['kodmob.setup_token' => str_repeat('t', 32)]);
        $this->assertSame('warn', $this->checks()['setup_token']['level']);
        $this->app['env'] = 'testing';
    }

    public function test_pending_package_tables_are_counted(): void
    {
        // Çalışırken eklenen paket: tablosu henüz kurulmadı (kurulumun "tablo güncellemesi bekliyor"u).
        $root = $this->dir.'/extensions';
        File::copyDirectory(__DIR__.'/../fixtures/extensions/merhaba', $root.'/merhaba');
        File::ensureDirectoryExists($root.'/merhaba/database/migrations');
        file_put_contents($root.'/merhaba/database/migrations/2026_12_06_000000_create_merhaba_deploy.php', "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration {\n    public function up(): void {}\n};\n");
        config(['kodmob.extensions_path' => $root]);
        Extensions::forget();

        $this->assertContains('2026_12_06_000000_create_merhaba_deploy', Health::pendingMigrations());
        $this->assertSame('error', $this->checks()['tables']['level']);

        config(['kodmob.extensions_path' => null]);
        Extensions::forget();
    }

    public function test_deploy_command_applies_then_checks(): void
    {
        $this->builds('b1', 'b1');
        $this->artisan('kodmob:deploy')
            ->expectsOutputToContain('Tablolar')
            ->expectsOutputToContain('Sürüm ve paket');
        $this->assertSame([], Health::pendingMigrations());

        // JSON: düzey, uygulanan adımlar, denetimler.
        $this->artisan('kodmob:deploy', ['--check' => true, '--json' => true])->expectsOutputToContain('"checks"');
    }

    public function test_health_report_has_the_deploy_card_without_repeating_security(): void
    {
        $this->builds('b2', 'b1');
        $card = collect(Health::report()['sections'])->firstWhere('key', 'deploy');
        $this->assertNotNull($card);
        $this->assertSame('critical', $card['level']);
        $texts = implode(' ', array_column($card['flags'], 'text'));
        $this->assertStringContainsString('farklı paketlerden', $texts);
        $this->assertStringNotContainsString('APP_DEBUG', $texts, 'Güvenlik kartında');
    }
}
