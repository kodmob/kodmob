<?php

namespace Tests\Feature;

use App\Core\Extensions\Extensions;
use App\Core\Extensions\PackageLicenses;
use App\Core\Security\Capability;
use App\Core\Security\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

/**
 * Derlemesiz paket kurulumu (Araç Pazarı › Keşfet › Kur; ToolInstaller::fromCatalog, K11–K12): yalnızca katalogdaki
 * paket, indirilenin özeti tutmalı; kurulunca anında araç olur ve tabloları kurulur; güncelleme ve kaldırma (tablolar
 * kalır). Ücretli paket lisans anahtarıyla, kodu lisans sunucusunun verdiği adresten (PackageLicenses); vitrin kopyası
 * kurulmaz.
 */
class PackageInstallTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../fixtures/extensions/merhaba';

    private string $root;

    private string $catalog;

    /** Sahte indirme adresinin verdiği zip (Http::fake birikir: kapanış güncel olanı okur). */
    private string $download = '';

    protected function setUp(): void
    {
        // Kurulumun paket klasörü testte boş bir geçici klasör (uygulama açılmadan bilinsin).
        $this->root = sys_get_temp_dir().'/km-test-paket-'.uniqid('', true);
        @mkdir($this->root.'/extensions', 0755, true);
        putenv('KODMOB_EXTENSIONS='.$this->root.'/extensions');
        $_ENV['KODMOB_EXTENSIONS'] = $_SERVER['KODMOB_EXTENSIONS'] = $this->root.'/extensions';
        Extensions::forget();
        parent::setUp();
        config(['kodmob.marketplace_url' => '']);
        $this->catalog = storage_path('framework/marketplace.json');
        Http::fake(['paket.test/*' => fn () => Http::response($this->download)]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        @unlink($this->catalog);
        @unlink(storage_path('app/package-licenses.json'));
        putenv('KODMOB_EXTENSIONS');
        unset($_ENV['KODMOB_EXTENSIONS'], $_SERVER['KODMOB_EXTENSIONS']);
        Extensions::forget();
        parent::tearDown();
    }

    /** Örnek paketin zip'i: `version` ve tablosuyla (`$fields` tanımı değiştirir). */
    private function package(string $version, array $fields = []): string
    {
        $dir = $this->root.'/kaynak-'.$version.'-'.uniqid();
        File::copyDirectory(self::FIXTURE, $dir);
        $manifest = json_decode((string) file_get_contents($dir.'/kodmob-tool.json'), true);
        file_put_contents($dir.'/kodmob-tool.json', json_encode($fields + ['version' => $version] + $manifest));
        File::ensureDirectoryExists($dir.'/database/migrations');
        file_put_contents($dir.'/database/migrations/2026_01_01_000000_create_merhaba_notes.php', <<<'PHP'
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('merhaba_notes', function (Blueprint $table) {
                        $table->id();
                        $table->string('text');
                    });
                }

                public function down(): void
                {
                    Schema::dropIfExists('merhaba_notes');
                }
            };
            PHP);
        $zip = new ZipArchive;
        $zip->open($file = $dir.'.zip', ZipArchive::CREATE);
        foreach (File::allFiles($dir) as $f) {
            $zip->addFile($f->getPathname(), 'merhaba-main/'.str_replace('\\', '/', $f->getRelativePathname()));
        }
        $zip->close();

        return (string) file_get_contents($file);
    }

    private function publish(string $version, string $body, ?string $sha = null): void
    {
        file_put_contents($this->catalog, json_encode(['tools' => [[
            'key' => 'merhaba', 'label' => 'Merhaba', 'description' => 'Örnek', 'version' => $version, 'kodmob' => '>=2.4',
            'download' => 'https://paket.test/merhaba.zip', 'sha256' => $sha ?? hash('sha256', $body), 'verified' => true,
        ]]]));
        $this->download = $body;
    }

    public function test_install_update_and_remove_from_catalog(): void
    {
        $h = $this->admin();
        $body = $this->package('0.1.0');

        // Özeti tutmayan paket kurulmaz.
        $this->publish('0.1.0', $body, str_repeat('0', 64));
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertStatus(422);
        $this->assertDirectoryDoesNotExist($this->root.'/extensions/merhaba');

        // Katalogda olmayan kurulmaz; klasör ya da zip yolu anahtar sayılmaz.
        $this->putJson('/v1/system/tools/olmayan/package', [], $h)->assertStatus(422);

        // Kur: anında araç olur (Kurulu'da, açık), tablosu kurulur, işlem geçmişinde.
        $this->publish('0.1.0', $body);
        $res = $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertOk()
            ->assertJsonPath('installed.version', '0.1.0')->assertJsonPath('installed.updated', false)->json();
        $tool = collect($res['items'])->firstWhere('key', 'merhaba');
        $this->assertSame(['extension', true, true], [$tool['source'], $tool['installed'], $tool['enabled']]);
        $this->assertTrue(Schema::hasTable('merhaba_notes'));
        $this->assertSame([], $res['catalog'], 'kurulan paket Keşfet\'ten düşer');
        $this->assertTrue(DB::table('events')->where('event_type', 'tools.package_installed')->exists());

        // Güncelleme: katalogda yeni sürüm → Kurulu › Güncelle.
        $newer = $this->package('0.2.0');
        $this->publish('0.2.0', $newer);
        $this->getJson('/v1/system/tools', $h)->assertJsonPath('updates.merhaba', '0.2.0')->assertJsonPath('installable', true);
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertOk()->assertJsonPath('installed.updated', true)->assertJsonPath('installed.version', '0.2.0');
        $this->getJson('/v1/system/tools', $h)->assertJsonPath('updates', []);

        // Kaldır: klasör gider, tablosu ve verisi kalır; çatının modülü kaldırılamaz.
        DB::table('merhaba_notes')->insert(['text' => 'kalır']);
        $this->deleteJson('/v1/system/tools/merhaba/package', [], $h)->assertOk();
        $this->assertDirectoryDoesNotExist($this->root.'/extensions/merhaba');
        $this->assertSame(1, DB::table('merhaba_notes')->count());
        $this->deleteJson('/v1/system/tools/blog/package', [], $h)->assertStatus(422);
    }

    /** Ücretli paketin katalog kaydı: vitrin (shell) indirmesi ve lisans sunucusu. */
    private function publishPaid(string $version, string $shell): void
    {
        file_put_contents($this->catalog, json_encode(['tools' => [[
            'key' => 'merhaba', 'label' => 'Merhaba', 'description' => 'Ücretli örnek', 'version' => $version, 'kodmob' => '>=2.4',
            'download' => 'https://paket.test/merhaba-vitrin.zip', 'sha256' => hash('sha256', $shell), 'verified' => true,
            'commercial' => [
                'price' => 1000, 'currency' => 'TRY', 'prices' => ['USD' => 20, 'EUR' => 20, 'GBP' => 5], 'period' => 'once',
                'purchase_url' => 'https://satis.test/merhaba', 'server' => 'https://lisans.test/api/', 'product' => 'merhaba',
            ],
        ]]]));
    }

    public function test_paid_package_installs_with_a_license_key_from_the_license_server(): void
    {
        $h = $this->admin();
        $key = 'KML1.eyJjb2RlIjoiQUJDIn0.aW16YQ';
        $full = $this->package('1.0.0');
        $grant = ['status' => 200, 'body' => ['url' => 'https://paket.test/merhaba-1.0.0.zip', 'sha256' => hash('sha256', $full), 'version' => '1.0.0', 'product' => 'merhaba']];
        Http::fake(['lisans.test/*' => function () use (&$grant) {
            return Http::response($grant['body'], $grant['status']);
        }]);
        $this->download = $full;
        $this->publishPaid('1.0.0', 'vitrin');

        // Keşfet: anahtarla kurulur; fiyatlar para birimine göre (bilinmeyen birim düşer).
        $row = collect($this->getJson('/v1/system/tools', $h)->assertOk()->json('catalog'))->firstWhere('key', 'merhaba');
        $this->assertTrue($row['licensed']);
        $this->assertTrue($row['downloadable']);
        $this->assertSame(['TRY' => 1000, 'USD' => 20, 'EUR' => 20], $row['commercial']['prices']);
        $this->assertSame(['https://lisans.test/api', 'merhaba', 'once'], [$row['commercial']['server'], $row['commercial']['product'], $row['commercial']['period']]);

        // Anahtarsız ya da bozuk anahtarla kurulmaz; katalogdaki vitrin hiç indirilmez.
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertStatus(422)->assertJsonPath('details.fields.license', fn ($m) => str_contains($m, 'https://satis.test/merhaba'));
        $this->putJson('/v1/system/tools/merhaba/package', ['license' => 'anahtar-değil'], $h)->assertStatus(422);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'merhaba-vitrin'));

        // Lisans sunucusu reddederse iletisiyle.
        $grant = ['status' => 403, 'body' => ['code' => 'km_license_device_limit', 'message' => 'Cihaz sınırı aşıldı.']];
        $this->putJson('/v1/system/tools/merhaba/package', ['license' => $key], $h)->assertStatus(422)
            ->assertJsonPath('details.fields.license', fn ($m) => str_contains($m, 'Cihaz sınırı aşıldı.'));

        // Özet tutmazsa kurulmaz.
        $grant = ['status' => 200, 'body' => ['url' => 'https://paket.test/merhaba-1.0.0.zip', 'sha256' => str_repeat('0', 64)]];
        $this->putJson('/v1/system/tools/merhaba/package', ['license' => $key], $h)->assertStatus(422);
        $this->assertDirectoryDoesNotExist($this->root.'/extensions/merhaba');

        // Kurulur: sunucuya anahtar, cihaz ve ürün gider; anahtar şifreli saklanır (düz yazı yok).
        $grant = ['status' => 200, 'body' => ['url' => 'https://paket.test/merhaba-1.0.0.zip', 'sha256' => hash('sha256', $full), 'version' => '1.0.0']];
        $this->putJson('/v1/system/tools/merhaba/package', ['license' => $key], $h)->assertOk()->assertJsonPath('installed.version', '1.0.0');
        $this->assertDirectoryExists($this->root.'/extensions/merhaba');
        Http::assertSent(fn ($request) => $request->url() === 'https://lisans.test/api/v1/license/download'
            && $request['key'] === $key && $request['product'] === 'merhaba' && preg_match('/^[0-9a-f]{32}$/', $request['device']));
        $stored = (string) file_get_contents(storage_path('app/package-licenses.json'));
        $this->assertStringNotContainsString($key, $stored);
        $this->assertSame($key, PackageLicenses::key('merhaba'));

        // Güncelleme anahtarı yeniden sormaz; kaldırınca saklanan anahtar da gider.
        $newer = $this->package('1.1.0');
        $this->download = $newer;
        $grant['body'] = ['url' => 'https://paket.test/merhaba-1.1.0.zip', 'sha256' => hash('sha256', $newer), 'version' => '1.1.0'];
        $this->publishPaid('1.1.0', 'vitrin');
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertOk()->assertJsonPath('installed.version', '1.1.0')->assertJsonPath('installed.updated', true);
        $this->deleteJson('/v1/system/tools/merhaba/package', [], $h)->assertOk();
        $this->assertNull(PackageLicenses::key('merhaba'));
        $this->assertFileDoesNotExist(storage_path('app/package-licenses.json'));
    }

    public function test_shell_copy_and_a_different_package_are_never_installed(): void
    {
        $h = $this->admin();
        // Vitrin kopyası (shell: true) zip'ten de kurulmaz.
        $shell = $this->package('1.0.0', ['shell' => true]);
        $this->upload($h, '1.0.0', false, $shell)->assertStatus(422)->assertJsonPath('details.fields.file', fn ($m) => str_contains($m, 'vitrin'));
        $this->publish('1.0.0', $shell);
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertStatus(422);
        $this->assertDirectoryDoesNotExist($this->root.'/extensions/merhaba');

        // Katalogda "merhaba" diye indirilen başka anahtarlı paket kurulmaz.
        $other = $this->package('1.0.0', ['key' => 'baska-paket', 'namespace' => 'KodmobTools\\BaskaPaket', 'panel' => []]);
        $this->publish('1.0.0', $other);
        $this->putJson('/v1/system/tools/merhaba/package', [], $h)->assertStatus(422)->assertJsonPath('details.fields.source', fn ($m) => str_contains($m, 'baska-paket'));
        $this->assertDirectoryDoesNotExist($this->root.'/extensions/baska-paket');
    }

    /** Yüklenen zip (panelin Zip'ten yükle'si gibi). */
    private function upload(array $h, string $version, bool $update = false, ?string $body = null)
    {
        $path = $this->root.'/yuklenen-'.uniqid().'.zip';
        file_put_contents($path, $body ?? $this->package($version));

        return $this->withHeaders($h + ['Accept' => 'application/json'])
            ->post('/v1/system/tools/upload', ['file' => new UploadedFile($path, 'merhaba.zip', 'application/zip', null, true), 'update' => $update ? '1' : '0']);
    }

    public function test_upload_installs_asks_before_overwrite_and_can_be_disabled(): void
    {
        $h = $this->admin();
        // Zip değil ya da tanımsız paket kurulmaz.
        $this->upload($h, '0.1.0', false, 'zip değil')->assertStatus(422);

        // Kur: anında araç, tablosu kurulu, işlem geçmişinde.
        $this->upload($h, '0.1.0')->assertOk()->assertJsonPath('installed.key', 'merhaba')->assertJsonPath('installed.updated', false);
        $this->assertDirectoryExists($this->root.'/extensions/merhaba');
        $this->assertTrue(Schema::hasTable('merhaba_notes'));
        $this->assertTrue(DB::table('events')->where('event_type', 'tools.package_uploaded')->exists());

        // Kurulu pakete onaysız yazılmaz (sürümler panelde sorulur); onayla güncellenir.
        $this->upload($h, '0.2.0')->assertStatus(409)->assertJsonPath('code', 'km_package_installed')
            ->assertJsonPath('details.package.installed', '0.1.0')->assertJsonPath('details.package.version', '0.2.0');
        $this->upload($h, '0.2.0', true)->assertOk()->assertJsonPath('installed.updated', true)->assertJsonPath('installed.version', '0.2.0');

        // Paket PHP kodu taşır (sunucuda çalışır): Araç Pazarı'nı gören özel rol kuramaz, kaldıramaz; yalnızca Yönetici.
        // (Bu projede sistem sayfaları Sistem Yöneticisi rolünün yetkisinde: km_manage_system; çatıda km_manage_settings.)
        $role = Roles::create(['label' => 'Ayar sorumlusu', 'caps' => [Capability::ACCESS_PANEL, Capability::MANAGE_SYSTEM]]);
        $settings = $this->as($role['slug'], 'ayarci');
        $this->getJson('/v1/system/tools', $settings)->assertOk()->assertJsonPath('uploadable', false);
        $this->upload($settings, '0.3.0', true)->assertStatus(403);
        $this->putJson('/v1/system/tools/merhaba/package', [], $settings)->assertStatus(403);
        $this->deleteJson('/v1/system/tools/merhaba/package', [], $settings)->assertStatus(403);
        $this->assertDirectoryExists($this->root.'/extensions/merhaba');

        // .env ile kapatılır.
        config(['kodmob.package_upload' => false]);
        $this->getJson('/v1/system/tools', $h)->assertJsonPath('uploadable', false);
        $this->upload($h, '0.3.0', true)->assertStatus(422);
    }
}
