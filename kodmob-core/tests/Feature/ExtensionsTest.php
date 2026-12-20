<?php

namespace Tests\Feature;

use App\Core\Exceptions\ValidationException;
use App\Core\Extensions\Extensions;
use App\Core\Extensions\Marketplace;
use App\Core\Extensions\ToolInstaller;
use App\Core\Extensions\ToolManifest;
use App\Core\Extensions\ToolScaffold;
use App\Core\Http\MessageCatalog;
use App\Core\Modules;
use App\Core\Security\Capability;
use App\Core\Settings\SettingsRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use ZipArchive;

/**
 * Araç paketleri (Core\Extensions; docs/arac-paketi.md). Paket klasörü testte tests/fixtures/extensions:
 * içindeki `merhaba` `kodmob:tool new merhaba --label=Merhaba --author=Kodmob` çıktısıdır.
 */
class ExtensionsTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../fixtures/extensions';

    private string $temp;

    protected function setUp(): void
    {
        // Paketler uygulama açılırken yüklenir (modüller, uçlar): klasör ondan önce bilinsin.
        $path = realpath(self::FIXTURES);
        putenv('KODMOB_EXTENSIONS='.$path);
        $_ENV['KODMOB_EXTENSIONS'] = $_SERVER['KODMOB_EXTENSIONS'] = $path;
        Extensions::forget();
        parent::setUp();
        $this->temp = sys_get_temp_dir().'/km-test-tools-'.uniqid('', true);
        File::ensureDirectoryExists($this->temp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);
        putenv('KODMOB_EXTENSIONS');
        unset($_ENV['KODMOB_EXTENSIONS'], $_SERVER['KODMOB_EXTENSIONS']);
        Extensions::forget();
        parent::tearDown();
    }

    public function test_package_dictionary_translates_names(): void
    {
        // 6.0, K96: paketin metinlerinin İngilizcesi kendi messages.en.json'unda; sayfa adı isteğin dilinde.
        $file = self::FIXTURES.'/merhaba/messages.en.json';
        file_put_contents($file, json_encode([MessageCatalog::code('Merhaba') => 'Hello', MessageCatalog::code('Merhaba sayfası.') => '']));
        MessageCatalog::forget();
        try {
            $admin = $this->admin();
            $this->getJson('/v1/extensions', $admin + ['X-Kodmob-Lang' => 'en'])->assertOk()->assertJsonPath('pages.0.label', 'Hello');
            $this->getJson('/v1/extensions', $admin + ['X-Kodmob-Lang' => 'tr'])->assertOk()->assertJsonPath('pages.0.label', 'Merhaba');
            $this->assertSame('Hello', MessageCatalog::text('Merhaba', 'en'));
            $this->assertArrayHasKey(MessageCatalog::code('Merhaba aracı: ne işe yaradığını bir cümleyle yazın.'), MessageCatalog::package(Extensions::loaded()['merhaba']));
        } finally {
            @unlink($file);
            MessageCatalog::forget();
        }
    }

    public function test_package_dictionary_has_block_texts_and_named_error_arrays(): void
    {
        // 1.7: paketin blok tanımı (ad, açıklama, alanlar, seçenekler) ve Schema::fail'e giden dizinin mesajları
        // (adı $errors olmasa da) kataloğa girer; sayfa düzenleyici kişinin dilinde gösterir.
        $block = self::FIXTURES.'/merhaba/blocks/selam';
        File::ensureDirectoryExists($block);
        file_put_contents($block.'/block.json', json_encode(['label' => 'Selam kutusu', 'description' => 'Ziyaretçiye selam verir.', 'fields' => [
            ['name' => 'boy', 'type' => 'select', 'label' => 'Boyut', 'options' => ['sm' => 'Küçük', 'lg' => 'Büyük']],
        ]], JSON_UNESCAPED_UNICODE));
        file_put_contents($this->temp.'/Ornek.php', <<<'PHP'
        <?php
        $hatalar = [];
        $hatalar['ad'] = 'Adı yazın.';
        $hatalar[$alan] = $alan === 'enlem' ? 'Enlem geçersiz.' : 'Boylam geçersiz.';
        $satir['tur'] = 'Bu kataloğa girmez.';
        Schema::fail($hatalar);
        PHP);
        try {
            $codes = MessageCatalog::package(Extensions::loaded()['merhaba']);
            foreach (['Selam kutusu', 'Ziyaretçiye selam verir.', 'Boyut', 'Küçük', 'Büyük'] as $text) {
                $this->assertArrayHasKey(MessageCatalog::code($text), $codes, $text);
            }
            $this->assertSame(['Adı yazın.', 'Boylam geçersiz.', 'Enlem geçersiz.'], collect(MessageCatalog::scan($this->temp))->values()->sort()->values()->all());
        } finally {
            File::deleteDirectory($block);
        }
    }

    public function test_package_config_file_reads_env_into_config(): void
    {
        // Paketin config/<ad>.php'si birleşir: .env değeri ayar önbelleğine de girer (önbellekte env() boş döner).
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/merhaba');
        File::ensureDirectoryExists($this->temp.'/merhaba/config');
        file_put_contents($this->temp.'/merhaba/config/merhaba_test.php', "<?php\n\nreturn ['greeting' => env('KM_TEST_GREETING', 'yok')];\n");
        $path = (string) realpath($this->temp);
        putenv('KM_TEST_GREETING=Selam');
        putenv('KODMOB_EXTENSIONS='.$path);
        $_ENV['KODMOB_EXTENSIONS'] = $_SERVER['KODMOB_EXTENSIONS'] = $path;
        Extensions::forget();
        try {
            $this->refreshApplication();

            $this->assertSame(['merhaba_test'], array_keys(Extensions::configs()));
            $this->assertSame('Selam', config('merhaba_test.greeting'));
        } finally {
            putenv('KM_TEST_GREETING');
        }
    }

    public function test_installed_tool_is_a_module_with_capability_setting_and_routes(): void
    {
        $this->assertContains('merhaba', Modules::installed());
        $this->assertContains('merhaba', Modules::keys(), 'kurulu paket açık başlar');
        $this->assertArrayHasKey('km_use_merhaba', Capability::all());
        $this->assertNotNull(SettingsRegistry::get('merhaba.greeting'));

        $h = $this->admin();
        $this->getJson('/v1/tools/merhaba', $h)->assertOk()->assertJsonPath('message', 'Merhaba!');
        $this->getJson('/v1/tools/merhaba', $this->as('editor'))->assertForbidden();
        $this->getJson('/v1/tools/merhaba')->assertUnauthorized();

        $tools = $this->getJson('/v1/system/tools', $h)->assertOk()->assertJsonPath('problems', [])->json('items');
        $item = collect($tools)->firstWhere('key', 'merhaba');
        $this->assertEquals(['source' => 'extension', 'kind' => 'tool', 'version' => '0.1.0', 'author' => 'Kodmob', 'license' => 'MIT', 'installed' => true, 'enabled' => true], array_intersect_key($item, array_flip(['source', 'kind', 'version', 'author', 'license', 'installed', 'enabled'])));

        // Paketin uçları da çatının kurallarına uyar: her uç `cap:` ister.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_contains($route->uri(), 'tools/merhaba')) {
                $this->assertNotEmpty(array_filter($route->gatherMiddleware(), static fn ($m) => is_string($m) && str_starts_with($m, 'cap:km_use_merhaba')), $route->uri());
                $this->assertContains('module:merhaba', $route->gatherMiddleware());
            }
        }
    }

    public function test_tool_turns_off_per_project(): void
    {
        $h = $this->admin();
        $this->putJson('/v1/system/tools/merhaba', ['enabled' => false], $h)->assertOk()->assertJsonPath('enabled', false);
        $this->assertNotContains('merhaba', Modules::keys());
        $this->getJson('/v1/tools/merhaba', $h)->assertNotFound();
        $this->putJson('/v1/system/tools/merhaba', ['enabled' => true], $h)->assertOk();
        $this->getJson('/v1/tools/merhaba', $h)->assertOk();
    }

    public function test_runtime_panel_pages_and_files(): void
    {
        // Derlemesiz panel sayfası: tanımdan; dosya adresleri sürümlü.
        $page = collect($this->getJson('/v1/extensions')->assertOk()->json('pages'))->firstWhere('key', 'merhaba');
        $this->assertSame(['merhaba', 'merhaba', 'km_use_merhaba', 'content', 'merhaba'], [$page['key'], $page['path'], $page['can'], $page['section'], $page['tool']]);
        $this->assertSame('/api/v1/extensions/merhaba/panel/merhaba.js?v=0.1.0', $page['script']);

        $js = $this->get('/v1/extensions/merhaba/panel/merhaba.js')->assertOk();
        $this->assertStringStartsWith('text/javascript', (string) $js->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', (string) $js->headers->get('Cache-Control'));
        $this->assertStringContainsString("from '/panel/sdk.js'", (string) file_get_contents($js->baseResponse->getFile()->getPathname()));
        $this->get('/v1/extensions/merhaba/panel/merhaba.html')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');

        // PHP kodu, tanım, klasör dışı ve bilinmeyen uzantı verilmez; kapalı paket yok.
        $this->get('/v1/extensions/merhaba/php/MerhabaModule.php')->assertNotFound();
        // `..` güvenlik katmanında 403, denetleyiciye ulaşırsa 404.
        $this->assertContains($this->get('/v1/extensions/merhaba/panel/../kodmob-tool.json')->status(), [403, 404]);
        $this->get('/v1/extensions/merhaba/panel/merhaba.php')->assertNotFound();
        // Rehber klasörü (4f2b, K91) denetleyiciye ulaşır: dosya yoksa paketin 404'ü.
        $this->getJson('/v1/extensions/merhaba/guides/yok.html')->assertNotFound()->assertJsonPath('code', 'km_not_found');
        $this->putJson('/v1/system/tools/merhaba', ['enabled' => false], $this->admin())->assertOk();
        // Kapalı paketin sayfası listede yok.
        $this->assertNotContains('merhaba', array_column($this->getJson('/v1/extensions')->json('pages') ?? [], 'key'));
        $this->get('/v1/extensions/merhaba/panel/merhaba.js')->assertNotFound();
    }

    public function test_broken_incompatible_and_conflicting_packages_are_not_loaded(): void
    {
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/eski');
        $this->rewrite($this->temp.'/eski', ['key' => 'eski', 'kodmob' => '>=0.1 <1', 'panel' => []]);
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/jarvis');
        $this->rewrite($this->temp.'/jarvis', ['key' => 'jarvis', 'panel' => []]);
        File::ensureDirectoryExists($this->temp.'/bozuk');
        file_put_contents($this->temp.'/bozuk/kodmob-tool.json', '{"key": "bozuk"');
        File::ensureDirectoryExists($this->temp.'/tanimsiz'); // tanımı olmayan klasör paket sayılmaz
        // 4.x modülü: kanca yöntemleri var, arayüzleri yok (sessizce ayarsız ve açılışsız çalışmasın).
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/dortlu');
        $this->rewrite($this->temp.'/dortlu', ['key' => 'dortlu', 'namespace' => 'KodmobTools\\Dortlu', 'module' => 'DortluModule', 'panel' => []]);
        File::cleanDirectory($this->temp.'/dortlu/php');
        file_put_contents($this->temp.'/dortlu/php/DortluModule.php', <<<'PHP'
            <?php

            namespace KodmobTools\Dortlu;

            use App\Core\Hooks\ProvidesCapabilities;
            use App\Core\Module;

            final class DortluModule extends Module implements ProvidesCapabilities
            {
                public function capabilities(): array
                {
                    return [];
                }

                public function settings(): array
                {
                    return [];
                }

                public function boot(): void {}
            }
            PHP);

        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        $this->assertSame([], Extensions::loaded());
        $problems = Extensions::problems();
        $this->assertSame(['bozuk', 'dortlu', 'eski', 'jarvis'], array_keys($problems));
        $this->assertSame('Kodmob 5.0 öncesi modül: settings() için ProvidesSettings, boot() için Boots arayüzü eksik; paket yüklenmedi.', $problems['dortlu']);
        $this->assertStringContainsString('uyumsuz', $problems['eski']);
        $this->assertStringContainsString('çakışıyor', $problems['jarvis']);
        $this->assertStringContainsString('bozuk', $problems['bozuk']);
    }

    /** Tanımların denetimi önbellekte: paket tanımı değişmedikçe yeniden denetlenmez, değişince hemen. */
    public function test_manifest_checks_are_cached_until_the_manifest_changes(): void
    {
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/paketler/merhaba');
        file_put_contents($this->temp.'/paketler/merhaba/kodmob-tool.json', '{"key": "merhaba"');
        config(['kodmob.extensions_path' => $this->temp.'/paketler']);
        Extensions::cacheTo($cache = $this->temp.'/kodmob-extensions.php');
        try {
            Extensions::forget();
            $this->assertArrayHasKey('merhaba', Extensions::problems());
            $this->assertFileExists($cache);

            // Önbellekteki sonuç kullanılır: dosya elle bozulunca da (tanım aynı) aynı sonuç.
            $stored = include $cache;
            $root = array_key_first($stored['roots']);
            $stored['roots'][$root]['merhaba']['error'] = 'önbellekten';
            file_put_contents($cache, '<?php return '.var_export($stored, true).';');
            Extensions::forget();
            $this->assertSame('önbellekten', Extensions::problems()['merhaba']);

            // Tanım değişince yeniden denetlenir.
            File::copy(self::FIXTURES.'/merhaba/kodmob-tool.json', $this->temp.'/paketler/merhaba/kodmob-tool.json');
            Extensions::forget();
            $this->assertSame([], Extensions::problems());
            $this->assertSame(['merhaba'], array_keys(Extensions::loaded()));
            $this->assertSame(Extensions::loaded()['merhaba']->data, ToolManifest::read($this->temp.'/paketler/merhaba')->data);
        } finally {
            Extensions::cacheTo(false);
        }
    }

    /** Modülün modülü (`requires`): takıldığı araç kapalıyken çalışmaz ve açılamaz; durumu korunur. */
    public function test_tool_that_requires_another_follows_it(): void
    {
        File::copyDirectory(self::FIXTURES.'/merhaba', $this->temp.'/merhaba');
        ToolScaffold::create($this->temp, 'merhaba-ek', 'Merhaba ek');
        $this->rewrite($this->temp.'/merhaba-ek', ['requires' => ['merhaba']]);
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        $h = $this->admin();

        $this->assertSame(['merhaba'], Modules::requires('merhaba-ek'));
        $this->assertSame(['merhaba-ek'], Modules::dependents('merhaba'));
        $this->assertContains('merhaba-ek', Modules::keys());

        $this->putJson('/v1/system/tools/merhaba', ['enabled' => false], $h)->assertOk();
        $this->assertNotContains('merhaba-ek', Modules::keys(), 'takıldığı araç kapalı');
        $item = collect($this->getJson('/v1/system/tools', $h)->json('items'))->firstWhere('key', 'merhaba-ek');
        $this->assertSame([false, true, ['merhaba']], [$item['enabled'], $item['waiting'], $item['requires']]);

        $this->putJson('/v1/system/tools/merhaba-ek', ['enabled' => true], $h)->assertStatus(422)->assertJsonPath('details.fields.key', 'Merhaba ek için önce Merhaba açılmalı.');
        $this->putJson('/v1/system/tools/merhaba', ['enabled' => true], $h)->assertOk();
        $this->assertContains('merhaba-ek', Modules::keys(), 'yeniden açılınca kendi durumuyla döner');

        // Kendine ya da geçersiz anahtara takılamaz.
        $this->rewrite($this->temp.'/merhaba-ek', ['requires' => ['merhaba-ek']]);
        Extensions::forget();
        $this->assertArrayHasKey('merhaba-ek', Extensions::problems());
    }

    /** Ücretli modül iskeleti (`kodmob:tool new --ticari`): MIT yerine ticari LICENSE, sözleşme şablonu; paket yine yüklenir. */
    public function test_commercial_scaffold_has_commercial_license_and_still_loads(): void
    {
        ToolScaffold::create($this->temp, 'stok-pro', 'Stok Pro', 'Örnek Yazılım', true);
        $dir = $this->temp.'/stok-pro';
        $this->assertStringContainsString('AÇIK KAYNAK DEĞİLDİR', file_get_contents($dir.'/LICENSE'));
        $this->assertStringContainsString('Copyright (c) '.date('Y').' Örnek Yazılım', file_get_contents($dir.'/LICENSE'));
        $this->assertSame('Ticari', json_decode(file_get_contents($dir.'/kodmob-tool.json'), true)['license']);
        $this->assertStringContainsString('Ticari: bkz. LICENSE', file_get_contents($dir.'/README.md'));
        $agreement = file_get_contents($dir.'/LISANS-SOZLESMESI.md');
        $this->assertStringContainsString('Stok Pro', $agreement, 'şablondaki modül adı doldurulur');
        $this->assertStringNotContainsString('[Modülün adı]', $agreement);

        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        $this->assertArrayHasKey('stok-pro', Extensions::loaded());
        $this->assertSame('Ticari', Extensions::loaded()['stok-pro']->data['license']);

        ToolScaffold::create($this->temp, 'acik-arac', 'Açık araç');
        $this->assertStringStartsWith('MIT License', file_get_contents($this->temp.'/acik-arac/LICENSE'), 'varsayılan MIT');
        $this->assertFileDoesNotExist($this->temp.'/acik-arac/LISANS-SOZLESMESI.md');
    }

    /**
     * Tek modül sözleşmesi (docs/modul-sozlesmesi-raporu.md): yayımcıya göre ayrıcalık yok. Kodmob'un paketi de
     * (`Kodmob\` ad alanı, temel yapı) aynı klasörden aynı kurallarla yüklenir, kurulu olduğu sürece kuruludur ve
     * kaldırılabilir. Paketlere kapalı olan yalnızca çatının kendi modüllerinin anahtarlarıdır (Modules::framework).
     */
    public function test_kodmob_packages_have_no_special_treatment(): void
    {
        ToolScaffold::create($this->temp, 'resmi', 'Resmî deneme');
        foreach (File::allFiles($this->temp.'/resmi') as $file) {
            file_put_contents($file->getPathname(), str_replace('KodmobTools\\', 'Kodmob\\', (string) file_get_contents($file->getPathname())));
        }
        $this->rewrite($this->temp.'/resmi', ['kind' => 'base']);
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();
        $h = $this->admin();

        $tool = Extensions::loaded()['resmi'] ?? null;
        $this->assertNotNull($tool, json_encode(Extensions::problems(), JSON_UNESCAPED_UNICODE));
        $this->assertSame([ToolManifest::COMMUNITY, 'Kodmob\\Resmi'], [$tool->source, $tool->data['namespace']]);
        $this->assertFalse(Extensions::reserved('resmi'));
        $this->assertTrue(Extensions::reserved('jarvis'), 'çatının modülünün anahtarı paketlere kapalı');
        $this->assertTrue(Extensions::reserved('users'), 'çekirdek modülünün anahtarı da');
        $this->assertContains('resmi', Modules::installed());

        $item = collect($this->getJson('/v1/system/tools', $h)->json('items'))->firstWhere('key', 'resmi');
        $this->assertSame(['extension', true, 'base'], [$item['source'], $item['installed'], $item['kind']]);
        $this->putJson('/v1/system/tools/resmi', ['enabled' => false], $h)->assertStatus(422);
        $this->putJson('/v1/system/tools/resmi/install', ['installed' => false], $h)->assertStatus(422);
        $this->deleteJson('/v1/system/tools/resmi/package', [], $h)->assertOk();
        $this->assertDirectoryDoesNotExist($this->temp.'/resmi');
    }

    /** Çatıya katılan paket (6.0: Site üyeliği, K65): eski kurulumdaki kopyası yüklenmez, nedeni görünür; yeniden kurulamaz. */
    public function test_retired_package_is_not_loaded(): void
    {
        ToolScaffold::create($this->temp, 'uyelik', 'Site üyeliği');
        rename($this->temp.'/uyelik', $this->temp.'/members');
        $this->rewrite($this->temp.'/members', ['key' => 'members']);
        config(['kodmob.extensions_path' => $this->temp]);
        Extensions::forget();

        $this->assertArrayNotHasKey('members', Extensions::loaded());
        $this->assertStringContainsString('çatıya katıldı', Extensions::problems()['members'] ?? '');
        $this->assertTrue(Extensions::reserved('members'), 'yeniden kurulamaz');
        $this->expectException(ValidationException::class);
        ToolScaffold::create($this->temp.'/yeni', 'members', 'Site üyeliği');
    }

    public function test_removing_a_linked_package_keeps_its_source(): void
    {
        // Çatının deposunda paketler kaynağa bağlantıdır (tools/paketler.mjs bagla): kaldırınca yalnızca bağlantı gider.
        ToolScaffold::create($this->temp.'/kaynak', 'bagli', 'Bağlı deneme');
        File::ensureDirectoryExists($this->temp.'/kurulu');
        if (! @symlink($this->temp.'/kaynak/bagli', $this->temp.'/kurulu/bagli')) {
            $this->markTestSkipped('Bu sistemde PHP sembolik bağlantı açamıyor (Windows; CI Linux\'ta çalışır).');
        }
        config(['kodmob.extensions_path' => $this->temp.'/kurulu']);
        Extensions::forget();

        $this->deleteJson('/v1/system/tools/bagli/package', [], $this->admin())->assertOk();
        $this->assertFalse(is_link($this->temp.'/kurulu/bagli'));
        $this->assertFileExists($this->temp.'/kaynak/bagli/kodmob-tool.json');
    }

    public function test_manifest_rules_and_version_constraints(): void
    {
        $this->assertTrue(ToolManifest::satisfies('>=2.4 <3', '2.4.0'));
        $this->assertTrue(ToolManifest::satisfies('^2.4', '2.9.1'));
        $this->assertFalse(ToolManifest::satisfies('^2.5', '2.4.0'));
        $this->assertFalse(ToolManifest::satisfies('^2.4', '3.0.0'));
        $this->assertFalse(ToolManifest::satisfies('>=2.4.1', '2.4.0'));
        $this->assertTrue(ToolManifest::satisfies('2.4', '2.4.0'));
        $this->assertFalse(ToolManifest::satisfies('her sürüm', '2.4.0'));

        File::copyDirectory(self::FIXTURES.'/merhaba', $dir = $this->temp.'/merhaba');
        $this->rewrite($dir, ['namespace' => 'App\\Merhaba', 'version' => '1', 'author' => '']);
        try {
            ToolManifest::read($dir);
            $this->fail('geçersiz tanım okunmamalı');
        } catch (ValidationException $e) {
            $this->assertSame(['author', 'version', 'namespace'], array_keys($e->details()['fields']));
        }
    }

    public function test_app_pages_in_the_manifest(): void
    {
        // App'in sayfası (6.0, K63): adres ve ad Türkçe / İngilizce'ye düzgünleşir, şablon dil başına olabilir.
        File::copyDirectory(self::FIXTURES.'/merhaba', $dir = $this->temp.'/merhaba');
        File::ensureDirectoryExists($dir.'/app');
        foreach (['app/merhaba.js', 'app/merhaba.tr.html', 'app/tek.html'] as $file) {
            file_put_contents($dir.'/'.$file, '');
        }
        $page = ['key' => 'merhaba', 'path' => ['tr' => 'merhaba', 'en' => 'hello'], 'label' => ['tr' => 'Merhaba', 'en' => 'Hello'], 'icon' => 'star', 'script' => 'app/merhaba.js', 'template' => 'app/merhaba.{lang}.html'];
        $this->rewrite($dir, ['app' => [['group' => 'Tanımlar'] + $page, ['key' => 'tek', 'path' => 'tek', 'label' => 'Tek', 'can' => 'verified', 'section' => 'account', 'menu' => false, 'script' => 'app/merhaba.js', 'template' => 'app/tek.html']]]);
        $tool = ToolManifest::read($dir);
        $this->assertSame([['tr' => 'merhaba', 'en' => 'hello'], 'merhaba', '', true, 50], [$tool->appPages[0]['path'], $tool->appPages[0]['section'], $tool->appPages[0]['can'], $tool->appPages[0]['menu'], $tool->appPages[0]['order']]);
        $this->assertSame([['tr' => 'tek', 'en' => 'tek'], ['tr' => 'Tek'], 'account', 'verified', false], [$tool->appPages[1]['path'], $tool->appPages[1]['label'], $tool->appPages[1]['section'], $tool->appPages[1]['can'], $tool->appPages[1]['menu']]);
        // Menüdeki başlık (tema motoru) isteğe bağlı: verilirse ad gibi dil → metin, verilmezse alan yok.
        $this->assertSame(['tr' => 'Tanımlar'], $tool->appPages[0]['group']);
        $this->assertArrayNotHasKey('group', $tool->appPages[1]);

        // App'in kendi sayfası ve adresi, olmayan dosya, geçersiz koşul, iki kez aynı adres reddedilir.
        $bad = [
            ['key' => 'overview'] + $page,
            ['path' => 'hesabim/merhaba'] + $page,
            ['path' => 'hesabim', 'section' => 'account'] + $page,
            ['path' => 'bildirimler/merhaba', 'section' => 'account'] + $page,
            ['template' => 'app/yok.html'] + $page,
            ['script' => 'panel/merhaba.js'] + $page,
            ['can' => 'org.owner'] + $page,
            ['group' => ['en' => 'Setup']] + $page,
        ];
        foreach ($bad as $i => $entry) {
            $this->rewrite($dir, ['app' => [$entry]]);
            try {
                ToolManifest::read($dir);
                $this->fail("geçersiz app sayfası okunmamalı ({$i})");
            } catch (ValidationException $e) {
                $this->assertSame(['app'], array_keys($e->details()['fields']), (string) $i);
            }
        }
        // Hesabım'ın sekmesi: hesabim/… yalnızca o bölüme giren sayfaya.
        $this->rewrite($dir, ['app' => [['path' => ['tr' => 'hesabim/merhaba', 'en' => 'account/hello'], 'section' => 'account'] + $page]]);
        $this->assertSame('account/hello', ToolManifest::read($dir)->appPages[0]['path']['en']);
        $this->rewrite($dir, ['app' => [$page, ['key' => 'ikinci', 'path' => 'hello'] + $page]]);
        $this->expectException(ValidationException::class);
        ToolManifest::read($dir);
    }

    public function test_panel_and_app_pages_accept_the_same_address_and_name_forms(): void
    {
        // İki yüzeyin sayfası aynı biçimleri kabul eder: adres `path` + `en` ya da {"tr", "en"}; ad metin ya da dil → metin.
        File::copyDirectory(self::FIXTURES.'/merhaba', $dir = $this->temp.'/merhaba');
        File::ensureDirectoryExists($dir.'/app');
        file_put_contents($dir.'/app/merhaba.js', '');
        file_put_contents($dir.'/app/merhaba.html', '');
        $panel = ['key' => 'merhaba', 'path' => ['tr' => 'merhaba/:id?', 'en' => 'hello/:id?'], 'label' => ['tr' => 'Merhaba', 'en' => 'Hello'], 'can' => 'km_use_merhaba', 'script' => 'panel/merhaba.js', 'template' => 'panel/merhaba.html'];
        $app = ['key' => 'selam', 'path' => 'selam', 'en' => 'greet', 'label' => 'Selam', 'script' => 'app/merhaba.js', 'template' => 'app/merhaba.html'];
        $this->rewrite($dir, ['panel' => [$panel], 'app' => [$app]]);
        $tool = ToolManifest::read($dir);
        $this->assertSame(['merhaba/:id?', 'hello/:id?', 'Merhaba', ['tr' => 'Merhaba', 'en' => 'Hello']], [$tool->panelPages[0]['path'], $tool->panelPages[0]['en'], $tool->panelPages[0]['label'], $tool->panelPages[0]['labels']]);
        $this->assertSame(['tr' => 'selam', 'en' => 'greet'], $tool->appPages[0]['path']);

        // İki biçim birden (adres hem nesne hem `en`) ve Türkçesiz ad reddedilir.
        foreach ([['app' => [['path' => ['tr' => 'selam'], 'en' => 'greet'] + $app]], ['panel' => [['label' => ['en' => 'Hello']] + $panel], 'app' => [$app]]] as $i => $fields) {
            $this->rewrite($dir, $fields);
            try {
                ToolManifest::read($dir);
                $this->fail("geçersiz sayfa okunmamalı ({$i})");
            } catch (ValidationException $e) {
                $this->assertSame([array_key_first($fields)], array_keys($e->details()['fields']), (string) $i);
            }
        }
    }

    public function test_guides_in_the_manifest(): void
    {
        // Kılavuz'un rehberi (6.0, K20, K91): yüzeyi, metinleri dil → metin; dosya guides/ altında, Türkçesi zorunlu.
        File::copyDirectory(self::FIXTURES.'/merhaba', $dir = $this->temp.'/merhaba');
        File::ensureDirectoryExists($dir.'/guides');
        file_put_contents($dir.'/guides/merhaba.tr.html', '<h2 id="a">A</h2>');
        file_put_contents($dir.'/guides/tek.html', '<h2 id="a">A</h2>');
        $guide = ['key' => 'merhaba', 'surface' => 'app', 'title' => 'Merhaba', 'summary' => ['tr' => 'Özet', 'en' => 'Summary'], 'can' => 'km_use_merhaba|km_view_overview', 'minutes' => 3, 'file' => 'guides/merhaba.{lang}.html'];
        $this->rewrite($dir, ['guides' => [$guide, ['key' => 'yonetim', 'title' => 'Y', 'summary' => 'Ö', 'file' => 'guides/tek.html']]]);
        $tool = ToolManifest::read($dir);
        $this->assertSame(['app', ['tr' => 'Merhaba'], ['tr' => 'Özet', 'en' => 'Summary'], 3, 'guides/merhaba.{lang}.html'], [$tool->guides[0]['surface'], $tool->guides[0]['title'], $tool->guides[0]['summary'], $tool->guides[0]['minutes'], $tool->guides[0]['file']]);
        $this->assertSame(['manage', 'book', 'info', 5, '', null], [$tool->guides[1]['surface'], $tool->guides[1]['icon'], $tool->guides[1]['tone'], $tool->guides[1]['minutes'], $tool->guides[1]['can'], $tool->guides[1]['audience']]);

        $bad = [
            ['key' => 'Büyük'] + $guide,
            ['surface' => 'site'] + $guide,
            ['title' => ''] + $guide,
            ['summary' => ['en' => 'Only English']] + $guide,
            ['file' => 'panel/merhaba.html'] + $guide,
            ['file' => 'guides/yok.{lang}.html'] + $guide,
            ['can' => 'verified'] + $guide,
            ['tone' => 'pink'] + $guide,
            ['minutes' => 0] + $guide,
        ];
        foreach ($bad as $i => $entry) {
            $this->rewrite($dir, ['guides' => [$entry]]);
            try {
                ToolManifest::read($dir);
                $this->fail("geçersiz rehber okunmamalı ({$i})");
            } catch (ValidationException $e) {
                $this->assertSame(['guides'], array_keys($e->details()['fields']), (string) $i);
            }
        }
        $this->rewrite($dir, ['guides' => [$guide, $guide]]);
        $this->expectException(ValidationException::class);
        ToolManifest::read($dir);
    }

    public function test_scaffold_matches_the_fixture_and_passes_check(): void
    {
        $files = ToolScaffold::files('merhaba', 'Merhaba', 'Kodmob');
        $fixture = collect(File::allFiles(self::FIXTURES.'/merhaba'))->mapWithKeys(fn ($f) => [str_replace('\\', '/', $f->getRelativePathname()) => $f->getContents()])->sortKeys()->all();
        ksort($files);
        $this->assertSame(array_keys($fixture), array_keys($files), 'iskelet değişti: tests/fixtures/extensions/merhaba yeniden üretilmeli');
        // Yıl ve uyumlu sürüm üretildiği güne göre değişir.
        $same = static fn (string $text) => preg_replace(['/Copyright \(c\) \d{4}/', '/"kodmob": "[^"]*"/'], ['Copyright (c) YIL', '"kodmob": "X"'], str_replace("\r\n", "\n", $text));
        foreach ($files as $path => $content) {
            $this->assertSame($same($fixture[$path]), $same($content), $path);
        }

        $this->artisan('kodmob:tool', ['action' => 'new', 'key' => 'stok-takibi', '--label' => 'Stok takibi', '--path' => $this->temp])->assertExitCode(0);
        $this->assertFileExists($this->temp.'/stok-takibi/php/StokTakibiModule.php');
        $this->assertStringContainsString("'km_use_stok_takibi'", (string) file_get_contents($this->temp.'/stok-takibi/php/StokTakibiModule.php'));
        $this->artisan('kodmob:tool', ['action' => 'check', 'key' => 'stok-takibi', '--path' => $this->temp])->assertExitCode(0);
        $this->artisan('kodmob:tool', ['action' => 'new', 'key' => 'jarvis', '--path' => $this->temp])->assertExitCode(1);
        $this->artisan('kodmob:tool', ['action' => 'new', 'key' => 'stok-takibi', '--path' => $this->temp])->assertExitCode(1);
    }

    public function test_add_installs_from_folder_zip_and_catalog(): void
    {
        $root = $this->temp.'/kurulu';
        $source = self::FIXTURES.'/merhaba';
        $this->assertSame(['key' => 'merhaba', 'version' => '0.1.0', 'dir' => $root.'/merhaba', 'updated' => false], ToolInstaller::add($source, $root));
        $this->assertFileExists($root.'/merhaba/php/routes.php');
        try {
            ToolInstaller::add($source, $root);
            $this->fail('kurulu paketin üstüne --update olmadan yazılmamalı');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('--update', $e->getMessage());
        }
        $this->assertTrue(ToolInstaller::add($source, $root, true)['updated']);

        // GitHub'ın "Download ZIP"i gibi tek üst klasörlü zip.
        $zip = $this->zip($source, 'merhaba-main/');
        $this->assertSame('merhaba', ToolInstaller::add($zip, $this->temp.'/zipten')['key']);
        $this->assertFileExists($this->temp.'/zipten/merhaba/kodmob-tool.json');

        // Zip klasör dışına yazamaz.
        $evil = $this->temp.'/kotu.zip';
        $archive = new ZipArchive;
        $archive->open($evil, ZipArchive::CREATE);
        $archive->addFromString('../kacak.php', '<?php');
        $archive->close();
        try {
            ToolInstaller::add($evil, $this->temp.'/kotu');
            $this->fail('../ içeren zip açılmamalı');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('geçersiz yol', $e->getMessage());
        }

        // Katalog: indirilen zip'in özeti tutmalı.
        $body = (string) file_get_contents($zip);
        $catalog = $this->temp.'/catalog.json';
        file_put_contents($catalog, json_encode(['tools' => [
            ['key' => 'merhaba', 'label' => 'Merhaba', 'download' => 'https://paket.test/merhaba.zip', 'sha256' => hash('sha256', $body)],
            ['key' => 'sahte', 'label' => 'Sahte', 'download' => 'https://paket.test/sahte.zip', 'sha256' => str_repeat('0', 64)],
        ]]));
        Http::fake(['paket.test/*' => Http::response($body)]);
        $this->assertSame('merhaba', ToolInstaller::add('merhaba', $this->temp.'/katalog', false, $catalog)['key']);
        try {
            ToolInstaller::add('sahte', $this->temp.'/katalog', false, $catalog);
            $this->fail('özeti tutmayan paket kurulmamalı');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('özeti', $e->getMessage());
        }
        $this->assertDirectoryDoesNotExist($this->temp.'/katalog/sahte');
    }

    public function test_add_command(): void
    {
        $this->artisan('kodmob:add', ['source' => self::FIXTURES.'/merhaba', '--path' => $this->temp])->assertExitCode(0);
        $this->artisan('kodmob:add', ['source' => self::FIXTURES.'/merhaba', '--path' => $this->temp])->assertExitCode(1);
        $this->artisan('kodmob:add', ['source' => 'katalogda-yok', '--path' => $this->temp])->assertExitCode(1);
    }

    public function test_marketplace_reads_commercial_listing_and_ignores_invalid_urls(): void
    {
        $catalog = $this->temp.'/commercial-catalog.json';
        file_put_contents($catalog, json_encode(['tools' => [
            [
                'key' => 'sosyal-studyo', 'label' => 'Sosyal Stüdyo', 'description' => 'Ücretli video modülü',
                'author' => 'Kodmob', 'license' => 'Ticari', 'version' => '0.1.0', 'kodmob' => '>=4.1 <5',
                'download' => '', 'sha256' => '', 'verified' => true,
                'commercial' => ['price' => 499, 'currency' => 'TRY', 'period' => 'monthly', 'purchase_url' => 'https://lisans.hakki.xyz/buy/sosyal-studyo'],
            ],
            [
                'key' => 'guvensiz-ucretli', 'label' => 'Güvensiz', 'description' => 'HTTP link reddedilir',
                'author' => 'X', 'license' => 'Ticari', 'version' => '0.1.0', 'kodmob' => '>=4.1 <5',
                'download' => '', 'sha256' => '', 'verified' => false,
                'commercial' => ['price' => 100, 'currency' => 'TRY', 'period' => 'monthly', 'purchase_url' => 'http://insecure.test/buy'],
            ],
        ]]));

        $tools = Marketplace::tools($catalog);
        $this->assertCount(2, $tools);
        $this->assertSame([
            'price' => 499.0,
            'currency' => 'TRY',
            'prices' => ['TRY' => 499.0],
            'period' => 'monthly',
            'purchase_url' => 'https://lisans.hakki.xyz/buy/sosyal-studyo',
            'server' => '',
            'product' => '',
        ], $tools[0]['commercial']);
        $this->assertNull($tools[1]['commercial'], 'https olmayan satın alma adresi yok sayılır');
    }

    /** Kopyalanan paketin tanımında alanları değiştirir. */
    private function rewrite(string $dir, array $fields): void
    {
        $file = $dir.'/kodmob-tool.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($file), true), $fields)));
    }

    private function zip(string $dir, string $prefix): string
    {
        $file = $this->temp.'/paket-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE);
        foreach (File::allFiles($dir) as $f) {
            $zip->addFile($f->getPathname(), $prefix.str_replace('\\', '/', $f->getRelativePathname()));
        }
        $zip->close();

        return $file;
    }
}
