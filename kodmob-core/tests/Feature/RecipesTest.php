<?php

namespace Tests\Feature;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\Installer;
use App\Core\Setup\Recipes;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Başlangıç tarifleri (kodmob:install --recipe, npm run new): çatıyla gelen tarifler geçerli; tarif yeni profilin
 * site.config.js'ine modülleri, panel görünümünü ve masaüstü ayarını yazar (geçici depo kökünde).
 */
class RecipesTest extends TestCase
{
    private function repo(): string
    {
        return dirname(base_path());
    }

    /** Geçici kök: gerçek başlangıç profilinin site.config.js'i, tarifler ve kurulu paketlerin tanımları. */
    private function root(): string
    {
        $root = $this->storage.'/recipes-'.uniqid();
        $repo = $this->repo();
        File::ensureDirectoryExists($root.'/kodmob-frontend/src/profiles/starter');
        copy($repo.'/kodmob-frontend/src/profiles/starter/site.config.js', $root.'/kodmob-frontend/src/profiles/starter/site.config.js');
        file_put_contents($root.'/kodmob-frontend/profile.js', "export const PROFILE = process.env.KM_PROFILE || 'starter';\n");
        File::copyDirectory($repo.'/kodmob-core/resources/recipes', $root.'/kodmob-core/resources/recipes');
        File::ensureDirectoryExists($root.'/mobile');
        copy($repo.'/mobile/app.config.example.json', $root.'/mobile/app.config.example.json');
        foreach (glob($repo.'/kodmob-core/extensions/*/kodmob-tool.json') ?: [] as $file) {
            $dir = $root.'/kodmob-core/extensions/'.basename(dirname($file));
            File::ensureDirectoryExists($dir);
            copy($file, $dir.'/kodmob-tool.json');
        }

        return $root;
    }

    public function test_bundled_recipes_are_valid(): void
    {
        $recipes = new Recipes($this->repo());
        $all = $recipes->all();
        $this->assertSame(['corporate', 'ecommerce', 'office', 'reservation', 'mini'], array_column($all, 'key'));
        foreach ($all as $recipe) {
            $this->assertSame([], $recipes->problems($recipe), $recipe['key']);
            $this->assertNotSame('', $recipe['description'], $recipe['key']);
        }
    }

    public function test_problems_report_unknown_modules_and_missing_requirements(): void
    {
        $recipes = new Recipes($this->repo());
        // Bağımlılık çatıyla gelen katalogdan da bilinir (paketsiz kurulumda): Stripe Mağaza'ya takılır.
        $problems = $recipes->problems(['key' => 'x', 'modules' => ['stripe', 'yok-boyle'], 'panel' => []]);
        $this->assertContains('x: bilinmeyen modül yok-boyle', $problems);
        $this->assertContains('x: stripe için commerce de gerekli', $problems);
    }

    public function test_web_recipe_writes_modules_and_panel_density(): void
    {
        $root = $this->root();
        $done = (new Installer($root))->profile('ofisim', 'office', 'web');
        $config = file_get_contents($root.'/kodmob-frontend/src/profiles/ofisim/site.config.js');
        $this->assertStringContainsString("modules: ['tasks', 'briefs'],", $config);
        $this->assertStringContainsString("panel: { density: 'compact' },", $config);
        $this->assertStringContainsString('// Tarif: office', $config);
        $this->assertStringNotContainsString('desktop:', $config);
        $this->assertContains('tarif: Ofis / iç yönetim → modüller: tasks, briefs', $done);
    }

    public function test_desktop_target_adds_desktop_settings_and_icon(): void
    {
        $root = $this->root();
        (new Installer($root))->profile('hal-defteri', 'mini', 'desktop', "Hal'in Defteri");
        $dir = $root.'/kodmob-frontend/src/profiles/hal-defteri';
        $config = file_get_contents($dir.'/site.config.js');
        $this->assertStringContainsString("desktop: { name: 'Hal\\'in Defteri', appId: 'com.kodmob.haldefteri', port: 8765, icon: 'desktop/icon.svg' },", $config);
        $this->assertStringContainsString("panel: { density: 'compact' },", $config, 'masaüstünde panel sık');
        $this->assertStringContainsString("modules: ['briefs'],", $config);
        $this->assertStringContainsString('>H</text>', file_get_contents($dir.'/desktop/icon.svg'));
    }

    public function test_windows_line_endings_in_site_config_are_kept(): void
    {
        // Windows'ta git CRLF'ye çevirebilir (core.autocrlf): tarif ayarları yine yazılır, satır sonu korunur.
        $root = $this->root();
        $file = $root.'/kodmob-frontend/src/profiles/starter/site.config.js';
        file_put_contents($file, str_replace("\n", "\r\n", str_replace("\r\n", "\n", (string) file_get_contents($file))));
        (new Installer($root))->profile('hal-defteri', 'mini', 'desktop', 'Hal Defteri');
        $config = (string) file_get_contents($root.'/kodmob-frontend/src/profiles/hal-defteri/site.config.js');
        $this->assertStringContainsString('// Tarif: mini (', $config);
        $this->assertStringContainsString("export const SITE = {\r\n    desktop: { name: 'Hal Defteri'", $config);
        $this->assertStringContainsString("    panel: { density: 'compact' },\r\n", $config);
        $this->assertSame(0, preg_match("/(?<!\r)\n/", $config), 'yalnızca CRLF');
    }

