<?php

namespace Tests\Unit;

use App\Core\Setup\ModuleVersions;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** `kodmob:pack` öncesi: son etiketten bu yana değişen resmî modülün sürümü artmış olmalı (ModuleVersions). */
class ModuleVersionsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        if ((new Process(['git', '--version']))->run() !== 0) {
            $this->markTestSkipped('git yok');
        }
        $this->root = sys_get_temp_dir().'/km-modver-'.uniqid();
        $this->module('uyeler', '1.0.0', 'a');
        $this->module('gorevler', '1.0.0', 'a');
        $this->git('init', '-q');
        $this->git('-c', 'user.email=t@t', '-c', 'user.name=t', 'add', '-A');
        $this->git('-c', 'user.email=t@t', '-c', 'user.name=t', 'commit', '-q', '-m', 'ilk');
        $this->git('tag', 'v1.0.0');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function module(string $key, string $version, string $body): void
    {
        $dir = "{$this->root}/kodmob-core/modules/{$key}";
        File::ensureDirectoryExists($dir.'/php');
        File::put($dir.'/kodmob-tool.json', (string) json_encode(['key' => $key, 'version' => $version]));
        File::put($dir.'/php/Modul.php', $body);
    }

    private function git(string ...$args): void
    {
        $p = new Process(['git', ...$args], $this->root);
        $p->mustRun();
    }

    public function test_changed_module_without_new_version_is_stale(): void
    {
        $this->assertSame([], ModuleVersions::stale($this->root));
        $this->assertSame('v1.0.0', ModuleVersions::lastTag($this->root));

        $this->module('uyeler', '1.0.0', 'b');
        $this->assertSame([['key' => 'uyeler', 'version' => '1.0.0', 'changed' => 1]], ModuleVersions::stale($this->root));

        $this->module('uyeler', '1.0.1', 'b');
        $this->module('yeni', '1.0.0', 'a');
        $this->assertSame([], ModuleVersions::stale($this->root), 'sürümü artan ve etikette olmayan (yeni) modül geçer');
    }
}
