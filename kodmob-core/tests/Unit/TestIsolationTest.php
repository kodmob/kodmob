<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase as PlainTestCase;
use Tests\TestCase;

/**
 * Çatının testleri kurulu araç paketlerinden yalıtılır (TestCase::isFrameworkTest): resmî modüllerin testleri de
 * (`Kodmob\…\Tests`). Önceden yalnızca `Tests\` yalıtılıyordu; Hesabım'a sayfa ekleyen paket kurulu projede Site
 * üyeliğinin testleri düşüyordu (4.7.1).
 */
class TestIsolationTest extends PlainTestCase
{
    public function test_official_module_tests_are_framework_tests(): void
    {
        $modules = glob(dirname(__DIR__, 2).'/modules/*/kodmob-tool.json') ?: [];
        $this->assertNotEmpty($modules);
        foreach ($modules as $file) {
            $namespace = (string) (json_decode((string) file_get_contents($file), true)['namespace'] ?? '');
            $this->assertTrue(TestCase::isFrameworkTest($namespace.'\\Tests\\OrnekTest'), "{$file}: resmî modülün testi paketlerden yalıtılmalı");
        }
    }

    public function test_package_and_framework_namespaces(): void
    {
        $this->assertTrue(TestCase::isFrameworkTest('Tests\\Feature\\ContentTest'));
        $this->assertTrue(TestCase::isFrameworkTest('Tests\\Project\\HalTest'));
        $this->assertFalse(TestCase::isFrameworkTest('KodmobTools\\Nobet\\Tests\\NobetTest'));
        $this->assertFalse(TestCase::isFrameworkTest('KodmobTools\\Licenses\\Tests\\LicensesTest'));
    }
}