    public function test_mobile_app_settings_are_written_to_the_profile(): void
    {
        $root = $this->root();
        $done = (new Installer($root))->profile('magazam', 'corporate', 'web', 'Mağazam', true);
        $dir = $root.'/kodmob-frontend/src/profiles/magazam/mobile';
        $config = json_decode(file_get_contents($dir.'/app.config.json'), true);
        $this->assertSame(['com.kodmob.magazam', 'Mağazam', 'https://ornek.com'], [$config['appId'], $config['appName'], $config['url']]);
        $this->assertSame(['ornek.com', 'www.ornek.com'], $config['navigation']['allowedDomains']);
        $this->assertSame('', $config['ios']['teamId'], 'Apple ekip kimliği projeye özgüdür, boş gelir');
        $this->assertFileExists($dir.'/logo.svg');
        $this->assertStringContainsString('npm run mobile', implode("\n", $done));
        $this->assertStringContainsString('canlı adresi', implode("\n", $done), 'örnek adres uyarılır');
    }

    public function test_mobile_needs_the_web_target(): void
    {
        $this->expectException(ValidationException::class);
        (new Installer($this->root()))->profile('masaustum', 'mini', 'desktop', null, true);
    }

    public function test_recipe_is_only_applied_to_a_new_profile(): void
    {
        $root = $this->root();
        $installer = new Installer($root);
        $installer->profile('benim-site');
        $this->expectException(ValidationException::class);
        $installer->profile('benim-site', 'ecommerce');
    }

    /** Proje ortasında hedef eklemek (npm run new var olan projede → kodmob:target): profilin dosyalarına ekler, ezmez. */
    public function test_desktop_and_mobile_can_be_added_to_an_existing_profile(): void
    {
        $root = $this->root();
        (new Installer($root))->profile('ofisim', 'corporate', 'web', 'Ofisim');
        $dir = $root.'/kodmob-frontend/src/profiles/ofisim';
        $recipes = new Recipes($root);

        $done = $recipes->addDesktop($dir, 'Ofisim');
        $config = (string) file_get_contents($dir.'/site.config.js');
        $this->assertStringContainsString("desktop: { name: 'Ofisim', appId: 'com.kodmob.ofisim', port: 8765, icon: 'desktop/icon.svg' },", $config);
        $this->assertStringContainsString("panel: { density: 'compact' },", $config);
        $this->assertFileExists($dir.'/desktop/icon.svg');
        $this->assertStringContainsString('npm run desktop', implode("\n", $done));

        $recipes->addMobile($dir, 'Ofisim');
        $this->assertSame('com.kodmob.ofisim', json_decode((string) file_get_contents($dir.'/mobile/app.config.json'), true)['appId']);
        $this->assertSame(['desktop' => true, 'mobile' => true], $recipes->targets($dir));

        // İkinci kez eklenmez: projenin doldurduğu ayar ezilmesin.
        foreach (['addDesktop', 'addMobile'] as $method) {
            try {
                $recipes->{$method}($dir, 'Başka');
                $this->fail("{$method} var olanı ezmemeli");
            } catch (ValidationException $e) {
                $this->assertStringContainsString('zaten', $e->getMessage());
            }
        }
        $this->assertSame(1, substr_count((string) file_get_contents($dir.'/site.config.js'), 'desktop: {'));
    }

    public function test_target_command_adds_to_the_active_profile(): void
    {
        $root = $this->root();
        (new Installer($root))->profile('magazam', 'mini', 'web', 'Mağazam');
        $this->artisan('kodmob:target', ['kind' => 'mobile', '--name' => 'Mağazam', '--root' => $root])
            ->expectsOutputToContain('npm run mobile')->assertExitCode(0);
        $this->assertFileExists($root.'/kodmob-frontend/src/profiles/magazam/mobile/app.config.json');
        $this->artisan('kodmob:target', ['kind' => 'mobile', '--root' => $root])->assertExitCode(1);
        $this->artisan('kodmob:target', ['kind' => 'status', '--root' => $root, '--json' => true])
            ->expectsOutputToContain('"mobile":true')->assertExitCode(0);
        $this->artisan('kodmob:target', ['kind' => 'telefon', '--root' => $root])->assertExitCode(1);
    }

    public function test_unknown_recipe_and_target_are_rejected(): void
    {
        $root = $this->root();
        try {
            (new Installer($root))->profile('a-site', 'yok');
            $this->fail('bilinmeyen tarif geçmemeli');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Tarifler: corporate', $e->getMessage());
        }
        $this->expectException(ValidationException::class);
        (new Installer($root))->profile('b-site', 'mini', 'telefon');
    }
}
