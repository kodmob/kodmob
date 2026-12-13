<?php

namespace Tests\Unit;

use App\Core\Extensions\ToolLint;
use App\Core\Extensions\ToolManifest;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** `kodmob:tool check`'in kural uyarıları (ToolLint): tablo öneki ve yedek. */
class ToolLintTest extends TestCase
{
    private string $dir;

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->dir));
        parent::tearDown();
    }

    private function package(array $tables, bool $backup, string $prefix = '', array $extra = []): ToolManifest
    {
        $this->dir = sys_get_temp_dir().'/km-lint-'.uniqid('', true).'/licenses';
        File::ensureDirectoryExists($this->dir.'/php');
        File::ensureDirectoryExists($this->dir.'/database/migrations');
        File::put($this->dir.'/kodmob-tool.json', (string) json_encode([
            'key' => 'licenses', 'label' => 'Lisanslar', 'description' => 'Deneme.', 'version' => '0.1.0', 'kodmob' => '>=4.0 <5',
            'author' => 'Deneme', 'license' => 'MIT', 'namespace' => 'KodmobTools\\Licenses', 'module' => 'LicensesModule',
        ] + ($prefix !== '' ? ['table_prefix' => $prefix] : []) + $extra));
        File::put($this->dir.'/php/LicensesModule.php', "<?php\nnamespace KodmobTools\\Licenses;\nclass LicensesModule\n{\n".($backup ? "    public function backup(): array { return []; }\n" : '')."}\n");
        $body = implode("\n", array_map(static fn ($t) => "Schema::create('{$t}', function (\$table) {});", $tables));
        File::put($this->dir.'/database/migrations/2026_01_01_000000_create.php', "<?php\n{$body}\n");

        return ToolManifest::read($this->dir);
    }

    public function test_unprefixed_tables_and_missing_backup_are_reported(): void
    {
        $warnings = ToolLint::warnings($this->package(['licenses', 'license_devices', 'products', 'reports'], false));

        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('"products", "reports"', $warnings[0]);
        $this->assertStringNotContainsString('license_devices', $warnings[0]);
        $this->assertStringContainsString('backup()', $warnings[1]);
    }

    public function test_prefixed_tables_with_backup_are_clean(): void
    {
        $this->assertSame([], ToolLint::warnings($this->package(['licenses', 'license_devices', 'licenses_products'], true)));
    }

    public function test_table_prefix_from_manifest(): void
    {
        $this->assertSame([], ToolLint::warnings($this->package(['lic_products', 'licenses'], true, 'lic_')));
        $this->assertSame(['licenses', 'license', 'lic'], ToolLint::prefixes($this->package([], true, 'lic_')));
    }

    public function test_renamed_and_dropped_tables_count_as_they_end_up(): void
    {
        $tool = $this->package(['licenses', 'products', 'reports', 'old_cache'], true);
        File::put($this->dir.'/database/migrations/2026_02_01_000000_prefix.php', "<?php\nfunction up() {\n"
            ."    if (Schema::hasTable('products')) { Schema::rename('products', 'license_products'); }\n"
            ."    Schema::rename(\n        'reports',\n        'license_reports'\n    );\n    Schema::dropIfExists('old_cache');\n}\n"
            ."function down() {\n    Schema::rename('license_products', 'products');\n    Schema::rename('license_reports', 'reports');\n}\n");

        $this->assertSame(['licenses', 'license_products', 'license_reports'], ToolLint::tables($tool));
        $this->assertSame([], ToolLint::warnings($tool));
    }

    public function test_package_without_tables_needs_no_backup(): void
    {
        $this->assertSame([], ToolLint::warnings($this->package([], false)));
    }

    public function test_retired_account_and_portal_sections_warn_but_load(): void
    {
        // 5.x'in Hesabım / portal sayfaları 6.0'dan beri okunmaz: paket yüklenir, denetim uyarır; bozuk bölüm de reddedilmez.
        $tool = $this->package([], false, '', ['account' => [['key' => 'eski', 'page' => 'yok']], 'portal' => 'bozuk']);

        $warnings = ToolLint::warnings($tool);
        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('"account", "portal"', $warnings[0]);
        $this->assertArrayNotHasKey('accountPages', get_object_vars($tool));
    }
}
